<?php
/**
 * API del carrito (AJAX). Acciones: summary (GET), add, update, remove (POST).
 * POST requiere la cabecera X-CSRF-Token.
 */
require_once __DIR__ . '/../../config/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$cart = cart();

if ($method === 'GET') {
    json_response(['ok' => true, 'cart' => $cart->summary()]);
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}
$input = scrub_input($input);

if (!verify_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null))) {
    json_response(['ok' => false, 'error' => 'La sesión expiró. Recarga la página.'], 419);
}

try {
    switch ($input['action'] ?? '') {
        case 'add':
            if (!store_open()) {
                throw new PricingException('La tienda no está recibiendo pedidos en este momento.');
            }
            $cart->add(
                (int) ($input['product_id'] ?? 0),
                isset($input['material_id']) && $input['material_id'] !== '' ? (int) $input['material_id'] : null,
                $input['width'] ?? null,
                $input['height'] ?? null,
                is_array($input['finishes'] ?? null) ? $input['finishes'] : [],
                $input['quantity'] ?? 1,
                (string) ($input['notes'] ?? '')
            );
            break;

        case 'update':
            $cart->update((string) ($input['key'] ?? ''), $input['quantity'] ?? 1);
            break;

        case 'remove':
            $cart->remove((string) ($input['key'] ?? ''));
            break;

        default:
            json_response(['ok' => false, 'error' => 'Acción no válida'], 400);
    }
} catch (PricingException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage(), 'cart' => $cart->summary()], 422);
}

$lines = [];
foreach ($cart->items() as $item) {
    $lines[$item['key']] = [
        'unit_price'       => $item['calc']['unit_price'],
        'line_total'       => $item['calc']['line_total'],
        'unit_price_label' => money($item['calc']['unit_price']),
        'line_total_label' => money($item['calc']['line_total']),
        'quantity'         => $item['calc']['quantity'],
    ];
}

json_response(['ok' => true, 'cart' => $cart->summary(), 'lines' => $lines]);
