@extends('emails.layout')

@section('eyebrow', 'ORDER · PAYMENT REMINDER')

@php
    $t = fn (string $key, array $replace = []) => __('payment_mail.'.$key, $replace, $locale);
    $deadlineText = $deadline->copy()->locale($locale)->isoFormat('LLL');
    $amount = format_price($order->grand_total, settings('general.currency', 'EUR'), $locale);
@endphp

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td style="padding-bottom: 24px; border-bottom: 1px solid #D8CFB6;">
                <p class="spec-label" style="margin: 0 0 8px 0; color: #9A5A00;">{{ mb_strtoupper($t('reminder_eyebrow')) }}</p>
                <h2 class="font-display" style="margin: 0; font-size: 24px; line-height: 32px; color: #0A1228;">
                    {{ $t('reminder_headline') }}<span class="text-amber">.</span>
                </h2>
                <p style="margin: 12px 0 0 0; font-size: 15px; line-height: 22px; color: #4E5A74;">
                    {{ $t('reminder_greeting', ['name' => $order->shipping_name]) }}<br>
                    {!! email_text($t($bank ? 'reminder_body_bank' : 'reminder_body_online', ['order_number' => $order->order_number, 'deadline' => $deadlineText])) !!}
                </p>
            </td>
        </tr>

        <tr>
            <td style="padding: 24px 0;">
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="border: 1px solid #D8CFB6; background-color: #F7F3E7;">
                    <tr>
                        <td style="padding: 16px;">
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
                                <tr>
                                    <td style="padding-bottom: 8px;"><span class="spec-label" style="color: #4E5A74;">{{ mb_strtoupper($t('order')) }}</span></td>
                                    <td align="right" style="padding-bottom: 8px;"><span class="font-mono" style="font-size: 14px; color: #0A1228; font-weight: bold;">{{ $order->order_number }}</span></td>
                                </tr>
                                <tr>
                                    <td style="padding-bottom: 8px;"><span class="spec-label" style="color: #4E5A74;">{{ mb_strtoupper($t('amount')) }}</span></td>
                                    <td align="right" style="padding-bottom: 8px;"><span class="font-mono" style="font-size: 14px; color: #0A1228; font-weight: bold;">{{ $amount }}</span></td>
                                </tr>
                                @if($bank)
                                    @foreach(['account_holder' => $bank['account_holder'] ?? null, 'iban' => $bank['iban'] ?? null, 'bic' => $bank['bic'] ?? null, 'bank_name' => $bank['bank_name'] ?? null, 'reference' => $bank['reference'] ?? $order->order_number] as $key => $value)
                                        @if(filled($value))
                                            <tr>
                                                <td style="padding-bottom: 8px;"><span class="spec-label" style="color: #4E5A74;">{{ mb_strtoupper($t($key)) }}</span></td>
                                                <td align="right" style="padding-bottom: 8px;"><span class="font-mono" style="font-size: 14px; color: #0A1228; {{ in_array($key, ['iban', 'reference']) ? 'font-weight: bold;' : '' }}">{{ $value }}</span></td>
                                            </tr>
                                        @endif
                                    @endforeach
                                @endif
                                <tr>
                                    <td style="padding-top: 8px; border-top: 1px dashed #D8CFB6;"><span class="spec-label" style="color: #4E5A74;">{{ mb_strtoupper($t('pay_by')) }}</span></td>
                                    <td align="right" style="padding-top: 8px; border-top: 1px dashed #D8CFB6;"><span class="font-mono" style="font-size: 14px; color: #0A1228; font-weight: bold;">{{ $deadlineText }}</span></td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
                @if($bank)
                    <p style="margin: 12px 0 0 0; font-size: 13px; line-height: 19px; color: #4E5A74;">{{ $t('reference_note') }}</p>
                @endif
            </td>
        </tr>

        @if($payUrl)
            <tr>
                <td align="center" style="padding: 0 0 24px 0;">
                    <a href="{{ $payUrl }}"
                       class="btn-primary"
                       style="display: inline-block; padding: 13px 26px; background-color: #F59E0B; color: #0A1228 !important; text-decoration: none; font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.1em; border: 1px solid #F59E0B;">
                        {{ $t('reminder_button') }} →
                    </a>
                    <p style="margin: 12px 0 0 0; font-size: 12px; line-height: 18px; color: #4E5A74;">{{ $t('secure_note') }}</p>
                </td>
            </tr>
        @endif

        <tr>
            <td style="font-size: 14px; line-height: 21px; color: #4E5A74;">
                {{ $t('reminder_ignore') }} {{ $t('footer', ['email' => company_contact_email()]) }}
            </td>
        </tr>
    </table>
@endsection
