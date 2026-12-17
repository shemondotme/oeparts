@extends('layouts.app')

@section('title', __('payment_link.title') . ' — ' . settings('general.site_name', 'OeParts'))

@section('meta_robots')<meta name="robots" content="noindex, nofollow">@endsection

@php($paid = $link->status === \App\Enums\PaymentLinkStatus::Paid)

@section('content')
<div class="relative min-h-screen bg-ivory text-ink">
    <div class="fixed inset-0 bg-grid-ivory-fine bg-grid-md opacity-40 pointer-events-none" aria-hidden="true"></div>

    <div class="relative max-w-xl mx-auto px-4 sm:px-6 lg:px-10 py-16">
        <div class="border border-ink bg-paper bp-shadow">
            <div class="px-5 py-3 border-b border-ink bg-green-700 text-ivory">
                <span class="font-mono text-[10px] tracking-[0.22em] uppercase font-bold">{{ __('payment_link.eyebrow') }}</span>
            </div>

            <div class="p-8 sm:p-10 text-center">
                <h1 class="font-display text-3xl font-extrabold text-ink leading-tight tracking-[-0.02em]">
                    {{ $paid ? __('payment_link.paid_heading') : __('payment_link.confirming_heading') }}<span class="text-amber">.</span>
                </h1>
                <p class="mt-4 text-body leading-relaxed">
                    {{ $paid ? __('payment_link.paid_note') : __('payment_link.confirming_note') }}
                </p>
                <p class="mt-6 font-mono text-sm font-bold text-ink tabular-nums">{{ format_price($link->amount, $link->currency, $lang) }}</p>
            </div>
        </div>
    </div>
</div>
@endsection
