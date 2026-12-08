<?php

// App\Support\Messaging\ChatFiles — the name a chat file is shown under when it came with no name of its own.

return [
    'attachment' => 'Attachment',
    // a limit below 1 MB is said in KB (ChatFiles::limitSentence); from 1 MB up each page says it in MB with its own
    // sentence. :kb is a whole number of kilobytes, :name a file's name
    'file_up_to_kb' => 'Each file can be up to :kb KB.',
    'file_unreadable_kb' => 'That file could not be read — files can be up to :kb KB. Choose it again.',
    'voice_up_to_kb' => 'A voice note can be up to :kb KB.',
    'file_over_kb' => ':name is over :kb KB.',
    'files_over_kb' => 'Together these files are over :kb KB — send fewer at a time.',
];
