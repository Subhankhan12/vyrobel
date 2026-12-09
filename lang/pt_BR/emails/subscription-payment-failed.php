<?php

// I18N-01 — pt_BR translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'O pagamento da sua assinatura falhou',
    'preheader' => 'Pague a fatura em aberto antes de :date para manter o acesso total.',
    'heading' => 'O pagamento da sua assinatura falhou',
    'body' => 'Não conseguimos receber o pagamento da assinatura da organização :organization. Tudo continua funcionando até :date, e a Stripe vai tentar cobrar o cartão novamente nesse meio-tempo. Você também pode pagar a fatura em aberto em Faturamento, com o mesmo cartão ou um novo.',
    'after' => 'Se o pagamento não for aprovado até lá, a organização fica em modo somente leitura: você ainda pode ver tudo e fazer o check-out dos hospedados, mas novas reservas, edições e o site de reservas ficam suspensos até que a fatura seja paga.',
    'cta' => 'Pagar a fatura',
    'why' => 'Você está recebendo este e-mail porque pode gerenciar o faturamento desta organização.',
];
