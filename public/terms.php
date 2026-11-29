<?php
/**
 * Términos y condiciones / Privacidad.
 * TEXTO BASE: revisar y ajustar con la política real del negocio antes de publicar.
 */
$pageTitle = 'Términos y Condiciones';
$currentPage = 'terms';
require_once __DIR__ . '/../config/bootstrap.php';
$company = setting('company_name', 'Publiprim');
require_once APP_PATH . '/views/partials/header.php';
require_once APP_PATH . '/views/partials/navbar.php';
?>

<section class="py-5">
    <div class="container" style="max-width: 820px;">
        <h1 class="h2 fw-bold mb-4">Términos y Condiciones</h1>

        <h5 class="fw-bold mt-4">1. Pedidos y cotizaciones</h5>
        <p>Los precios mostrados en la tienda son estimados según las medidas, materiales y acabados seleccionados. <?= e($company) ?> confirmará cada pedido por teléfono, WhatsApp o correo antes de iniciar la producción.</p>

        <h5 class="fw-bold mt-4">2. Archivos de diseño</h5>
        <p>El cliente es responsable del contenido, ortografía y resolución de los archivos enviados, y declara tener los derechos para reproducirlos. Antes de imprimir se compartirá una prueba digital para su aprobación.</p>

        <h5 class="fw-bold mt-4">3. Pagos</h5>
        <p>La producción inicia una vez confirmado el pago (o el anticipo acordado) y aprobado el diseño final. No solicitamos ni almacenamos datos de tarjetas en este sitio; los pagos con tarjeta se realizan mediante un enlace de pago seguro.</p>

        <h5 class="fw-bold mt-4">4. Tiempos de producción y entrega</h5>
        <p>Los tiempos indicados corren a partir de la aprobación del diseño y la confirmación del pago, en días hábiles. Los envíos a domicilio pueden tener un costo adicional según la zona.</p>

        <h5 class="fw-bold mt-4">5. Cambios y devoluciones</h5>
        <p>Por tratarse de productos personalizados, no se aceptan devoluciones salvo defectos de fabricación reportados dentro de las 48 horas posteriores a la entrega.</p>

        <h2 class="h3 fw-bold mt-5 mb-3" id="privacidad">Política de Privacidad</h2>
        <p>Usamos tu nombre, correo, teléfono, NIT y dirección únicamente para procesar tu pedido o cotización, facturar y contactarte sobre el mismo. Tus archivos de diseño se almacenan de forma privada y solo los utiliza nuestro equipo de producción. No vendemos ni compartimos tus datos con terceros.</p>
        <p>Para solicitar la corrección o eliminación de tus datos escríbenos a <?= e(setting('company_email', 'nuestro correo de contacto')) ?>.</p>
    </div>
</section>

<?php require_once APP_PATH . '/views/partials/footer.php'; ?>
