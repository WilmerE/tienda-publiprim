<?php
$currentPage = 'products';
require_once __DIR__ . '/../config/bootstrap.php';

$slug = is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '';
$product = $slug !== '' ? catalog()->findBySlug($slug) : null;
if (!$product) {
    not_found('Producto no encontrado');
}

$isArea = $product['pricing_mode'] === 'area';
$purchasable = store_open() && (!$isArea || $product['materials']);
$related = catalog()->relatedProducts((int) $product['category_id'], (int) $product['id'], 4);
$defaultMaterial = $product['materials'] ? array_key_first($product['materials']) : null;
$finishTypeLabel = ['unit' => 'c/u', 'm2' => '/m²', 'linear_m' => '/m lineal'];

$pageTitle = $product['name'];
$metaDescription = $product['short_description'] ?: mb_substr(strip_tags((string) $product['description']), 0, 160);

require_once APP_PATH . '/views/partials/header.php';
require_once APP_PATH . '/views/partials/navbar.php';
?>

<!-- Breadcrumb -->
<section class="bg-light py-3">
    <div class="container">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/">Inicio</a></li>
                <li class="breadcrumb-item"><a href="<?= e(url('products.php', ['category' => $product['category_slug']])) ?>"><?= e($product['category_name']) ?></a></li>
                <li class="breadcrumb-item active"><?= e($product['name']) ?></li>
            </ol>
        </nav>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row g-5">
            <!-- Product Images -->
            <div class="col-lg-6">
                <?php if ($product['images']): ?>
                <div class="product-detail-gallery">
                    <img src="<?= e(upload_url($product['images'][0]['path'])) ?>" alt="<?= e($product['images'][0]['alt_text'] ?: $product['name']) ?>" class="product-detail-main rounded shadow-sm" id="main-image">
                    <?php if (count($product['images']) > 1): ?>
                    <div class="d-flex gap-2 mt-3 flex-wrap">
                        <?php foreach ($product['images'] as $i => $img): ?>
                        <button type="button" class="product-thumb rounded <?= $i === 0 ? 'active' : '' ?>" data-src="<?= e(upload_url($img['path'])) ?>" aria-label="Ver imagen <?= $i + 1 ?>">
                            <img src="<?= e(upload_url($img['path'])) ?>" alt="">
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <div class="product-detail-img-placeholder d-flex align-items-center justify-content-center rounded shadow-sm">
                    <i class="bi bi-image text-secondary" style="font-size: 5rem;"></i>
                </div>
                <?php endif; ?>
            </div>

            <!-- Product Info -->
            <div class="col-lg-6">
                <span class="badge bg-secondary mb-2"><?= e($product['category_name']) ?></span>
                <h1 class="h2 fw-bold"><?= e($product['name']) ?></h1>
                <p class="text-muted"><?= nl2br(e($product['description'] ?: $product['short_description'])) ?></p>

                <div class="d-flex align-items-center gap-3 mb-4 flex-wrap">
                    <span class="fs-3 fw-bold text-primary">
                        <?php if ($isArea && $product['materials']): ?>
                            Desde <?= e(money(min(array_column($product['materials'], 'price_per_m2')))) ?><small class="fs-6">/m²</small>
                            <?php if ($product['base_price'] > 0): ?><small class="fs-6 text-muted fw-normal d-block">+ <?= e(money($product['base_price'])) ?> cargo base</small><?php endif; ?>
                        <?php else: ?>
                            <?= e(money($product['base_price'] + ($product['materials'] ? min(array_column($product['materials'], 'unit_surcharge')) : 0))) ?>
                        <?php endif; ?>
                    </span>
                    <span class="badge bg-success"><i class="bi bi-clock me-1"></i>Producción: <?= e(production_label($product['production_hours'])) ?></span>
                </div>

                <hr>

                <?php if (!$purchasable): ?>
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-1"></i>
                    Este producto no está disponible para compra en línea en este momento.
                    <a href="<?= e(url('about.php', ['product' => $product['id']])) ?>#cotizar" class="alert-link">Solicita una cotización</a>.
                </div>
                <?php else: ?>
                <form id="product-config" novalidate>
                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">

                    <?php if ($product['materials']): ?>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="select-material">Material</label>
                        <select class="form-select" id="select-material" name="material_id" required>
                            <?php foreach ($product['materials'] as $m): ?>
                            <option value="<?= (int) $m['id'] ?>" <?= $m['id'] == $defaultMaterial ? 'selected' : '' ?>>
                                <?= e($m['name']) ?>
                                <?php if ($isArea): ?> — <?= e(money($m['price_per_m2'])) ?>/m²<?php endif; ?>
                                <?php if ($m['unit_surcharge'] > 0): ?> (+<?= e(money($m['unit_surcharge'])) ?>)<?php endif; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <?php if ($isArea): ?>
                    <div class="row g-3 mb-1">
                        <div class="col-6">
                            <label class="form-label fw-bold" for="input-width">Ancho (m)</label>
                            <input type="number" class="form-control" id="input-width" name="width" placeholder="Ej: 1.00" step="0.01"
                                   min="<?= e((string) ($product['min_width'] ?? 0.1)) ?>" max="<?= e((string) ($product['max_width'] ?? 50)) ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold" for="input-height">Alto (m)</label>
                            <input type="number" class="form-control" id="input-height" name="height" placeholder="Ej: 2.00" step="0.01"
                                   min="<?= e((string) ($product['min_height'] ?? 0.1)) ?>" max="<?= e((string) ($product['max_height'] ?? 50)) ?>" required>
                        </div>
                    </div>
                    <p class="small text-muted mb-3">
                        Ancho <?= number_format($product['min_width'] ?? 0.1, 2) ?>–<?= number_format($product['max_width'] ?? 50, 2) ?> m ·
                        Alto <?= number_format($product['min_height'] ?? 0.1, 2) ?>–<?= number_format($product['max_height'] ?? 50, 2) ?> m
                        <?php if ($product['min_area'] > 0): ?> · Mínimo facturable <?= rtrim(rtrim(number_format($product['min_area'], 3), '0'), '.') ?> m²<?php endif; ?>
                    </p>
                    <?php endif; ?>

                    <?php if ($product['finishes']): ?>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Acabados</label>
                        <?php foreach ($product['finishes'] as $f): ?>
                        <div class="form-check">
                            <input class="form-check-input finish-check" type="checkbox" id="finish-<?= (int) $f['id'] ?>" name="finishes[]" value="<?= (int) $f['id'] ?>">
                            <label class="form-check-label" for="finish-<?= (int) $f['id'] ?>">
                                <?= e($f['name']) ?> (+<?= e(money($f['price'])) ?> <?= $isArea ? $finishTypeLabel[$f['price_type']] : 'c/u' ?>)
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label fw-bold" for="input-quantity">Cantidad</label>
                        <div class="input-group" style="max-width: 160px;">
                            <button class="btn btn-outline-secondary" type="button" id="btn-qty-minus" aria-label="Menos">−</button>
                            <input type="number" class="form-control text-center" id="input-quantity" name="quantity" value="1" min="1" max="<?= Pricing::MAX_QTY ?>">
                            <button class="btn btn-outline-secondary" type="button" id="btn-qty-plus" aria-label="Más">+</button>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-bold" for="input-notes">Indicaciones <span class="text-muted fw-normal small">(opcional)</span></label>
                        <textarea class="form-control" id="input-notes" name="notes" rows="2" maxlength="500" placeholder="Ej: texto, colores, orientación..."></textarea>
                    </div>

                    <!-- Price Summary -->
                    <div class="bg-light rounded p-3 mb-3">
                        <?php if ($isArea): ?>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Área facturable:</span>
                            <span id="summary-area">—</span>
                        </div>
                        <?php endif; ?>
                        <?php if ($product['base_price'] > 0): ?>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted"><?= $isArea ? 'Cargo base:' : 'Precio base:' ?></span>
                            <span><?= e(money($product['base_price'])) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($product['materials']): ?>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Material:</span>
                            <span id="price-material"><?= e(money(0)) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($product['finishes']): ?>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Acabados:</span>
                            <span id="price-finishes"><?= e(money(0)) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Precio unitario × cantidad:</span>
                            <span><span id="price-unit"><?= e(money(0)) ?></span> × <span id="summary-qty">1</span></span>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between fw-bold fs-5">
                            <span>Total estimado:</span>
                            <span class="text-primary" id="price-total">—</span>
                        </div>
                    </div>

                    <div class="alert alert-danger d-none py-2" id="config-error" role="alert"></div>

                    <button type="submit" class="btn btn-primary btn-lg w-100" id="btn-add-cart">
                        <i class="bi bi-cart-plus me-2"></i>Agregar al Carrito
                    </button>
                    <p class="text-center small text-muted mt-2 mb-0">Podrás subir tus archivos de diseño al finalizar el pedido.</p>
                </form>
                <script type="application/json" id="pricing-config"><?= json_encode(Pricing::clientConfig($product), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php if ($related): ?>
<section class="py-5 bg-light">
    <div class="container">
        <h3 class="fw-bold mb-4">También te puede interesar</h3>
        <div class="row g-4">
            <?php foreach ($related as $rp): ?>
            <div class="col-md-6 col-lg-3">
                <div class="card product-card border-0 shadow-sm h-100">
                    <?= product_image($rp['image_path'], $rp['name'], 'product-img-placeholder') ?>
                    <div class="card-body d-flex flex-column">
                        <h6 class="card-title fw-bold"><?= e($rp['name']) ?></h6>
                        <p class="text-muted small flex-grow-1"><?= e($rp['short_description']) ?></p>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-primary"><?= e(Catalog::priceLabel($rp)) ?></span>
                            <a href="<?= e(url('product-detail.php', ['slug' => $rp['slug']])) ?>" class="btn btn-sm btn-outline-primary rounded-pill">Ver más</a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php require_once APP_PATH . '/views/partials/footer.php'; ?>
