@php
    $amount = format_price($link->amount, $link->currency, $locale);
    $t = fn (string $key, array $replace = []) => __('payment_mail.'.$key, $replace, $locale);
@endphp
{{ $t('link_headline') }}

{{ $t('greeting') }}

{{ str_replace('**', '', $t('link_body', ['amount' => $amount, 'description' => $link->description ?: $t('link_default_description')])) }}
@if(filled($customMessage))

{{ $customMessage }}
@endif

{{ $t('amount') }}: {{ $amount }}
{{ $t('link_button', ['amount' => $amount]) }}:
{{ $url }}
@if($link->expires_at)

{{ $t('link_valid', ['date' => $link->expires_at->locale($locale)->isoFormat('LL')]) }}
@endif

{{ $t('secure_note') }}

{{ $t('footer', ['email' => company_contact_email()]) }}
