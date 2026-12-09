<?php

// I18N-01 — id translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'Pembayaran langganan Anda gagal',
    'preheader' => 'Bayar faktur terbuka sebelum :date agar akses penuh tetap berlaku.',
    'heading' => 'Pembayaran langganan Anda gagal',
    'body' => 'Kami tidak dapat menagih pembayaran langganan untuk :organization. Semuanya tetap berfungsi hingga :date, dan sementara itu Stripe akan mencoba menagih kartu lagi. Anda juga dapat membayar sendiri faktur terbuka dari halaman “Penagihan”, dengan kartu yang sama atau kartu baru.',
    'after' => 'Jika pembayaran belum berhasil hingga saat itu, organisasi menjadi hanya baca: Anda tetap dapat melihat semuanya dan melakukan check-out tamu yang sedang menginap, tetapi reservasi baru, pengeditan, dan halaman pemesanan dihentikan hingga faktur dibayar.',
    'cta' => 'Bayar faktur',
    'why' => 'Anda menerima email ini karena Anda dapat mengelola penagihan untuk organisasi ini.',
];
