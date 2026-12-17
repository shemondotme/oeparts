@extends('layouts.app')

@section('title', __('payment_link.title') . ' — ' . settings('general.site_name', 'OeParts'))

@section('meta_robots')<meta name="robots" content="noindex, nofollow">@endsection

@php
    $usable = $link->isUsable();
    $paid = $link->status === \App\Enums\PaymentLinkStatus::Paid;
@endphp

@section('content')
<div class="relative min-h-screen bg-ivory text-ink">
    <div class="fixed inset-0 bg-grid-ivory-fine bg-grid-md opacity-40 pointer-events-none" aria-hidden="true"></div>

    <div class="relative max-w-xl mx-auto px-4 sm:px-6 lg:px-10 py-16">
        <div class="border border-ink bg-paper bp-shadow">
            <div class="flex items-center justify-between px-5 py-3 border-b border-ink {{ $paid ? 'bg-green-700' : ($usable ? 'bg-ink' : 'bg-red-600') }} text-ivory">
                <span class="font-mono text-[10px] tracking-[0.22em] uppercase font-bold">{{ __('payment_link.eyebrow') }}</span>
                @if($link->description)
                    <span class="font-mono text-[10px] tracking-[0.22em] uppercase">{{ $link->description }}</span>
                @endif
            </div>

            <div class="p-8 sm:p-10 text-center">
                @if(session('pay_error'))
                    <p class="mb-6 border border-red-600 bg-red-50 text-red-700 px-4 py-3 text-sm" role="alert">{{ session('pay_error') }}</p>
                @endif

                @if($paid)
                    <h1 class="font-display text-3xl font-extrabold text-ink leading-tight tracking-[-0.02em]">{{ __('payment_link.paid_heading') }}<span class="text-amber">.</span></h1>
                    <p class="mt-4 text-body leading-relaxed">{{ __('payment_link.paid_note') }}</p>
                @elseif($usable)
                    <p class="bp-spec-mono">{{ __('payment_link.amount_due') }}</p>
                    <p class="mt-2 font-display text-5xl font-extrabold text-ink tabular-nums">{{ format_price($link->amount, $link->currency, $lang) }}</p>
                    @if($link->expires_at)
                        <p class="mt-3 text-sm text-body">{{ __('payment_link.valid_until', ['date' => $link->expires_at->locale($lang)->isoFormat('LL')]) }}</p>
                    @endif

                    <form method="POST" action="{{ route('frontend.pay.start', ['lang' => $lang, 'token' => $link->token()]) }}" class="mt-8">
                        @csrf
                        <button type="submit" class="bp-btn-primary justify-center w-full">
                            <x-heroicon-s-lock-closed class="w-5 h-5" />
                            {{ __('payment_link.pay_now') }}
                        </button>
                    </form>
                    <p class="mt-4 text-xs text-body">{{ __('payment_link.secure_note') }}</p>
                @else
                    <h1 class="font-display text-3xl font-extrabold text-ink leading-tight tracking-[-0.02em]">{{ __('payment_link.unavailable_heading') }}<span class="text-amber">.</span></h1>
                    <p class="mt-4 text-body leading-relaxed">{{ __('payment_link.unavailable_note', ['email' => company_contact_email()]) }}</p>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
