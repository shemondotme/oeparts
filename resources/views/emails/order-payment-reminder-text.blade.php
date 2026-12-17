@php
    $t = fn (string $key, array $replace = []) => __('payment_mail.'.$key, $replace, $locale);
    $deadlineText = $deadline->copy()->locale($locale)->isoFormat('LLL');
    $amount = format_price($order->grand_total, settings('general.currency', 'EUR'), $locale);
@endphp
{{ $t('reminder_headline') }}

{{ $t('reminder_greeting', ['name' => $order->shipping_name]) }}

{{ str_replace('**', '', $t($bank ? 'reminder_body_bank' : 'reminder_body_online', ['order_number' => $order->order_number, 'deadline' => $deadlineText])) }}

{{ $t('order') }}: {{ $order->order_number }}
{{ $t('amount') }}: {{ $amount }}
@if($bank)
@foreach(['account_holder' => $bank['account_holder'] ?? null, 'iban' => $bank['iban'] ?? null, 'bic' => $bank['bic'] ?? null, 'bank_name' => $bank['bank_name'] ?? null, 'reference' => $bank['reference'] ?? $order->order_number] as $key => $value)
@if(filled($value))
{{ $t($key) }}: {{ $value }}
@endif
@endforeach
@endif
{{ $t('pay_by') }}: {{ $deadlineText }}
@if($bank)

{{ $t('reference_note') }}
@endif
@if($payUrl)

{{ $t('reminder_button') }}:
{{ $payUrl }}

{{ $t('secure_note') }}
@endif

{{ $t('reminder_ignore') }} {{ $t('footer', ['email' => company_contact_email()]) }}
