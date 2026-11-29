<?php
/**
 * Application bootstrap
 */

// Base paths
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('CONFIG_PATH', BASE_PATH . '/config');
define('STORAGE_PATH', BASE_PATH . '/storage');
define('PUBLIC_PATH', BASE_PATH . '/public');
define('UPLOADS_PATH', PUBLIC_PATH . '/uploads');           // Imágenes públicas del catálogo
define('PRIVATE_UPLOADS_PATH', STORAGE_PATH . '/uploads');   // Archivos de clientes (no públicos)

// Autoload de clases en app/src
spl_autoload_register(static function (string $class): void {
    $file = APP_PATH . '/src/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

Env::load(BASE_PATH . '/.env');

// Load config
$appConfig = require CONFIG_PATH . '/app.php';
$dbConfig  = require CONFIG_PATH . '/database.php';

define('APP_NAME', $appConfig['name']);
define('APP_URL', $appConfig['url']);
define('UPLOADS_URL', APP_URL . '/uploads');
define('CURRENCY', $appConfig['currency_symbol']);
define('APP_DEBUG', $appConfig['debug']);

date_default_timezone_set($appConfig['timezone']);

ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

// Sesión (solo en web)
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('pp_store');
    session_start();
}

// Database connection (PDO)
try {
    $dsn = "mysql:host={$dbConfig['host']};port={$dbConfig['port']};dbname={$dbConfig['dbname']};charset={$dbConfig['charset']}";
    $pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    error_log('[tienda] DB connection failed: ' . $e->getMessage());
    http_response_code(503);
    die(APP_DEBUG ? 'Error de conexión: ' . $e->getMessage() : 'Error de conexión a la base de datos.');
}

require APP_PATH . '/src/helpers.php';

// Load company settings from DB
$settings = [];
try {
    $stmtSettings = $pdo->query('SELECT key_name, value FROM settings');
    while ($row = $stmtSettings->fetch()) {
        $settings[$row['key_name']] = $row['value'];
    }
} catch (PDOException $e) {
    // Settings table may not exist yet
}
