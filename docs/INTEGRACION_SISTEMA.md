# Integración Tienda ↔ Sistema-Publiprim

Este es el contrato entre `tienda-publiprim` (sitio público) y `Sistema-Publiprim-2024` (panel administrativo).

## 1. Arquitectura

```
┌──────────────────────┐   escribe catálogo (MySQL)    ┌──────────────────────┐
│  Sistema-Publiprim   │ ─────────────────────────────▶│   publiprim_store    │
│  (módulo "Tienda")   │   actualiza estados            │   (BD de la tienda)  │
│                      │◀──── webhook firmado ───────── │                      │
└──────────────────────┘   order.created / quote.created└──────────▲───────────┘
                                                                   │ lee catálogo,
                                                         ┌─────────┴──────────┐
                                                         │  tienda-publiprim  │
                                                         │  (público)         │
                                                         └────────────────────┘
```

**Regla:** cada tabla tiene un solo dueño que escribe.

| Tablas | Dueño | Sistema puede |
|---|---|---|
| `settings`, `categories`, `materials`, `finishes`, `products`, `product_images`, `product_materials`, `product_finishes` | Sistema | CRUD completo |
| `customers`, `orders`, `order_items`, `order_files`, `quote_requests` | Tienda | Leer; actualizar solo estados y `external_id` |
| `order_status_history` | Ambos | Insertar filas |
| `webhook_outbox` | Tienda | Leer, forzar reintento |

Los permisos exactos están en [`database/sistema_user.sql`](../database/sistema_user.sql).

## 2. Instalación

Hay dos bases con el mismo schema:

| Base | Contenido | Uso |
|---|---|---|
| `publiprim_store` | schema + `seed.sql` (configuración, **sin catálogo**) | Igual que en el VPS: comprueba que la tienda funcione vacía |
| `publiprim_store_espejo` | schema + `seed.sql` + `seed_demo.sql` (25 productos) | Desarrollo local (el `.env` local apunta aquí) |

```bash
# Producción / base limpia
mysql -uroot -e "CREATE DATABASE publiprim_store CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -uroot publiprim_store < database/schema.sql
mysql -uroot publiprim_store < database/seed.sql
mysql -uroot < database/tienda_user.sql    # usuario de la tienda (cambia la contraseña)
mysql -uroot < database/sistema_user.sql   # antes, cambia la contraseña

# Espejo con catálogo demo (solo local)
mysql -uroot -e "CREATE DATABASE publiprim_store_espejo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -uroot publiprim_store_espejo < database/schema.sql
mysql -uroot publiprim_store_espejo < database/seed.sql
mysql -uroot publiprim_store_espejo < database/seed_demo.sql

cp .env.example .env   # DB_DATABASE=publiprim_store en VPS, publiprim_store_espejo en local
```

`sistema_user.sql` da permisos sobre `publiprim_store`. Si el Sistema también debe trabajar con la espejo en local, repite los `GRANT` cambiando el nombre de la base.

En el VPS:
- Apunta el `DocumentRoot` del dominio de la tienda a `tienda-publiprim/public`. Además hay `.htaccess` que bloquean `app/`, `config/`, `storage/`, `database/` y `scripts/`.
- El usuario de PHP (p. ej. `www-data`) debe poder escribir en `storage/uploads/` y `public/uploads/`. El Sistema también debe poder escribir en `public/uploads/`.
- Cron cada minuto: `php /ruta/tienda-publiprim/scripts/dispatch_webhooks.php >> /ruta/tienda-publiprim/storage/logs/webhooks.log 2>&1`

## 3. Catálogo: lo que el Sistema debe gestionar

### Modelo de precios (`products.pricing_mode`)

| Modo | Precio unitario |
|---|---|
| `fixed` | `base_price` + `unit_surcharge` del material + Σ acabados (todos por unidad) |
| `area` | `base_price` + m² facturables × precio/m² del material + `unit_surcharge` + Σ acabados |

- **m² facturables** = `MAX(ancho × alto, min_area)`.
- **Precio/m² del material** = `product_materials.price_per_m2` si existe; si no, `materials.price_per_m2`.
- **Acabados** (`finishes.price_type`), con precio `product_finishes.price` si existe o `finishes.price`:
  - `unit`: precio fijo
  - `m2`: precio × m² facturables
  - `linear_m`: precio × perímetro 2 × (ancho + alto)
- Un producto `area` sin materiales activos **no aparece** en la tienda.
- La lógica de referencia está en `app/src/Pricing.php`. Si el Sistema calcula precios para cotizar, debe replicarla igual.

### Imágenes
- El Sistema guarda los archivos en `tienda-publiprim/public/uploads/products/` (o `.../categories/`).
- En la BD se guarda la ruta **relativa a `public/uploads/`**, por ejemplo `products/lona-impresa-1.jpg`.
- `product_images.is_primary = 1` marca la imagen principal. Si no hay ninguna marcada, se usa la de menor `sort_order`.
- Se recomienda JPG o WebP de 1200 px de ancho como máximo.

### Reglas para borrar o desactivar
- Usa `is_active = 0` en lugar de `DELETE`. Los pedidos guardan una copia de nombres y precios, pero `order_items.product_id` queda en `NULL` si se borra el producto.
- No se puede borrar una categoría que tenga productos (`ON DELETE RESTRICT`).

