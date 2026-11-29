<?php
$pageTitle = 'Sobre Nosotros';
$currentPage = 'about';
require_once __DIR__ . '/../config/bootstrap.php';

// --- Formulario de cotización ---
$quoteErrors = [];
$oldInput = [];
$quoteProductId = ctype_digit((string) ($_GET['product'] ?? '')) ? (string) $_GET['product'] : '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $oldInput = $_POST;
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $quoteErrors['form'] = 'Tu sesión expiró. Vuelve a enviar el formulario.';
    } elseif (!empty($_POST['website'])) {
        $quoteErrors['form'] = 'No se pudo enviar el mensaje.';
    } elseif (QuoteService::throttled()) {
        $quoteErrors['form'] = 'Espera un minuto antes de enviar otra solicitud.';
    } else {
        [$quoteData, $quoteErrors] = quotes()->validate($_POST);
        if (!$quoteErrors) {
            try {
                quotes()->create($quoteData);
                QuoteService::touch();
                flash('success', '¡Gracias! Recibimos tu solicitud y te contactaremos pronto.');
                redirect(url('about.php') . '#cotizar');
            } catch (Throwable $e) {
                error_log('[tienda] Error al guardar cotización: ' . $e->getMessage());
                $quoteErrors['form'] = 'No pudimos enviar tu solicitud. Intenta de nuevo o escríbenos por WhatsApp.';
            }
        }
    }
    $quoteProductId = (string) ($_POST['product_id'] ?? '');
}
$qErr = static fn(string $k) => isset($quoteErrors[$k]) ? ' is-invalid' : '';
$qMsg = static fn(string $k) => isset($quoteErrors[$k]) ? '<div class="invalid-feedback">' . e($quoteErrors[$k]) . '</div>' : '';

require_once APP_PATH . '/views/partials/header.php';
require_once APP_PATH . '/views/partials/navbar.php';
?>

<!-- Hero -->
<section class="bg-dark text-white py-5">
    <div class="container text-center">
        <h1 class="display-5 fw-bold">Sobre <?= e(setting('company_name', 'Publiprim')) ?></h1>
        <p class="lead opacity-75"><?= e(setting('company_slogan', 'Impresión a gran formato y diseño digital.')) ?></p>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <div class="about-img-placeholder rounded shadow d-flex align-items-center justify-content-center">
                    <i class="bi bi-building text-secondary" style="font-size: 5rem;"></i>
                </div>
            </div>
            <div class="col-lg-6">
                <h2 class="fw-bold mb-3">¿Quiénes somos?</h2>
                <p class="text-muted">
                    <?= e(setting('company_name', 'Publiprim')) ?> es una imprenta dedicada a servicios de impresión a gran formato y diseño digital. 
                    Ofrecemos soluciones integrales para negocios, eventos y proyectos personales con la más alta 
                    calidad y los mejores tiempos de entrega.
                </p>
                <p class="text-muted">
                    Contamos con tecnología de impresión de última generación que nos permite ofrecer resoluciones 
                    de hasta 1440 dpi en una amplia variedad de materiales.
                </p>
                <div class="row g-3 mt-3">
                    <div class="col-6">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-check-circle-fill text-primary fs-4"></i>
                            <span>Alta resolución</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-check-circle-fill text-primary fs-4"></i>
                            <span>Entrega rápida</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-check-circle-fill text-primary fs-4"></i>
                            <span>Variedad de materiales</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-check-circle-fill text-primary fs-4"></i>
                            <span>Asesoría de diseño</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Stats -->
<section class="py-5 bg-primary text-white">
    <div class="container">
        <div class="row text-center g-4">
            <div class="col-md-3">
                <h2 class="display-5 fw-bold">500+</h2>
                <p class="mb-0 opacity-75">Clientes satisfechos</p>
            </div>
            <div class="col-md-3">
                <h2 class="display-5 fw-bold">2,000+</h2>
                <p class="mb-0 opacity-75">Proyectos completados</p>
            </div>
            <div class="col-md-3">
                <h2 class="display-5 fw-bold">10+</h2>
                <p class="mb-0 opacity-75">Años de experiencia</p>
            </div>
            <div class="col-md-3">
                <h2 class="display-5 fw-bold">24h</h2>
                <p class="mb-0 opacity-75">Entrega express</p>
            </div>
        </div>
    </div>
</section>

<!-- Contact -->
<section class="py-5">
    <div class="container">
        <div class="row g-5">
            <div class="col-lg-6">
                <h2 class="fw-bold mb-3">Contáctanos</h2>
                <p class="text-muted mb-4">¿Tienes un proyecto en mente? Escríbenos y te asesoramos.</p>
                <div class="d-flex align-items-start gap-3 mb-3">
                    <i class="bi bi-geo-alt-fill text-primary fs-4"></i>
                    <div>
                        <h6 class="fw-bold mb-0">Dirección</h6>
                        <a href="<?= e(setting('company_map_url', '#')) ?>" target="_blank" class="text-muted text-decoration-none"><?= e(setting('company_address', 'Guatemala')) ?></a>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-3 mb-3">
                    <i class="bi bi-envelope-fill text-primary fs-4"></i>
                    <div>
                        <h6 class="fw-bold mb-0">Email</h6>
                        <a href="mailto:<?= e(setting('company_email', '')) ?>" class="text-muted text-decoration-none"><?= e(setting('company_email', '')) ?></a>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-3 mb-3">
                    <i class="bi bi-phone-fill text-primary fs-4"></i>
                    <div>
                        <h6 class="fw-bold mb-0">Teléfono</h6>
                        <a href="tel:<?= e(setting('company_phone', '')) ?>" class="text-muted text-decoration-none"><?= e(setting('company_phone_display', '')) ?></a>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <form class="card border-0 shadow-sm" method="post" action="<?= e(url('about.php')) ?>#cotizar" id="cotizar" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="product_id" value="<?= e($quoteProductId) ?>">
                    <div class="d-none" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                    <div class="card-body p-4">
                        <h5 class="fw-bold mb-3">Solicita una cotización</h5>
                        <?php if (isset($quoteErrors['form'])): ?>
                        <div class="alert alert-danger py-2"><?= e($quoteErrors['form']) ?></div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label" for="q-name">Nombre *</label>
                            <input type="text" class="form-control<?= $qErr('name') ?>" id="q-name" name="name" placeholder="Tu nombre" maxlength="150" value="<?= e(old('name')) ?>" required>
                            <?= $qMsg('name') ?>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="q-email">Email *</label>
                                <input type="email" class="form-control<?= $qErr('email') ?>" id="q-email" name="email" placeholder="tu@email.com" maxlength="190" value="<?= e(old('email')) ?>" required>
                                <?= $qMsg('email') ?>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="q-phone">Teléfono</label>
                                <input type="tel" class="form-control<?= $qErr('phone') ?>" id="q-phone" name="phone" placeholder="5555 5555" maxlength="20" value="<?= e(old('phone')) ?>">
                                <?= $qMsg('phone') ?>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="q-message">Mensaje *</label>
                            <textarea class="form-control<?= $qErr('message') ?>" id="q-message" name="message" rows="4" maxlength="5000" placeholder="Describe tu proyecto: producto, medidas, cantidad, fecha..." required><?= e(old('message')) ?></textarea>
                            <?= $qMsg('message') ?>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-send me-1"></i>Enviar Solicitud
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require_once APP_PATH . '/views/partials/footer.php'; ?>
