<?php

// I18N-01 — pt translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Esta organização está neste momento em modo só de leitura, por isso nada foi alterado.',
    'not_set_up' => 'As ligações de canais ainda não estão ativadas, por isso nada foi enviado.',
    'not_connected' => 'Este alojamento ainda não está ligado à Channex.',
    'channex_refused' => 'A Channex recusou o pedido. Nada foi alterado aqui; tente novamente dentro de um minuto.',
    'channex_unreachable' => 'Não foi possível contactar a Channex. Nada foi alterado aqui; tente novamente dentro de um minuto.',
    'connect_started' => 'A ligar o alojamento :property à Channex. Demora um ou dois minutos; a página mostra quando estiver concluído.',
    'sync_started' => 'A enviar agora tudo para a Channex: a disponibilidade, os preços e as restrições dos próximos 500 dias.',
    'sync_once_a_day' => 'Tudo já foi enviado nas últimas 24 horas. A Channex permite um envio completo por dia; as alterações continuam a ser enviadas automaticamente.',
    'refreshed' => 'A lista de canais foi lida novamente da Channex.',
    'unknown_ota' => 'Esse canal não está na lista deste alojamento. Leia a lista novamente e tente outra vez.',
    'ota_on' => 'O canal está ativado. Passa a receber a disponibilidade e os preços e envia para aqui as suas reservas.',
    'ota_off' => 'O canal está desativado. Deixa de receber a disponibilidade e os preços.',
    'disconnected' => 'Desligado. Nada mais é enviado para a Channex relativamente a este alojamento; as reservas que a Channex ainda enviar continuam a ser recebidas.',
    'retry_started' => 'A tentar novamente essa reserva.',
    'nothing_to_retry' => 'Não há nada para tentar novamente: a reserva já entrou ou ainda está a ser tentada novamente de forma automática.',
];
