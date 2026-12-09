<?php

// I18N-01 — pt translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'O pagamento da sua subscrição falhou',
    'preheader' => 'Pague a fatura em aberto antes de :date para manter o acesso total.',
    'heading' => 'O pagamento da sua subscrição falhou',
    'body' => 'Não conseguimos cobrar o pagamento da subscrição de :organization. Tudo continua a funcionar até :date e, entretanto, a Stripe vai tentar cobrar novamente o cartão. Também pode pagar a fatura em aberto a partir de Faturação, com o mesmo cartão ou com um novo.',
    'after' => 'Se o pagamento não estiver concluído até lá, a organização passa a modo só de leitura: continua a poder ver tudo e a fazer o check-out dos hóspedes alojados, mas as novas reservas, as edições e a página de reservas ficam suspensas até a fatura ser paga.',
    'cta' => 'Pagar a fatura',
    'why' => 'Está a receber este e-mail porque pode gerir a faturação desta organização.',
];
