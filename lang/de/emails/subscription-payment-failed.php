<?php

// I18N-01 — de translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'Ihre Abonnementzahlung ist fehlgeschlagen',
    'preheader' => 'Bezahlen Sie die offene Rechnung bis :date, um den vollen Zugriff zu behalten.',
    'heading' => 'Ihre Abonnementzahlung ist fehlgeschlagen',
    'body' => 'Wir konnten die Abonnementzahlung für :organization nicht einziehen. Bis :date funktioniert alles weiter, und Stripe versucht in der Zwischenzeit erneut, die Karte zu belasten. Sie können die offene Rechnung auch selbst unter „Abrechnung“ bezahlen, mit derselben oder einer neuen Karte.',
    'after' => 'Ist die Zahlung bis dahin nicht durchgegangen, hat die Organisation nur noch Lesezugriff: Sie können weiterhin alles ansehen und Gäste im Haus auschecken, aber neue Buchungen, Änderungen und die Buchungsseite sind gesperrt, bis die Rechnung bezahlt ist.',
    'cta' => 'Rechnung bezahlen',
    'why' => 'Sie erhalten diese E-Mail, weil Sie die Abrechnung dieser Organisation verwalten können.',
];
