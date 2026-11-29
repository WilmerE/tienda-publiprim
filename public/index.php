<?php
$pageTitle = 'Inicio';
$currentPage = 'home';
require_once __DIR__ . '/../config/bootstrap.php';
$featured   = catalog()->featuredProducts(8);
if (!$featured) {
    $featured = catalog()->search([], 1, 8)['items'];   // sin destacados: mostrar los más recientes
}
$categories = catalog()->categories();
$heroProducts = array_slice($featured, 0, 6);
$metaDescription = 'Impresión a gran formato en Guatemala: lonas, banners, viniles y señalización. Cotiza y pide en línea.';
require_once APP_PATH . '/views/partials/header.php';
require_once APP_PATH . '/views/partials/navbar.php';
?>

<!-- Hero Section -->
<section class="hero-section">
    <div class="container">
        <div class="row align-items-center">
            <!-- Left: Text -->
            <div class="col-lg-5 hero-text">
                <span class="hero-badge">
                    <i class="bi bi-star-fill me-1"></i> ESPECIALISTAS EN IMPRESIÓN
                </span>
                <h1 class="hero-title">
                    <span class="hero-title-light">Impresión a</span>
                    <span class="hero-title-bold">Gran Formato</span>
                    <span class="hero-title-gradient">Para Tu Negocio</span>
                </h1>
                <div class="hero-divider"></div>
                <p class="hero-description">
                    Más de <strong>50 productos</strong> en lonas, viniles, banners y señalización. 
                    Calidad profesional con los mejores tiempos de entrega.
                </p>
                <div class="d-flex gap-3 flex-wrap mb-4">
                    <a href="products.php" class="btn btn-hero-primary btn-lg px-4">
                        Ver Catálogo Completo <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                    <a href="about.php#cotizar" class="btn btn-hero-outline btn-lg px-4">
                        Cotizar Proyecto
                    </a>
                </div>
            </div>
            <!-- Right: Product Cards Carousel -->
            <div class="col-lg-7 hero-carousel-col">
                <?php if ($heroProducts): ?>
                <div class="swiper hero-swiper">
                    <div class="swiper-wrapper">
                        <?php foreach ($heroProducts as $hp): ?>
                        <div class="swiper-slide">
                            <div class="hero-product-card">
                                <div class="hero-product-img">
                                    <span class="hero-product-category"><?= e(mb_strtoupper($hp['category_name'])) ?></span>
                                    <?php if ($hp['image_path']): ?>
                                    <img src="<?= e(upload_url($hp['image_path'])) ?>" alt="<?= e($hp['name']) ?>" class="hero-product-photo">
                                    <?php else: ?>
                                    <div class="hero-product-img-placeholder">
                                        <i class="bi bi-image"></i>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <div class="hero-product-info">
                                    <h4><?= e($hp['name']) ?></h4>
                                    <p class="hero-product-price"><?= e(Catalog::priceLabel($hp)) ?></p>
                                    <a href="<?= e(url('product-detail.php', ['slug' => $hp['slug']])) ?>" class="btn btn-hero-card">
                                        Ver Detalles <i class="bi bi-arrow-right ms-1"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="swiper-pagination hero-pagination"></div>
                </div>
                <?php else: ?>
                <!-- Catálogo vacío: tarjeta de cotización -->
                <div class="hero-product-card hero-empty-card mx-auto">
                    <div class="hero-product-img">
                        <span class="hero-product-category">COTIZACIÓN PERSONALIZADA</span>
                        <div class="hero-product-img-placeholder"><i class="bi bi-printer"></i></div>
                    </div>
                    <div class="hero-product-info">
                        <h4>Nuestro catálogo en línea está en preparación</h4>
                        <p class="text-muted">Cuéntanos tu proyecto y te enviamos una cotización a la medida.</p>
                        <a href="about.php#cotizar" class="btn btn-hero-card">
                            Solicitar cotización <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <!-- Scroll indicator -->
    <div class="hero-scroll-indicator">
        <span>SCROLL</span>
        <i class="bi bi-mouse"></i>
    </div>
</section>

