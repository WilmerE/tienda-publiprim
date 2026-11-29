<?php
$pageTitle = 'Checkout';
$currentPage = 'checkout';
require_once __DIR__ . '/../config/bootstrap.php';

$cartObj = cart();
if (!store_open()) {
    flash('warning', 'La tienda no está recibiendo pedidos en este momento.');
    redirect(url('cart.php'));
}
if ($cartObj->isEmpty()) {
    redirect(url('cart.php'));
}

$errors = [];
$oldInput = [];
$maxMb = (int) config('uploads.max_mb');
$maxMb = min($maxMb, ini_size_mb('upload_max_filesize', $maxMb), ini_size_mb('post_max_size', $maxMb));

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $oldInput = $_POST;

    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errors['files'] = "Los archivos superan el límite total permitido ({$maxMb} MB). Envía archivos más livianos o compártelos por enlace en las indicaciones.";
    } elseif (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors['form'] = 'Tu sesión expiró. Revisa los datos y vuelve a enviar.';
    } elseif (!empty($_POST['website'])) {
        $errors['form'] = 'No se pudo procesar el pedido.';   // honeypot anti-bots
    } else {
        $service = orders();
        [$data, $errors] = $service->validate($_POST);
        [$files, $fileErrors] = $service->validateFiles($_FILES['files'] ?? null);
        if ($fileErrors) {
            $errors['files'] = implode(' ', $fileErrors);
        }

        if (!$errors) {
            try {
                $order = $service->place($data, $files, $cartObj);
                $_SESSION['last_order_token'] = $order['public_token'];
                redirect(url('order.php', ['t' => $order['public_token'], 'nuevo' => 1]));
            } catch (PricingException $e) {
                flash('warning', $e->getMessage());
                redirect(url('cart.php'));
            } catch (Throwable $e) {
                error_log('[tienda] Error al crear pedido: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
                $errors['form'] = 'Ocurrió un error al registrar tu pedido. Intenta de nuevo o contáctanos por WhatsApp.';
            }
        }
    }
    if ($errors && !empty($_FILES['files']['name'][0])) {
        $errors['files_reselect'] = 'Por seguridad debes seleccionar tus archivos nuevamente.';
    }
}

$items      = $cartObj->items();
$subtotal   = $cartObj->subtotal();
$deliveryCost = OrderService::shippingCost('delivery', $subtotal);
$selectedDelivery = old('delivery_method', 'pickup');
$selectedPayment  = old('payment_method', 'transfer');
$shipping   = $selectedDelivery === 'delivery' ? $deliveryCost : 0.0;

$err = static fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
$errMsg = static fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';

require_once APP_PATH . '/views/partials/header.php';
require_once APP_PATH . '/views/partials/navbar.php';
?>

<!-- Breadcrumb -->
<section class="bg-light py-3">
    <div class="container">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/">Inicio</a></li>
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/cart.php">Carrito</a></li>
                <li class="breadcrumb-item active">Checkout</li>
            </ol>
        </nav>
    </div>
</section>

