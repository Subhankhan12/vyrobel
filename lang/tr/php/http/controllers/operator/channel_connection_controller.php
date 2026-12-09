<?php

// I18N-01 — tr translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Bu kuruluş şu anda salt okunur olduğundan hiçbir şey değiştirilmedi.',
    'not_set_up' => 'Kanal bağlantıları henüz açılmadığından hiçbir şey gönderilmedi.',
    'not_connected' => 'Bu tesis henüz Channex’e bağlı değil.',
    'channex_refused' => 'Channex isteği reddetti. Burada hiçbir şey değiştirilmedi; lütfen bir dakika sonra tekrar deneyin.',
    'channex_unreachable' => 'Channex’e ulaşılamadı. Burada hiçbir şey değiştirilmedi; lütfen bir dakika sonra tekrar deneyin.',
    'connect_started' => ':property tesisi Channex’e bağlanıyor. Bu bir iki dakika sürer; tamamlandığında sayfada görünür.',
    'sync_started' => 'Her şey şimdi Channex’e gönderiliyor: önümüzdeki 500 günün müsaitliği, fiyatları ve kısıtlamaları.',
    'sync_once_a_day' => 'Son 24 saat içinde her şey zaten gönderildi. Channex günde bir tam gönderime izin verir; değişiklikler kendiliğinden gönderilmeye devam eder.',
    'refreshed' => 'Kanal listesi Channex’ten yeniden okundu.',
    'unknown_ota' => 'Bu kanal, bu tesisin listesinde yok. Listeyi yeniden okuyun ve tekrar deneyin.',
    'ota_on' => 'Kanal açıldı. Artık müsaitliği ve fiyatları alıyor ve rezervasyonlarını buraya gönderiyor.',
    'ota_off' => 'Kanal kapatıldı. Müsaitliği ve fiyatları almayı bırakır.',
    'disconnected' => 'Bağlantı kesildi. Bu tesis için Channex’e artık hiçbir şey gönderilmez; Channex’in hâlâ gönderdiği rezervasyonlar alınmaya devam eder.',
    'retry_started' => 'Bu rezervasyonun içe aktarımı yeniden deneniyor.',
    'nothing_to_retry' => 'Yeniden denenecek bir şey yok: rezervasyon zaten alındı veya hâlâ kendiliğinden yeniden deneniyor.',
];
