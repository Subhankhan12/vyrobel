{{-- Release 2 · A8 — the public page a guest returns to from a payment link the hotel sent. READ-ONLY. It never says "paid" from the
     redirect alone (Stripe's webhook decides) and shows no booking, guest or amount — the link's address carries none. --}}
<x-public.shell :title="__('booking/payment-link.heading_'.($paid ? 'paid' : 'canceled'))" :seo="$seo">
    <x-slot:head>
        <style>
            main { max-width: 620px; }
            .vy-pl-card { background: rgba(255, 252, 248, 0.6); backdrop-filter: blur(22px) saturate(1.15); border: 1px solid var(--vy-glass-border); border-radius: 20px; box-shadow: var(--vy-shadow); padding: 26px 28px; }
            .vy-pl-h1 { margin: 0 0 10px; font-family: var(--vy-display); font-weight: 600; font-size: 28px; letter-spacing: -0.02em; }
            .vy-pl-p { margin: 0 0 14px; font-size: 14px; line-height: 1.55; color: var(--vy-ink); }
        </style>
    </x-slot:head>

    <div class="vy-pl-card" data-payment-link-return="{{ $paid ? 'paid' : 'canceled' }}">
        @if ($paid)
            <h1 class="vy-pl-h1">{{ __('booking/payment-link.heading_paid') }}</h1>
            <p class="vy-pl-p">{{ __('booking/payment-link.body_paid') }}</p>
        @else
            <h1 class="vy-pl-h1">{{ __('booking/payment-link.heading_canceled') }}</h1>
            <p class="vy-pl-p">{{ __('booking/payment-link.body_canceled') }}</p>
        @endif
    </div>
</x-public.shell>
