<?php

// app/Services/LeaveService.php — time off: the refusals shown on the Schedule page when a manager tries to grant or approve their own.

return [
    'cannot_grant_own' => 'You can’t grant your own leave — submit a request for a manager to approve.',
    'cannot_approve_own' => 'You can’t approve your own time-off — another manager must.',
];
