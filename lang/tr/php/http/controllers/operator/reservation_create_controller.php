<?php

// I18N-01 — tr translation of lang/en/php/http/controllers/operator/reservation_create_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Kuruluşunuz duraklatıldı (salt okunur) — siz sürdürene kadar yeni rezervasyon alınmaz. Faturalandırma sayfasından sürdürün.',
    'invalid_dates' => 'Geçerli bir giriş ve çıkış tarihi seçin.',
    'too_many_nights' => 'Bir rezervasyon en fazla :max gece olabilir — daha kısa bir konaklama seçin.',
    'choose_room_and_unit' => 'Konaklama için bir oda ve belirli bir birim seçin.',
    'room_type_unavailable' => 'Bu oda tipi müsait değil.',
    'room_not_free_or_unpriced' => 'Bu oda müsait değil veya bu tarihlerin her gecesi için fiyatı yok. Listeden yeniden bir birim seçin.',
    'unit_no_longer_free' => 'Bu birim artık bu tarihlerde müsait değil — başka bir birim seçin.',
    'card_coming_soon' => 'Kartla ödeme yakında geliyor — şimdilik nakit veya banka havalesi alın ya da ödemeyi daha sonra folyodan kaydedin.',
    'no_payment_permission' => 'Ödeme kaydetme yetkiniz yok.',
    'invalid_payment_amount' => 'Geçerli bir ödeme tutarı girin, örn. 150 veya 150,00.',
    'nightly_rate_not_allowed' => 'Rezervasyon yapılmadı — bir rezervasyonun gecelik fiyatını yalnızca fiyatları yöneten biri değiştirebilir. Rezervasyonu gösterilen fiyatla yapın.',
    'unpriced_needs_rate' => 'Rezervasyon yapılmadı — bu gecelerin Fiyatlar sayfasında fiyatı yok. Bu rezervasyon için gecelik bir fiyat girin ya da önce fiyatı Fiyatlar sayfasında belirleyin.',
    'invalid_nightly_rate' => 'Rezervasyon yapılmadı — gecelik fiyatı sıfırdan büyük ve en fazla :max olacak şekilde girin, örn. 120 veya 120,50.',
    'choose_override_reason' => 'Yine de rezervasyon yapmak için listeden bir neden seçin.',
    'override_note_required' => 'Nedenini notta belirtin — “Diğer” seçildiğinde gereklidir.',
    'dates_restricted' => 'Rezervasyon yapılmadı — bu tarihlerde kısıtlama var. Aşağıda bir neden belirterek yine de rezervasyon yapın veya 1. adımda tarihleri değiştirin.',
    'unit_just_taken' => 'Bu birim bu tarihler için az önce başkası tarafından alındı — rezervasyon yapılmadı. Başka bir birim seçin.',
    'reservation_created' => 'Rezervasyon oluşturuldu: :reference.',
    'credit_applied' => 'Bakiye uygulandı: :amount.',
    'recorded_as_paid' => 'Ödendi olarak kaydedildi: :amount.',
    'walk_in_checked_in' => 'Walk-in check-in yapıldı: :reference.',
    'walk_in_created' => 'Walk-in oluşturuldu: :reference.',
    'guest_not_found' => 'Bu misafir bulunamadı — yeniden arayın.',
    'choose_or_name_guest' => 'Mevcut bir misafir seçin veya yeni misafir için bir ad girin.',
    'invalid_guest_email' => 'Misafirin e-posta adresi geçerli değil.',
    'guest_email_exists' => 'Bu e-posta adresiyle kayıtlı bir misafir zaten var (:name). E-posta adresini yeniden yazın ve “Bu misafiri kullan” veya “Yenisini oluştur” düğmelerinden birine basın.',
];
