<?php
/**
 * Webhooks salientes hacia Sistema-Publiprim usando una tabla outbox.
 *
 * Cabeceras enviadas:
 *   X-Publiprim-Event      order.created | quote.created
 *   X-Publiprim-Delivery   id de webhook_outbox (usar para idempotencia)
 *   X-Publiprim-Timestamp  epoch en segundos
 *   X-Publiprim-Signature  sha256=HMAC_SHA256(secret, timestamp + "." + body)
 *
 * Respuesta esperada: HTTP 2xx. Opcionalmente JSON {"external_id": 123}
 * para guardar el id creado en el Sistema.
 */
final class Webhook
{
    private const MAX_ATTEMPTS = 12;
    private const LEASE_MINUTES = 5;

    private PDO $db;
    private array $cfg;

    public function __construct(PDO $db, array $cfg)
    {
        $this->db = $db;
        $this->cfg = $cfg;
    }

    public function isEnabled(): bool
    {
        return ($this->cfg['url'] ?? '') !== '' && ($this->cfg['secret'] ?? '') !== '';
    }

    /** Registrar evento. Llamar DENTRO de la transacción del agregado. */
    public function enqueue(string $event, string $aggregateType, int $aggregateId, array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO webhook_outbox (event, aggregate_type, aggregate_id, payload) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$event, $aggregateType, $aggregateId, '{}']);
        $id = (int) $this->db->lastInsertId();

        $payload = [
            'id'         => $id,
            'event'      => $event,
            'created_at' => date('c'),
            'source'     => 'tienda-publiprim',
            'data'       => $data,
        ];
        $this->db->prepare('UPDATE webhook_outbox SET payload = ? WHERE id = ?')
            ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), $id]);
        return $id;
    }

    /** Intentar enviar un evento concreto (p.ej. justo después de crear el pedido). */
    public function dispatch(int $outboxId): bool
    {
        if (!$this->isEnabled() || !$this->claim($outboxId)) {
            return false;
        }
        $stmt = $this->db->prepare('SELECT * FROM webhook_outbox WHERE id = ?');
        $stmt->execute([$outboxId]);
        $row = $stmt->fetch();
        return $row ? $this->send($row) : false;
    }

    /** Enviar los pendientes cuya hora de reintento ya llegó. Devuelve [enviados, fallidos]. */
    public function dispatchPending(int $limit = 50): array
    {
        if (!$this->isEnabled()) {
            return [0, 0];
        }
        $ids = $this->db->query(
            "SELECT id FROM webhook_outbox
              WHERE status = 'pending' AND next_attempt_at <= NOW()
              ORDER BY id LIMIT " . max(1, $limit)
        )->fetchAll(PDO::FETCH_COLUMN);

        $ok = $fail = 0;
        foreach ($ids as $id) {
            if (!$this->claim((int) $id)) {
                continue;
            }
            $stmt = $this->db->prepare('SELECT * FROM webhook_outbox WHERE id = ?');
            $stmt->execute([$id]);
            $this->send($stmt->fetch()) ? $ok++ : $fail++;
        }
        return [$ok, $fail];
    }

    /** Reserva atómica: evita que dos procesos envíen el mismo evento a la vez. */
    private function claim(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE webhook_outbox
                SET next_attempt_at = NOW() + INTERVAL " . self::LEASE_MINUTES . " MINUTE
              WHERE id = ? AND status = 'pending' AND next_attempt_at <= NOW()"
        );
        $stmt->execute([$id]);
        return $stmt->rowCount() === 1;
    }

    private function send(array $row): bool
    {
        $body = $row['payload'];
        $ts = (string) time();
        $signature = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $this->cfg['secret']);

        $ch = curl_init($this->cfg['url']);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => max(1, (int) $this->cfg['timeout']),
            CURLOPT_TIMEOUT        => max(2, (int) $this->cfg['timeout'] * 2),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'User-Agent: Publiprim-Tienda-Webhook/1.0',
                'X-Publiprim-Event: ' . $row['event'],
                'X-Publiprim-Delivery: ' . $row['id'],
                'X-Publiprim-Timestamp: ' . $ts,
                'X-Publiprim-Signature: ' . $signature,
            ],
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response !== false && $status >= 200 && $status < 300) {
            $this->db->prepare("UPDATE webhook_outbox SET status = 'sent', sent_at = NOW(), attempts = attempts + 1, last_error = NULL WHERE id = ?")
                ->execute([$row['id']]);
            $this->storeExternalId($row, (string) $response);
            return true;
        }

        $attempts = (int) $row['attempts'] + 1;
        $delay = min(2 ** $attempts, 720); // minutos: 2, 4, 8 … máx. 12 h
        $msg = $response === false ? 'cURL: ' . $error : 'HTTP ' . $status . ': ' . mb_substr((string) $response, 0, 300);
        $this->db->prepare(
            'UPDATE webhook_outbox
                SET attempts = ?, last_error = ?, status = ?, next_attempt_at = NOW() + INTERVAL ? MINUTE
              WHERE id = ?'
        )->execute([$attempts, mb_substr($msg, 0, 500), $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending', $delay, $row['id']]);
        error_log('[tienda] webhook #' . $row['id'] . ' falló: ' . $msg);
        return false;
    }

    private function storeExternalId(array $row, string $response): void
    {
        $json = json_decode($response, true);
        if (!is_array($json) || !isset($json['external_id']) || !is_numeric($json['external_id'])) {
            return;
        }
        $table = ['order' => 'orders', 'quote' => 'quote_requests'][$row['aggregate_type']] ?? null;
        if ($table) {
            $sync = $table === 'orders' ? ', synced_at = NOW()' : '';
            $this->db->prepare("UPDATE {$table} SET external_id = ?{$sync} WHERE id = ?")
                ->execute([(int) $json['external_id'], $row['aggregate_id']]);
        }
    }
}
