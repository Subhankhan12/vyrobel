<?php

// I18N-01 — id translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Organisasi ini saat ini hanya baca, jadi tidak ada yang diubah.',
    'not_set_up' => 'Koneksi saluran belum diaktifkan, jadi tidak ada yang dikirim.',
    'not_connected' => 'Properti ini belum terhubung ke Channex.',
    'channex_refused' => 'Channex menolak permintaan. Tidak ada yang diubah di sini; silakan coba lagi dalam satu menit.',
    'channex_unreachable' => 'Channex tidak dapat dihubungi. Tidak ada yang diubah di sini; silakan coba lagi dalam satu menit.',
    'connect_started' => 'Menghubungkan :property ke Channex. Proses ini memerlukan satu atau dua menit; halaman akan menunjukkan saat selesai.',
    'sync_started' => 'Mengirim semua data ke Channex sekarang: ketersediaan, harga, dan pembatasan untuk 500 hari ke depan.',
    'sync_once_a_day' => 'Semua data sudah dikirim dalam 24 jam terakhir. Channex mengizinkan satu pengiriman lengkap per hari; perubahan tetap terkirim secara otomatis.',
    'refreshed' => 'Daftar saluran sudah dibaca ulang dari Channex.',
    'unknown_ota' => 'Saluran tersebut tidak ada di daftar properti ini. Baca ulang daftar, lalu coba lagi.',
    'ota_on' => 'Saluran diaktifkan. Kini saluran ini menerima ketersediaan dan harga, serta mengirim reservasinya ke sini.',
    'ota_off' => 'Saluran dinonaktifkan. Saluran ini berhenti menerima ketersediaan dan harga.',
    'disconnected' => 'Koneksi diputuskan. Tidak ada lagi yang dikirim ke Channex untuk properti ini; reservasi yang masih dikirim Channex tetap diterima.',
    'retry_started' => 'Mencoba mengimpor ulang reservasi tersebut.',
    'nothing_to_retry' => 'Tidak ada yang perlu dicoba ulang: reservasi sudah masuk, atau masih dicoba ulang secara otomatis.',
];
