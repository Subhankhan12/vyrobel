<?php

// I18N-01 — fr translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Organisation en pause — l’envoi d’invitations est désactivé pour le moment.',
    'password_required' => 'Saisissez votre mot de passe pour envoyer l’invitation.',
    'password_wrong' => 'Ce mot de passe est incorrect — saisissez celui que vous utilisez pour vous connecter.',
    'name_required' => 'Saisissez le nom de la personne ou de la société.',
    'email_required' => 'Saisissez l’adresse e-mail à laquelle envoyer l’invitation.',
    'email_invalid' => 'Cette adresse e-mail ne semble pas valide.',
    'commission_range' => 'La commission doit être un nombre compris entre 0 et 100.',
    'unit_owned_by' => ':unit (propriétaire : :owner)',
    'another_owner' => 'un autre propriétaire',
    'units_already_owned' => '{1} Unité ayant déjà un propriétaire : :units. Le propriétaire d’une unité détermine qui est payé pour elle : une invitation ne peut donc attribuer que des unités qui n’en ont pas.|[0,*] Unités ayant déjà des propriétaires : :units. Le propriétaire d’une unité détermine qui est payé pour elle : une invitation ne peut donc attribuer que des unités qui n’en ont pas.',
    'email_cannot_be_invited' => 'Cette adresse e-mail ne peut pas être invitée — elle a peut-être déjà un compte Vyrobel.',
    'invite_sent' => 'Invitation envoyée à :email.',
    'invite_saved_no_mail' => 'Invitation enregistrée pour :email. Vyrobel n’envoie pas encore d’e-mails : cette personne n’a donc pas été prévenue.',
    'invite_saved_undeliverable' => 'Invitation enregistrée pour :email, mais cette adresse ne peut pas recevoir d’e-mails : rien n’a donc été envoyé. Vérifiez l’adresse, annulez cette invitation et envoyez une invitation à la bonne adresse.',
    'invite_saved_mail_failed' => 'Invitation enregistrée pour :email, mais l’e-mail n’a pas pu être envoyé pour le moment : cette personne n’a donc pas été prévenue. Utilisez le bouton « Renvoyer » dans quelques minutes.',
];
