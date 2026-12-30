<?php

return [
    // Email invitations are off until the owner approves sending them. Activation codes work without any email.
    'invite_email' => (bool) env('PORTAL_INVITE_EMAIL', false),

    'invite_email_days' => 7,
    'invite_code_hours' => 72,
    'max_code_attempts' => 5,
];
