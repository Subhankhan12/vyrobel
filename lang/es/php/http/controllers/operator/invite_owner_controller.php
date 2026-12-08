<?php

// I18N-01 — es translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Organización en pausa: por ahora, las invitaciones están en modo de solo lectura.',
    'password_required' => 'Introduzca su contraseña para enviar la invitación.',
    'password_wrong' => 'Esa contraseña no es correcta. Introduzca la que usa para iniciar sesión.',
    'name_required' => 'Introduzca el nombre de la persona o de la empresa.',
    'email_required' => 'Introduzca la dirección de correo electrónico a la que se enviará la invitación.',
    'email_invalid' => 'Eso no parece una dirección de correo electrónico.',
    'commission_range' => 'La comisión debe ser un número entre 0 y 100.',
    'unit_owned_by' => ':unit (de :owner)',
    'another_owner' => 'otro propietario',
    'units_already_owned' => '{1} Esta unidad ya tiene propietario: :units. El propietario de una unidad determina a quién se le paga por ella, así que una invitación solo puede incluir unidades que no tengan ninguno.|[0,*] Estas unidades ya tienen propietario: :units. El propietario de una unidad determina a quién se le paga por ella, así que una invitación solo puede incluir unidades que no tengan ninguno.',
    'email_cannot_be_invited' => 'No se puede invitar a esa dirección de correo electrónico: es posible que ya tenga una cuenta de Vyrobel.',
    'invite_sent' => 'Se envió la invitación a :email.',
    'invite_saved_no_mail' => 'Se guardó la invitación para :email. Vyrobel todavía no envía correos electrónicos, así que no se le ha avisado.',
    'invite_saved_undeliverable' => 'Se guardó la invitación para :email, pero esa dirección no puede recibir correos, así que no se envió nada. Compruebe la dirección, cancele esta invitación y envíe una invitación a la dirección correcta.',
    'invite_saved_mail_failed' => 'Se guardó la invitación para :email, pero ahora mismo no se pudo enviar el correo, así que no se le ha avisado. Pulse “Reenviar” dentro de unos minutos.',
];
