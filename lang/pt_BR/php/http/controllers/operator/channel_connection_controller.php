<?php

// I18N-01 — pt_BR translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Esta organização está em modo somente leitura no momento, então nada foi alterado.',
    'not_set_up' => 'As conexões de canais ainda não estão ativadas, então nada foi enviado.',
    'not_connected' => 'Esta propriedade ainda não está conectada à Channex.',
    'channex_refused' => 'A Channex recusou a solicitação. Nada foi alterado aqui; tente novamente em um minuto.',
    'channex_unreachable' => 'Não foi possível acessar a Channex. Nada foi alterado aqui; tente novamente em um minuto.',
    'connect_started' => 'Conectando a propriedade :property à Channex. Isso leva um ou dois minutos; a página mostra quando terminar.',
    'sync_started' => 'Enviando tudo para a Channex agora: disponibilidade, preços e restrições para os próximos 500 dias.',
    'sync_once_a_day' => 'Tudo já foi enviado nas últimas 24 horas. A Channex permite um envio completo por dia; as alterações continuam sendo enviadas automaticamente.',
    'refreshed' => 'A lista de canais foi lida novamente da Channex.',
    'unknown_ota' => 'Esse canal não está na lista desta propriedade. Leia a lista novamente e tente outra vez.',
    'ota_on' => 'O canal foi ativado. Agora ele recebe disponibilidade e preços e envia as reservas dele para cá.',
    'ota_off' => 'O canal foi desativado. Ele deixa de receber disponibilidade e preços.',
    'disconnected' => 'Desconectada. Nada mais é enviado à Channex para esta propriedade; as reservas que a Channex ainda enviar continuam sendo recebidas.',
    'retry_started' => 'Tentando importar essa reserva novamente.',
    'nothing_to_retry' => 'Não há nada para tentar novamente: a reserva já foi importada ou ainda está sendo tentada automaticamente.',
];
