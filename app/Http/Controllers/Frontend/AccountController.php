<?php

namespace App\Http\Controllers\Frontend;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\AccountPasswordRequest;
use App\Http\Requests\Frontend\AccountSettingsRequest;
use App\Jobs\SendRefundStatusEmail;
use App\Models\AbandonedCart;
use App\Models\FailedSearchLog;
use App\Models\LoginLog;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\SearchLog;
use App\Models\UserAddress;
use App\Services\InvoiceService;
use App\Services\OrderService;
use App\Services\OtpService;
use App\Services\Payments\PaymentLinkService;
use App\Services\Payments\PayseraGateway;
use App\Services\UploadedImageSanitizer;
use App\Support\LocaleRegistry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function cancelOrder(Request $request, string $lang, Order $order)
    {
        $user = Auth::guard('web')->user();
        if ($order->user_id !== $user->id) {
            abort(404);
        }
        if (! $order->status->canBeCancelled()) {
            return redirect()->route('frontend.account.order.detail', ['lang' => $lang, 'order' => $order])
                ->with('error', __('account.cancel_order_not_cancellable'));
        }

        // Operator-configured grace period (OrdersSettings). 0 = status-only,
        // no time limit — the knob previously existed but was never checked.
        $windowHours = (int) settings('orders.customer_cancel_window_hours', 0);
        if ($windowHours > 0 && $order->created_at->addHours($windowHours)->isPast()) {
            return redirect()->route('frontend.account.order.detail', ['lang' => $lang, 'order' => $order])
                ->with('error', __('account.cancel_window_passed', ['hours' => $windowHours]));
        }

        app(OrderService::class)->transitionStatus($order, OrderStatus::Cancelled, 'Cancelled by customer.');

        return redirect()->route('frontend.account.orders', ['lang' => $lang])
            ->with('success', __('account.order_cancelled_success'));
    }

    public function dashboard(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();
        $recentOrders = Order::where('user_id', $user->id)
            ->withCount('items') // dashboard renders the item count only
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        return view('frontend.account.dashboard', compact('user', 'recentOrders'));
    }

    /**
     * List all orders.
     */
    public function orders(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();
        $orders = Order::where('user_id', $user->id)
            ->withCount('items') // list renders the item count only
            ->orderBy('created_at', 'desc')
            ->paginate(settings('general.pagination_per_page', 10));

        return view('frontend.account.orders', compact('orders'));
    }

    /**
     * Show a single order.
     */
    public function orderDetail(Request $request, string $lang, Order $order)
    {
        $user = Auth::guard('web')->user();
        if ($order->user_id !== $user->id) {
            abort(404);
        }

        // The item ledger renders each line's product name; eager-load to avoid
        // an N+1 (OEM/manufacturer/condition are snapshot columns, not relations).
        $order->load('items.product');

        return view('frontend.account.order-detail', [
            'order' => $order,
            'payUrl' => $this->payUrlFor($order),
        ]);
    }

    /**
     * The "Pay now" address of an unpaid card / Paysera order — the order's payment link, so a customer who
     * left the payment page (or whose payment failed) can finish from here. Null whenever it does not apply.
     */
    private function payUrlFor(Order $order): ?string
    {
        if ($order->status !== OrderStatus::Pending
            || $order->payment_status === PaymentStatus::Paid
            || ! in_array($order->payment_method, [PaymentMethod::Card, PaymentMethod::Paysera], true)
            || ! app(PayseraGateway::class)->isReady()) {
            return null;
        }

        try {
            $links = app(PaymentLinkService::class);

            return $links->url($links->issueForOrder($order));
        } catch (\Throwable) {
            return null; // e.g. the order's payment window has closed
        }
    }

    /**
     * Download invoice PDF for an order.
     */
    public function downloadInvoice(Request $request, string $lang, Order $order)
    {
        $user = Auth::guard('web')->user();
        if ($order->user_id !== $user->id) {
            abort(404);
        }

        return app(InvoiceService::class)->download($order);
    }

    /**
     * Invoice download from the signed link in the order confirmation email.
     * Works without a login (guest checkout, or reading mail on a phone); the
     * `signed` middleware on the route is the proof of entitlement, and the
     * link expires. Only paid orders (those with an invoice number) qualify.
     */
    public function downloadInvoiceSigned(Request $request, string $lang, Order $order)
    {
        if (blank($order->invoice_number)) {
            abort(404);
        }

        return app(InvoiceService::class)->downloadAuthorized($order);
    }

    /**
     * List user addresses.
     */
    public function addresses(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();
        $addresses = $user->addresses()->orderBy('is_default', 'desc')->get();

        return view('frontend.account.addresses', compact('addresses'));
    }

    /**
     * Show form to create/edit address.
     */
    public function addressForm(Request $request, string $lang, ?UserAddress $address = null)
    {
        $user = Auth::guard('web')->user();
        if ($address && $address->user_id !== $user->id) {
            abort(404);
        }

        return view('frontend.account.address-form', compact('address'));
    }

    /**
     * Save address.
     */
    public function saveAddress(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();

        $validated = $request->validate([
            'id' => 'nullable|exists:user_addresses,id,user_id,'.$user->id,
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'company' => 'nullable|string|max:200',
            'address_line_1' => 'required|string|max:200',
            'address_line_2' => 'nullable|string|max:200',
            'city' => 'required|string|max:100',
            // nullable, not required: the user_addresses.state column itself
            // is nullable, and checkout's own address step never collects a
            // state/province at all (orders has no shipping_state column) —
            // most European addresses don't use one. Requiring it here only
            // in the account address book blocked saving an address that
            // checkout had just accepted seconds earlier for the exact same
            // customer.
            'state' => 'nullable|string|max:100',
            'postal_code' => 'required|string|max:20',
            'country_code' => 'required|string|size:2',
            'phone' => 'nullable|string|max:30',
            'is_default' => 'boolean',
        ]);

        // The form/validation keys (address_line_1/address_line_2, matching
        // every other address form in the app) don't match this table's
        // actual columns (address_line1/address_line2, no underscore before
        // the digit) — UserAddress::$fillable correctly lists the real
        // column names, so passing $validated through unchanged silently
        // dropped both fields on every mass-assignment (Eloquent ignores
        // keys absent from $fillable rather than erroring), and since
        // address_line1 is NOT NULL with no default, every create() failed
        // outright. Remap here rather than renaming the form/columns, since
        // this is the one place the two naming conventions meet.
        $validated['address_line1'] = $validated['address_line_1'];
        $validated['address_line2'] = $validated['address_line_2'] ?? null;
        unset($validated['address_line_1'], $validated['address_line_2']);

        if (isset($validated['id'])) {
            $address = UserAddress::where('user_id', $user->id)->findOrFail($validated['id']);
            $address->update($validated);
        } else {
            $address = new UserAddress($validated);
            $address->user_id = $user->id;
            $address->save();
        }

        // If this address is set as default, unset others
        if ($address->is_default) {
            UserAddress::where('user_id', $user->id)
                ->where('id', '!=', $address->id)
                ->update(['is_default' => false]);
        }

        return redirect()->route('frontend.account.addresses', ['lang' => $lang])
            ->with('success', __('account.address_saved'));
    }

    /**
     * Delete address.
     */
    public function deleteAddress(Request $request, string $lang, UserAddress $address)
    {
        $user = Auth::guard('web')->user();
        if ($address->user_id !== $user->id) {
            abort(404);
        }

        $address->delete();

        return redirect()->route('frontend.account.addresses', ['lang' => $lang])
            ->with('success', __('account.address_deleted'));
    }

    /**
     * Show account settings.
     */
    public function settings(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();

        return view('frontend.account.settings', compact('user'));
    }

    /**
     * Update account settings.
     */
    public function updateSettings(AccountSettingsRequest $request, string $lang)
    {
        $user = Auth::guard('web')->user();

        $validated = $request->validated();

        // Update basic info
        $user->name = trim($validated['first_name'].' '.$validated['last_name']);
        $user->phone = $validated['phone'];

        $emailChanged = $validated['email'] !== $user->email;
        $user->email = $validated['email'];

        if ($emailChanged) {
            // email_verified_at proved the user received mail at their OLD
            // address — carrying it forward onto an unproven new address
            // would let anyone claim any inbox (a typo'd address, or one
            // they don't yet control) as "verified" just by typing it in
            // here. Re-run the same OTP-or-auto-verify decision registration
            // uses (App\Http\Controllers\Frontend\AuthController::register()).
            $otpEnabled = app(OtpService::class)->enabled();
            $user->forceFill(['email_verified_at' => $otpEnabled ? null : now()]);
        }

        $user->save();

        if ($emailChanged && app(OtpService::class)->enabled()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('frontend.home', ['lang' => $lang])
                ->with('info', __('account.email_changed_please_reverify'))
                ->with('show_auth_modal', true);
        }

        return redirect()->route('frontend.account.settings', ['lang' => $lang])
            ->with('success', __('account.settings_updated'));
    }

    /**
     * Update password only (separate form from profile fields).
     */
    public function updatePassword(AccountPasswordRequest $request, string $lang)
    {
        $user = Auth::guard('web')->user();

        $validated = $request->validated();

        if (! \Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => __('account.current_password_incorrect')]);
        }

        $user->password = \Hash::make($validated['new_password']);
        $user->save();

        return redirect()->route('frontend.account.settings', ['lang' => $lang])
            ->with('success', __('account.password_updated'));
    }

    /**
     * Update notification toggles.
     */
    public function updateNotifications(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();

        $request->validate([
            'notifications' => 'nullable|array',
        ]);

        $user->prefers_order_notifications = $request->boolean('notifications.order_notifications');
        $user->prefers_email_notifications = $request->boolean('notifications.email_notifications');
        $user->prefers_promotional_emails = $request->boolean('notifications.promotional_emails');
        $user->save();

        return redirect()->route('frontend.account.settings', ['lang' => $lang])
            ->with('success', __('account.notification_prefs_updated'));
    }

    /**
     * Update preferred language and timezone.
     */
    public function updateLanguage(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();

        $validated = $request->validate([
            'language' => ['required', 'string', Rule::in(LocaleRegistry::codes())],
            'timezone' => 'nullable|string|max:100',
        ]);

        $user->preferred_locale = $validated['language'];
        $user->timezone = $validated['timezone'] ?? null;
        $user->save();

        return redirect()->route('frontend.account.settings', ['lang' => $validated['language']])
            ->with('success', __('account.language_prefs_updated'));
    }

    /**
     * Soft-delete account and anonymize PII (GDPR-style).
     *
     * The users table itself was the only thing this ever touched — every
     * OTHER table with a user_id foreign key was left completely alone,
     * because those FKs' own cascadeOnDelete()/nullOnDelete() declarations
     * (see the migrations) never fire: User uses SoftDeletes, so $user->
     * delete() is an UPDATE (deleted_at), not a real SQL DELETE, and MySQL
     * only cascades on an actual DELETE. Confirmed via a full audit of
     * every migration constraining a user_id to users.id (Phase 11,
     * bulletproof-testing initiative) — this explicitly re-does, in PHP,
     * what those constraints were clearly written to do but silently
     * never do:
     *   - user_addresses (cascadeOnDelete intent) — deleted outright, a
     *     saved address book has no retention need once the account is gone.
     *   - carts/cart_items (nullOnDelete intent on carts.user_id) — the
     *     account's cart is deleted outright rather than orphaned; nothing
     *     legitimate reads a masterless cart.
     *   - search_logs / failed_search_logs (nullOnDelete intent) — user_id
     *     nulled; the query text itself is retained for aggregate search-
     *     quality analytics, same as any anonymous visitor's search.
     *   - abandoned_carts (nullOnDelete intent, PLUS its own guest_email
     *     column that a bare user_id null wouldn't touch) — deleted
     *     outright; the entire point of this table is "email this specific
     *     person to finish their purchase", which must stop once they've
     *     deleted their account, not just lose its user_id link.
     *   - login_logs — no FK constraint exists here at all (plain
     *     unsigned-int column + a separate snapshot `email` string), so
     *     this needed its own explicit anonymization, matching the same
     *     placeholder style as the users row itself.
     * Deliberately NOT touched: orders / refund_requests (financial/tax
     * records — EU retention obligations are a lawful-basis exemption from
     * erasure under GDPR Art. 17(3)(b); nulling refund_requests.user_id
     * would also break admin-side order/refund history entirely) and
     * contact_messages / part_inquiries / newsletter_subscribers (matched
     * by email, not user_id — these are standalone business records a
     * guest can equally create, each with their own separate purpose/
     * consent, not something uniquely tied to having an account).
     */
    public function destroy(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();

        // Re-authentication: previously only a client-side confirm() dialog
        // stood between "session is open" and "account permanently deleted"
        // — no proof the person clicking still knows the account password.
        // Defense-in-depth against a hijacked or left-open session (see
        // auth-1's session-fixation fix) destroying the account outright.
        $request->validate(['current_password' => 'required|string']);
        if (! \Hash::check($request->input('current_password'), $user->password)) {
            return back()->withErrors(['current_password' => __('account.current_password_incorrect')])->withInput();
        }

        $anonymizedEmail = 'deleted_'.$user->id.'@oeparts.invalid';

        $user->addresses()->delete();
        $user->carts()->delete();
        SearchLog::where('user_id', $user->id)->update(['user_id' => null]);
        FailedSearchLog::where('user_id', $user->id)->update(['user_id' => null]);
        AbandonedCart::where('user_id', $user->id)->delete();
        LoginLog::where('user_id', $user->id)->update([
            'email' => $anonymizedEmail,
            'ip_address' => '0.0.0.0',
            'user_agent' => null,
        ]);

        $user->email = $anonymizedEmail;
        $user->name = 'Deleted User';
        $user->phone = null;
        $user->save();
        $user->delete();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('frontend.home', ['lang' => $lang])
            ->with('success', __('account.account_deleted'));
    }

    /**
     * Show refund request form.
     */
    public function refundForm(Request $request, string $lang, Order $order)
    {
        $user = Auth::guard('web')->user();
        if ($order->user_id !== $user->id) {
            abort(404);
        }
        if ($order->status !== OrderStatus::Delivered) {
            return redirect()->route('frontend.account.order.detail', ['lang' => $lang, 'order' => $order])
                ->with('error', __('account.refund_only_delivered'));
        }
        // orders.* is the group OrdersSettings manages — this read previously
        // used a 'refund' group no page edited, so the knob did nothing.
        $windowDays = settings('orders.refund_window_days', 14);
        if (Carbon::parse($order->updated_at)->diffInDays(now()) > $windowDays) {
            return redirect()->route('frontend.account.order.detail', ['lang' => $lang, 'order' => $order])
                ->with('error', __('account.refund_window_passed', ['days' => $windowDays]));
        }
        if ($order->refundRequest()->exists()) {
            return redirect()->route('frontend.account.order.detail', ['lang' => $lang, 'order' => $order])
                ->with('error', __('account.refund_already_submitted'));
        }

        return view('frontend.account.refund-form', compact('order'));
    }

    /**
     * Submit refund request.
     */
    public function requestRefund(Request $request, string $lang, Order $order)
    {
        $user = Auth::guard('web')->user();
        if ($order->user_id !== $user->id) {
            abort(404);
        }
        if ($order->status !== OrderStatus::Delivered) {
            abort(403);
        }
        // orders.* is the group OrdersSettings manages — this read previously
        // used a 'refund' group no page edited, so the knob did nothing.
        // The window runs from the day the order was DELIVERED — not from the
        // order's last update, which any later edit (a note, a tracking fix)
        // would push forward and quietly extend the customer's window.
        $windowDays = settings('orders.refund_window_days', 14);
        $deliveredAt = $order->statusHistory()
            ->where('new_status', OrderStatus::Delivered->value)
            ->latest('id')
            ->value('created_at') ?? $order->updated_at;
        if (Carbon::parse($deliveredAt)->diffInDays(now()) > $windowDays) {
            abort(403);
        }
        if ($order->refundRequest()->exists()) {
            abort(403);
        }

        $validated = $request->validate([
            'reason' => 'required|string|min:20|max:2000',
            'return_images' => 'nullable|array|max:5',
            'return_images.*' => 'image|mimes:jpeg,png|max:2048',
            'website' => 'size:0',  // honeypot
        ]);

        // Store uploaded images — private disk, EXIF-stripped, with metadata
        // for the admin panel (original name / size / when it was uploaded).
        $imagePaths = [];
        if ($request->hasFile('return_images')) {
            foreach ($request->file('return_images') as $file) {
                try {
                    $imagePaths[] = $this->storeRefundImage($file);
                } catch (\InvalidArgumentException $e) {
                    return back()
                        ->withErrors(['return_images' => __('account.refund_image_rejected')])
                        ->withInput();
                }
            }
        }

        // Status change + refund row are one unit, taken under a row lock: a
        // double-click / second tab used to pass the checks above twice and the
        // second submit died on an invalid Delivered -> RefundRequested
        // transition (a 500), or left the order moved with no refund row.
        $refund = DB::transaction(function () use ($order, $user, $validated, $imagePaths) {
            $locked = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Delivered || $locked->refundRequest()->exists()) {
                abort(403);
            }

            app(OrderService::class)->transitionStatus(
                $locked,
                OrderStatus::RefundRequested,
                'Customer submitted refund request.',
                null,
                notifyCustomer: false,
            );

            return RefundRequest::create([
                'order_id' => $locked->id,
                'user_id' => $user->id,
                'reason' => $validated['reason'],
                'return_images' => $imagePaths ?: null,
                'amount_requested' => $locked->grand_total,
                'status' => RefundStatus::Pending,
            ]);
        });

        // dispatch() runs synchronously on the 'sync' queue connection (local
        // dev, and some shared-hosting installs) — a real SMTP
        // failure throws right here, uncaught, and turns a genuinely
        // successful refund submission (already saved above) into a raw 500
        // error page for the customer. Confirmed live against a broken local
        // SMTP config.
        try {
            dispatch(new SendRefundStatusEmail(
                $refund,
                RefundStatus::Pending,
                RefundStatus::Pending
            ))->onQueue('critical');
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('frontend.account.order.detail', ['lang' => $lang, 'order' => $order])
            ->with('success', __('account.refund_submitted_success'));
    }

    /**
     * Store a customer-submitted refund photo on the private disk, stripped of
     * EXIF/GPS metadata and any embedded-script payload (phone photos
     * routinely embed the shooter's location; see UploadedImageSanitizer),
     * under a date-partitioned path, with enough metadata for the admin panel
     * to show the original filename and upload date rather than a bare hash.
     *
     * @throws \InvalidArgumentException if the file fails the content safety check
     */
    private function storeRefundImage(UploadedFile $file): array
    {
        $sanitizer = app(UploadedImageSanitizer::class);
        $sanitizer->assertSafe($file);

        $directory = 'refund-images/'.now()->format('Y/m');
        $path = $file->store($directory, 'local');
        $sanitizer->sanitize('local', $path, $file->getMimeType());

        return [
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'size' => Storage::disk('local')->size($path),
            'uploaded_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Show all refund requests for the authenticated user.
     */
    public function refunds(Request $request, string $lang)
    {
        $user = Auth::guard('web')->user();
        $baseQuery = RefundRequest::whereHas('order', function ($q) use ($user) {
            $q->where('user_id', $user->id);
        });

        // Aggregates over the FULL result set — the paginated $refunds below only
        // holds one page, so counting/summing against it would under-report and
        // shift as the user paginates.
        $totals = [
            'all' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', RefundStatus::Pending)->count(),
            'processed' => (clone $baseQuery)->where('status', RefundStatus::Processed)->count(),
            'amount' => (string) (clone $baseQuery)->sum('amount_requested'),
        ];

        $refunds = $baseQuery->with('order')
            ->orderByDesc('created_at')
            ->paginate(settings('general.pagination_per_page', 10));

        return view('frontend.account.refunds', compact('refunds', 'totals'));
    }
}
