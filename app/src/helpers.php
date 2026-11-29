<?php
/**
 * Funciones auxiliares globales
 */

function db(): PDO
{
    global $pdo;
    return $pdo;
}

function config(string $key, $default = null)
{
    global $appConfig;
    $value = $appConfig;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

// --- CSRF ---
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// --- Salida / URLs ---
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = dirname(__DIR__, 2) . '/public/assets/' . $path;
    $ver = is_file($file) ? '?v=' . filemtime($file) : '';
    return APP_URL . '/assets/' . $path . $ver;
}

function upload_url(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return UPLOADS_URL . '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
}

function url(string $path = '', array $query = []): string
{
    $url = APP_URL . '/' . ltrim($path, '/');
    $query = array_filter($query, static fn($v) => $v !== null && $v !== '' && $v !== []);
    return $query ? $url . '?' . http_build_query($query) : $url;
}

function money($amount): string
{
    return CURRENCY . ' ' . number_format((float) $amount, 2, '.', ',');
}

function setting(string $key, string $default = ''): string
{
    global $settings;
    $value = $settings[$key] ?? '';
    return $value === '' ? $default : $value;
}

function production_label(int $hours): string
{
    return ($hours > 72 && $hours % 24 === 0) ? ($hours / 24) . ' días' : $hours . 'h';
}

// --- Respuestas ---
function redirect(string $to): void
{
    header('Location: ' . $to, true, 303);
    exit;
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function not_found(string $message = 'Página no encontrada'): void
{
    http_response_code(404);
    $pageTitle = $message;
    $currentPage = '';
    require APP_PATH . '/views/partials/header.php';
    require APP_PATH . '/views/partials/navbar.php';
    echo '<section class="py-5"><div class="container text-center py-5">'
        . '<i class="bi bi-emoji-frown text-muted" style="font-size:4rem"></i>'
        . '<h2 class="fw-bold mt-3">' . e($message) . '</h2>'
        . '<a href="' . e(url('products.php')) . '" class="btn btn-primary mt-3">Ver productos</a>'
        . '</div></section>';
    require APP_PATH . '/views/partials/footer.php';
    exit;
}

// --- Flash messages / old input ---
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function pull_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function old(string $key, string $default = ''): string
{
    global $oldInput;
    return isset($oldInput[$key]) && is_scalar($oldInput[$key]) ? (string) $oldInput[$key] : $default;
}

/** Reemplaza secuencias UTF-8 inválidas y quita caracteres de control en datos de formularios */
function scrub_input(array $input): array
{
    foreach ($input as $k => $v) {
        if (is_array($v)) {
            $input[$k] = scrub_input($v);
        } elseif (is_string($v)) {
            $v = mb_scrub($v, 'UTF-8');
            $input[$k] = preg_replace('/[^\P{C}\n\r\t]/u', '', $v) ?? '';
        }
    }
    return $input;
}

/** Valor de php.ini como "40M" / "1G" convertido a MB */
function ini_size_mb(string $key, int $default): int
{
    $v = trim((string) ini_get($key));
    if ($v === '' || $v === '0') {
        return $default;
    }
    $n = (float) $v;
    switch (strtoupper(substr($v, -1))) {
        case 'G': return (int) ($n * 1024);
        case 'M': return (int) $n;
        case 'K': return max(1, (int) ($n / 1024));
        default:  return max(1, (int) ($n / 1048576));
    }
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function catalog(): Catalog
{
    static $catalog = null;
    return $catalog ??= new Catalog(db());
}

function cart(): Cart
{
    static $cart = null;
    return $cart ??= new Cart(catalog());
}

function webhook(): Webhook
{
    static $webhook = null;
    return $webhook ??= new Webhook(db(), config('webhook'));
}

function orders(): OrderService
{
    static $orders = null;
    return $orders ??= new OrderService(db(), webhook(), config('uploads'));
}

function quotes(): QuoteService
{
    static $quotes = null;
    return $quotes ??= new QuoteService(db(), webhook());
}

function store_open(): bool
{
    return setting('store_open', '1') === '1';
}

/** Imagen o placeholder con el mismo estilo de la maqueta */
function product_image(?string $path, string $alt, string $placeholderClass, string $iconSize = '2.5rem'): string
{
    $src = upload_url($path);
    if ($src) {
        return '<div class="' . e($placeholderClass) . ' product-img-wrap"><img src="' . e($src) . '" alt="' . e($alt) . '" loading="lazy"></div>';
    }
    return '<div class="' . e($placeholderClass) . ' d-flex align-items-center justify-content-center">'
        . '<i class="bi bi-image text-secondary" style="font-size: ' . e($iconSize) . ';"></i></div>';
}
