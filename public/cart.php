<?php
$pageTitle = 'Carrito de Compras';
$currentPage = 'cart';
require_once __DIR__ . '/../config/bootstrap.php';

$cartObj  = cart();
$resolved = $cartObj->resolve();
if ($resolved['removed']) {
    flash('warning', 'Quitamos de tu carrito productos que ya no están disponibles: ' . implode(', ', $resolved['removed']) . '.');
}
$items    = $resolved['items'];
$subtotal = $cartObj->subtotal();
$count    = $cartObj->count();

require_once APP_PATH . '/views/partials/header.php';
require_once APP_PATH . '/views/partials/navbar.php';
?>

<!-- Breadcrumb -->
<section class="bg-light py-3">
    <div class="container">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/">Inicio</a></li>
                <li class="breadcrumb-item active">Carrito</li>
            </ol>
        </nav>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <h2 class="fw-bold mb-4"><i class="bi bi-cart3 me-2"></i>Tu Carrito</h2>

        <div class="row g-4 <?= $items ? '' : 'd-none' ?>" id="cart-content">
            <!-- Cart Items -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 50%;">Producto</th>
                                        <th class="text-center">Cantidad</th>
                                        <th class="text-end">Precio</th>
                                        <th class="text-end">Subtotal</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="cart-items-body">
                                    <?php foreach ($items as $item): $p = $item['product']; $c = $item['calc']; ?>
                                    <tr data-key="<?= e($item['key']) ?>">
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <?php $img = $p['images'][0]['path'] ?? null; ?>
                                                <div class="cart-item-img me-3 rounded d-flex align-items-center justify-content-center overflow-hidden">
                                                    <?php if ($img): ?>
                                                    <img src="<?= e(upload_url($img)) ?>" alt="" class="w-100 h-100 object-fit-cover">
                                                    <?php else: ?>
                                                    <i class="bi bi-image text-secondary"></i>
                                                    <?php endif; ?>
                                                </div>
                                                <div>
                                                    <h6 class="mb-1 fw-bold">
                                                        <a href="<?= e(url('product-detail.php', ['slug' => $p['slug']])) ?>" class="text-reset"><?= e($p['name']) ?></a>
                                                    </h6>
                                                    <?php if ($c['material']): ?>
                                                    <small class="text-muted d-block">Material: <?= e($c['material']['name']) ?></small>
                                                    <?php endif; ?>
                                                    <?php if ($c['width'] !== null): ?>
                                                    <small class="text-muted d-block">Medidas: <?= number_format($c['width'], 2) ?> × <?= number_format($c['height'], 2) ?> m</small>
                                                    <?php endif; ?>
                                                    <?php if ($c['finishes']): ?>
                                                    <small class="text-muted d-block">Acabados: <?= e(implode(', ', array_column($c['finishes'], 'name'))) ?></small>
                                                    <?php endif; ?>
                                                    <?php if ($item['notes'] !== ''): ?>
                                                    <small class="text-muted d-block fst-italic">“<?= e($item['notes']) ?>”</small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <div class="input-group input-group-sm justify-content-center flex-nowrap" style="max-width: 120px; margin: 0 auto;">
                                                <button class="btn btn-outline-secondary btn-qty-minus" type="button" aria-label="Menos">−</button>
                                                <input type="number" class="form-control text-center cart-qty" value="<?= (int) $c['quantity'] ?>" min="1" max="<?= Pricing::MAX_QTY ?>" aria-label="Cantidad">
                                                <button class="btn btn-outline-secondary btn-qty-plus" type="button" aria-label="Más">+</button>
                                            </div>
                                        </td>
                                        <td class="text-end text-nowrap line-unit"><?= e(money($c['unit_price'])) ?></td>
                                        <td class="text-end fw-bold text-nowrap line-total"><?= e(money($c['line_total'])) ?></td>
                                        <td class="text-end">
                                            <button class="btn btn-sm btn-outline-danger btn-remove-line" title="Eliminar" aria-label="Eliminar">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    <a href="products.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i>Seguir comprando
                    </a>
                </div>
            </div>

            <!-- Cart Summary -->
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="fw-bold mb-3">Resumen del Pedido</h5>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Subtotal (<span id="summary-count"><?= $count ?></span> items)</span>
                            <span id="summary-subtotal"><?= e(money($subtotal)) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Envío</span>
                            <span class="text-success">Se calcula en el checkout</span>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between mb-4">
                            <span class="fw-bold fs-5">Total</span>
                            <span class="fw-bold fs-5 text-primary" id="summary-total"><?= e(money($subtotal)) ?></span>
                        </div>
                        <?php if (store_open()): ?>
                        <a href="checkout.php" class="btn btn-primary btn-lg w-100">
                            <i class="bi bi-lock me-2"></i>Continuar con el pedido
                        </a>
                        <?php else: ?>
                        <div class="alert alert-warning mb-0 small">La tienda no está recibiendo pedidos en este momento.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty Cart State -->
        <div class="text-center py-5 <?= $items ? 'd-none' : '' ?>" id="empty-cart">
            <i class="bi bi-cart-x text-muted" style="font-size: 4rem;"></i>
            <h4 class="mt-3">Tu carrito está vacío</h4>
            <p class="text-muted">Agrega productos para comenzar tu pedido.</p>
            <a href="products.php" class="btn btn-primary">
                <i class="bi bi-grid me-1"></i>Ver Productos
            </a>
        </div>
    </div>
</section>

<?php require_once APP_PATH . '/views/partials/footer.php'; ?>
