<?php

// I18N-01 — tr translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Kuruluş duraklatıldı — şimdilik kimse davet edilemez.',
    'password_required' => 'Daveti göndermek için şifrenizi girin.',
    'password_wrong' => 'Şifre yanlış — oturum açarken kullandığınız şifreyi girin.',
    'name_required' => 'Kişinin veya şirketin adını girin.',
    'email_required' => 'Davetin gönderileceği e-posta adresini girin.',
    'email_invalid' => 'Bu bir e-posta adresine benzemiyor.',
    'commission_range' => 'Komisyon 0 ile 100 arasında bir sayı olmalıdır.',
    'unit_owned_by' => ':unit (sahibi: :owner)',
    'another_owner' => 'başka bir mülk sahibi',
    'units_already_owned' => '{1} Bu birimin zaten bir mülk sahibi var: :units. Bir birimin mülk sahibi, birim için kime ödeme yapılacağını belirler; bu nedenle bir davetle yalnızca mülk sahibi olmayan birimler verilebilir.|[0,*] Bu birimlerin zaten mülk sahibi var: :units. Bir birimin mülk sahibi, birim için kime ödeme yapılacağını belirler; bu nedenle bir davetle yalnızca mülk sahibi olmayan birimler verilebilir.',
    'email_cannot_be_invited' => 'Bu e-posta adresi davet edilemez — zaten bir Vyrobel hesabı olabilir.',
    'invite_sent' => 'Davet :email adresine gönderildi.',
    'invite_saved_no_mail' => ':email için davet kaydedildi. Vyrobel henüz e-posta göndermiyor; bu nedenle kişi bilgilendirilmedi.',
    'invite_saved_undeliverable' => ':email için davet kaydedildi, ancak bu adres e-posta alamıyor; bu nedenle hiçbir şey gönderilmedi. Adresi kontrol edin, bu daveti iptal edin ve doğru adrese davet gönderin.',
    'invite_saved_mail_failed' => ':email için davet kaydedildi, ancak e-posta şu anda gönderilemedi; bu nedenle kişi bilgilendirilmedi. Birkaç dakika sonra “Yeniden gönder” düğmesini kullanın.',
];
