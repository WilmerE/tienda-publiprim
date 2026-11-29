<?php
/**
 * Consultas de lectura del catálogo (categorías, productos, materiales, acabados).
 * La tienda solo LEE estas tablas; las escribe Sistema-Publiprim.
 */
final class Catalog
{
    public const SORTS = [
        'newest'     => 'created_at DESC, id DESC',
        'price-asc'  => 'price_from ASC, name ASC',
        'price-desc' => 'price_from DESC, name ASC',
        'name'       => 'name ASC',
        'featured'   => 'is_featured DESC, sort_order ASC, name ASC',
    ];

    private PDO $db;
    private array $pricingCache = [];

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /** Categorías activas con conteo de productos activos */
    public function categories(): array
    {
        return $this->db->query(
            'SELECT c.id, c.name, c.slug, c.description, c.image_path,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1) AS product_count
               FROM categories c
              WHERE c.is_active = 1
              ORDER BY c.sort_order, c.name'
        )->fetchAll();
    }

    /** Materiales activos que se usan en al menos un producto activo (para filtros) */
    public function filterMaterials(): array
    {
        return $this->db->query(
            'SELECT DISTINCT m.id, m.name, m.sort_order
               FROM materials m
               JOIN product_materials pm ON pm.material_id = m.id
               JOIN products p ON p.id = pm.product_id AND p.is_active = 1
              WHERE m.is_active = 1
              ORDER BY m.sort_order, m.name'
        )->fetchAll();
    }

