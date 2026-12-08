<?php

// I18N-01 — pt_BR translation of lang/en/php/http/controllers/operator/reservation_create_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Sua organização está em pausa (somente leitura) — novas reservas estão desativadas até você retomá-la. Retome em “Faturamento”.',
    'invalid_dates' => 'Escolha datas de chegada e saída válidas.',
    'too_many_nights' => 'Uma reserva pode ter no máximo :max noites — escolha uma estadia mais curta.',
    'choose_room_and_unit' => 'Escolha um quarto e uma unidade específica para a estadia.',
    'room_type_unavailable' => 'Esse tipo de quarto não está disponível.',
    'room_not_free_or_unpriced' => 'Esse quarto não está livre ou não tem preço para todas as noites dessas datas. Escolha uma unidade da lista novamente.',
    'unit_no_longer_free' => 'Essa unidade não está mais livre nessas datas — escolha outra.',
    'card_coming_soon' => 'Pagamentos com cartão em breve — receba em dinheiro ou transferência bancária agora, ou registre depois pelo fólio.',
    'no_payment_permission' => 'Você não tem permissão para registrar pagamentos.',
    'invalid_payment_amount' => 'Informe um valor de pagamento válido, ex.: 150 ou 150,00.',
    'nightly_rate_not_allowed' => 'Nada foi reservado — só quem gerencia as tarifas pode alterar a diária de uma reserva. Reserve pela tarifa exibida.',
    'unpriced_needs_rate' => 'Nada foi reservado — estas noites não têm preço na página “Tarifas”. Digite uma diária para esta reserva ou defina antes o preço na página “Tarifas”.',
    'invalid_nightly_rate' => 'Nada foi reservado — informe a diária como um valor acima de zero e de até :max, ex.: 120 ou 120,50.',
    'choose_override_reason' => 'Escolha um motivo da lista para reservar mesmo assim.',
    'override_note_required' => 'Explique o motivo na observação — é obrigatório quando você escolhe “Outro”.',
    'dates_restricted' => 'A reserva não foi feita — essas datas têm restrições. Reserve mesmo assim informando um motivo abaixo ou altere as datas na etapa 1.',
    'unit_just_taken' => 'Essa unidade acabou de ser reservada nessas datas — nada foi reservado. Escolha outra.',
    'reservation_created' => 'Reserva :reference criada.',
    'credit_applied' => 'Crédito na carteira aplicado: :amount.',
    'recorded_as_paid' => 'Pagamento registrado: :amount.',
    'walk_in_checked_in' => 'Check-in feito para o walk-in :reference.',
    'walk_in_created' => 'Walk-in :reference criado.',
    'guest_not_found' => 'Esse hóspede não foi encontrado — pesquise novamente.',
    'choose_or_name_guest' => 'Escolha um hóspede existente ou informe o nome de um novo.',
    'invalid_guest_email' => 'O e-mail do hóspede não é válido.',
    'guest_email_exists' => 'Já existe um hóspede com este e-mail (:name). Digite o e-mail novamente e escolha “Usar este hóspede” ou “Criar um novo”.',
];
