@extends('emails.layout')

@section('eyebrow', 'PAYMENT REQUEST')

@php
    $amount = format_price($link->amount, $link->currency, $locale);
    $t = fn (string $key, array $replace = []) => __('payment_mail.'.$key, $replace, $locale);
@endphp

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td style="padding-bottom: 24px; border-bottom: 1px solid #D8CFB6;">
                <p class="spec-label" style="margin: 0 0 8px 0; color: #9A5A00;">{{ mb_strtoupper($t('link_eyebrow')) }}</p>
                <h2 class="font-display" style="margin: 0; font-size: 24px; line-height: 32px; color: #0A1228;">
                    {{ $t('link_headline') }}<span class="text-amber">.</span>
                </h2>
                <p style="margin: 12px 0 0 0; font-size: 15px; line-height: 22px; color: #4E5A74;">
                    {{ $t('greeting') }}<br>
                    {!! email_text($t('link_body', ['amount' => $amount, 'description' => $link->description ?: $t('link_default_description')])) !!}
                </p>
                @if(filled($customMessage))
                    <p style="margin: 14px 0 0 0; padding: 12px 14px; border-left: 3px solid #F59E0B; background-color: #F7F3E7; font-size: 14px; line-height: 21px; color: #0A1228;">{!! nl2br(e($customMessage)) !!}</p>
                @endif
            </td>
        </tr>

        <tr>
            <td style="padding: 24px 0;">
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="border: 1px solid #D8CFB6; background-color: #F7F3E7;">
                    <tr>
                        <td style="padding: 16px;"><span class="spec-label" style="color: #4E5A74;">{{ mb_strtoupper($t('amount')) }}</span></td>
                        <td align="right" style="padding: 16px;"><span class="font-mono" style="font-size: 18px; color: #0A1228; font-weight: bold;">{{ $amount }}</span></td>
                    </tr>
                </table>
            </td>
        </tr>

        <tr>
            <td align="center" style="padding: 8px 0 24px 0;">
                <a href="{{ $url }}"
                   class="btn-primary"
                   style="display: inline-block; padding: 13px 26px; background-color: #F59E0B; color: #0A1228 !important; text-decoration: none; font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.1em; border: 1px solid #F59E0B;">
                    {{ $t('link_button', ['amount' => $amount]) }} →
                </a>
                @if($link->expires_at)
                    <p style="margin: 14px 0 0 0; font-size: 13px; line-height: 19px; color: #4E5A74;">{{ $t('link_valid', ['date' => $link->expires_at->locale($locale)->isoFormat('LL')]) }}</p>
                @endif
                <p style="margin: 8px 0 0 0; font-size: 12px; line-height: 18px; color: #4E5A74;">{{ $t('secure_note') }}</p>
            </td>
        </tr>

        <tr>
            <td style="font-size: 14px; line-height: 21px; color: #4E5A74;">
                {{ $t('footer', ['email' => company_contact_email()]) }}
            </td>
        </tr>
    </table>
@endsection
