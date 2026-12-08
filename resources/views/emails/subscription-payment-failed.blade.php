{{-- Release 2 · A7 — a failed subscription payment, to whoever can renew (billing.manage). RAW-BLADE RULE: every `@` follows a space/newline/tag. --}}
@extends('emails.layout')
@section('footer_reason', 'account')

@section('title', __('emails/subscription-payment-failed.title'))
@section('preheader', __('emails/subscription-payment-failed.preheader', ['date' => $readOnlyFrom]))

@section('content')
    <h1 style="margin:0 0 14px; font-family:'Sora',Arial,Helvetica,sans-serif; font-size:24px; font-weight:700; line-height:1.25; color:#2B2320;">{{ __('emails/subscription-payment-failed.heading') }}</h1>
    <p style="margin:0 0 16px; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:15px; line-height:1.55; color:#4A4038;">{{ __('emails/subscription-payment-failed.body', ['organization' => $organizationName, 'date' => $readOnlyFrom]) }}</p>
    <p style="margin:0 0 22px; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:15px; line-height:1.55; color:#4A4038;">{{ __('emails/subscription-payment-failed.after') }}</p>
    <p style="margin:0 0 22px;"><a href="{{ $billingUrl }}" style="display:inline-block; padding:12px 20px; border-radius:10px; background:#2B2320; color:#FFFFFF; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:14px; font-weight:600; text-decoration:none;">{{ __('emails/subscription-payment-failed.cta') }}</a></p>
    <p style="margin:0; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:13px; line-height:1.55; color:#5F5853;">{{ __('emails/subscription-payment-failed.why') }}</p>
@endsection
