<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\AbandonedCart;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\CarModel;
use App\Models\Carrier;
use App\Models\Category;
use App\Models\Condition;
use App\Models\ContactMessage;
use App\Models\Coupon;
use App\Models\CronLog;
use App\Models\CustomInvoice;
use App\Models\EmailLog;
use App\Models\FailedSearchLog;
use App\Models\Faq;
use App\Models\InvoiceBankAccount;
use App\Models\InvoiceClient;
use App\Models\IpBlocklist;
use App\Models\Language;
use App\Models\LanguageString;
use App\Models\LoginLog;
use App\Models\Manufacturer;
use App\Models\MediaFile;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterSubscriber;
use App\Models\NotFoundLog;
use App\Models\Order;
use App\Models\Page;
use App\Models\PartInquiry;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Product;
use App\Models\Redirect;
use App\Models\RefundRequest;
use App\Models\SearchLog;
use App\Models\Section;
use App\Models\SeoMeta;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\Testimonial;
use App\Models\User;
use App\Policies\AbandonedCartPolicy;
use App\Policies\ActivityLogPolicy;
use App\Policies\AdminPolicy;
use App\Policies\BlogPostPolicy;
use App\Policies\BlogTagPolicy;
use App\Policies\CarModelPolicy;
use App\Policies\CarrierPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\ConditionPolicy;
use App\Policies\ContactMessagePolicy;
use App\Policies\CouponPolicy;
use App\Policies\CronLogPolicy;
use App\Policies\CustomInvoicePolicy;
use App\Policies\EmailLogPolicy;
use App\Policies\FailedSearchLogPolicy;
use App\Policies\FaqPolicy;
use App\Policies\InvoiceBankAccountPolicy;
use App\Policies\InvoiceClientPolicy;
use App\Policies\IpBlocklistPolicy;
use App\Policies\LanguagePolicy;
use App\Policies\LoginLogPolicy;
use App\Policies\ManufacturerPolicy;
use App\Policies\MediaFilePolicy;
use App\Policies\MenuItemPolicy;
use App\Policies\MenuPolicy;
use App\Policies\NewsletterCampaignPolicy;
use App\Policies\NewsletterSubscriberPolicy;
use App\Policies\NotFoundLogPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PagePolicy;
use App\Policies\PartInquiryPolicy;
use App\Policies\PaymentLinkPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ProductPolicy;
use App\Policies\RedirectPolicy;
use App\Policies\RefundRequestPolicy;
use App\Policies\RolePolicy;
use App\Policies\SearchLogPolicy;
use App\Policies\SectionPolicy;
use App\Policies\SeoMetaPolicy;
use App\Policies\ShippingMethodPolicy;
use App\Policies\ShippingZonePolicy;
use App\Policies\TestimonialPolicy;
use App\Policies\TranslationPolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Spatie\Permission\Models\Role;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        AbandonedCart::class => AbandonedCartPolicy::class,
        ActivityLog::class => ActivityLogPolicy::class,
        Admin::class => AdminPolicy::class,
        BlogPost::class => BlogPostPolicy::class,
        BlogTag::class => BlogTagPolicy::class,
        CarModel::class => CarModelPolicy::class,
        Carrier::class => CarrierPolicy::class,
        Category::class => CategoryPolicy::class,
        Condition::class => ConditionPolicy::class,
        ContactMessage::class => ContactMessagePolicy::class,
        Coupon::class => CouponPolicy::class,
        CronLog::class => CronLogPolicy::class,
        CustomInvoice::class => CustomInvoicePolicy::class,
        InvoiceBankAccount::class => InvoiceBankAccountPolicy::class,
        InvoiceClient::class => InvoiceClientPolicy::class,
        EmailLog::class => EmailLogPolicy::class,
        FailedSearchLog::class => FailedSearchLogPolicy::class,
        Faq::class => FaqPolicy::class,
        IpBlocklist::class => IpBlocklistPolicy::class,
        Language::class => LanguagePolicy::class,
        LanguageString::class => TranslationPolicy::class,
        LoginLog::class => LoginLogPolicy::class,
        Manufacturer::class => ManufacturerPolicy::class,
        MediaFile::class => MediaFilePolicy::class,
        Menu::class => MenuPolicy::class,
        MenuItem::class => MenuItemPolicy::class,
        NewsletterCampaign::class => NewsletterCampaignPolicy::class,
        NewsletterSubscriber::class => NewsletterSubscriberPolicy::class,
        NotFoundLog::class => NotFoundLogPolicy::class,
        Order::class => OrderPolicy::class,
        Page::class => PagePolicy::class,
        PartInquiry::class => PartInquiryPolicy::class,
        Payment::class => PaymentPolicy::class,
        PaymentLink::class => PaymentLinkPolicy::class,
        Product::class => ProductPolicy::class,
        Redirect::class => RedirectPolicy::class,
        RefundRequest::class => RefundRequestPolicy::class,
        Role::class => RolePolicy::class,
        SearchLog::class => SearchLogPolicy::class,
        Section::class => SectionPolicy::class,
        SeoMeta::class => SeoMetaPolicy::class,
        ShippingMethod::class => ShippingMethodPolicy::class,
        ShippingZone::class => ShippingZonePolicy::class,
        Testimonial::class => TestimonialPolicy::class,
        User::class => UserPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();
    }
}
