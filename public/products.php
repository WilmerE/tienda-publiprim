<?php
$pageTitle = 'Productos';
$currentPage = 'products';
require_once __DIR__ . '/../config/bootstrap.php';

// --- Filtros desde la URL ---
$str = static fn($k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$selectedCats = [];
foreach ((array) ($_GET['categories'] ?? []) as $c) {
    if (is_string($c) && $c !== '') {
        $selectedCats[] = $c;
    }
}
if ($str('category') !== '') {
    $selectedCats[] = $str('category');      // compatibilidad con el buscador del navbar
}
$selectedCats = array_values(array_unique($selectedCats));

$filters = [
    'q'          => $str('q'),
    'categories' => $selectedCats,
    'price_min'  => $str('price_min'),
    'price_max'  => $str('price_max'),
    'material'   => $str('material'),
    'max_hours'  => $str('max_hours'),
    'sort'       => array_key_exists($str('sort'), Catalog::SORTS) ? $str('sort') : 'newest',
];
$page = max(1, (int) ($_GET['page'] ?? 1));

$categories = catalog()->categories();
$materials  = catalog()->filterMaterials();
$result     = catalog()->search($filters, $page, 12);

$catNames = array_column($categories, 'name', 'slug');
$heading = count($selectedCats) === 1 && isset($catNames[$selectedCats[0]]) ? $catNames[$selectedCats[0]] : 'Todos los Productos';
if ($filters['q'] !== '') {
    $heading = 'Resultados para “' . $filters['q'] . '”';
}

// Parámetros actuales para enlaces de paginación
$queryBase = array_filter([
    'q' => $filters['q'], 'categories' => $selectedCats, 'price_min' => $filters['price_min'],
    'price_max' => $filters['price_max'], 'material' => $filters['material'],
    'max_hours' => $filters['max_hours'], 'sort' => $filters['sort'] !== 'newest' ? $filters['sort'] : '',
]);

require_once APP_PATH . '/views/partials/header.php';
require_once APP_PATH . '/views/partials/navbar.php';
?>

<!-- Breadcrumb -->
<section class="bg-light py-3">
    <div class="container">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/">Inicio</a></li>
                <li class="breadcrumb-item active">Productos</li>
            </ol>
        </nav>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <form class="row" method="get" action="<?= e(url('products.php')) ?>" id="filters-form">
            <!-- Sidebar Filters -->
            <div class="col-lg-3 mb-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="fw-bold mb-3"><i class="bi bi-funnel me-2"></i>Filtros</h5>

                        <?php if ($filters['q'] !== ''): ?>
                        <input type="hidden" name="q" value="<?= e($filters['q']) ?>">
                        <?php endif; ?>

                        <!-- Category Filter -->
                        <div class="mb-4">
                            <h6 class="fw-bold text-uppercase small text-muted">Categoría</h6>
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" id="cat-all" <?= $selectedCats ? '' : 'checked' ?>>
                                <label class="form-check-label" for="cat-all">Todas</label>
                            </div>
                            <?php foreach ($categories as $cat): ?>
                            <div class="form-check mb-1">
                                <input class="form-check-input cat-filter" type="checkbox" name="categories[]" id="cat-<?= e($cat['slug']) ?>"
                                       value="<?= e($cat['slug']) ?>" <?= in_array($cat['slug'], $selectedCats, true) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="cat-<?= e($cat['slug']) ?>">
                                    <?= e($cat['name']) ?> <span class="text-muted small">(<?= (int) $cat['product_count'] ?>)</span>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Price Filter -->
                        <div class="mb-4">
                            <h6 class="fw-bold text-uppercase small text-muted">Precio desde (<?= CURRENCY ?>)</h6>
                            <div class="row g-2">
                                <div class="col-6">
                                    <input type="number" class="form-control form-control-sm" placeholder="Min" name="price_min" min="0" step="1" value="<?= e($filters['price_min']) ?>">
                                </div>
                                <div class="col-6">
                                    <input type="number" class="form-control form-control-sm" placeholder="Max" name="price_max" min="0" step="1" value="<?= e($filters['price_max']) ?>">
                                </div>
                            </div>
                            <small class="text-muted">Productos por m² usan su precio por m².</small>
                        </div>

                        <!-- Material Filter -->
                        <div class="mb-4">
                            <h6 class="fw-bold text-uppercase small text-muted">Material</h6>
                            <select class="form-select form-select-sm" name="material">
                                <option value="">Todos</option>
                                <?php foreach ($materials as $m): ?>
                                <option value="<?= (int) $m['id'] ?>" <?= $filters['material'] === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Production Time -->
                        <div class="mb-3">
                            <h6 class="fw-bold text-uppercase small text-muted">Tiempo de Producción</h6>
                            <select class="form-select form-select-sm" name="max_hours">
                                <option value="">Cualquiera</option>
                                <?php foreach ([24 => 'Hasta 24 horas', 48 => 'Hasta 48 horas', 72 => 'Hasta 72 horas'] as $h => $label): ?>
                                <option value="<?= $h ?>" <?= $filters['max_hours'] === (string) $h ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 mt-2">
                            <i class="bi bi-search me-1"></i> Aplicar Filtros
                        </button>
                        <?php if ($queryBase): ?>
                        <a href="<?= e(url('products.php')) ?>" class="btn btn-link w-100 btn-sm mt-1">Limpiar filtros</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Product Grid -->
            <div class="col-lg-9">
                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                    <div>
                        <h4 class="fw-bold mb-0"><?= e($heading) ?></h4>
                        <small class="text-muted"><?= $result['total'] ?> producto<?= $result['total'] === 1 ? '' : 's' ?></small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <label class="text-muted small text-nowrap" for="sort-products">Ordenar por:</label>
                        <select class="form-select form-select-sm" style="width: auto;" id="sort-products" name="sort">
                            <?php foreach (['newest' => 'Más recientes', 'featured' => 'Destacados', 'price-asc' => 'Precio: Menor a Mayor', 'price-desc' => 'Precio: Mayor a Menor', 'name' => 'Nombre A-Z'] as $v => $label): ?>
                            <option value="<?= $v ?>" <?= $filters['sort'] === $v ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if (!$result['items']): ?>
                <div class="text-center py-5">
                    <i class="bi bi-search text-muted" style="font-size: 3rem;"></i>
                    <h5 class="mt-3">No encontramos productos con esos filtros</h5>
                    <p class="text-muted">Prueba con otros criterios o <a href="<?= e(url('about.php')) ?>#cotizar">solicita una cotización personalizada</a>.</p>
                </div>
                <?php else: ?>
                <div class="row g-4" id="products-grid">
                    <?php foreach ($result['items'] as $p): ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="card product-card border-0 shadow-sm h-100">
                            <a href="<?= e(url('product-detail.php', ['slug' => $p['slug']])) ?>" class="text-reset">
                                <?= product_image($p['image_path'], $p['name'], 'product-img-placeholder') ?>
                            </a>
                            <div class="card-body d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <span class="badge bg-secondary"><?= e($p['category_name']) ?></span>
                                    <small class="text-muted"><i class="bi bi-clock me-1"></i><?= e(production_label((int) $p['production_hours'])) ?></small>
                                </div>
                                <h6 class="card-title fw-bold"><?= e($p['name']) ?></h6>
                                <p class="text-muted small flex-grow-1"><?= e($p['short_description']) ?></p>
                                <div class="d-flex justify-content-between align-items-center mt-2">
                                    <span class="fw-bold text-primary"><?= e(Catalog::priceLabel($p)) ?></span>
                                    <a href="<?= e(url('product-detail.php', ['slug' => $p['slug']])) ?>" class="btn btn-sm btn-primary">
                                        <i class="bi bi-eye me-1"></i>Detalle
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($result['pages'] > 1): ?>
                <nav class="mt-5" aria-label="Paginación">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?= $result['page'] <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('products.php', $queryBase + ['page' => $result['page'] - 1])) ?>" aria-label="Anterior">&laquo;</a>
                        </li>
                        <?php for ($i = 1; $i <= $result['pages']; $i++): ?>
                        <li class="page-item <?= $i === $result['page'] ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e(url('products.php', $queryBase + ['page' => $i])) ?>"><?= $i ?></a>
                        </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $result['page'] >= $result['pages'] ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('products.php', $queryBase + ['page' => $result['page'] + 1])) ?>" aria-label="Siguiente">&raquo;</a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </form>
    </div>
</section>

<?php require_once APP_PATH . '/views/partials/footer.php'; ?>