    /**
     * Subconsulta base del listado. price_from es:
     *  - fixed: base_price + recargo mínimo de material
     *  - area : precio por m² más bajo entre sus materiales activos
     */
    private function listingSql(): string
    {
        return '
            SELECT t.*,
                   CASE WHEN t.pricing_mode = \'area\'
                        THEN t.min_m2
                        ELSE t.base_price + COALESCE(t.min_surcharge, 0)
                   END AS price_from
              FROM (
                SELECT p.id, p.name, p.slug, p.short_description, p.pricing_mode, p.base_price,
                       p.production_hours, p.is_featured, p.sort_order, p.created_at, p.category_id,
                       c.name AS category_name, c.slug AS category_slug,
                       (SELECT pi.path FROM product_images pi
                         WHERE pi.product_id = p.id
                         ORDER BY pi.is_primary DESC, pi.sort_order, pi.id LIMIT 1) AS image_path,
                       (SELECT MIN(COALESCE(pm.price_per_m2, m.price_per_m2))
                          FROM product_materials pm
                          JOIN materials m ON m.id = pm.material_id AND m.is_active = 1
                         WHERE pm.product_id = p.id) AS min_m2,
                       (SELECT MIN(pm.unit_surcharge)
                          FROM product_materials pm
                          JOIN materials m ON m.id = pm.material_id AND m.is_active = 1
                         WHERE pm.product_id = p.id) AS min_surcharge
                  FROM products p
                  JOIN categories c ON c.id = p.category_id AND c.is_active = 1
                 WHERE p.is_active = 1
              ) t
             WHERE (t.pricing_mode = \'fixed\' OR t.min_m2 IS NOT NULL)';
    }

    public function featuredProducts(int $limit = 8): array
    {
        $stmt = $this->db->prepare($this->listingSql() . ' AND t.is_featured = 1 ORDER BY t.sort_order, t.name LIMIT ' . max(1, $limit));
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Búsqueda con filtros y paginación.
     * $filters: q, categories[] (slugs), price_min, price_max, material (id), max_hours, sort
     */
    public function search(array $filters, int $page = 1, int $perPage = 12): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(x.name LIKE :q1 OR x.short_description LIKE :q2 OR x.category_name LIKE :q3)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params[':q1'] = $params[':q2'] = $params[':q3'] = $like;
        }

        $categories = array_values(array_filter((array) ($filters['categories'] ?? []), 'is_string'));
        if ($categories) {
            $ph = [];
            foreach ($categories as $i => $slug) {
                $ph[] = ':cat' . $i;
                $params[':cat' . $i] = $slug;
            }
            $where[] = 'x.category_slug IN (' . implode(',', $ph) . ')';
        }

        if (is_numeric($filters['price_min'] ?? null)) {
            $where[] = 'price_from >= :pmin';
            $params[':pmin'] = (float) $filters['price_min'];
        }
        if (is_numeric($filters['price_max'] ?? null)) {
            $where[] = 'price_from <= :pmax';
            $params[':pmax'] = (float) $filters['price_max'];
        }
        if (ctype_digit((string) ($filters['material'] ?? ''))) {
            $where[] = 'EXISTS (SELECT 1 FROM product_materials pmf WHERE pmf.product_id = x.id AND pmf.material_id = :mat)';
            $params[':mat'] = (int) $filters['material'];
        }
        if (ctype_digit((string) ($filters['max_hours'] ?? ''))) {
            $where[] = 'x.production_hours <= :hours';
            $params[':hours'] = (int) $filters['max_hours'];
        }

        $sort = self::SORTS[$filters['sort'] ?? ''] ?? self::SORTS['newest'];

        // price_from es un alias calculado: se envuelve para poder filtrar/ordenar por él
        $base = 'SELECT * FROM (' . $this->listingSql() . ') x';
        $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        $count = $this->db->prepare('SELECT COUNT(*) FROM (' . $base . $sqlWhere . ') y');
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare($base . $sqlWhere . ' ORDER BY ' . $sort . ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset);
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    /** Producto activo por slug, con imágenes, materiales y acabados */
    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id FROM products p
               JOIN categories c ON c.id = p.category_id AND c.is_active = 1
              WHERE p.slug = ? AND p.is_active = 1'
        );
        $stmt->execute([$slug]);
        $id = $stmt->fetchColumn();
        return $id ? $this->findForPricing((int) $id) : null;
    }

    /**
     * Producto activo listo para calcular precios.
     * materials/finishes vienen indexados por id con el precio efectivo ya resuelto.
     */
    public function findForPricing(int $productId): ?array
    {
        if (array_key_exists($productId, $this->pricingCache)) {
            return $this->pricingCache[$productId];
        }

        $stmt = $this->db->prepare(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug
               FROM products p
               JOIN categories c ON c.id = p.category_id AND c.is_active = 1
              WHERE p.id = ? AND p.is_active = 1'
        );
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product) {
            return $this->pricingCache[$productId] = null;
        }

        $stmt = $this->db->prepare(
            'SELECT m.id, m.name, m.description,
                    COALESCE(pm.price_per_m2, m.price_per_m2) AS price_per_m2,
                    pm.unit_surcharge, pm.is_default
               FROM product_materials pm
               JOIN materials m ON m.id = pm.material_id AND m.is_active = 1
              WHERE pm.product_id = ?
              ORDER BY pm.is_default DESC, m.sort_order, m.name'
        );
        $stmt->execute([$productId]);
        $product['materials'] = [];
        foreach ($stmt->fetchAll() as $m) {
            $m['price_per_m2']   = (float) $m['price_per_m2'];
            $m['unit_surcharge'] = (float) $m['unit_surcharge'];
            $product['materials'][(int) $m['id']] = $m;
        }

        $stmt = $this->db->prepare(
            'SELECT f.id, f.name, f.description, f.price_type,
                    COALESCE(pf.price, f.price) AS price
               FROM product_finishes pf
               JOIN finishes f ON f.id = pf.finish_id AND f.is_active = 1
              WHERE pf.product_id = ?
              ORDER BY f.sort_order, f.name'
        );
        $stmt->execute([$productId]);
        $product['finishes'] = [];
        foreach ($stmt->fetchAll() as $f) {
            $f['price'] = (float) $f['price'];
            $product['finishes'][(int) $f['id']] = $f;
        }

        $stmt = $this->db->prepare(
            'SELECT path, alt_text FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id'
        );
        $stmt->execute([$productId]);
        $product['images'] = $stmt->fetchAll();

        foreach (['base_price', 'min_area', 'min_width', 'max_width', 'min_height', 'max_height'] as $k) {
            $product[$k] = $product[$k] === null ? null : (float) $product[$k];
        }
        $product['production_hours'] = (int) $product['production_hours'];

        return $this->pricingCache[$productId] = $product;
    }

    public function relatedProducts(int $categoryId, int $excludeId, int $limit = 4): array
    {
        $stmt = $this->db->prepare($this->listingSql() . ' AND t.category_id = ? AND t.id <> ? ORDER BY t.is_featured DESC, t.sort_order LIMIT ' . max(1, $limit));
        $stmt->execute([$categoryId, $excludeId]);
        return $stmt->fetchAll();
    }

    /** Texto de precio para tarjetas de listado */
    public static function priceLabel(array $p): string
    {
        if ($p['pricing_mode'] === 'area') {
            $label = 'Desde ' . money($p['price_from']) . '/m²';
            if ((float) $p['base_price'] > 0) {
                $label .= ' + ' . money($p['base_price']);
            }
            return $label;
        }
        return money($p['price_from']);
    }
}
