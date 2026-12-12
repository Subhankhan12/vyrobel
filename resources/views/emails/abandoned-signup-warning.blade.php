{{-- 2026-12-12 — DEC-5 "C": the one warning an abandoned signup gets before the automatic clean-up. HONEST: it names the date,
     says exactly what keeps the workspace (a sign-in) and that nothing else will follow. Email-safe: inline styles, table layout.
     RAW-BLADE RULE: every `@` follows a space, newline or tag. --}}
@extends('emails.layout')
@section('footer_reason', 'account')

@section('title', __('php/mail/abandoned_signup_warning_mail.heading'))
@section('preheader', __('php/mail/abandoned_signup_warning_mail.subject', ['date' => $deleteDate]))

@section('content')
    <p style="margin:0 0 6px; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:12px; font-weight:600; letter-spacing:1px; text-transform:uppercase; color:#8F3110;">{{ __('php/mail/abandoned_signup_warning_mail.eyebrow') }}</p>
    <h1 style="margin:0 0 14px; font-family:'Sora',Arial,Helvetica,sans-serif; font-size:24px; font-weight:700; line-height:1.25; color:#2B2320;">{{ __('php/mail/abandoned_signup_warning_mail.heading') }}</h1>
    <p style="margin:0 0 10px; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:15px; line-height:1.55; color:#4A4038;">{{ __('php/mail/abandoned_signup_warning_mail.greeting', ['name' => $name]) }}</p>
    <p style="margin:0 0 20px; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:15px; line-height:1.55; color:#4A4038;">{{ __('php/mail/abandoned_signup_warning_mail.body', ['workspace' => $workspace]) }}</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #EFE3D9; border-radius:12px; margin:0 0 20px;">
        <tr>
            <td align="center" style="padding:20px 16px;">
                <span style="font-family:'Inter',Arial,Helvetica,sans-serif; font-size:12px; color:#5F5853;">{{ __('php/mail/abandoned_signup_warning_mail.deadline') }}</span><br>
                <span style="font-family:'Sora',Arial,Helvetica,sans-serif; font-size:24px; font-weight:700; color:#2B2320;">{{ $deleteDate }}</span>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 18px; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:15px; line-height:1.55; color:#4A4038;">{{ __('php/mail/abandoned_signup_warning_mail.keep') }}</p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 8px;">
        <tr>
            <td align="center" bgcolor="#C2410C" style="background-color:#C2410C; border-radius:30px;">
                <a href="{{ $signInUrl }}" target="_blank" style="display:inline-block; padding:12px 28px; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:15px; font-weight:600; color:#ffffff; text-decoration:none; border-radius:30px;">{{ __('php/mail/abandoned_signup_warning_mail.button') }}</a>
            </td>
        </tr>
    </table>
    <p style="margin:18px 0 0; font-family:'Inter',Arial,Helvetica,sans-serif; font-size:12px; line-height:1.5; color:#5F5853;">{{ __('php/mail/abandoned_signup_warning_mail.nothing') }}</p>
@endsection
