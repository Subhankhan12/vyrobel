<?php

// I18N-01 — pt translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Ligação de pagamento pronta — copie-a abaixo e envie-a ao hóspede. O pagamento aparece aqui assim que a Stripe o confirmar.',
    'card_link_nothing_due' => 'Não há nada em dívida nesta reserva, por isso não há nada para criar uma ligação de pagamento.',
    'card_link_over_balance' => 'Uma ligação de pagamento pode ser, no máximo, do valor ainda em dívida: :amount.',
    'card_link_no_stripe' => 'Os pagamentos com cartão precisam que a conta Stripe desta organização esteja configurada e aprovada (Faturação → pagamentos com cartão). Entretanto, registe numerário ou uma transferência bancária.',
    'card_link_failed' => 'Não foi possível criar agora a ligação de pagamento — tente novamente dentro de um minuto.',
    'card_link_processing' => 'Já está a ser processado um pagamento com cartão para esta reserva. O resultado vai aparecer aqui em breve.',
    'card_link_emailed' => 'Também foi enviada ao hóspede por e-mail.',
    'card_link_email_full_only' => 'Não foi enviada por e-mail: o e-mail indica o saldo total, por isso só é enviado com uma ligação para o saldo total.',
    'card_link_email_no_address' => 'Não foi enviada por e-mail: o hóspede não tem nenhum endereço de e-mail registado.',
    'card_link_email_turned_off' => 'Não foi enviada por e-mail: os e-mails de pagamento estão desativados para este alojamento ou pelo hóspede.',
    'card_link_email_mail_off' => 'Não foi enviada por e-mail: o e-mail está desativado neste servidor por agora — envie a ligação manualmente.',
    'payment_amount_invalid' => 'Introduza um valor de pagamento superior a zero.',
    'payment_recorded' => 'Pagamento registado.',
    'charge_amount_invalid' => 'Introduza um valor de lançamento superior a zero.',
    'charge_added' => 'Lançamento adicionado.',
    'refund_only_settled' => 'Só é possível reembolsar um pagamento liquidado.',
    'already_fully_refunded' => 'Esse pagamento já foi totalmente reembolsado.',
    'refund_amount_invalid' => 'Introduza um valor de reembolso superior a zero.',
    'refund_exceeds' => 'Esse reembolso foi recusado — desse pagamento só é ainda possível reembolsar :amount :currency.',
    'refund_issued' => 'Reembolso emitido.',
    'billed_to_account' => 'Faturado a :account. O saldo continua em dívida até ser pago.',
    'returned_to_guest' => 'Devolvido ao folio do hóspede.',
    'hold_released' => 'Pré-autorização libertada — o cartão do hóspede ficou livre e não foi cobrado nada.',
];
