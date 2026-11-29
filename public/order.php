<?php
/**
 * Confirmación y seguimiento de pedido (acceso por token secreto).
 */
$currentPage = 'order';
require_once __DIR__ . '/../config/bootstrap.php';

$service = orders();
$order = $service->findByToken(is_string($_GET['t'] ?? null) ? $_GET['t'] : '');
if (!$order) {
    not_found('Pedido no encontrado');
}
header('X-Robots-Tag: noindex');

$isNew   = !empty($_GET['nuevo']) && ($_SESSION['last_order_token'] ?? '') === $order['public_token'];
$items   = $service->items((int) $order['id']);
$files   = $service->files((int) $order['id']);
$history = $service->history((int) $order['id']);
[$statusLabel, $statusColor] = OrderService::STATUS[$order['status']] ?? [$order['status'], 'secondary'];
[$payLabel, $payColor]       = OrderService::PAYMENT_STATUS[$order['payment_status']] ?? [$order['payment_status'], 'secondary'];
$payMethod = OrderService::PAYMENT_METHODS[$order['payment_method']][0] ?? $order['payment_method'];
$waPhone = preg_replace('/\D/', '', setting('company_phone', '50233848226'));
$waText = rawurlencode('Hola, tengo una consulta sobre mi pedido ' . $order['order_number']);

// Línea de producción para el progreso visual
$flow = ['pending', 'design', 'printing', 'cutting', 'finishing', 'ready', 'delivered'];
$flowPos = array_search($order['status'], $flow, true);

$pageTitle = 'Pedido ' . $order['order_number'];
require_once APP_PATH . '/views/partials/header.php';
require_once APP_PATH . '/views/partials/navbar.php';
?>

