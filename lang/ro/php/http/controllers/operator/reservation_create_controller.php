<?php

// I18N-01 — ro translation of lang/en/php/http/controllers/operator/reservation_create_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Organizația este în pauză (doar în citire) — rezervările noi sunt oprite până la reluare. Reluați din pagina „Facturare”.',
    'invalid_dates' => 'Alegeți date valide de sosire și de plecare.',
    'too_many_nights' => 'Numărul maxim de nopți pentru o rezervare: :max — alegeți un sejur mai scurt.',
    'choose_room_and_unit' => 'Alegeți o cameră și o unitate anume pentru sejur.',
    'room_type_unavailable' => 'Acest tip de cameră nu este disponibil.',
    'room_not_free_or_unpriced' => 'Camera nu este liberă sau nu are preț pentru fiecare noapte din aceste date. Alegeți din nou o unitate din listă.',
    'unit_no_longer_free' => 'Unitatea nu mai este liberă pentru aceste date — alegeți alta.',
    'card_coming_soon' => 'Plățile cu cardul vor fi disponibile în curând — încasați acum în numerar sau prin transfer bancar ori înregistrați plata mai târziu din nota de plată.',
    'no_payment_permission' => 'Nu aveți permisiunea de a înregistra o plată.',
    'invalid_payment_amount' => 'Introduceți o sumă validă, de ex. 150 sau 150,00.',
    'nightly_rate_not_allowed' => 'Nu s-a rezervat nimic — doar cineva care gestionează tarifele poate modifica tariful pe noapte al unei rezervări. Rezervați la tariful afișat.',
    'unpriced_needs_rate' => 'Nu s-a rezervat nimic — aceste nopți nu au preț pe pagina „Tarife și disponibilitate”. Introduceți un preț pe noapte pentru această rezervare sau setați mai întâi prețul pe pagina „Tarife și disponibilitate”.',
    'invalid_nightly_rate' => 'Nu s-a rezervat nimic — introduceți tariful pe noapte ca preț mai mare decât zero și de cel mult :max, de ex. 120 sau 120,50.',
    'choose_override_reason' => 'Alegeți un motiv din listă pentru a rezerva oricum.',
    'override_note_required' => 'Explicați motivul în notă — este obligatorie când alegeți „Alt motiv”.',
    'dates_restricted' => 'Rezervarea nu a fost creată — aceste date au restricții. Rezervați oricum, cu un motiv mai jos, sau modificați datele la pasul 1.',
    'unit_just_taken' => 'Unitatea tocmai a fost ocupată pentru aceste date — nu s-a rezervat nimic. Alegeți alta.',
    'reservation_created' => 'Rezervarea :reference a fost creată.',
    'credit_applied' => 'Credit aplicat: :amount.',
    'recorded_as_paid' => 'Sumă înregistrată ca plătită: :amount.',
    'walk_in_checked_in' => 'Rezervarea :reference (oaspete fără rezervare) — check-in efectuat.',
    'walk_in_created' => 'Rezervarea :reference (oaspete fără rezervare) a fost creată.',
    'guest_not_found' => 'Oaspetele nu a fost găsit — căutați-l din nou.',
    'choose_or_name_guest' => 'Alegeți un oaspete existent sau introduceți numele unui oaspete nou.',
    'invalid_guest_email' => 'Adresa de e-mail a oaspetelui nu este validă.',
    'guest_email_exists' => 'Există deja un oaspete cu acest e-mail (:name). Introduceți din nou adresa de e-mail și alegeți „Utilizare oaspete” sau „Creare oaspete nou”.',
];
