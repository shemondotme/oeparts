{{ trans('emails.order_details_changed.title', [], $locale) }}

{{ trans('emails.order_details_changed.body', ['order_number' => $order->order_number], $locale) }}

{{ trans('emails.order_details_changed.delivery', [], $locale) }}:
{{ $order->shipping_name }}
{{ $order->shipping_address_line1 }}
@if($order->shipping_address_line2){{ $order->shipping_address_line2 }}
@endif
{{ $order->shipping_postal_code }} {{ $order->shipping_city }}@if($order->shipping_state), {{ $order->shipping_state }}@endif

{{ $order->shipping_country_code }}
@if($order->customer_phone){{ $order->customer_phone }}
@endif
@if($order->billing_address_line1)

{{ trans('emails.order_details_changed.billing', [], $locale) }}:
{{ $order->billing_name }}
{{ $order->billing_address_line1 }}
{{ $order->billing_postal_code }} {{ $order->billing_city }}, {{ $order->billing_country_code }}
@endif

{{ trans('emails.order_details_changed.wrong', [], $locale) }}

---
{{ trans('emails.layout.footer_line1', ['year' => now()->year], $locale) }}
{{ config('app.url') }}
