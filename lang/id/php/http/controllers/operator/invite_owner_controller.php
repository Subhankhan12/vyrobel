<?php

// I18N-01 — id translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Organisasi dijeda — pengiriman undangan hanya baca untuk sementara.',
    'password_required' => 'Masukkan kata sandi Anda untuk mengirim undangan.',
    'password_wrong' => 'Kata sandi salah — masukkan kata sandi yang Anda gunakan untuk masuk.',
    'name_required' => 'Masukkan nama orang atau perusahaan.',
    'email_required' => 'Masukkan alamat email tujuan undangan.',
    'email_invalid' => 'Format alamat email tidak valid.',
    'commission_range' => 'Komisi harus berupa angka antara 0 dan 100.',
    'unit_owned_by' => ':unit (milik: :owner)',
    'another_owner' => 'pemilik lain',
    'units_already_owned' => '{1}:units sudah memiliki pemilik. Pemilik unit menentukan siapa yang menerima pencairan untuk unit tersebut, jadi undangan hanya dapat memberikan unit yang belum memiliki pemilik.|[0,*]:units sudah memiliki pemilik. Pemilik unit menentukan siapa yang menerima pencairan untuk unit tersebut, jadi undangan hanya dapat memberikan unit yang belum memiliki pemilik.',
    'email_cannot_be_invited' => 'Email tersebut tidak dapat diundang — mungkin sudah memiliki akun Vyrobel.',
    'invite_sent' => 'Undangan berhasil dikirim ke :email.',
    'invite_saved_no_mail' => 'Undangan untuk :email berhasil disimpan. Vyrobel belum mengirim email, jadi mereka belum diberi tahu.',
    'invite_saved_undeliverable' => 'Undangan untuk :email berhasil disimpan, tetapi alamat tersebut tidak dapat menerima email, jadi tidak ada yang dikirim. Periksa alamatnya, batalkan undangan ini, lalu undang alamat yang benar.',
    'invite_saved_mail_failed' => 'Undangan untuk :email berhasil disimpan, tetapi emailnya tidak dapat dikirim saat ini, jadi mereka belum diberi tahu. Klik tombol “Kirim ulang” dalam beberapa menit.',
];
