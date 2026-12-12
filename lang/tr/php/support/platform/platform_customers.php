<?php

// I18N-01 — tr translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => '7 günden uzun süredir doğrulanmamış',
    'bucket_unverified_definition' => '7 günden daha uzun süre önce oluşturuldu ve kullanıcılarından hiçbiri e-posta adresini doğrulamadı.',
    'bucket_never_signed_in' => 'Hiç oturum açılmadı',
    'bucket_never_signed_in_definition' => 'Kullanıcılarından hiçbiri bir oturum açma işlemini tamamlamadı. ⚠️ Kayıt sırasındaki oturum, oturum açma sayılmaz; yani bu, “kaydolduktan sonra hiç geri gelmedi” anlamına gelir.',
    'bucket_via_x' => 'X ile oluşturuldu',
    'bucket_via_x_definition' => 'X üzerinden kaydoldu. X, bir e-posta adresini Google gibi doğrulamaz — kabul edilmiş ad kapma (squatting) riski. İnceleme için gösterilir, asla otomatik olarak işlem yapılmaz.',
    'bucket_abandoned' => 'Terk edilmiş kayıtlar (30+ gün)',
    'bucket_abandoned_definition' => '30 günden daha uzun süre önce oluşturuldu, hiç kimse e-posta adresini doğrulamadı ve hiç kimse hiçbir zaman oturum açmadı. Askıya almak için birini açın, ardından şifrenizle silin. Hiçbir şey asla otomatik olarak kaldırılmaz.',
    'bucket_abandoned_definition_auto' => '30 günden daha uzun süre önce oluşturuldu, hiç kimse e-posta adresini doğrulamadı ve hiç kimse hiçbir zaman oturum açmadı. Otomatik temizleme AÇIK: her birine e-postayla bir uyarı gönderilir ve kimse oturum açmazsa 14 gün sonra silinir. Dahili, kilitli ve korumalı kuruluşlara asla dokunulmaz.',
    'status_active' => 'Aktif',
    'status_trialing' => 'Ücretsiz denemede',
    'status_suspended' => 'Askıya alındı',
    'status_cancelled' => 'İptal edildi',
    'status_archived' => 'Arşivlendi',
    'subscription_trialing' => 'Ücretsiz denemede',
    'subscription_active' => 'Aktif — faturalandırılıyor',
    'subscription_past_due' => 'Vadesi geçmiş',
    'subscription_canceled' => 'İptal edildi',
    'subscription_incomplete' => 'Tamamlanmadı',
    'subscription_paused' => 'Duraklatıldı',
    'plan_on_free_trial' => ':plan · ücretsiz deneme',
    'plan_complimentary' => ':plan · ücretsiz paket',
];