### Ajustes (`settings`)
`company_*`, `social_*`, `shipping_flat_rate`, `shipping_free_from`, `bank_transfer_info` y `store_open` (`0` pone la tienda en modo solo catálogo).

## 4. Pedidos

### Estados
- `orders.status`: `pending` → `design` → `printing` → `cutting` → `finishing` → `ready` → `delivered`, o `cancelled`.
- `orders.payment_status`: `pending`, `paid`, `failed`, `refunded`.
- `orders.payment_method`: `transfer`, `cash`, `card_link`. La tienda **nunca** recibe datos de tarjeta.

Cuando el Sistema cambia un estado, debe hacer las dos cosas en una sola transacción:
```sql
UPDATE orders SET status = 'printing', payment_status = 'paid' WHERE id = ?;
INSERT INTO order_status_history (order_id, status, payment_status, note, changed_by)
VALUES (?, 'printing', 'paid', 'Pago confirmado', '<usuario del Sistema>');
```
El cliente ve el historial en `order.php?t=<public_token>`.

### Archivos de diseño
Se guardan **fuera de la web** en `tienda-publiprim/storage/uploads/<order_files.stored_path>`. El Sistema los lee directamente del disco, ya que comparten servidor, y los sirve solo a usuarios autenticados.

## 5. Webhooks (Tienda → Sistema)

Configura `WEBHOOK_URL` y `WEBHOOK_SECRET` en el `.env` de la tienda. El mismo secreto va en el `.env` del Sistema.

```
POST {WEBHOOK_URL}
Content-Type: application/json
X-Publiprim-Event: order.created | quote.created
X-Publiprim-Delivery: <id de webhook_outbox>
X-Publiprim-Timestamp: <epoch en segundos>
X-Publiprim-Signature: sha256=<HMAC_SHA256(secret, timestamp + "." + body)>
```

El endpoint del Sistema debe:
1. **Verificar la firma** con `hash_equals` y rechazar si `|now - timestamp| > 300` segundos.
2. **Ser idempotente:** identificar el aviso por `X-Publiprim-Delivery` **junto con** `created_at` del payload (el número solo se repite si la BD de la tienda se reinicia o se restaura). Si ya lo procesó, responder 200 sin repetir la acción.
3. Responder **2xx** cuando termine. Opcionalmente puede devolver `{"external_id": <id_pedido o id_cotizacion>}`, que la tienda guarda en `orders.external_id` o `quote_requests.external_id`.
4. Si responde con cualquier otro código o hay timeout, la tienda reintenta con espera creciente (2, 4, 8… minutos, máximo 12 h). Después de 12 intentos marca el evento como `failed`.

### Payload `order.created`
```json
{
  "id": 1,
  "event": "order.created",
  "created_at": "2026-11-28T17:33:25-06:00",
  "source": "tienda-publiprim",
  "data": {
    "order": {
      "id": 1, "order_number": "WEB-00001", "status": "pending", "payment_status": "pending",
      "payment_method": "transfer", "delivery_method": "delivery",
      "address": "...", "city": "...", "address_reference": "...", "notes": "...",
      "subtotal": 940.0, "shipping_cost": 35.0, "total": 975.0, "currency": "GTQ",
      "tracking_url": "https://.../order.php?t=...", "created_at": "..."
    },
    "customer": { "id": 1, "name": "...", "email": "...", "phone": "55551234", "nit": "CF" },
    "items": [{
      "product_id": 7, "product_name": "Lona Impresa", "pricing_mode": "area",
      "material": "Lona Vinílica 13oz", "width": 2.0, "height": 1.0, "billable_area": 2.0,
      "finishes": [{ "id": 3, "name": "Laminado UV", "price_type": "m2", "price": 25, "amount": 50 }],
      "unit_price": 205.0, "quantity": 3, "line_total": 615.0, "notes": null
    }],
    "files": [{ "id": 1, "original_name": "diseno.pdf", "stored_path": "orders/2026/11/WEB-00001/ab12.pdf", "mime_type": "application/pdf", "size_bytes": 2400000 }]
  }
}
```

### Payload `quote.created`
```json
{ "id": 2, "event": "quote.created", "data": { "quote": {
  "id": 1, "name": "...", "email": "...", "phone": "...", "message": "...", "product_id": 4, "created_at": "..."
}}}
```

### Correspondencia con las tablas del Sistema
| Tienda | Sistema (`publiprim`) |
|---|---|
| `customer.name`, `customer.phone` | `cliente.nombre`, `cliente.telefono` (buscar primero por teléfono) |
| `order` | `pedido` (`path_order` puede apuntar a la carpeta de archivos) |
| `quote` | `cotizacion` |

## 6. Estado del módulo en el Sistema

Implementado en `Sistema-Publiprim-2024` (ver su `docs/TIENDA_MODULO.md`):

- Menú **Tienda**: resumen, pedidos web, solicitudes, productos, materiales/acabados/categorías y configuración.
- Receptor de avisos: `controllers/tienda_webhook.php` → `WEBHOOK_URL=https://<sistema>/controllers/tienda_webhook.php`.
- **Opción A:** el aviso solo notifica. «Pasar a producción» crea el pedido interno a mano y guarda su número en `orders.external_id`; «Crear cotización» hace lo mismo con `quote_requests.external_id`.
- La maqueta antigua `admin/` de la tienda se eliminó.

Pendiente: correos de confirmación al cliente (Brevo) e inicio de sesión de clientes (Google/Facebook).
