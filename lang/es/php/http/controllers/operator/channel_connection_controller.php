<?php

// I18N-01 — es translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Esta organización está en modo de solo lectura en este momento, así que no se cambió nada.',
    'not_set_up' => 'Las conexiones de canales todavía no están activadas, así que no se envió nada.',
    'not_connected' => 'Este alojamiento todavía no está conectado a Channex.',
    'channex_refused' => 'Channex rechazó la solicitud. Aquí no se cambió nada; vuelva a intentarlo dentro de un minuto.',
    'channex_unreachable' => 'No se pudo contactar con Channex. Aquí no se cambió nada; vuelva a intentarlo dentro de un minuto.',
    'connect_started' => 'Conectando :property a Channex. Tarda uno o dos minutos; la página mostrará cuándo termina.',
    'sync_started' => 'Enviando todo a Channex ahora: la disponibilidad, los precios y las restricciones de los próximos 500 días.',
    'sync_once_a_day' => 'Ya se envió todo en las últimas 24 horas. Channex permite un envío completo al día; los cambios se siguen enviando automáticamente.',
    'refreshed' => 'Se volvió a leer la lista de canales de Channex.',
    'unknown_ota' => 'Ese canal no está en la lista de este alojamiento. Vuelva a leer la lista e inténtelo de nuevo.',
    'ota_on' => 'El canal está activado. Ahora recibe la disponibilidad y los precios, y envía aquí sus reservas.',
    'ota_off' => 'El canal está desactivado. Deja de recibir la disponibilidad y los precios.',
    'disconnected' => 'Desconectado. No se enviará nada más a Channex para este alojamiento; las reservas que Channex siga enviando se seguirán recibiendo.',
    'retry_started' => 'Volviendo a intentar esa reserva.',
    'nothing_to_retry' => 'No hay nada que volver a intentar: la reserva ya está dentro o se está reintentando automáticamente.',
];
