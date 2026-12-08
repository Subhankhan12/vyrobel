<?php

// app/Http/Controllers/PushDeviceController.php — switching push on or off for a browser, and the test push.

return [
    'not_set_up' => 'Push isn’t set up on this site yet.',
    'refused_endpoint' => 'Push was not switched on: this browser’s push address is not one of the browser push services.',
    'refused_keys' => 'Push was not switched on: the browser’s keys could not be read.',
    'refused_encoding' => 'Push was not switched on: this browser uses an encryption this site does not send.',
    'refused_too_many' => 'Push is already on for :count devices. Remove one below first.',
    'refused_other' => 'Push was not switched on.',
    'test_title' => 'Vyrobel test notification',
    'test_body' => 'Push notifications work on this device.',
    'device_removed' => 'That device no longer gets push notifications.',
];