<section class="py-5">
    <div class="container" style="max-width: 960px;">
        <?php if ($isNew): ?>
        <div class="text-center mb-5">
            <div class="order-success-icon mx-auto mb-3"><i class="bi bi-check-lg"></i></div>
            <h1 class="h2 fw-bold">¡Gracias, <?= e(explode(' ', $order['customer_name'])[0]) ?>! Recibimos tu pedido</h1>
            <p class="text-muted mb-1">Tu número de pedido es <strong class="text-dark"><?= e($order['order_number']) ?></strong>.</p>
            <p class="text-muted">Te contactaremos al <?= e($order['customer_phone']) ?> para confirmar los detalles.
                Guarda este enlace para consultar el estado de tu pedido.</p>
        </div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between flex-wrap gap-2 align-items-start">
                    <div>
                        <h2 class="h4 fw-bold mb-1">Pedido <?= e($order['order_number']) ?></h2>
                        <small class="text-muted">Realizado el <?= e(date('d/m/Y H:i', strtotime($order['created_at']))) ?></small>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <span class="badge bg-<?= e($statusColor) ?> fs-6"><?= e($statusLabel) ?></span>
                        <span class="badge bg-<?= e($payColor) ?> fs-6"><?= e($payLabel) ?></span>
                    </div>
                </div>

                <?php if ($flowPos !== false): ?>
                <div class="order-progress mt-4">
                    <?php foreach ($flow as $i => $st): ?>
                    <div class="order-progress-step <?= $i <= $flowPos ? 'done' : '' ?> <?= $i === $flowPos ? 'current' : '' ?>">
                        <span class="dot"></span>
                        <small><?= e(OrderService::STATUS[$st][0]) ?></small>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($order['payment_status'] === 'pending' && $order['status'] !== 'cancelled'): ?>
        <div class="card border-0 shadow-sm mb-4 border-start border-4 border-warning">
            <div class="card-body">
                <h5 class="fw-bold"><i class="bi bi-wallet2 me-2"></i>Pago: <?= e($payMethod) ?></h5>
                <?php if ($order['payment_method'] === 'transfer'): ?>
                <p class="mb-2">Realiza tu transferencia o depósito por <strong><?= e(money($order['total'])) ?></strong> a:</p>
                <pre class="bg-light p-3 rounded mb-2 bank-info"><?= e(setting('bank_transfer_info', 'Te enviaremos los datos bancarios por WhatsApp.')) ?></pre>
                <p class="small text-muted mb-0">Envía tu comprobante por WhatsApp indicando el número <strong><?= e($order['order_number']) ?></strong>.</p>
                <?php elseif ($order['payment_method'] === 'card_link'): ?>
                <p class="mb-0">Te enviaremos un enlace de pago seguro por WhatsApp o correo para pagar <strong><?= e(money($order['total'])) ?></strong> con tarjeta.</p>
                <?php else: ?>
                <p class="mb-0">Pagarás <strong><?= e(money($order['total'])) ?></strong> en nuestra tienda al recoger tu pedido.</p>
                <?php endif; ?>
                <a href="https://wa.me/<?= e($waPhone) ?>?text=<?= $waText ?>" target="_blank" rel="noopener" class="btn btn-success btn-sm mt-3">
                    <i class="bi bi-whatsapp me-1"></i>Escribir por WhatsApp
                </a>
            </div>
        </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Producto</th>
                                        <th class="text-center">Cant.</th>
                                        <th class="text-end">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($items as $it): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($it['product_name']) ?></strong>
                                            <?php
                                            $desc = array_filter([
                                                $it['material_name'],
                                                $it['width'] !== null ? number_format((float) $it['width'], 2) . ' × ' . number_format((float) $it['height'], 2) . ' m' : null,
                                                $it['finishes_list'] ? implode(', ', array_column($it['finishes_list'], 'name')) : null,
                                            ]);
                                            ?>
                                            <?php if ($desc): ?><br><small class="text-muted"><?= e(implode(' · ', $desc)) ?></small><?php endif; ?>
                                            <?php if ($it['notes']): ?><br><small class="text-muted fst-italic">“<?= e($it['notes']) ?>”</small><?php endif; ?>
                                        </td>
                                        <td class="text-center"><?= (int) $it['quantity'] ?></td>
                                        <td class="text-end text-nowrap"><?= e(money($it['line_total'])) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr><td colspan="2" class="text-end text-muted">Subtotal</td><td class="text-end text-nowrap"><?= e(money($order['subtotal'])) ?></td></tr>
                                    <tr><td colspan="2" class="text-end text-muted">Envío</td><td class="text-end text-nowrap"><?= e(money($order['shipping_cost'])) ?></td></tr>
                                    <tr><td colspan="2" class="text-end fw-bold">Total</td><td class="text-end fw-bold text-primary text-nowrap"><?= e(money($order['total'])) ?></td></tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">
                        <h6 class="fw-bold text-muted text-uppercase small">Entrega</h6>
                        <p class="mb-0"><?= e(OrderService::DELIVERY_METHODS[$order['delivery_method']] ?? '') ?></p>
                        <?php if ($order['delivery_method'] === 'delivery'): ?>
                        <small class="text-muted"><?= e($order['address']) ?>, <?= e($order['city']) ?></small>
                        <?php endif; ?>
                        <h6 class="fw-bold text-muted text-uppercase small mt-3">Archivos de diseño</h6>
                        <?php if ($files): ?>
                        <ul class="list-unstyled small mb-0">
                            <?php foreach ($files as $f): ?>
                            <li><i class="bi bi-file-earmark me-1"></i><?= e($f['original_name']) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php else: ?>
                        <small class="text-muted">Sin archivos. Puedes enviarlos por WhatsApp.</small>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($history): ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h6 class="fw-bold text-muted text-uppercase small">Historial</h6>
                        <ul class="list-unstyled small mb-0">
                            <?php foreach (array_reverse($history) as $h): ?>
                            <li class="mb-2">
                                <strong><?= e(OrderService::STATUS[$h['status']][0] ?? $h['status']) ?></strong>
                                <span class="text-muted">· <?= e(date('d/m/Y H:i', strtotime($h['created_at']))) ?></span>
                                <?php if ($h['note']): ?><br><span class="text-muted"><?= e($h['note']) ?></span><?php endif; ?>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="text-center mt-4">
            <a href="<?= e(url('products.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Seguir comprando</a>
        </div>
    </div>
</section>

<?php require_once APP_PATH . '/views/partials/footer.php'; ?>
