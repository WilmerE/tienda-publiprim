<?php
/**
 * Cálculo de precios — fuente única de verdad.
 * public/assets/js/main.js replica esta lógica SOLO para mostrar el estimado;
 * el precio que se guarda en el pedido siempre sale de aquí.
 *
 * fixed: unitario = base_price + recargo_material + Σ acabados (todos por unidad)
 * area : m² facturables = MAX(ancho × alto, min_area)
 *        unitario = base_price + m² × precio_m²_material + recargo_material + Σ acabados
 *          acabado unit     -> precio
 *          acabado m2       -> precio × m² facturables
 *          acabado linear_m -> precio × perímetro (2 × (ancho + alto))
 */
final class Pricing
{
    public const MAX_QTY = 1000;
    private const DEFAULT_MIN_SIDE = 0.10;
    private const DEFAULT_MAX_SIDE = 50.00;

    /**
     * @return array{material: ?array, width: ?float, height: ?float, area: ?float, billable_area: ?float,
     *               material_cost: float, finishes: array, finishes_cost: float,
     *               unit_price: float, quantity: int, line_total: float}
     * @throws PricingException con mensaje apto para mostrar al cliente
     */
    public static function calculate(array $product, ?int $materialId, $width, $height, array $finishIds, $quantity): array
    {
        $quantity = filter_var($quantity, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1 || $quantity > self::MAX_QTY) {
            throw new PricingException('La cantidad debe estar entre 1 y ' . self::MAX_QTY . '.');
        }

        $isArea = $product['pricing_mode'] === 'area';

        // --- Material ---
        $material = null;
        if ($product['materials']) {
            if (!$materialId || !isset($product['materials'][$materialId])) {
                throw new PricingException('Selecciona un material válido.');
            }
            $material = $product['materials'][$materialId];
        } elseif ($isArea) {
            throw new PricingException('Este producto no está disponible por el momento.');
        }

        // --- Medidas ---
        $w = $h = $area = $billable = null;
        if ($isArea) {
            $w = self::dimension($width, 'ancho', $product['min_width'], $product['max_width']);
            $h = self::dimension($height, 'alto', $product['min_height'], $product['max_height']);
            $area = round($w * $h, 3);
            $billable = max($area, (float) $product['min_area']);
        }

        // --- Material cost ---
        $materialCost = (float) ($material['unit_surcharge'] ?? 0);
        if ($isArea) {
            $materialCost += $billable * $material['price_per_m2'];
        }
        $materialCost = round($materialCost, 2);

        // --- Acabados ---
        $finishes = [];
        $finishesCost = 0.0;
        foreach (array_unique(array_map('intval', $finishIds)) as $fid) {
            if (!isset($product['finishes'][$fid])) {
                throw new PricingException('Uno de los acabados seleccionados no está disponible.');
            }
            $f = $product['finishes'][$fid];
            $amount = $f['price'];
            if ($isArea && $f['price_type'] === 'm2') {
                $amount = $f['price'] * $billable;
            } elseif ($isArea && $f['price_type'] === 'linear_m') {
                $amount = $f['price'] * 2 * ($w + $h);
            }
            $amount = round($amount, 2);
            $finishesCost += $amount;
            $finishes[] = [
                'id'         => (int) $f['id'],
                'name'       => $f['name'],
                'price_type' => $isArea ? $f['price_type'] : 'unit',
                'price'      => $f['price'],
                'amount'     => $amount,
            ];
        }

        $unit = round((float) $product['base_price'] + $materialCost + $finishesCost, 2);

        return [
            'material'      => $material,
            'width'         => $w,
            'height'        => $h,
            'area'          => $area,
            'billable_area' => $billable,
            'material_cost' => $materialCost,
            'finishes'      => $finishes,
            'finishes_cost' => round($finishesCost, 2),
            'unit_price'    => $unit,
            'quantity'      => $quantity,
            'line_total'    => round($unit * $quantity, 2),
        ];
    }

    private static function dimension($value, string $label, ?float $min, ?float $max): float
    {
        $min ??= self::DEFAULT_MIN_SIDE;
        $max ??= self::DEFAULT_MAX_SIDE;
        $v = is_numeric($value) ? round((float) $value, 2) : null;
        if ($v === null || $v <= 0) {
            throw new PricingException("Ingresa el {$label} en metros.");
        }
        if ($v < $min || $v > $max) {
            throw new PricingException(sprintf('El %s debe estar entre %.2f m y %.2f m.', $label, $min, $max));
        }
        return $v;
    }

    /** Datos que necesita el JS para el estimado en vivo */
    public static function clientConfig(array $product): array
    {
        return [
            'id'          => (int) $product['id'],
            'mode'        => $product['pricing_mode'],
            'basePrice'   => (float) $product['base_price'],
            'minArea'     => (float) $product['min_area'],
            'minWidth'    => $product['min_width'] ?? self::DEFAULT_MIN_SIDE,
            'maxWidth'    => $product['max_width'] ?? self::DEFAULT_MAX_SIDE,
            'minHeight'   => $product['min_height'] ?? self::DEFAULT_MIN_SIDE,
            'maxHeight'   => $product['max_height'] ?? self::DEFAULT_MAX_SIDE,
            'maxQty'      => self::MAX_QTY,
            'currency'    => CURRENCY,
            'materials'   => array_map(static fn($m) => [
                'id' => (int) $m['id'], 'pricePerM2' => $m['price_per_m2'], 'surcharge' => $m['unit_surcharge'],
            ], array_values($product['materials'])),
            'finishes'    => array_map(static fn($f) => [
                'id' => (int) $f['id'], 'price' => $f['price'], 'type' => $f['price_type'],
            ], array_values($product['finishes'])),
        ];
    }
}
