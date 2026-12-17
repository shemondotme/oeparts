@extends('emails.layout')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td style="padding-bottom: 24px; border-bottom: 1px solid #D8CFB6;">
                <p class="spec-label" style="margin: 0 0 8px 0; color: #9A5A00;">
                    {{ trans('emails.order_details_changed.label', [], $locale) }}
                </p>
                <h2 class="font-display" style="margin: 0; font-size: 24px; line-height: 32px; color: #0A1228;">
                    {{ trans('emails.order_details_changed.title', [], $locale) }}<span class="text-amber">.</span>
                </h2>
                <p style="margin: 12px 0 0 0; font-size: 15px; line-height: 22px; color: #4E5A74;">
                    {{ trans('emails.order_shipped.greeting', ['name' => $order->shipping_name], $locale) }}
                    <br>
                    {!! email_text(trans('emails.order_details_changed.body', ['order_number' => $order->order_number], $locale)) !!}
                </p>
            </td>
        </tr>
        <tr>
            <td style="padding: 24px 0;">
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="border: 1px solid #D8CFB6; background-color: #F7F3E7;">
                    <tr>
                        <td style="padding: 20px; font-size: 14px; line-height: 21px; color: #0A1228;">
                            <span class="spec-label" style="color: #4E5A74; display: block; margin-bottom: 6px;">{{ trans('emails.order_details_changed.delivery', [], $locale) }}</span>
                            {{ $order->shipping_name }}<br>
                            {{ $order->shipping_address_line1 }}<br>
                            @if($order->shipping_address_line2){{ $order->shipping_address_line2 }}<br>@endif
                            {{ $order->shipping_postal_code }} {{ $order->shipping_city }}@if($order->shipping_state), {{ $order->shipping_state }}@endif<br>
                            {{ $order->shipping_country_code }}
                            @if($order->customer_phone)<br>{{ $order->customer_phone }}@endif

                            @if($order->billing_address_line1)
                                <span class="spec-label" style="color: #4E5A74; display: block; margin: 16px 0 6px 0;">{{ trans('emails.order_details_changed.billing', [], $locale) }}</span>
                                {{ $order->billing_name }}<br>
                                {{ $order->billing_address_line1 }}<br>
                                @if($order->billing_address_line2){{ $order->billing_address_line2 }}<br>@endif
                                {{ $order->billing_postal_code }} {{ $order->billing_city }}@if($order->billing_state), {{ $order->billing_state }}@endif<br>
                                {{ $order->billing_country_code }}
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td style="padding-bottom: 8px; font-size: 13px; line-height: 20px; color: #4E5A74;">
                {{ trans('emails.order_details_changed.wrong', [], $locale) }}
            </td>
        </tr>
    </table>
@endsection
