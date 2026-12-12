<?php

// I18N-01 — hi translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => '7+ दिन से सत्यापित नहीं',
    'bucket_unverified_definition' => '7 दिन से ज़्यादा पहले बना, और इसके किसी भी यूज़र ने ईमेल पता कन्फ़र्म नहीं किया है।',
    'bucket_never_signed_in' => 'कभी लॉग इन नहीं किया',
    'bucket_never_signed_in_definition' => 'इसके किसी भी यूज़र ने कभी लॉग इन पूरा नहीं किया। ⚠️ साइन अप का सेशन खुद लॉग इन नहीं गिना जाता, इसलिए इसका मतलब है “साइन अप के बाद कभी वापसी नहीं हुई”।',
    'bucket_via_x' => 'X से बनाया गया',
    'bucket_via_x_definition' => 'X के ज़रिए साइन अप हुआ। X, Google की तरह ईमेल पते को प्रमाणित नहीं करता — यह स्क्वैटिंग का स्वीकार किया गया जोखिम है। समीक्षा के लिए दिखाया जाता है, अपने-आप कभी कोई कार्रवाई नहीं की जाती।',
    'bucket_abandoned' => 'छोड़े गए साइन अप (30+ दिन)',
    'bucket_abandoned_definition' => '30 दिन से ज़्यादा पहले बना, किसी ने ईमेल पता कन्फ़र्म नहीं किया, और किसी ने कभी लॉग इन नहीं किया। किसी एक को खोलकर उसे निलंबित करें, फिर अपने पासवर्ड से मिटाएँ। अपने-आप कभी कुछ नहीं हटाया जाता।',
    'bucket_abandoned_definition_auto' => '30 दिन से ज़्यादा पहले बना, किसी ने ईमेल पता कन्फ़र्म नहीं किया, और किसी ने कभी लॉग इन नहीं किया। अपने-आप सफ़ाई चालू है: हर एक को चेतावनी का ईमेल जाता है, और अगर कोई लॉग इन न करे तो 14 दिन बाद उसे मिटा दिया जाता है। आंतरिक, लॉक किए गए और सुरक्षित संगठनों को कभी छुआ नहीं जाता।',
    'status_active' => 'सक्रिय',
    'status_trialing' => 'निःशुल्क ट्रायल पर',
    'status_suspended' => 'निलंबित',
    'status_cancelled' => 'रद्द',
    'status_archived' => 'संग्रहीत',
    'subscription_trialing' => 'निःशुल्क ट्रायल पर',
    'subscription_active' => 'सक्रिय — बिलिंग चालू',
    'subscription_past_due' => 'भुगतान बकाया',
    'subscription_canceled' => 'रद्द',
    'subscription_incomplete' => 'अधूरा',
    'subscription_paused' => 'स्थगित',
    'plan_on_free_trial' => ':plan · निःशुल्क ट्रायल',
    'plan_complimentary' => ':plan · निःशुल्क',
];
