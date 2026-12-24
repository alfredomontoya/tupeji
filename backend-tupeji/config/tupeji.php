<?php

return [
    'admin_token' => env('ADMIN_TOKEN', 'tupeji-admin-token'),
    'token_ttl_minutes' => (int) env('TOKEN_TTL_MINUTES', 1440),
    'default_password' => env('DEFAULT_USER_PASSWORD', 'Policia123'),
    'bot_api_secret' => env('BOT_API_SECRET', ''),
    'bot_rate_limit_per_minute' => (int) env('BOT_RATE_LIMIT_PER_MINUTE', 60),
];
