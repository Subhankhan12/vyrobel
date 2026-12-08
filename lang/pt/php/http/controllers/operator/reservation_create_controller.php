<?php

// I18N-01 — pt translation of lang/en/php/http/controllers/operator/reservation_create_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'A sua organização está em pausa (em modo só de leitura) — as novas reservas estão desativadas até a retomar. Retome em «Faturação».',
    'invalid_dates' => 'Escolha datas de chegada e de partida válidas.',
    'too_many_nights' => 'Uma reserva pode ter no máximo :max noites — escolha uma estadia mais curta.',
    'choose_room_and_unit' => 'Escolha um quarto e uma unidade específica para a estadia.',
    'room_type_unavailable' => 'Esse tipo de quarto não está disponível.',
    'room_not_free_or_unpriced' => 'Esse quarto não está livre ou não tem preço para todas as noites destas datas. Volte a escolher uma unidade da lista.',
    'unit_no_longer_free' => 'Essa unidade já não está livre nestas datas — escolha outra.',
    'card_coming_soon' => 'Os pagamentos com cartão estarão disponíveis em breve — receba agora em numerário ou por transferência bancária, ou registe o pagamento mais tarde a partir do folio.',
    'no_payment_permission' => 'Não tem permissão para registar um pagamento.',
    'invalid_payment_amount' => 'Introduza um valor de pagamento válido, p. ex. 150 ou 150,00.',
    'nightly_rate_not_allowed' => 'Não foi feita nenhuma reserva — só quem gere as tarifas pode alterar a tarifa por noite de uma reserva. Reserve com a tarifa apresentada.',
    'unpriced_needs_rate' => 'Não foi feita nenhuma reserva — estas noites não têm preço em Tarifas. Introduza um preço por noite para esta reserva ou defina primeiro o preço em Tarifas.',
    'invalid_nightly_rate' => 'Não foi feita nenhuma reserva — introduza a tarifa por noite como um preço superior a zero e até :max, p. ex. 120 ou 120,50.',
    'choose_override_reason' => 'Escolha um motivo da lista para reservar mesmo assim.',
    'override_note_required' => 'Indique o motivo na nota — é obrigatória quando escolhe «Outro».',
    'dates_restricted' => 'Esta reserva não foi feita — estas datas têm restrições. Reserve mesmo assim indicando um motivo abaixo, ou altere as datas no passo 1.',
    'unit_just_taken' => 'Essa unidade acabou de ser reservada para estas datas — não foi feita nenhuma reserva. Escolha outra.',
    'reservation_created' => 'Reserva :reference criada.',
    'credit_applied' => 'Crédito na carteira aplicado: :amount.',
    'recorded_as_paid' => 'Valor registado como pago: :amount.',
    'walk_in_checked_in' => 'Check-in do walk-in feito: :reference.',
    'walk_in_created' => 'Walk-in :reference criado.',
    'guest_not_found' => 'Não foi possível encontrar esse hóspede — volte a pesquisar.',
    'choose_or_name_guest' => 'Escolha um hóspede existente ou introduza o nome de um novo hóspede.',
    'invalid_guest_email' => 'O endereço de e-mail do hóspede não é válido.',
    'guest_email_exists' => 'Já existe um hóspede com este e-mail (:name). Introduza o e-mail novamente e escolha «Usar este hóspede» ou «Criar um novo».',
];
