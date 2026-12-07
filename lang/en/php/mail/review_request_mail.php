<?php

// app/Mail/ReviewRequestMail.php — the guest's review request: the text the Mailable builds around the template.

return [
    // The standalone unit label when no name or code is available.
    'your_unit' => 'your unit',
    // the stay recap: :dates is the date range ("3–7 Oct")
    'stay_line' => '{1} :dates · :count night|[0,*] :dates · :count nights',
    // stands in for the guest's first name in the template's greeting
    'there' => 'there',
];
