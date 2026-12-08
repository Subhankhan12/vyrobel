<?php

// I18N-01 — es translation of lang/en/php/http/controllers/operator/reservation_create_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Su organización está en pausa (solo lectura): las nuevas reservas están desactivadas hasta que la reanude. Reanúdela desde “Facturación”.',
    'invalid_dates' => 'Seleccione fechas de llegada y de salida válidas.',
    'too_many_nights' => 'Una reserva puede tener como máximo :max noches: elija una estancia más corta.',
    'choose_room_and_unit' => 'Seleccione una habitación y una unidad concreta para la estancia.',
    'room_type_unavailable' => 'Ese tipo de habitación no está disponible.',
    'room_not_free_or_unpriced' => 'Esa habitación no está libre o no tiene precio para todas las noches de estas fechas. Vuelva a elegir una unidad de la lista.',
    'unit_no_longer_free' => 'Esa unidad ya no está libre para estas fechas: elija otra.',
    'card_coming_soon' => 'Los pagos con tarjeta llegarán pronto: cobre ahora en efectivo o por transferencia bancaria, o regístrelo más tarde desde el folio.',
    'no_payment_permission' => 'No tiene permiso para registrar un pago.',
    'invalid_payment_amount' => 'Introduzca un importe de pago válido, p. ej., 150 o 150,00.',
    'nightly_rate_not_allowed' => 'No se reservó nada: solo quien gestiona las tarifas puede cambiar la tarifa por noche de una reserva. Reserve con la tarifa que se muestra.',
    'unpriced_needs_rate' => 'No se reservó nada: estas noches no tienen precio en “Tarifas y disponibilidad”. Introduzca un precio por noche para esta reserva o fije antes el precio en “Tarifas y disponibilidad”.',
    'invalid_nightly_rate' => 'No se reservó nada: introduzca la tarifa por noche como un precio mayor que cero y de hasta :max, p. ej., 120 o 120,50.',
    'choose_override_reason' => 'Elija un motivo de la lista para reservar igualmente.',
    'override_note_required' => 'Explique el motivo en la nota: es obligatorio cuando elige “Otro”.',
    'dates_restricted' => 'No se hizo esta reserva: estas fechas tienen restricciones. Reserve igualmente indicando un motivo abajo, o cambie las fechas en el paso 1.',
    'unit_just_taken' => 'Esa unidad se acaba de ocupar para estas fechas: no se reservó nada. Elija otra.',
    'reservation_created' => 'Se creó la reserva :reference.',
    'credit_applied' => 'Se aplicó un crédito de :amount.',
    'recorded_as_paid' => 'Se registró el pago de :amount.',
    'walk_in_checked_in' => 'Se hizo el check-in del walk-in :reference.',
    'walk_in_created' => 'Se creó el walk-in :reference.',
    'guest_not_found' => 'No se encontró a ese huésped: vuelva a buscarlo.',
    'choose_or_name_guest' => 'Elija un huésped existente o introduzca un nombre para uno nuevo.',
    'invalid_guest_email' => 'El correo electrónico de ese huésped no es válido.',
    'guest_email_exists' => 'Ya existe un huésped con este correo electrónico (:name). Vuelva a escribir el correo electrónico y elija “Usar este huésped” o “Crear uno nuevo”.',
];
