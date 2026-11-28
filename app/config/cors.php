<?php

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(
            ',',
            env('CORS_ALLOWED_ORIGINS')
                ?: 'https://crm.pigworldsmart.com,https://buyers.pigworldsmart.com',
        ),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Bearer-token API, not cookie/session based, so credentials are never needed cross-origin.
    'supports_credentials' => false,

];
