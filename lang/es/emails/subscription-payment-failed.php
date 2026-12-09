<?php

// I18N-01 — es translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'Falló el pago de su suscripción',
    'preheader' => 'Pague la factura pendiente antes del :date para mantener el acceso completo.',
    'heading' => 'Falló el pago de su suscripción',
    'body' => 'No pudimos cobrar el pago de la suscripción de :organization. Todo sigue funcionando hasta el :date y, mientras tanto, Stripe volverá a intentar el cobro en la tarjeta. También puede pagar usted mismo la factura pendiente desde Facturación, con la misma tarjeta o con una nueva.',
    'after' => 'Si para entonces el pago no se ha completado, la organización pasa a solo lectura: podrá seguir viéndolo todo y hacer el check-out de los huéspedes alojados, pero las reservas nuevas, los cambios y la página de reservas se detienen hasta que se pague.',
    'cta' => 'Pagar la factura',
    'why' => 'Recibe este mensaje porque puede gestionar la facturación de esta organización.',
];
