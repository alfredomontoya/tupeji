<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ruat' => [
        'base_url' => env('RUAT_BASE_URL', 'https://policia.ruat.gob.bo'),
        'search_path' => env('RUAT_SEARCH_PATH', '/PoliciaWeb/Comun/BuscarVehiculo/buscar.do'),
        'session_cookie' => env('RUAT_SESSION_COOKIE'),
        'extra_cookies' => env('RUAT_EXTRA_COOKIES'),
        'timeout' => (int) env('RUAT_TIMEOUT', 15),
        'session_ttl_minutes' => (int) env('RUAT_SESSION_TTL_MINUTES', 50),
    ],

    'bsisa' => [
        'base_url' => env('BSISA_BASE_URL', 'https://hydro.anh.gob.bo'),
        'login_path' => env('BSISA_LOGIN_PATH', '/ConsultasInterinstitucionales/Sitio/Persona/wfAutenticacion.aspx'),
        'principal_path' => env('BSISA_PRINCIPAL_PATH', '/ConsultasInterinstitucionales/Sitio/wfPrincipal.aspx'),
        'search_path' => env('BSISA_SEARCH_PATH', '/ConsultasInterinstitucionales/Sitio/Listados/wfConsultaMotorizados.aspx'),
        'consumption_path' => env('BSISA_CONSUMPTION_PATH', '/ConsultasInterinstitucionales/Sitio/Listados/wfHistorialConsumoMotorizados.aspx'),
        'image_path' => env('BSISA_IMAGE_PATH', '/ConsultasInterinstitucionales/Sitio/Listados/wfVerImagen.aspx'),
        'departamento' => env('BSISA_DEPARTAMENTO', 'LA PAZ'),
        'timeout' => (int) env('BSISA_TIMEOUT', 25),
        'session_ttl_minutes' => (int) env('BSISA_SESSION_TTL_MINUTES', 30),
        'max_file_bytes' => (int) env('BSISA_MAX_FILE_BYTES', 20971520),
        'max_files_per_row' => (int) env('BSISA_MAX_FILES_PER_ROW', 10),
    ],

    'diprove' => [
        'url' => env('DIPROVE_URL', 'https://n442.fmphost.com/fmi/webd/#DENUNCIAS-GRAL%20bolivia'),
        'adapter_path' => env('DIPROVE_ADAPTER_PATH', base_path('diprove-adapter/search.mjs')),
        'node_bin' => env('DIPROVE_NODE_BIN', 'node'),
        'timeout' => (int) env('DIPROVE_TIMEOUT', 180),
    ],

    'bot_cache' => [
        'ruat_hours' => (int) env('BOT_CACHE_RUAT_HOURS', 12),
        'bsisa_hours' => (int) env('BOT_CACHE_BSISA_HOURS', 24),
        'diprove_hours' => (int) env('BOT_CACHE_DIPROVE_HOURS', 24),
        'consumo_hours' => (int) env('BOT_CACHE_CONSUMO_HOURS', 24),
        'negative_hours' => (int) env('BOT_CACHE_NEGATIVE_HOURS', 2),
    ],

];
