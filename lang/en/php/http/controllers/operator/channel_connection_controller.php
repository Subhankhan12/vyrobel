<?php

return [
    'read_only' => 'This workspace is read-only right now, so nothing was changed.',
    'not_set_up' => 'Channel connections are not switched on yet, so nothing was sent.',
    'not_connected' => 'This property is not connected to Channex yet.',
    'channex_refused' => 'Channex refused the request. Nothing was changed here; please try again in a minute.',
    'channex_unreachable' => 'Channex could not be reached. Nothing was changed here; please try again in a minute.',
    'connect_started' => 'Connecting :property to Channex. This takes a minute or two; the page shows when it is done.',
    'sync_started' => 'Sending everything to Channex now: availability, prices and restrictions for the next 500 days.',
    'sync_once_a_day' => 'Everything was already sent in the last 24 hours. Channex allows one full send a day; changes keep going out on their own.',
    'refreshed' => 'The channel list was read again from Channex.',
    'unknown_ota' => 'That channel is not in this property\'s list. Read the list again and retry.',
    'ota_on' => 'The channel is switched on. It now receives availability and prices, and sends its bookings here.',
    'ota_off' => 'The channel is switched off. It stops receiving availability and prices.',
    'disconnected' => 'Disconnected. Nothing more is sent to Channex for this property; bookings Channex still sends are still taken in.',
    'retry_started' => 'Trying that booking again.',
    'nothing_to_retry' => 'There is nothing to retry: the booking is already in, or it is still being retried on its own.',
];
