<?php

// I18N-01 — sq translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Lidhja e pagesës është gati — kopjojeni më poshtë dhe dërgojani vizitorit. Pagesa shfaqet këtu sapo Stripe ta konfirmojë.',
    'card_link_nothing_due' => 'Për këtë rezervim nuk ka asnjë detyrim, ndaj nuk ka për çfarë të krijohet një lidhje pagese.',
    'card_link_over_balance' => 'Një lidhje pagese mund të jetë të shumtën për detyrimin e mbetur: :amount.',
    'card_link_no_stripe' => 'Pagesat me kartë kërkojnë që llogaria Stripe e kësaj organizate të jetë konfiguruar dhe miratuar («Faturimi» → pagesat me kartë). Ndërkohë evidentoni para në dorë ose një transfertë bankare.',
    'card_link_failed' => 'Lidhja e pagesës nuk u krijua dot tani — ju lutemi, provoni përsëri pas një minute.',
    'card_link_processing' => 'Një pagesë me kartë për këtë rezervim është duke u përpunuar. Rezultati do të shfaqet këtu së shpejti.',
    'card_link_emailed' => 'Iu dërgua edhe vizitorit me email.',
    'card_link_email_full_only' => 'Nuk u dërgua me email: email-i tregon detyrimin e plotë, ndaj dërgohet vetëm me një lidhje për detyrimin e plotë.',
    'card_link_email_no_address' => 'Nuk u dërgua me email: vizitori nuk ka adresë email të ruajtur.',
    'card_link_email_turned_off' => 'Nuk u dërgua me email: email-et e pagesave janë fikur për këtë strukturë ose nga vizitori.',
    'card_link_email_mail_off' => 'Nuk u dërgua me email: dërgimi i email-eve është fikur për momentin në këtë server — dërgojeni vetë lidhjen.',
    'payment_amount_invalid' => 'Shkruani një shumë pagese më të madhe se zero.',
    'payment_recorded' => 'Pagesa u evidentua.',
    'charge_amount_invalid' => 'Shkruani një shumë debitimi më të madhe se zero.',
    'charge_added' => 'Debitimi u shtua.',
    'refund_only_settled' => 'Mund të rimbursohet vetëm një pagesë e shlyer.',
    'already_fully_refunded' => 'Kjo pagesë është rimbursuar tashmë plotësisht.',
    'refund_amount_invalid' => 'Shkruani një shumë rimbursimi më të madhe se zero.',
    'refund_exceeds' => 'Rimbursimi u refuzua — për atë pagesë mund të rimbursohen ende vetëm :amount :currency.',
    'refund_issued' => 'Rimbursimi u krye.',
    'billed_to_account' => 'U faturua në llogarinë :account. Detyrimi mbetet i hapur derisa të paguajnë.',
    'returned_to_guest' => 'U kthye te llogaria e qëndrimit e vizitorit.',
    'hold_released' => 'Paraautorizimi u lirua — karta e vizitorit u lirua dhe nuk u debitua asgjë.',
];