<!-- Trust Badges -->
<section class="trust-badges py-4 border-bottom">
    <div class="container">
        <div class="row text-center g-4">
            <div class="col-md-4">
                <div class="d-flex flex-column align-items-center">
                    <i class="bi bi-patch-check trust-icon text-success"></i>
                    <span class="trust-label">Calidad Garantizada</span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="d-flex flex-column align-items-center">
                    <i class="bi bi-truck trust-icon text-primary"></i>
                    <span class="trust-label">Envío Seguro</span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="d-flex flex-column align-items-center">
                    <i class="bi bi-chat-dots trust-icon text-warning"></i>
                    <span class="trust-label">Asesoría Personalizada</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Categories Section -->
<?php if ($categories): ?>
<section class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">Nuestras Categorías</h2>
            <p class="text-muted">Explora nuestra variedad de productos de impresión</p>
        </div>
        <div class="row g-4 justify-content-center">
            <?php foreach ($categories as $cat): ?>
            <div class="col-md-6 col-lg-4">
                <div class="card category-card border-0 shadow-sm h-100 overflow-hidden">
                    <?= product_image($cat['image_path'], $cat['name'], 'card-img-top category-img-placeholder', '3rem') ?>
                    <div class="card-body text-center">
                        <h5 class="card-title fw-bold"><?= e($cat['name']) ?></h5>
                        <p class="card-text text-muted"><?= e($cat['description']) ?></p>
                        <a href="<?= e(url('products.php', ['category' => $cat['slug']])) ?>" class="btn btn-outline-primary rounded-pill">Ver productos</a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Featured Products -->
<?php if ($featured): ?>
<section class="py-5 bg-light">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">Productos Destacados</h2>
            <p class="text-muted">Los favoritos de nuestros clientes</p>
        </div>
        <div class="row g-4">
            <?php foreach (array_slice($featured, 0, 4) as $fp): ?>
            <div class="col-md-6 col-lg-3">
                <div class="card product-card border-0 shadow-sm h-100">
                    <?= product_image($fp['image_path'], $fp['name'], 'product-img-placeholder') ?>
                    <div class="card-body d-flex flex-column">
                        <span class="badge bg-primary-subtle text-primary mb-2 align-self-start"><?= e($fp['category_name']) ?></span>
                        <h6 class="card-title fw-bold"><?= e($fp['name']) ?></h6>
                        <p class="text-muted small mb-2 flex-grow-1"><?= e($fp['short_description']) ?></p>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-primary"><?= e(Catalog::priceLabel($fp)) ?></span>
                            <a href="<?= e(url('product-detail.php', ['slug' => $fp['slug']])) ?>" class="btn btn-sm btn-outline-primary rounded-pill">Ver más</a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="text-center mt-4">
            <a href="products.php" class="btn btn-primary rounded-pill px-4">Ver todo el catálogo <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- CTA / Process Section -->
<section class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">¿Cómo funciona?</h2>
            <p class="text-muted">Tu pedido listo en simples pasos</p>
        </div>
        <div class="row g-4 text-center">
            <div class="col-md-3">
                <div class="step-icon mx-auto mb-3">
                    <i class="bi bi-search fs-2 text-primary"></i>
                </div>
                <h6 class="fw-bold">1. Elige tu producto</h6>
                <p class="text-muted small">Explora nuestro catálogo y selecciona lo que necesitas.</p>
            </div>
            <div class="col-md-3">
                <div class="step-icon mx-auto mb-3">
                    <i class="bi bi-sliders fs-2 text-primary"></i>
                </div>
                <h6 class="fw-bold">2. Personaliza</h6>
                <p class="text-muted small">Elige material, tamaño y acabado.</p>
            </div>
            <div class="col-md-3">
                <div class="step-icon mx-auto mb-3">
                    <i class="bi bi-credit-card fs-2 text-primary"></i>
                </div>
                <h6 class="fw-bold">3. Realiza tu pedido</h6>
                <p class="text-muted small">Sube tu diseño y elige cómo pagar.</p>
            </div>
            <div class="col-md-3">
                <div class="step-icon mx-auto mb-3">
                    <i class="bi bi-truck fs-2 text-primary"></i>
                </div>
                <h6 class="fw-bold">4. Recibe</h6>
                <p class="text-muted small">Te lo entregamos o recógelo en tienda.</p>
            </div>
        </div>
    </div>
</section>

<!-- WhatsApp Floating Button -->
<a href="https://wa.me/<?= e(preg_replace('/\D/', '', setting('company_phone', '50233848226'))) ?>" target="_blank" class="whatsapp-float" title="Escríbenos por WhatsApp">
    <i class="bi bi-whatsapp"></i>
</a>

<?php require_once APP_PATH . '/views/partials/footer.php'; ?>
