<?php

// app/Services/ShiftRosterService.php (and App\Exceptions\Schedule\ShiftOnApprovedLeaveException) — the team schedule's refusals,
// shown on the Schedule page after a single add, a move or a swap is refused.

return [
    // :name is a team member
    'on_approved_leave' => ':name is on approved leave that day — clear the leave first.',
    'no_shift_to_move' => 'There is no shift to move from that day.',
    'no_swap_from_leave' => 'That shift is on an approved-leave day — move it to a free day to clear it, don’t swap it.',
];
