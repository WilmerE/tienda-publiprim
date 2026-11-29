<?php
$navCategories = catalog()->categories();
$navCart = cart();
$navCartCount = $navCart->count();
$navQ = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
$navCat = is_string($_GET['category'] ?? null) ? $_GET['category'] : '';
?>
<!-- Top Navbar -->
<header class="sticky-top shadow-sm" style="background-color: var(--pp-navbar, #21282c);">
    <!-- Row 1: Logo + Search + Cart -->
    <div class="container py-2">
        <div class="row align-items-center">
            <!-- Logo -->
            <div class="col-auto">
                <a href="<?= APP_URL ?>/" class="d-flex align-items-center text-decoration-none">
                    <img src="<?= asset('images/logo/isologo.png') ?>" alt="<?= e(setting('company_name', 'Publiprim')) ?>" width="50" height="50" class="me-2">
                    <span class="brand-name"><?= e(setting('company_name', 'Publiprim')) ?></span>
                </a>
            </div>
            <!-- Search Bar -->
            <div class="col d-none d-lg-block">
                <form class="d-flex search-bar mx-auto" style="max-width:500px;" action="<?= APP_URL ?>/products.php" method="get">
                    <input type="text" name="q" class="form-control border-end-0 rounded-start-pill" placeholder="Búsqueda" value="<?= e($navQ) ?>" aria-label="Buscar productos">
                    <select name="category" class="form-select border-start-0 border-end-0" style="max-width:180px;">
                        <option value="">Todas las categorías</option>
                        <?php foreach ($navCategories as $navC): ?>
                        <option value="<?= e($navC['slug']) ?>" <?= $navCat === $navC['slug'] ? 'selected' : '' ?>><?= e($navC['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary rounded-end-pill px-3">
                        <i class="bi bi-search"></i>
                    </button>
                </form>
            </div>
            <!-- Cart + User -->
            <div class="col-auto d-flex align-items-center gap-2">
                <a href="<?= APP_URL ?>/cart.php" class="btn btn-outline-light rounded-pill px-3 position-relative cart-btn">
                    <i class="bi bi-cart3 me-1"></i> <span class="d-none d-md-inline cart-total"><?= e(money($navCart->subtotal())) ?></span>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger cart-count" <?= $navCartCount ? '' : 'style="display:none;"' ?>><?= $navCartCount ?></span>
                </a>
                <!-- Mobile toggle -->
                <button class="btn btn-outline-light d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
                    <i class="bi bi-list"></i>
                </button>
            </div>
        </div>
    </div>
    <hr class="m-0" style="border-color: rgba(255,255,255,0.25); opacity: 1;">
    <!-- Row 2: Navigation -->
    <nav class="navbar navbar-expand-lg py-0" style="background-color: var(--pp-navbar, #21282c);">
        <div class="container">
            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav mx-auto gap-1">
                    <li class="nav-item">
                        <a class="nav-link main-nav-link <?= ($currentPage ?? '') === 'home' ? 'active' : '' ?>" href="<?= APP_URL ?>/">Inicio</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link main-nav-link <?= ($currentPage ?? '') === 'products' ? 'active' : '' ?>" href="<?= APP_URL ?>/products.php">Productos</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link main-nav-link <?= ($currentPage ?? '') === 'about' ? 'active' : '' ?>" href="<?= APP_URL ?>/about.php">Nosotros</a>
                    </li>
                </ul>
                <!-- Mobile search -->
                <form class="d-lg-none pb-3" action="<?= APP_URL ?>/products.php" method="get">
                    <div class="input-group">
                        <input type="text" name="q" class="form-control" placeholder="Buscar productos..." value="<?= e($navQ) ?>" aria-label="Buscar productos">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i></button>
                    </div>
                </form>
            </div>
        </div>
    </nav>
</header>


<?php $flashMessages = pull_flash(); if ($flashMessages): ?>
<div class="container mt-3">
    <?php foreach ($flashMessages as $flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
