<?php

use App\Http\Controllers\Admin\AdminPushController;
use App\Http\Controllers\Admin\CmsSectionController;
/*
|--------------------------------------------------------------------------
| Web Routes — OeParts
|--------------------------------------------------------------------------
|
| Frontend routes added in Sprint 5+.
| Admin routes added in Sprint 11+.
| Installer routes in routes/installer.php (Sprint 18).
|
| IMPORTANT: The CMS catch-all slug route MUST be defined LAST within
| each language prefix group. See docs/ARCHITECTURE.md for the exact ordering.
|
*/

use App\Http\Controllers\Admin\CustomInvoiceController;
use App\Http\Controllers\Admin\EditorController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\MediaChunkUploadController;
use App\Http\Controllers\Admin\MediaPickerController;
use App\Http\Controllers\Admin\MigrationPackageDownloadController;
use App\Http\Controllers\Admin\RefundImageController;
use App\Http\Controllers\BuildVersionController;
use App\Http\Controllers\Frontend\AccountController;
use App\Http\Controllers\Frontend\AuthController;
use App\Http\Controllers\Frontend\BlogController;
use App\Http\Controllers\Frontend\CarModelController;
use App\Http\Controllers\Frontend\CartController;
use App\Http\Controllers\Frontend\CheckoutController;
use App\Http\Controllers\Frontend\ContactController;
use App\Http\Controllers\Frontend\CouponAjaxController;
use App\Http\Controllers\Frontend\ForgotPasswordController;
use App\Http\Controllers\Frontend\HomeController;
use App\Http\Controllers\Frontend\ImpressumController;
use App\Http\Controllers\Frontend\ManufacturerController;
use App\Http\Controllers\Frontend\NewsletterController;
use App\Http\Controllers\Frontend\PageController;
use App\Http\Controllers\Frontend\PartInquiryController;
use App\Http\Controllers\Frontend\PaymentLinkController;
use App\Http\Controllers\Frontend\ProductReviewController;
use App\Http\Controllers\Frontend\ResetPasswordController;
use App\Http\Controllers\Frontend\SearchController;
use App\Http\Controllers\Frontend\SitemapController;
use App\Http\Controllers\Frontend\SocialAuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\IndexNowController;
use App\Http\Controllers\LlmsTxtController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\RejectDuringFreeze;
use App\Support\LocaleRegistry;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Root: detect browser language and redirect to /{lang}/
Route::get('/', function (Request $request) {
    $lang = detectBrowserLanguage($request);

    // No trailing slash: "/en/" would 301 again to "/en" (EnforceCanonicalHost),
    // turning the root redirect into a two-hop chain.
    return redirect("/{$lang}");
})->name('root');

// Login route for auth middleware redirect (outside language prefix)
Route::get('/login', function (Request $request) {
    $lang = $request->session()->get('locale', 'en');

    return redirect("/{$lang}")->with('show_auth_modal', true);
})->name('login');

// Webhook endpoints (no language prefix, CSRF exempt)
Route::post('/webhooks/airwallex', [WebhookController::class, 'handleAirwallex'])
    ->name('webhooks.airwallex')
    ->middleware(['throttle:webhook', RejectDuringFreeze::class])
    ->withoutMiddleware(['web', VerifyCsrfToken::class]);
Route::post('/webhooks/paysera', [WebhookController::class, 'handlePaysera'])
    ->name('webhooks.paysera')
    ->middleware(['throttle:webhook', RejectDuringFreeze::class])
    ->withoutMiddleware(['web', VerifyCsrfToken::class]);
Route::post('/webhooks/bank-transfer-confirm', [WebhookController::class, 'handleBankTransferConfirm'])
    ->name('webhooks.bank-transfer-confirm')
    ->middleware(['throttle:webhook', RejectDuringFreeze::class])
    ->withoutMiddleware(['web', VerifyCsrfToken::class]);

// The runner of a site import: no session, no CSRF, no installed-site redirect, nothing that reads the database
// (see routes/migration.php). The same mechanism the webhooks above use.
Route::withoutMiddleware(['web', VerifyCsrfToken::class])->group(base_path('routes/migration.php'));

