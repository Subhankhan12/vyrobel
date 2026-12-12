<?php

// 2026-12-12 — DEC-5 "C": the warning an abandoned signup gets before the automatic clean-up deletes it.

return [
    'subject' => 'Your Vyrobel workspace will be deleted on :date',
    'eyebrow' => 'Unused workspace',
    'heading' => 'Keep your workspace?',
    'greeting' => 'Hello :name,',
    'body' => 'Your Vyrobel workspace “:workspace” was created more than 30 days ago, but no email address was confirmed and nobody has signed in. We delete unused workspaces so that no data is kept without a reason.',
    'deadline' => 'It will be deleted, with everything in it, on',
    'keep' => 'To keep it, just sign in before then — nothing else is needed.',
    'button' => 'Sign in to keep it',
    'nothing' => 'If you do not need it, do nothing. This is the only email you will get about it.',
];
