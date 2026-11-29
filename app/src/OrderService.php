<?php
/**
 * Creación de pedidos desde el checkout.
 */
final class OrderService
{
    public const STATUS = [
        'pending'   => ['Recibido',   'secondary'],
        'design'    => ['Diseño',     'info'],
        'printing'  => ['Impresión',  'primary'],
        'cutting'   => ['Corte',      'primary'],
        'finishing' => ['Acabado',    'primary'],
        'ready'     => ['Listo',      'success'],
        'delivered' => ['Entregado',  'success'],
        'cancelled' => ['Cancelado',  'danger'],
    ];

    public const PAYMENT_STATUS = [
        'pending'  => ['Pago pendiente', 'warning'],
        'paid'     => ['Pagado',         'success'],
        'failed'   => ['Pago fallido',   'danger'],
        'refunded' => ['Reembolsado',    'secondary'],
    ];

    public const PAYMENT_METHODS = [
        'transfer'  => ['Transferencia o depósito', 'bi-bank', 'Te mostraremos los datos bancarios al confirmar.'],
        'cash'      => ['Pago en tienda', 'bi-shop', 'Efectivo o tarjeta al recoger tu pedido.'],
        'card_link' => ['Tarjeta (enlace de pago)', 'bi-credit-card-2-front', 'Te enviaremos un enlace de pago seguro.'],
    ];

    public const DELIVERY_METHODS = [
        'pickup'   => 'Recoger en tienda',
        'delivery' => 'Envío a domicilio',
    ];

    private PDO $db;
    private Webhook $webhook;
    private array $uploadCfg;

    public function __construct(PDO $db, Webhook $webhook, array $uploadCfg)
    {
        $this->db = $db;
        $this->webhook = $webhook;
        $this->uploadCfg = $uploadCfg;
    }

    public static function shippingCost(string $deliveryMethod, float $subtotal): float
    {
        if ($deliveryMethod !== 'delivery') {
            return 0.0;
        }
        $freeFrom = (float) setting('shipping_free_from', '0');
        if ($freeFrom > 0 && $subtotal >= $freeFrom) {
            return 0.0;
        }
        return round((float) setting('shipping_flat_rate', '0'), 2);
    }