// Robots.txt (dynamic)
Route::get('/robots.txt', [RobotsController::class, 'index'])
    ->name('robots.txt');

// llms.txt (dynamic, admin-editable body)
Route::get('/llms.txt', [LlmsTxtController::class, 'index'])
    ->name('llms.txt');

// IndexNow key-verification file — must be reachable at the site root
// (not locale-prefixed), same as robots.txt/sitemap.xml. Registered AFTER
// the literal /llms.txt and /robots.txt routes so those exact matches win
// first; this wildcard would otherwise also technically match "llms" or
// "robots" as a {key} value.
Route::get('/{key}.txt', [IndexNowController::class, 'verify'])
    ->where('key', '[a-zA-Z0-9]+')
    ->name('indexnow.verify');

// Public health check (unauthenticated, for uptime monitoring)
Route::get('/health', HealthController::class)
    ->name('health');

// Deploy-freshness signal — polled by open tabs (storefront + admin) to
// detect a deploy that happened while the page was loaded. Cheap (no DB,
// no network); throttled since it's polled continuously by every open tab.
Route::get('/build-version', BuildVersionController::class)
    ->name('build-version')
    ->middleware(['throttle:60,1', 'session.readonly']);

/*
|--------------------------------------------------------------------------
| DEV-ONLY · Design preview routes for error pages
|--------------------------------------------------------------------------
| Only registered when APP_DEBUG=true. Lets designers/devs preview the
| rendered 429 and 503 (maintenance) views without triggering the real
| throttle or enabling maintenance mode globally. Safe to remove later.
*/
if (config('app.debug')) {
    Route::get('/_preview/429', function () {
        throw new TooManyRequestsHttpException(
            45,
            'Preview of the 429 throttle page — dev mode only.'
        );
    });

    Route::get('/_preview/maintenance', function () {
        return response()->view('errors.maintenance', [
            'message' => settings('maintenance.message', ['en' => "We're performing scheduled maintenance. We'll be back shortly."]),
            'estimatedBackAt' => settings('maintenance.estimated_back_at', now()->addHours(2)->toDateTimeString()),
            'showEstimatedTime' => true,
            'contactEmail' => settings('maintenance.contact_email', settings('general.contact_email', 'info@oeparts.lt')),
        ], 503);
    });
}

// Installer routes (Sprint 18)
require __DIR__.'/installer.php';

