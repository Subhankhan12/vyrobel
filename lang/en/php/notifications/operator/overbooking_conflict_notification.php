<?php

// app/Notifications/Operator/OverbookingConflictNotification.php — :channel is the channel's name ("Booking.com") or the booking's
// source; :count is how many of the booking's rooms have no room free.

return [
    'title' => 'No room for a channel booking · :reference',
    'context' => '{1} :channel · :check_in – :check_out · no unit free for its room|[2,*] :channel · :check_in – :check_out · no unit free for :count of its rooms',
];
