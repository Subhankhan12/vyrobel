<?php

// I18N-01 — pt_BR translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Link de pagamento pronto — copie-o abaixo e envie-o ao hóspede. O pagamento aparece aqui assim que a Stripe o confirmar.',
    'card_link_nothing_due' => 'Não há nada em aberto nesta reserva, então não há motivo para gerar um link de pagamento.',
    'card_link_over_balance' => 'Um link de pagamento pode ser de, no máximo, o valor ainda em aberto: :amount.',
    'card_link_no_stripe' => 'Os pagamentos com cartão exigem que a conta Stripe desta organização esteja configurada e aprovada (Faturamento → pagamentos com cartão). Enquanto isso, registre dinheiro ou uma transferência bancária.',
    'card_link_failed' => 'Não conseguimos gerar o link de pagamento agora — tente novamente em um minuto.',
    'card_link_processing' => 'Um pagamento com cartão desta reserva já está sendo processado. O resultado aparecerá aqui em instantes.',
    'card_link_emailed' => 'Ele também foi enviado por e-mail ao hóspede.',
    'card_link_email_full_only' => 'Ele não foi enviado por e-mail: o e-mail informa o saldo total, então só é enviado com um link do saldo total.',
    'card_link_email_no_address' => 'Ele não foi enviado por e-mail: o hóspede não tem endereço de e-mail cadastrado.',
    'card_link_email_turned_off' => 'Ele não foi enviado por e-mail: os e-mails de pagamento estão desativados para esta propriedade ou pelo hóspede.',
    'card_link_email_mail_off' => 'Ele não foi enviado por e-mail: o envio de e-mails está desativado neste servidor por enquanto — envie o link você mesmo.',
    'payment_amount_invalid' => 'Informe um valor de pagamento maior que zero.',
    'payment_recorded' => 'Pagamento registrado.',
    'charge_amount_invalid' => 'Informe um valor de lançamento maior que zero.',
    'charge_added' => 'Lançamento adicionado.',
    'refund_only_settled' => 'Somente um pagamento quitado pode ser reembolsado.',
    'already_fully_refunded' => 'Esse pagamento já foi totalmente reembolsado.',
    'refund_amount_invalid' => 'Informe um valor de reembolso maior que zero.',
    'refund_exceeds' => 'Esse reembolso foi recusado — desse pagamento, ainda é possível reembolsar somente :amount :currency.',
    'refund_issued' => 'Reembolso emitido.',
    'billed_to_account' => 'Faturado para :account. O saldo continua em aberto até ser pago.',
    'returned_to_guest' => 'Devolvido ao fólio do hóspede.',
    'hold_released' => 'Pré-autorização liberada — o cartão do hóspede foi liberado e nada foi cobrado.',
];