// Frontend routes — language-prefixed. The {lang} pattern is driven by
// LocaleRegistry (backed by the `languages` table's is_active flag) instead
// of a hardcoded list, so activating/deactivating a language in the admin
// panel actually changes which locale URLs resolve at all — falls back to
// the original five-locale pattern if the table isn't queryable yet (fresh
// install, pre-migration).
Route::prefix('{lang}')
    ->where(['lang' => LocaleRegistry::routePattern()])
    ->middleware(['set.locale', 'customer.idle-timeout', 'ip.blocklist', 'maintenance', 'track.utm', 'handle.redirects'])
    ->group(function () {
        // Homepage
        Route::get('/', [HomeController::class, 'index'])->middleware('cache.guest:60')->name('frontend.home');

        // Authentication routes (Sprint 10)
        // No throttle:login here — AuthController::login() already runs its own
        // admin-configurable rate limit (security.login_max_attempts/window). The
        // hardcoded 5/min middleware limiter would silently override that setting.
        Route::post('/login', [AuthController::class, 'login'])->middleware(['honeypot'])->name('frontend.auth.login');
        Route::post('/register', [AuthController::class, 'register'])->middleware(['honeypot', 'throttle:register'])->name('frontend.auth.register');
        Route::post('/logout', [AuthController::class, 'logout'])->name('frontend.auth.logout');
        Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:login')->name('frontend.auth.verify-otp');
        Route::post('/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:login')->name('frontend.auth.resend-otp');

        // Password reset routes
        Route::get('/reset-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('frontend.password.request');
        Route::post('/reset-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware(['honeypot', 'throttle:password-reset'])->name('frontend.password.email');
        Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('frontend.password.reset');
        Route::post('/reset-password/update', [ResetPasswordController::class, 'reset'])->middleware(['honeypot', 'throttle:password-reset'])->name('frontend.password.update');

        // Social login routes
        Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
            ->whereIn('provider', ['google', 'facebook'])
            ->name('social.redirect');
        Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
            ->whereIn('provider', ['google', 'facebook'])
            ->name('social.callback');

        // Invoice download from the signed (expiring) link in the order
        // confirmation email — no login required; the signature is the proof.
        Route::get('/orders/{order}/invoice/download', [AccountController::class, 'downloadInvoiceSigned'])
            ->middleware('signed')
            ->name('frontend.order.invoice.signed');

        // Account routes (protected)
        Route::middleware(['auth:web'])->group(function () {
            Route::get('/account/dashboard', [AccountController::class, 'dashboard'])->name('frontend.account.dashboard');
            Route::get('/account/orders', [AccountController::class, 'orders'])->name('frontend.account.orders');
            Route::get('/account/orders/{order}', [AccountController::class, 'orderDetail'])->name('frontend.account.order.detail');
            Route::get('/account/orders/{order}/invoice', [AccountController::class, 'downloadInvoice'])->name('frontend.account.order.invoice');
            // Refund routes
            Route::get('/account/orders/{order}/refund', [AccountController::class, 'refundForm'])->name('frontend.account.order.refund.form');
            Route::post('/account/orders/{order}/refund', [AccountController::class, 'requestRefund'])
                ->middleware('throttle:refund-request')
                ->name('frontend.account.order.refund.submit');
            Route::get('/account/refunds', [AccountController::class, 'refunds'])->name('frontend.account.refunds');
            Route::post('/account/orders/{order}/cancel', [AccountController::class, 'cancelOrder'])->name('frontend.account.order.cancel');
            Route::get('/account/addresses', [AccountController::class, 'addresses'])->name('frontend.account.addresses');
            Route::get('/account/addresses/create', [AccountController::class, 'addressForm'])->name('frontend.account.addresses.create');
            Route::get('/account/addresses/{address}/edit', [AccountController::class, 'addressForm'])->name('frontend.account.addresses.edit');
            Route::post('/account/addresses', [AccountController::class, 'saveAddress'])->name('frontend.account.addresses.store');
            Route::delete('/account/addresses/{address}', [AccountController::class, 'deleteAddress'])->name('frontend.account.addresses.destroy');
            Route::get('/account/settings', [AccountController::class, 'settings'])->name('frontend.account.settings');
            Route::match(['post', 'put'], '/account/settings', [AccountController::class, 'updateSettings'])->name('frontend.account.settings.update');
            Route::post('/account/settings/password', [AccountController::class, 'updatePassword'])->name('frontend.account.password.update');
            Route::post('/account/settings/notifications', [AccountController::class, 'updateNotifications'])->name('frontend.account.notifications.update');
            Route::post('/account/settings/language', [AccountController::class, 'updateLanguage'])->name('frontend.account.language.update');
            Route::delete('/account', [AccountController::class, 'destroy'])->name('frontend.account.delete');
        });

        // Search Console — empty-state landing / browse-parts entry point
        Route::get('/parts', [SearchController::class, 'console'])
            ->middleware('cache.guest:60')
            ->name('frontend.search.console');

        // OEM Search (with OEM normalization middleware)
        // Regex accepts lowercase too (A-Za-z) so a lowercase-cased OEM segment
        // (e.g. from the homepage's SearchAction sitelinks box, which substitutes
        // a raw user query) still matches the route and reaches normalize.oem
        // below — Laravel evaluates this constraint during route matching,
        // BEFORE any middleware runs, so an uppercase-only pattern would 404
        // lowercase requests outright instead of letting NormalizeOemUrl 301
        // them to the canonical uppercase form.
        Route::get('/parts/{oem}', [SearchController::class, 'results'])
            ->where('oem', '[A-Za-z0-9\-\.\s]+')
            ->middleware(['normalize.oem', 'cache.guest:60'])
            ->name('frontend.search.results');

        // Per-product detail page — Amazon-style /dp/{id} shape, since
        // Laravel has no native two-part-single-segment route syntax; the
        // controller splits {idSlug} into id (the real lookup key) and slug
        // (cosmetic only). Gated behind seo.detail_pages_enabled at request
        // time (SearchController::detail()), not here — the route always
        // exists so a stale link never 404s even when the toggle is off.
        Route::get('/parts/{oem}/{idSlug}', [SearchController::class, 'detail'])
            ->where('oem', '[A-Za-z0-9\-\.\s]+')
            ->where('idSlug', '[0-9]+-[a-z0-9\-]+')
            ->middleware(['normalize.oem', 'cache.guest:60'])
            ->name('frontend.search.detail');

        // Public review submission from the product detail page — no
        // normalize.oem/cache.guest here (both are GET-redirect/caching
        // concerns that don't apply to a POST, and normalize.oem's 301
        // would silently drop the submitted form data if it ever fired).
        Route::post('/parts/{oem}/{idSlug}/review', [ProductReviewController::class, 'store'])
            ->where('oem', '[A-Za-z0-9\-\.\s]+')
            ->where('idSlug', '[0-9]+-[a-z0-9\-]+')
            ->middleware(['honeypot', 'throttle:product-review'])
            ->name('frontend.search.review.store');

        // Autocomplete endpoint
        Route::get('/search/autocomplete', [SearchController::class, 'autocomplete'])
            ->middleware(['throttle:'.settings('search.autocomplete_rate_limit', 60).',1', 'session.readonly'])
            ->name('frontend.search.autocomplete');

        // Human-readable HTML sitemap (the machine-readable /sitemap.xml lives at root)
        Route::get('/sitemap', [SitemapController::class, 'index'])
            ->middleware('cache.guest:300')
            ->name('frontend.sitemap');

        // Legal Notice / Impressum — must come before the CMS catch-all slug below
        Route::get('/impressum', [ImpressumController::class, 'index'])
            ->middleware('cache.guest:300')
            ->name('frontend.impressum');

        // Manufacturers
        Route::get('/brands', [ManufacturerController::class, 'index'])
            ->middleware('cache.guest:180')
            ->name('frontend.manufacturer.index');
        Route::get('/brand/{manufacturer}', [ManufacturerController::class, 'show'])
            ->where('manufacturer', '[a-z0-9\-]+')
            ->middleware('cache.guest:180')
            ->name('frontend.manufacturer.show');

        // Car Models
        Route::get('/brand/{manufacturer}/models', [CarModelController::class, 'index'])
            ->where('manufacturer', '[a-z0-9\-]+')
            ->middleware('cache.guest:180')
            ->name('frontend.car-model.index');
        Route::get('/brand/{manufacturer}/{model}', [CarModelController::class, 'show'])
            ->where(['manufacturer' => '[a-z0-9\-]+', 'model' => '[a-z0-9\-]+'])
            ->middleware('cache.guest:180')
            ->name('frontend.car-model.show');

        // Cart Routes
        Route::get('/cart', [CartController::class, 'index'])->name('frontend.cart.index');
        // Background read-only XHRs fired by every page's navbar — session.readonly
        // keeps them from overwriting a concurrent request's session write (see
        // ReadOnlySession: this is what made checkout steps randomly revert).
        Route::get('/cart/summary', [CartController::class, 'summary'])
            ->middleware('session.readonly')
            ->name('frontend.cart.summary');
        Route::get('/cart/preview', [CartController::class, 'preview'])
            ->middleware('session.readonly')
            ->name('frontend.cart.preview');
        Route::post('/cart/add', [CartController::class, 'add'])
            ->middleware('throttle:30,1')
            ->name('frontend.cart.add');
        Route::post('/cart/buy-now', [CartController::class, 'buyNow'])
            ->middleware('throttle:30,1')
            ->name('frontend.cart.buy-now');
        Route::delete('/cart/remove/{item}', [CartController::class, 'remove'])->name('frontend.cart.remove');
        Route::put('/cart/update/{item}', [CartController::class, 'update'])->name('frontend.cart.update');
        Route::post('/cart/merge', [CartController::class, 'merge'])->name('frontend.cart.merge');
        Route::post('/cart/coupon/apply', [CartController::class, 'applyCoupon'])->name('frontend.cart.coupon.apply');
        Route::delete('/cart/coupon/remove', [CartController::class, 'removeCoupon'])->name('frontend.cart.coupon.remove');

        // Checkout flow (Sprint 8)
        Route::get('/checkout', [CheckoutController::class, 'index'])->name('frontend.checkout');
        Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:30,1')->name('frontend.checkout.store');
        Route::get('/checkout/thank-you/{order}', [CheckoutController::class, 'thankYou'])->name('frontend.checkout.thank-you');

        // Payment routes (Sprint 9)
        Route::prefix('checkout/payment')->group(function () {
            Route::get('/{order}', [CheckoutController::class, 'payment'])->name('frontend.checkout.payment');
            Route::get('/{order}/intent', [CheckoutController::class, 'paymentIntent'])->name('frontend.checkout.payment.intent');
            Route::post('/{order}/process', [CheckoutController::class, 'processPayment'])->name('frontend.checkout.payment.process');
            Route::get('/{order}/return', [CheckoutController::class, 'paymentReturn'])->name('frontend.checkout.payment.return');
            Route::get('/{order}/success', [CheckoutController::class, 'paymentSuccess'])->name('frontend.checkout.payment.success');
            Route::get('/{order}/failed', [CheckoutController::class, 'paymentFailed'])->name('frontend.checkout.payment.failed');
        });

        // Payment links: the emailed pay address of an order, an invoice or a free amount. The signed token in the
        // URL is the proof of entitlement, so no login or session ownership (see PaymentLinkController).
        Route::get('/pay/{token}', [PaymentLinkController::class, 'show'])->middleware('throttle:30,1')->name('frontend.pay.show');
        Route::post('/pay/{token}', [PaymentLinkController::class, 'start'])->middleware('throttle:10,1')->name('frontend.pay.start');
        Route::get('/pay/{token}/done', [PaymentLinkController::class, 'done'])->middleware('throttle:30,1')->name('frontend.pay.done');

        // Coupon AJAX (inside the existing lang prefix group, auth not required)
        Route::post('/coupon/apply', [CouponAjaxController::class, 'apply'])->name('frontend.coupon.apply');
        Route::delete('/coupon/remove', [CouponAjaxController::class, 'remove'])->name('frontend.coupon.remove');

        // Newsletter subscription
        Route::post('/newsletter/subscribe', [NewsletterController::class, 'subscribe'])
            ->middleware('honeypot')
            ->name('frontend.newsletter.subscribe');
        Route::get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])
            ->middleware('throttle:10,1')
            ->name('frontend.newsletter.unsubscribe');
        Route::post('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribeConfirmed'])
            ->middleware('throttle:10,1')
            ->name('frontend.newsletter.unsubscribe.confirmed');
        Route::get('/newsletter/confirm/{token}', [NewsletterController::class, 'confirm'])
            ->middleware('throttle:10,1')
            ->name('frontend.newsletter.confirm');
        Route::post('/newsletter/confirm/{token}', [NewsletterController::class, 'confirmConfirmed'])
            ->middleware('throttle:10,1')
            ->name('frontend.newsletter.confirm.confirmed');

        // Blog
        Route::get('/blog', [BlogController::class, 'index'])->middleware('cache.guest:180')->name('frontend.blog.index');
        Route::get('/blog/{slug}', [BlogController::class, 'show'])->middleware('cache.guest:300')->name('frontend.blog.show');

        // Contact
        Route::get('/contact', [ContactController::class, 'show'])->name('frontend.contact.show');
        Route::post('/contact/submit', [ContactController::class, 'submit'])
            ->middleware(['honeypot', 'throttle:contact'])
            ->name('frontend.contact.submit');

        // Part Inquiry (from search results page)
        Route::post('/inquiry', [PartInquiryController::class, 'store'])
            ->middleware(['honeypot', 'throttle:'.settings('part_inquiry.rate_limit_per_hour', 10).',1'])
            ->name('frontend.inquiry.store');

        // CMS catch-all slug — MUST be defined LAST
        Route::get('/{slug}', [PageController::class, 'show'])
            ->where('slug', '[a-z0-9\-]+')
            ->middleware('cache.guest:300')
            ->name('frontend.page');
    });

