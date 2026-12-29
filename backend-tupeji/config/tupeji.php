<?php

return [
    'admin_token' => env('ADMIN_TOKEN', 'tupeji-admin-token'),
    'token_ttl_minutes' => (int) env('TOKEN_TTL_MINUTES', 1440),
    'default_password' => env('DEFAULT_USER_PASSWORD', 'Policia123'),
    'bot_api_secret' => env('BOT_API_SECRET', ''),
    'bot_rate_limit_per_minute' => (int) env('BOT_RATE_LIMIT_PER_MINUTE', 60),

    'pagination_per_page' => (int) env('PAGINATION_PER_PAGE', 10),
    'pagination_per_page_options' => array_values(array_unique(array_filter(
        array_map('intval', explode(',', (string) env('PAGINATION_PER_PAGE_OPTIONS', '10,20,50,100'))),
        fn (int $size): bool => $size > 0,
    ))),

    // Retardo de búsqueda automática e intervalo mínimo entre peticiones (ms).
    'search_debounce_ms' => max(0, (int) env('SEARCH_DEBOUNCE_MS', 350)),
    'search_min_interval_ms' => max(0, (int) env('SEARCH_MIN_INTERVAL_MS', 400)),
];
