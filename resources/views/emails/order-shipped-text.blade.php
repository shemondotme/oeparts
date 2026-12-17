{{ trans('emails.order_shipped.title', [], $locale) }}

{{ trans('emails.order_shipped.body', ['order_number' => $order->order_number], $locale) }}

@php
    $parcel = $shipment ?? null;
    $trackingNumber = $parcel ? $parcel->tracking_number : $order->tracking_number;
    $carrierName = $parcel ? ($parcel->carrier?->name ?? $order->carrier_name) : $order->carrier_name;
    $trackingUrl = $parcel ? $parcel->tracking_url : $order->tracking_url;
@endphp
@if($trackingNumber)
{{ trans('emails.order_shipped.carrier', [], $locale) }}: {{ $carrierName }}
{{ trans('emails.order_shipped.tracking_number', [], $locale) }}: {{ $trackingNumber }}
@if($trackingUrl)
{{ trans('emails.order_shipped.track_package', [], $locale) }}: {{ $trackingUrl }}
@endif
@endif

{{ trans('emails.order_shipped.view_order', [], $locale) }}: {{ route('frontend.account.order.detail', ['lang' => $locale, 'order' => $order->id]) }}

---
{{ trans('emails.layout.footer_line1', ['year' => now()->year], $locale) }}
{{ config('app.url') }}
