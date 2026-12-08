<?php

declare(strict_types=1);

namespace App\Support\Payments;

use App\Models\Payment;

/** What {@see FolioCardPage::open()} decided: the page to send the guest to, or "a payment is already in flight". */
final class FolioCardPageResult
{
    private function __construct(
        public readonly ?string $url,
        public readonly ?Payment $payment,
    ) {}

    public static function page(string $url, Payment $payment): self
    {
        return new self($url, $payment);
    }

    /** A page for this folio was paid (or is being decided by a person): no second page was opened. */
    public static function processing(): self
    {
        return new self(null, null);
    }

    public function isProcessing(): bool
    {
        return $this->url === null;
    }
}
