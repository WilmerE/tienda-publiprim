<?php
/**
 * Reenvía los webhooks pendientes hacia Sistema-Publiprim.
 *
 * Uso:   php scripts/dispatch_webhooks.php [limite]
 * Cron (VPS, cada minuto):
 *   * * * * * php /ruta/tienda-publiprim/scripts/dispatch_webhooks.php >> /ruta/tienda-publiprim/storage/logs/webhooks.log 2>&1
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/bootstrap.php';

$webhook = webhook();
if (!$webhook->isEnabled()) {
    fwrite(STDERR, "[" . date('c') . "] WEBHOOK_URL o WEBHOOK_SECRET no configurados en .env\n");
    exit(1);
}

$limit = isset($argv[1]) ? max(1, (int) $argv[1]) : 50;
[$ok, $fail] = $webhook->dispatchPending($limit);

$pending = (int) db()->query("SELECT COUNT(*) FROM webhook_outbox WHERE status = 'pending'")->fetchColumn();
$failed  = (int) db()->query("SELECT COUNT(*) FROM webhook_outbox WHERE status = 'failed'")->fetchColumn();

if ($ok || $fail) {
    echo "[" . date('c') . "] enviados={$ok} fallidos={$fail} pendientes={$pending} descartados={$failed}\n";
}
exit($fail > 0 ? 2 : 0);
