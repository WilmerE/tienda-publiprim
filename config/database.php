<?php
/**
 * Database configuration (valores desde .env)
 */
return [
    'host'    => Env::get('DB_HOST', 'localhost'),
    'port'    => Env::int('DB_PORT', 3306),
    'dbname'  => Env::get('DB_DATABASE', 'publiprim_store'),
    'user'    => Env::get('DB_USERNAME', 'root'),
    'pass'    => Env::get('DB_PASSWORD', ''),
    'charset' => 'utf8mb4',
];
