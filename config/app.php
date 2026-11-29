<?php
/**
 * Application configuration
 */
$appUrl = rtrim(Env::get('APP_URL', 'http://localhost/tienda-publiprim/public'), '/');

return [
    'name'            => 'Publiprim',
    'env'             => Env::get('APP_ENV', 'production'),
    'debug'           => Env::bool('APP_DEBUG', false),
    'url'             => $appUrl,
    'timezone'        => 'America/Guatemala',
    'currency'        => 'GTQ',
    'currency_symbol' => 'Q',

    'uploads' => [
        'max_mb'    => Env::int('UPLOAD_MAX_MB', 40),
        'max_files' => Env::int('UPLOAD_MAX_FILES', 10),
        'allowed'   => ['pdf', 'ai', 'psd', 'eps', 'svg', 'png', 'jpg', 'jpeg', 'tif', 'tiff', 'cdr', 'zip'],
    ],

    'webhook' => [
        'url'     => Env::get('WEBHOOK_URL', ''),
        'secret'  => Env::get('WEBHOOK_SECRET', ''),
        'timeout' => Env::int('WEBHOOK_TIMEOUT', 3),
    ],
];
