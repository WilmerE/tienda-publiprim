<?php
/**
 * Carrito en sesión. Solo guarda la configuración elegida;
 * los precios se recalculan contra la BD cada vez que se leen.
 */
final class Cart
{
    private const KEY = 'cart';
    private const MAX_LINES = 30;

    private Catalog $catalog;
    private ?array $resolved = null;

    public function __construct(Catalog $catalog)
    {
        $this->catalog = $catalog;
        if (!isset($_SESSION[self::KEY]) || !is_array($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = [];
        }
    }

    /** @throws PricingException */
    public function add(int $productId, ?int $materialId, $width, $height, array $finishIds, $quantity, string $notes = ''): string
    {
        $product = $this->catalog->findForPricing($productId);
        if (!$product) {
            throw new PricingException('El producto ya no está disponible.');
        }
        $calc = Pricing::calculate($product, $materialId, $width, $height, $finishIds, $quantity);

        $finishIds = array_column($calc['finishes'], 'id');
        sort($finishIds);
        $line = [
            'product_id'  => $productId,
            'material_id' => $calc['material']['id'] ?? null,
            'width'       => $calc['width'],
            'height'      => $calc['height'],
            'finishes'    => $finishIds,
            'notes'       => mb_substr(trim($notes), 0, 500),
        ];
        $key = substr(sha1(json_encode([$line['product_id'], $line['material_id'], $line['width'], $line['height'], $finishIds, $line['notes']])), 0, 16);

        if (isset($_SESSION[self::KEY][$key])) {
            $newQty = min(Pricing::MAX_QTY, $_SESSION[self::KEY][$key]['quantity'] + $calc['quantity']);
            $_SESSION[self::KEY][$key]['quantity'] = $newQty;
        } else {
            if (count($_SESSION[self::KEY]) >= self::MAX_LINES) {
                throw new PricingException('Tu carrito alcanzó el máximo de productos distintos.');
            }
            $line['quantity'] = $calc['quantity'];
            $_SESSION[self::KEY][$key] = $line;
        }
        $this->resolved = null;
        return $key;
    }

    /** @throws PricingException */
    public function update(string $key, $quantity): void
    {
        if (!isset($_SESSION[self::KEY][$key])) {
            throw new PricingException('El producto ya no está en tu carrito.');
        }
        $qty = filter_var($quantity, FILTER_VALIDATE_INT);
        if ($qty === false || $qty < 1 || $qty > Pricing::MAX_QTY) {
            throw new PricingException('La cantidad debe estar entre 1 y ' . Pricing::MAX_QTY . '.');
        }
        $_SESSION[self::KEY][$key]['quantity'] = $qty;
        $this->resolved = null;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[self::KEY][$key]);
        $this->resolved = null;
    }

    public function clear(): void
    {
        $_SESSION[self::KEY] = [];
        $this->resolved = null;
    }

    public function isEmpty(): bool
    {
        return empty($_SESSION[self::KEY]);
    }

    /**
     * Líneas con precios actuales. Las líneas que ya no son válidas
     * (producto desactivado, material retirado, etc.) se eliminan y se reportan.
     * @return array{items: array, removed: string[]}
     */
    public function resolve(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }
        $items = [];
        $removed = [];
        foreach ($_SESSION[self::KEY] as $key => $line) {
            $product = $this->catalog->findForPricing((int) $line['product_id']);
            try {
                if (!$product) {
                    throw new PricingException('no disponible');
                }
                $calc = Pricing::calculate($product, $line['material_id'], $line['width'], $line['height'], $line['finishes'], $line['quantity']);
            } catch (PricingException $e) {
                $removed[] = $product['name'] ?? 'Un producto';
                unset($_SESSION[self::KEY][$key]);
                continue;
            }
            $items[] = [
                'key'     => $key,
                'product' => $product,
                'calc'    => $calc,
                'notes'   => $line['notes'] ?? '',
            ];
        }
        return $this->resolved = ['items' => $items, 'removed' => $removed];
    }

    public function items(): array
    {
        return $this->resolve()['items'];
    }

    public function count(): int
    {
        return array_sum(array_map(static fn($i) => $i['calc']['quantity'], $this->items()));
    }

    public function subtotal(): float
    {
        return round(array_sum(array_map(static fn($i) => $i['calc']['line_total'], $this->items())), 2);
    }

    public static function describe(array $item): string
    {
        $parts = [];
        if ($item['calc']['material']) {
            $parts[] = $item['calc']['material']['name'];
        }
        if ($item['calc']['width'] !== null) {
            $parts[] = number_format($item['calc']['width'], 2) . ' × ' . number_format($item['calc']['height'], 2) . ' m';
        }
        foreach ($item['calc']['finishes'] as $f) {
            $parts[] = $f['name'];
        }
        return implode(' · ', $parts);
    }

    /** Resumen serializable para respuestas AJAX */
    public function summary(): array
    {
        $resolved = $this->resolve();
        return [
            'count'    => $this->count(),
            'subtotal' => $this->subtotal(),
            'subtotal_label' => money($this->subtotal()),
            'removed'  => $resolved['removed'],
        ];
    }
}
