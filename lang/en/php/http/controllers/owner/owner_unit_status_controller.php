<?php

// app/Http/Controllers/Owner/OwnerUnitStatusController.php — the owner's unit pause / resume (flash messages).

return [
    'unit_paused' => 'Unit paused — it won’t take new bookings until you resume it.',
    'unit_pause_oversells' => '{1} This unit can’t be paused right now — without it, the property would have more bookings than rooms on :count night (:date). Your property manager can move those bookings first.|[2,*] This unit can’t be paused right now — without it, the property would have more bookings than rooms on :count nights, the first on :date. Your property manager can move those bookings first.',
    'unit_resumed' => 'Unit resumed — it’s open for bookings again.',
];
