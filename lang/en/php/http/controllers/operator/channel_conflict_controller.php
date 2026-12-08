<?php

// app/Http/Controllers/Operator/ChannelConflictController.php — the flash after seating or settling a channel booking that had no room.

return [
    'read_only' => 'This workspace is read-only, so nothing was changed.',
    'seat_refused' => 'That unit is not free for every night of the stay any more. Nothing was changed — choose another.',
    'seated' => 'The booking has a room now. The channels are being told.',
    'already_closed' => 'This conflict was already closed.',
    'settled' => 'Marked as settled.',
];
