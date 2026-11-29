<?php
/**
 * Solicitudes de cotización (formulario "Cotizar proyecto").
 */
final class QuoteService
{
    private PDO $db;
    private Webhook $webhook;

    public function __construct(PDO $db, Webhook $webhook)
    {
        $this->db = $db;
        $this->webhook = $webhook;
    }

    public function validate(array $in): array
    {
        $in = scrub_input($in);
        $d = [
            'name'       => trim((string) ($in['name'] ?? '')),
            'email'      => mb_strtolower(trim((string) ($in['email'] ?? ''))),
            'phone'      => preg_replace('/[^\d+]/', '', (string) ($in['phone'] ?? '')),
            'message'    => trim((string) ($in['message'] ?? '')),
            'product_id' => ctype_digit((string) ($in['product_id'] ?? '')) ? (int) $in['product_id'] : null,
        ];
        $errors = [];
        if (mb_strlen($d['name']) < 3 || mb_strlen($d['name']) > 150) {
            $errors['name'] = 'Ingresa tu nombre.';
        }
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['email']) > 190) {
            $errors['email'] = 'Ingresa un correo válido.';
        }
        if ($d['phone'] !== '' && (strlen(preg_replace('/\D/', '', $d['phone'])) < 8 || strlen($d['phone']) > 20)) {
            $errors['phone'] = 'Teléfono inválido.';
        }
        if (mb_strlen($d['message']) < 10) {
            $errors['message'] = 'Cuéntanos un poco más sobre tu proyecto (mínimo 10 caracteres).';
        }
        $d['message'] = mb_substr($d['message'], 0, 5000);
        return [$d, $errors];
    }

    public function create(array $d): int
    {
        if ($d['product_id'] !== null) {
            $chk = $this->db->prepare('SELECT id FROM products WHERE id = ?');
            $chk->execute([$d['product_id']]);
            $d['product_id'] = $chk->fetchColumn() ? $d['product_id'] : null;
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                'INSERT INTO quote_requests (name, email, phone, message, product_id, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$d['name'], $d['email'], $d['phone'] ?: null, $d['message'], $d['product_id'], client_ip()]);
            $id = (int) $this->db->lastInsertId();

            $outboxId = $this->webhook->enqueue('quote.created', 'quote', $id, [
                'quote' => [
                    'id'         => $id,
                    'name'       => $d['name'],
                    'email'      => $d['email'],
                    'phone'      => $d['phone'] ?: null,
                    'message'    => $d['message'],
                    'product_id' => $d['product_id'],
                    'created_at' => date('c'),
                ],
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        try {
            $this->webhook->dispatch($outboxId);
        } catch (Throwable $e) {
            error_log('[tienda] dispatch inmediato falló: ' . $e->getMessage());
        }
        return $id;
    }

    /** Límite simple anti-spam por sesión */
    public static function throttled(): bool
    {
        $last = $_SESSION['quote_last_at'] ?? 0;
        return (time() - $last) < 60;
    }

    public static function touch(): void
    {
        $_SESSION['quote_last_at'] = time();
    }
}
