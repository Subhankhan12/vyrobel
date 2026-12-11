<?php

use App\Models\LoginActivity;
use App\Support\Retention\RetentionDecisions;
use App\Support\Retention\RetentionPolicy;
use Illuminate\Support\Carbon;

it('tells visitors which records expire and which decisions are still pending', function () {
    $text = preg_replace('/\s+/u', ' ', strip_tags(mkProdPage('privacy')));
    $windows = RetentionPolicy::windows();

    expect($text)->toContain('Sign-in activity is kept for '.LoginActivity::RETENTION_DAYS.' days')
        ->toContain('Stored sessions become eligible after '.$windows['sessions']['days'].' days of inactivity')
        ->toContain('In-app notifications are eligible for removal '.$windows['notifications']['days'].' days after creation')
        ->toContain('Email delivery log entries are eligible after '.$windows['mail_send_log']['days'].' days')
        ->toContain('covered financial records, including folios, payments and payouts, is '.RetentionDecisions::FINANCIAL_RECORDS_YEARS.' years')
        ->toContain('These records have no automatic expiry.')
        ->toContain('contacts on abandoned booking enquiries')
        ->toContain('audit records are still pending');
});

it('keeps the date of the retention wording when a visitor reads it later', function () {
    $clock = Carbon::getTestNow();
    try {
        Carbon::setTestNow('2031-05-06 12:00:00');

        expect(mkPage('privacy'))->toContain('Last updated 11 December 2026.');
    } finally {
        Carbon::setTestNow($clock);
    }
});
