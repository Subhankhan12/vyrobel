<?php

// I18N-01 — id translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Tautan pembayaran siap — salin di bawah dan kirimkan ke tamu. Pembayaran akan muncul di sini setelah Stripe mengonfirmasinya.',
    'card_link_nothing_due' => 'Tidak ada tagihan yang terutang pada reservasi ini, jadi tidak ada yang perlu dibuatkan tautan pembayaran.',
    'card_link_over_balance' => 'Tautan pembayaran paling banyak sebesar sisa tagihan: :amount.',
    'card_link_no_stripe' => 'Pembayaran kartu memerlukan akun Stripe organisasi ini yang sudah diatur dan disetujui (“Penagihan” → “Penerimaan kartu”). Sementara itu, catat pembayaran tunai atau transfer bank.',
    'card_link_failed' => 'Kami tidak dapat membuat tautan pembayaran saat ini — silakan coba lagi dalam satu menit.',
    'card_link_processing' => 'Pembayaran kartu untuk reservasi ini sedang diproses. Hasilnya akan segera muncul di sini.',
    'card_link_emailed' => 'Tautan ini juga dikirim ke email tamu.',
    'card_link_email_full_only' => 'Tidak dikirim lewat email: email tersebut mencantumkan sisa tagihan penuh, jadi hanya dikirim bersama tautan untuk sisa tagihan penuh.',
    'card_link_email_no_address' => 'Tidak dikirim lewat email: tamu tidak memiliki alamat email yang terdaftar.',
    'card_link_email_turned_off' => 'Tidak dikirim lewat email: email pembayaran dinonaktifkan untuk properti ini atau oleh tamu.',
    'card_link_email_mail_off' => 'Tidak dikirim lewat email: email dinonaktifkan di server ini untuk sementara — kirim tautannya sendiri.',
    'payment_amount_invalid' => 'Masukkan jumlah pembayaran lebih dari nol.',
    'payment_recorded' => 'Pembayaran berhasil dicatat.',
    'charge_amount_invalid' => 'Masukkan jumlah tagihan lebih dari nol.',
    'charge_added' => 'Tagihan berhasil ditambahkan.',
    'refund_only_settled' => 'Hanya pembayaran yang sudah berhasil yang dapat dikembalikan dananya.',
    'already_fully_refunded' => 'Dana pembayaran tersebut sudah dikembalikan sepenuhnya.',
    'refund_amount_invalid' => 'Masukkan jumlah pengembalian dana lebih dari nol.',
    'refund_exceeds' => 'Pengembalian dana ditolak — hanya :amount :currency yang masih dapat dikembalikan dari pembayaran tersebut.',
    'refund_issued' => 'Pengembalian dana berhasil diproses.',
    'billed_to_account' => 'Ditagihkan ke :account. Saldo tetap terutang hingga akun tersebut membayar.',
    'returned_to_guest' => 'Dikembalikan ke folio tamu.',
    'hold_released' => 'Praotorisasi berhasil dilepas — kartu tamu dibebaskan dan tidak ada dana yang dibebankan.',
];