<!-- Checkout Steps -->
<section class="py-4">
    <div class="container">
        <div class="d-flex justify-content-center mb-2">
            <div class="checkout-steps d-flex align-items-center gap-3">
                <div class="step active">
                    <span class="step-number">1</span>
                    <span class="step-label">Datos y entrega</span>
                </div>
                <div class="step-line"></div>
                <div class="step active">
                    <span class="step-number">2</span>
                    <span class="step-label">Archivos</span>
                </div>
                <div class="step-line"></div>
                <div class="step active">
                    <span class="step-number">3</span>
                    <span class="step-label">Pago</span>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="pb-5">
    <div class="container">
        <?php if (isset($errors['form'])): ?>
        <div class="alert alert-danger"><?= e($errors['form']) ?></div>
        <?php elseif ($errors): ?>
        <div class="alert alert-danger">Revisa los campos marcados para continuar.</div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" action="<?= e(url('checkout.php')) ?>" id="checkout-form" novalidate>
            <?= csrf_field() ?>
            <div class="d-none" aria-hidden="true">
                <label>No llenar <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <div class="row g-4">
                <!-- Checkout Form -->
                <div class="col-lg-7">
                    <!-- Contact -->
                    <div class="card border-0 shadow-sm mb-4">
                        <div class="card-body">
                            <h5 class="fw-bold mb-3"><i class="bi bi-person me-2"></i>Tus Datos</h5>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label" for="f-name">Nombre completo *</label>
                                    <input type="text" class="form-control<?= $err('name') ?>" id="f-name" name="name" value="<?= e(old('name')) ?>" maxlength="150" autocomplete="name" required>
                                    <?= $errMsg('name') ?>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="f-email">Correo electrónico *</label>
                                    <input type="email" class="form-control<?= $err('email') ?>" id="f-email" name="email" value="<?= e(old('email')) ?>" maxlength="190" autocomplete="email" required>
                                    <?= $errMsg('email') ?>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="f-phone">Teléfono / WhatsApp *</label>
                                    <input type="tel" class="form-control<?= $err('phone') ?>" id="f-phone" name="phone" value="<?= e(old('phone')) ?>" maxlength="20" autocomplete="tel" placeholder="5555 5555" required>
                                    <?= $errMsg('phone') ?>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="f-nit">NIT <span class="text-muted small">(vacío = CF)</span></label>
                                    <input type="text" class="form-control<?= $err('nit') ?>" id="f-nit" name="nit" value="<?= e(old('nit')) ?>" maxlength="20" placeholder="CF">
                                    <?= $errMsg('nit') ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Delivery -->
                    <div class="card border-0 shadow-sm mb-4" id="step-address">
                        <div class="card-body">
                            <h5 class="fw-bold mb-3"><i class="bi bi-geo-alt me-2"></i>Entrega</h5>
                            <div class="row g-3 mb-3">
                                <?php foreach (OrderService::DELIVERY_METHODS as $value => $label): ?>
                                <div class="col-md-6">
                                    <div class="form-check payment-option p-3 border rounded h-100">
                                        <input class="form-check-input d-none delivery-radio" type="radio" name="delivery_method" id="del-<?= $value ?>" value="<?= $value ?>"
                                               data-cost="<?= $value === 'delivery' ? $deliveryCost : 0 ?>" <?= $selectedDelivery === $value ? 'checked' : '' ?>>
                                        <label class="form-check-label d-block cursor-pointer" for="del-<?= $value ?>">
                                            <i class="bi <?= $value === 'pickup' ? 'bi-shop' : 'bi-truck' ?> fs-4 text-primary me-2"></i>
                                            <strong><?= e($label) ?></strong>
                                            <small class="d-block text-muted">
                                                <?= $value === 'pickup' ? 'Sin costo · ' . e(setting('company_address', '')) : ($deliveryCost > 0 ? e(money($deliveryCost)) : 'Gratis') ?>
                                            </small>
                                        </label>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?= $errMsg('delivery_method') ?>
                            <div id="address-fields" class="<?= $selectedDelivery === 'delivery' ? '' : 'd-none' ?>">
                                <div class="mb-3">
                                    <label class="form-label" for="f-address">Dirección completa *</label>
                                    <textarea class="form-control<?= $err('address') ?>" id="f-address" name="address" rows="2" maxlength="255" placeholder="Calle, número, zona, colonia..."><?= e(old('address')) ?></textarea>
                                    <?= $errMsg('address') ?>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="f-city">Ciudad / Municipio *</label>
                                        <input type="text" class="form-control<?= $err('city') ?>" id="f-city" name="city" value="<?= e(old('city')) ?>" maxlength="100" placeholder="Ciudad de Guatemala">
                                        <?= $errMsg('city') ?>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="f-ref">Referencia</label>
                                        <input type="text" class="form-control" id="f-ref" name="address_reference" value="<?= e(old('address_reference')) ?>" maxlength="255" placeholder="Cerca de...">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Design Files -->
                    <div class="card border-0 shadow-sm mb-4" id="step-files">
                        <div class="card-body">
                            <h5 class="fw-bold mb-3"><i class="bi bi-cloud-upload me-2"></i>Archivos de Diseño</h5>
                            <p class="text-muted small">
                                Sube tus archivos en PDF, AI, PSD, EPS, CDR, PNG o JPG en alta resolución (300 dpi mínimo).
                                Si aún no los tienes, puedes enviarlos después por WhatsApp o correo.
                            </p>
                            <label class="upload-zone rounded border-2 border-dashed p-5 text-center mb-3 d-block cursor-pointer" id="upload-zone">
                                <i class="bi bi-cloud-arrow-up fs-1 text-muted"></i>
                                <p class="mt-2 mb-1">Arrastra tus archivos aquí o</p>
                                <span class="btn btn-outline-primary btn-sm">Seleccionar archivos</span>
                                <input type="file" class="d-none" name="files[]" id="input-files" multiple
                                       accept=".<?= e(implode(',.', config('uploads.allowed'))) ?>"
                                       data-max-mb="<?= $maxMb ?>" data-max-files="<?= (int) config('uploads.max_files') ?>">
                                <p class="text-muted small mt-2 mb-0">Máx. <?= $maxMb ?> MB en total · hasta <?= (int) config('uploads.max_files') ?> archivos</p>
                            </label>
                            <?= $errMsg('files') ?>
                            <?= $errMsg('files_reselect') ?>
                            <div id="uploaded-files"></div>
                            <div class="mt-3">
                                <label class="form-label" for="f-notes">Comentarios del pedido</label>
                                <textarea class="form-control" id="f-notes" name="notes" rows="3" maxlength="2000" placeholder="Fecha que lo necesitas, enlace a tus archivos (Drive, WeTransfer), indicaciones..."><?= e(old('notes')) ?></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Payment -->
                    <div class="card border-0 shadow-sm" id="step-payment">
                        <div class="card-body">
                            <h5 class="fw-bold mb-3"><i class="bi bi-credit-card me-2"></i>Método de Pago</h5>
                            <div class="row g-3">
                                <?php foreach (OrderService::PAYMENT_METHODS as $value => [$label, $icon, $hint]): ?>
                                <div class="col-md-4">
                                    <div class="form-check payment-option p-3 border rounded text-center h-100">
                                        <input class="form-check-input d-none" type="radio" name="payment_method" id="pay-<?= $value ?>" value="<?= $value ?>" <?= $selectedPayment === $value ? 'checked' : '' ?>>
                                        <label class="form-check-label d-block cursor-pointer" for="pay-<?= $value ?>">
                                            <i class="bi <?= $icon ?> fs-3 text-primary d-block mb-1"></i>
                                            <small class="fw-bold d-block"><?= e($label) ?></small>
                                            <small class="text-muted"><?= e($hint) ?></small>
                                        </label>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?= $errMsg('payment_method') ?>
                            <p class="small text-muted mt-3 mb-0">
                                <i class="bi bi-info-circle me-1"></i>
                                La producción inicia cuando confirmamos tu pago y aprobamos contigo el diseño final.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Order Summary -->
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm sticky-top" style="top: 140px;">
                        <div class="card-body">
                            <h5 class="fw-bold mb-3">Resumen del Pedido</h5>

                            <?php foreach ($items as $item): ?>
                            <div class="checkout-item d-flex justify-content-between align-items-start mb-3 gap-2">
                                <div>
                                    <h6 class="mb-0 fw-bold"><?= e($item['product']['name']) ?></h6>
                                    <small class="text-muted"><?= e(Cart::describe($item)) ?> · ×<?= (int) $item['calc']['quantity'] ?></small>
                                </div>
                                <span class="fw-bold text-nowrap"><?= e(money($item['calc']['line_total'])) ?></span>
                            </div>
                            <?php endforeach; ?>

                            <hr>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Subtotal</span>
                                <span><?= e(money($subtotal)) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Envío</span>
                                <span id="checkout-shipping"><?= e(money($shipping)) ?></span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between mb-4">
                                <span class="fw-bold fs-5">Total</span>
                                <span class="fw-bold fs-5 text-primary" id="checkout-total" data-subtotal="<?= $subtotal ?>"><?= e(money($subtotal + $shipping)) ?></span>
                            </div>

                            <div class="form-check mb-3">
                                <input class="form-check-input<?= $err('accept_terms') ?>" type="checkbox" id="f-terms" name="accept_terms" value="1" <?= old('accept_terms') ? 'checked' : '' ?> required>
                                <label class="form-check-label small" for="f-terms">
                                    Acepto los <a href="<?= e(url('terms.php')) ?>" target="_blank">términos y condiciones</a> y la política de privacidad.
                                </label>
                                <?= $errMsg('accept_terms') ?>
                            </div>

                            <button type="submit" class="btn btn-primary btn-lg w-100" id="btn-place-order">
                                <i class="bi bi-check2-circle me-2"></i>Confirmar Pedido
                            </button>

                            <div class="text-center mt-3">
                                <small class="text-muted">
                                    <i class="bi bi-shield-check me-1"></i>Nunca te pediremos datos de tarjeta en este sitio.
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</section>

<?php require_once APP_PATH . '/views/partials/footer.php'; ?>
