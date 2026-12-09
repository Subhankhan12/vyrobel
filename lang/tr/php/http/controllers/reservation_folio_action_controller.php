<?php

// I18N-01 — tr translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Ödeme bağlantısı hazır — aşağıdan kopyalayıp misafire gönderin. Stripe onayladığında ödeme burada görünür.',
    'card_link_nothing_due' => 'Bu rezervasyonda ödenecek tutar yok, bu nedenle ödeme bağlantısı oluşturulacak bir şey yok.',
    'card_link_over_balance' => 'Ödeme bağlantısı en fazla kalan ödenecek tutar kadar olabilir: :amount.',
    'card_link_no_stripe' => 'Kart ödemeleri için bu kuruluşun Stripe hesabının kurulmuş ve onaylanmış olması gerekir (Faturalandırma → Kartla ödeme kabulü). Bu arada nakit veya banka havalesi kaydedin.',
    'card_link_failed' => 'Ödeme bağlantısı şu anda oluşturulamadı — lütfen bir dakika sonra tekrar deneyin.',
    'card_link_processing' => 'Bu rezervasyon için bir kart ödemesi zaten işleniyor. Sonucu kısa süre içinde burada görünecek.',
    'card_link_emailed' => 'Misafire e-postayla da gönderildi.',
    'card_link_email_full_only' => 'E-postayla gönderilmedi: e-posta bakiyenin tamamını belirtir, bu yüzden yalnızca bakiyenin tamamı için oluşturulan bir bağlantıyla gönderilir.',
    'card_link_email_no_address' => 'E-postayla gönderilmedi: misafirin kayıtlı e-posta adresi yok.',
    'card_link_email_turned_off' => 'E-postayla gönderilmedi: ödeme e-postaları bu tesis için veya misafir tarafından kapatılmış.',
    'card_link_email_mail_off' => 'E-postayla gönderilmedi: bu sunucuda e-posta şimdilik kapalı — bağlantıyı kendiniz gönderin.',
    'payment_amount_invalid' => 'Sıfırdan büyük bir ödeme tutarı girin.',
    'payment_recorded' => 'Ödeme kaydedildi.',
    'charge_amount_invalid' => 'Sıfırdan büyük bir kalem tutarı girin.',
    'charge_added' => 'Kalem eklendi.',
    'refund_only_settled' => 'Yalnızca tahsil edilmiş bir ödeme iade edilebilir.',
    'already_fully_refunded' => 'Bu ödeme zaten tamamen iade edildi.',
    'refund_amount_invalid' => 'Sıfırdan büyük bir iade tutarı girin.',
    'refund_exceeds' => 'İade reddedildi — bu ödeme için yalnızca :amount :currency daha iade edilebilir.',
    'refund_issued' => 'İade yapıldı.',
    'billed_to_account' => 'Hesaba faturalandı: :account. Hesap ödeme yapana kadar bakiye ödenmemiş olarak kalır.',
    'returned_to_guest' => 'Misafirin folyosuna geri aktarıldı.',
    'hold_released' => 'Provizyon serbest bırakıldı — misafirin kartı serbest kaldı ve hiçbir tutar tahsil edilmedi.',
];
