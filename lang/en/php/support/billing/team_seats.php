<?php

// app/Support/Billing/TeamSeats.php — VY-21: the refusal when the plan's team members are all taken (staff with a role and open staff invites).

return [
    'limit_reached' => '{1} Your :plan plan includes :limit team member, and that place is taken — by someone with a staff role or an invite still open. Move to Pro for an unlimited team, or free a place first.|[0,*] Your :plan plan includes up to :limit team members, and all :limit places are taken — by people with a staff role or invites still open. Move to Pro for an unlimited team, or free a place first.',
];