// ──────────────────────────────────────────────────────────────────────────
// ADMIN — additional admin routes (Filament handles the main panel)
// ──────────────────────────────────────────────────────────────────────────
Route::prefix('admin')->name('admin.')->middleware(['web'])->group(function () {

    // Export file downloads (generated by Filament CSV exports)
    Route::get('/export/download/{filename}', function (string $filename) {
        $path = storage_path('app/exports/'.basename($filename));

        if (! file_exists($path)) {
            abort(404, 'Export file not found');
        }

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    })->name('export.download')->where('filename', '[a-zA-Z0-9_\-]+\.csv$')->middleware('auth.admin');

    // ── Installable admin app + Web Push ────────────────────────────────
    // The worker is served by PHP from /admin/ (default scope /admin/). The URL must NOT end
    // in .js: nginx setups such as CloudPanel's answer any *.js request from disk and return
    // 404 without ever reaching Laravel.
    Route::get('/service-worker', [AdminPushController::class, 'serviceWorker'])->name('push.sw');
    Route::get('/manifest.webmanifest', [AdminPushController::class, 'manifest'])->name('push.manifest');

    Route::middleware('auth.admin')->prefix('push')->name('push.')->group(function () {
        Route::post('/subscribe', [AdminPushController::class, 'subscribe'])->name('subscribe');
        Route::post('/unsubscribe', [AdminPushController::class, 'unsubscribe'])->name('unsubscribe');
        Route::post('/test', [AdminPushController::class, 'test'])->name('test');
        Route::get('/poll', [AdminPushController::class, 'poll'])->name('poll');
    });

    // Signed + CSRF-exempt: called by the service worker from a notification button.
    Route::post('/push/read/{admin}/{id}', [AdminPushController::class, 'markRead'])
        ->middleware('signed')
        ->withoutMiddleware([ValidateCsrfToken::class])
        ->name('push.read')
        ->whereNumber('admin');

    // ── Settings reorg redirect shims (old slug -> new merged page) ────
    // Deleted SettingsPage classes leave Filament with no route for their
    // old slug, so these keep old bookmarks/links working instead of a
    // bare 404. Add one entry per settings page merged/renamed away.
    Route::redirect('/settings/auth-security-settings', '/admin/settings/security-access-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/security-settings', '/admin/settings/security-access-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/maintenance-settings', '/admin/settings/system-maintenance-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/about-license-settings', '/admin/settings/system-maintenance-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/database-settings', '/admin/settings/system-maintenance-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/general-settings', '/admin/settings/general-brand-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/company-settings', '/admin/settings/general-brand-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/store-settings', '/admin/settings/general-brand-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/preloader-settings', '/admin/settings/appearance-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/stats-counter-settings', '/admin/settings/appearance-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/ui-settings', '/admin/settings/customization-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/navbar-settings', '/admin/settings/customization-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/footer-settings', '/admin/settings/customization-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/announcement-settings', '/admin/settings/customization-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/sections-settings', '/admin/settings/customization-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/menu-settings', '/admin/settings/customization-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/social-link-settings', '/admin/settings/customization-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/orders-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/customers-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/cart-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/dashboard-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/shipping-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/tax-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/checkout-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/payment-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/email-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/contact-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/part-inquiry-settings', '/admin/settings/store-operations-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/search-settings', '/admin/settings/search-catalog-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/pdp-settings', '/admin/settings/search-catalog-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/integrations-settings', '/admin/settings/marketing-settings', 301)
        ->middleware('auth.admin');
    Route::redirect('/settings/newsletter-settings', '/admin/settings/marketing-settings', 301)
        ->middleware('auth.admin');

    // ── WYSIWYG Editor (Feature 2) ───────────────────────────────────────
    Route::prefix('editor')->name('editor.')->middleware('auth.admin')->group(function () {
        Route::post('/upload-image', [EditorController::class, 'uploadImage'])
            ->name('upload-image');
        Route::post('/preview-html', [EditorController::class, 'previewHtml'])
            ->name('preview-html');
    });

    // ── Media Library chunked upload (large files) ──────────────────────
    Route::post('/media/upload-chunk', [MediaChunkUploadController::class, 'store'])
        ->middleware('auth.admin')
        ->name('media.upload-chunk');
    Route::get('/media/browse', [MediaPickerController::class, 'browse'])
        ->middleware('auth.admin')
        ->name('media.browse');

    // ── CMS Sections & Media Picker (Features 3–5) ──────────────────────
    Route::prefix('cms')->name('cms.')->middleware('auth.admin')->group(function () {
        Route::prefix('sections')->name('sections.')->group(function () {
            Route::put('/{section}', [CmsSectionController::class, 'update'])
                ->name('update');
            Route::post('/{section}/preview', [CmsSectionController::class, 'preview'])
                ->name('preview');
            Route::post('/{section}/restore-version/{version}', [CmsSectionController::class, 'restoreVersion'])
                ->name('restore-version');
        });

        Route::prefix('media-picker')->name('media-picker.')->group(function () {
            Route::post('/upload', [MediaPickerController::class, 'upload'])
                ->name('upload');
            Route::get('/', [MediaPickerController::class, 'index'])
                ->name('index');
            Route::delete('/{media}', [MediaPickerController::class, 'destroy'])
                ->name('destroy');
        });
    });

    // ── Invoice PDF Download ─────────────────────────────────────────────
    Route::get('/orders/{order}/invoice', [InvoiceController::class, 'download'])
        ->name('orders.invoice')
        ->middleware('auth.admin');

    Route::get('/orders/{order}/packing-slip', [InvoiceController::class, 'packingSlip'])
        ->name('orders.packing-slip')
        ->middleware('auth.admin');

    // ── Custom (stand-alone) Invoice PDF ─────────────────────────────────
    Route::get('/custom-invoices/{customInvoice}/pdf', [CustomInvoiceController::class, 'pdf'])
        ->name('custom-invoices.pdf')
        ->middleware('auth.admin');

    // ── Refund Image (private disk, signed URL only) ─────────────────────
    Route::get('/refund-images/{path}', [RefundImageController::class, 'show'])
        ->name('refund-images.show')
        ->where('path', '.*')
        ->middleware(['auth.admin', 'signed']);

    // ── Migration package download (signed five-minute address, resumable) ─
    Route::get('/migration/packages/{name}', [MigrationPackageDownloadController::class, 'show'])
        ->name('migration.package-download')
        ->where('name', '[A-Za-z0-9][A-Za-z0-9._-]{0,149}\.oeparts')
        ->middleware(['auth.admin', 'signed', 'throttle:export-download']);

    // ── Backup Download ─────────────────────────────────────────────────
    Route::get('/backups/{filename}', function (string $filename) {
        $admin = auth('admin')->user();
        if (! $admin || ! $admin->hasRole('super_admin')) {
            abort(403, 'Unauthorized.');
        }

        $path = storage_path('app/backups/'.basename($filename));

        if (! file_exists($path)) {
            abort(404, 'Backup file not found.');
        }

        return response()->download($path, basename($filename));
    })->name('backup.download')->where('filename', '[a-zA-Z0-9_\-]+\.zip$')->middleware(['auth.admin', 'throttle:export-download']);
});
