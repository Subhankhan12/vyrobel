<?php

// I18N-01 — es translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Enlace de pago listo — cópielo abajo y envíeselo al huésped. El pago aparecerá aquí cuando Stripe lo confirme.',
    'card_link_nothing_due' => 'No hay nada pendiente de pago en esta reserva, así que no hay nada para lo que crear un enlace de pago.',
    'card_link_over_balance' => 'Un enlace de pago puede ser, como máximo, por lo que aún queda pendiente: :amount.',
    'card_link_no_stripe' => 'Los pagos con tarjeta necesitan que la cuenta de Stripe de esta organización esté configurada y aprobada (Facturación → pagos con tarjeta). Mientras tanto, registre efectivo o una transferencia bancaria.',
    'card_link_failed' => 'No pudimos crear el enlace de pago en este momento. Vuelva a intentarlo dentro de un minuto.',
    'card_link_processing' => 'Ya se está procesando un pago con tarjeta para esta reserva. Su resultado aparecerá aquí en breve.',
    'card_link_emailed' => 'También se envió al huésped por correo electrónico.',
    'card_link_email_full_only' => 'No se envió por correo electrónico: el correo indica el saldo completo, así que solo se envía con un enlace por el saldo completo.',
    'card_link_email_no_address' => 'No se envió por correo electrónico: el huésped no tiene ninguna dirección de correo electrónico registrada.',
    'card_link_email_turned_off' => 'No se envió por correo electrónico: los correos de pago están desactivados para este alojamiento o por el huésped.',
    'card_link_email_mail_off' => 'No se envió por correo electrónico: por ahora, el correo electrónico está desactivado en este servidor — envíe usted el enlace.',
    'payment_amount_invalid' => 'Introduzca un importe de pago mayor que cero.',
    'payment_recorded' => 'Pago registrado.',
    'charge_amount_invalid' => 'Introduzca un importe de cargo mayor que cero.',
    'charge_added' => 'Cargo agregado.',
    'refund_only_settled' => 'Solo se puede reembolsar un pago completado.',
    'already_fully_refunded' => 'Ese pago ya está reembolsado por completo.',
    'refund_amount_invalid' => 'Introduzca un importe de reembolso mayor que cero.',
    'refund_exceeds' => 'Se rechazó ese reembolso: de ese pago solo quedan :amount :currency por reembolsar.',
    'refund_issued' => 'Reembolso emitido.',
    'billed_to_account' => 'Facturado a :account. El saldo sigue pendiente hasta que se pague.',
    'returned_to_guest' => 'Devuelto al folio del huésped.',
    'hold_released' => 'Preautorización liberada: la tarjeta del huésped quedó libre y no se cobró nada.',
];