    /**
     * Validar datos del formulario. Devuelve [datosLimpios, errores].
     */
    public function validate(array $in): array
    {
        $in = scrub_input($in);
        $d = [
            'name'      => trim((string) ($in['name'] ?? '')),
            'email'     => mb_strtolower(trim((string) ($in['email'] ?? ''))),
            'phone'     => preg_replace('/[^\d+]/', '', (string) ($in['phone'] ?? '')),
            'nit'       => strtoupper(preg_replace('/[^0-9kK\-]/', '', (string) ($in['nit'] ?? ''))),
            'delivery'  => (string) ($in['delivery_method'] ?? 'pickup'),
            'address'   => trim((string) ($in['address'] ?? '')),
            'city'      => trim((string) ($in['city'] ?? '')),
            'reference' => trim((string) ($in['address_reference'] ?? '')),
            'notes'     => trim((string) ($in['notes'] ?? '')),
            'payment'   => (string) ($in['payment_method'] ?? ''),
        ];
        $errors = [];

        if (mb_strlen($d['name']) < 3 || mb_strlen($d['name']) > 150) {
            $errors['name'] = 'Ingresa tu nombre completo.';
        }
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['email']) > 190) {
            $errors['email'] = 'Ingresa un correo válido.';
        }
        if (strlen(preg_replace('/\D/', '', $d['phone'])) < 8 || strlen($d['phone']) > 20) {
            $errors['phone'] = 'Ingresa un teléfono válido (8 dígitos mínimo).';
        }
        if ($d['nit'] === '' || $d['nit'] === 'CF') {
            $d['nit'] = 'CF';
        } elseif (strlen($d['nit']) > 20) {
            $errors['nit'] = 'NIT inválido.';
        }
        if (!isset(self::DELIVERY_METHODS[$d['delivery']])) {
            $errors['delivery_method'] = 'Selecciona un método de entrega.';
        }
        if ($d['delivery'] === 'delivery') {
            if (mb_strlen($d['address']) < 8) {
                $errors['address'] = 'Ingresa la dirección completa.';
            }
            if (mb_strlen($d['city']) < 2) {
                $errors['city'] = 'Ingresa la ciudad o municipio.';
            }
        } else {
            $d['address'] = $d['city'] = $d['reference'] = '';
        }
        if (!isset(self::PAYMENT_METHODS[$d['payment']])) {
            $errors['payment_method'] = 'Selecciona un método de pago.';
        }
        if (empty($in['accept_terms'])) {
            $errors['accept_terms'] = 'Debes aceptar los términos para continuar.';
        }

        $d['address']   = mb_substr($d['address'], 0, 255);
        $d['city']      = mb_substr($d['city'], 0, 100);
        $d['reference'] = mb_substr($d['reference'], 0, 255);
        $d['notes']     = mb_substr($d['notes'], 0, 2000);

        return [$d, $errors];
    }

    /**
     * Normaliza $_FILES['files'] y valida. Devuelve [archivos, errores].
     */
    public function validateFiles(?array $files): array
    {
        $list = [];
        $errors = [];
        if (!$files || !isset($files['name']) || !is_array($files['name'])) {
            return [$list, $errors];
        }
        $maxBytes = $this->uploadCfg['max_mb'] * 1024 * 1024;
        foreach ($files['name'] as $i => $name) {
            $err = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $name = basename((string) $name);
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                $errors[] = "«{$name}» supera el tamaño máximo de {$this->uploadCfg['max_mb']} MB.";
                continue;
            }
            if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($files['tmp_name'][$i])) {
                $errors[] = "No se pudo subir «{$name}». Intenta de nuevo.";
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, $this->uploadCfg['allowed'], true)) {
                $errors[] = "«{$name}» no tiene un formato permitido.";
                continue;
            }
            $size = (int) $files['size'][$i];
            if ($size > $maxBytes) {
                $errors[] = "«{$name}» supera el tamaño máximo de {$this->uploadCfg['max_mb']} MB.";
                continue;
            }
            $list[] = [
                'name' => mb_substr($name, 0, 255),
                'tmp'  => $files['tmp_name'][$i],
                'ext'  => $ext,
                'size' => $size,
                'mime' => (new finfo(FILEINFO_MIME_TYPE))->file($files['tmp_name'][$i]) ?: null,
            ];
        }
        if (count($list) > $this->uploadCfg['max_files']) {
            $errors[] = "Puedes subir máximo {$this->uploadCfg['max_files']} archivos.";
        }
        return [$list, $errors];
    }

    /**
     * Crear el pedido. Lanza PricingException si el carrito cambió o está vacío.
     * @return array{id:int, order_number:string, public_token:string}
     */
    public function place(array $d, array $files, Cart $cart): array
    {
        $resolved = $cart->resolve();
        if ($resolved['removed']) {
            throw new PricingException('Algunos productos ya no están disponibles y se quitaron del carrito: ' . implode(', ', $resolved['removed']) . '. Revisa tu pedido.');
        }
        $items = $resolved['items'];
        if (!$items) {
            throw new PricingException('Tu carrito está vacío.');
        }

        $subtotal = round(array_sum(array_map(static fn($i) => $i['calc']['line_total'], $items)), 2);
        $shipping = self::shippingCost($d['delivery'], $subtotal);
        $total = round($subtotal + $shipping, 2);
        $token = bin2hex(random_bytes(16));
        $moved = [];

        $this->db->beginTransaction();
        try {
            // Cliente (por correo)
            // (sin ON DUPLICATE KEY ... VALUES(): obsoleto en MySQL 8.0.20+, el VPS usa MySQL 9)
            $find = $this->db->prepare('SELECT id FROM customers WHERE email = ? FOR UPDATE');
            $find->execute([$d['email']]);
            $customerId = (int) $find->fetchColumn();
            if ($customerId) {
                $this->db->prepare('UPDATE customers SET name = ?, phone = ?, nit = ? WHERE id = ?')
                    ->execute([$d['name'], $d['phone'], $d['nit'], $customerId]);
            } else {
                $this->db->prepare('INSERT INTO customers (name, email, phone, nit) VALUES (?, ?, ?, ?)')
                    ->execute([$d['name'], $d['email'], $d['phone'], $d['nit']]);
                $customerId = (int) $this->db->lastInsertId();
            }

            $this->db->prepare(
                'INSERT INTO orders (public_token, customer_id, customer_name, customer_email, customer_phone, customer_nit,
                                     delivery_method, address, city, address_reference, notes, payment_method,
                                     subtotal, shipping_cost, total, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $token, $customerId, $d['name'], $d['email'], $d['phone'], $d['nit'],
                $d['delivery'], $d['address'] ?: null, $d['city'] ?: null, $d['reference'] ?: null, $d['notes'] ?: null,
                $d['payment'], $subtotal, $shipping, $total, client_ip(),
            ]);
            $orderId = (int) $this->db->lastInsertId();
            $orderNumber = 'WEB-' . str_pad((string) $orderId, 5, '0', STR_PAD_LEFT);
            $this->db->prepare('UPDATE orders SET order_number = ? WHERE id = ?')->execute([$orderNumber, $orderId]);

            $itemStmt = $this->db->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, pricing_mode, material_id, material_name,
                                          width, height, billable_area, finishes, unit_price, quantity, line_total, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($items as $item) {
                $c = $item['calc'];
                $p = $item['product'];
                $itemStmt->execute([
                    $orderId, $p['id'], $p['name'], $p['pricing_mode'],
                    $c['material']['id'] ?? null, $c['material']['name'] ?? null,
                    $c['width'], $c['height'], $c['billable_area'],
                    $c['finishes'] ? json_encode($c['finishes'], JSON_UNESCAPED_UNICODE) : null,
                    $c['unit_price'], $c['quantity'], $c['line_total'], $item['notes'] ?: null,
                ]);
            }

            // Archivos de diseño (privados)
            if ($files) {
                $relDir = 'orders/' . date('Y/m') . '/' . $orderNumber;
                $absDir = PRIVATE_UPLOADS_PATH . '/' . $relDir;
                if (!is_dir($absDir) && !mkdir($absDir, 0775, true) && !is_dir($absDir)) {
                    throw new RuntimeException('No se pudo crear el directorio de archivos.');
                }
                $fileStmt = $this->db->prepare(
                    'INSERT INTO order_files (order_id, original_name, stored_path, mime_type, size_bytes) VALUES (?, ?, ?, ?, ?)'
                );
                foreach ($files as $f) {
                    $stored = bin2hex(random_bytes(8)) . '.' . $f['ext'];
                    if (!move_uploaded_file($f['tmp'], $absDir . '/' . $stored)) {
                        throw new RuntimeException('No se pudo guardar el archivo ' . $f['name']);
                    }
                    $moved[] = $absDir . '/' . $stored;
                    $fileStmt->execute([$orderId, $f['name'], $relDir . '/' . $stored, $f['mime'], $f['size']]);
                }
            }

            $this->db->prepare(
                "INSERT INTO order_status_history (order_id, status, payment_status, note, changed_by)
                 VALUES (?, 'pending', 'pending', 'Pedido creado en la tienda en línea', 'tienda')"
            )->execute([$orderId]);

            $outboxId = $this->webhook->enqueue('order.created', 'order', $orderId, $this->payload($orderId));

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            foreach ($moved as $path) {
                @unlink($path);
            }
            throw $e;
        }

        $cart->clear();

        // Intento inmediato; si falla queda en outbox para reintentos.
        try {
            $this->webhook->dispatch($outboxId);
        } catch (Throwable $e) {
            error_log('[tienda] dispatch inmediato falló: ' . $e->getMessage());
        }

        return ['id' => $orderId, 'order_number' => $orderNumber, 'public_token' => $token];
    }

    /** Payload completo del pedido para el webhook */
    public function payload(int $orderId): array
    {
        $order = $this->find($orderId);
        $items = $this->items($orderId);
        $files = $this->files($orderId);

        return [
            'order' => [
                'id'              => (int) $order['id'],
                'order_number'    => $order['order_number'],
                'status'          => $order['status'],
                'payment_status'  => $order['payment_status'],
                'payment_method'  => $order['payment_method'],
                'delivery_method' => $order['delivery_method'],
                'address'         => $order['address'],
                'city'            => $order['city'],
                'address_reference' => $order['address_reference'],
                'notes'           => $order['notes'],
                'subtotal'        => (float) $order['subtotal'],
                'shipping_cost'   => (float) $order['shipping_cost'],
                'total'           => (float) $order['total'],
                'currency'        => config('currency'),
                'tracking_url'    => url('order.php', ['t' => $order['public_token']]),
                'created_at'      => date('c', strtotime($order['created_at'])),
            ],
            'customer' => [
                'id'    => (int) $order['customer_id'],
                'name'  => $order['customer_name'],
                'email' => $order['customer_email'],
                'phone' => $order['customer_phone'],
                'nit'   => $order['customer_nit'],
            ],
            'items' => array_map(static fn($i) => [
                'product_id'    => $i['product_id'] === null ? null : (int) $i['product_id'],
                'product_name'  => $i['product_name'],
                'pricing_mode'  => $i['pricing_mode'],
                'material'      => $i['material_name'],
                'width'         => $i['width'] === null ? null : (float) $i['width'],
                'height'        => $i['height'] === null ? null : (float) $i['height'],
                'billable_area' => $i['billable_area'] === null ? null : (float) $i['billable_area'],
                'finishes'      => $i['finishes_list'],
                'unit_price'    => (float) $i['unit_price'],
                'quantity'      => (int) $i['quantity'],
                'line_total'    => (float) $i['line_total'],
                'notes'         => $i['notes'],
            ], $items),
            'files' => array_map(static fn($f) => [
                'id'            => (int) $f['id'],
                'original_name' => $f['original_name'],
                'stored_path'   => $f['stored_path'],
                'mime_type'     => $f['mime_type'],
                'size_bytes'    => (int) $f['size_bytes'],
            ], $files),
        ];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM orders WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function findByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM orders WHERE public_token = ?');
        $stmt->execute([$token]);
        return $stmt->fetch() ?: null;
    }

    public function items(int $orderId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
        $stmt->execute([$orderId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['finishes_list'] = $r['finishes'] ? (json_decode($r['finishes'], true) ?: []) : [];
        }
        return $rows;
    }

    public function files(int $orderId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM order_files WHERE order_id = ? ORDER BY id');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    public function history(int $orderId): array
    {
        $stmt = $this->db->prepare('SELECT status, payment_status, note, created_at FROM order_status_history WHERE order_id = ? ORDER BY created_at, id');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }
}
