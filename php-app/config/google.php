<?php

return [
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
    'state_ttl_seconds' => (int) env('GOOGLE_OAUTH_STATE_TTL', 600),
    'scopes' => [
        'openid',
        'email',
        // Restricted scope: required to read body text and attachments after approval.
        'https://www.googleapis.com/auth/gmail.readonly',
    ],
];
