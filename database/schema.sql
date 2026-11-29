-- =====================================================================
-- Publiprim Store - Esquema de base de datos
-- Motor: MariaDB 10.4+ / MySQL 8+    Charset: utf8mb4
--
-- PROPIEDAD DE LAS TABLAS (quién escribe):
--   Sistema-Publiprim  -> settings, categories, materials, finishes,
--                         products, product_images, product_materials,
--                         product_finishes
--   Tienda (pública)   -> customers, orders, order_items, order_files,
--                         quote_requests, webhook_outbox
--   Ambos              -> orders.status / payment_status (Sistema),
--                         order_status_history (Sistema agrega filas)
-- =====================================================================

-- Uso (la base de datos se elige al importar):
--   mysql -uroot -e "CREATE DATABASE publiprim_store CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
--   mysql -uroot publiprim_store < database/schema.sql

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- Configuración general (datos de empresa, envío, pagos)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
  key_name    VARCHAR(100) NOT NULL,
  value       TEXT         NULL,
  description VARCHAR(255) NULL,
  updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (key_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Catálogo
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(120) NOT NULL,
  slug        VARCHAR(140) NOT NULL,
  description VARCHAR(500) NULL,
  image_path  VARCHAR(255) NULL COMMENT 'Relativo a public/uploads/',
  sort_order  INT          NOT NULL DEFAULT 0,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_slug (slug),
  KEY idx_categories_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS materials (
  id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  name         VARCHAR(120)  NOT NULL,
  description  VARCHAR(500)  NULL,
  price_per_m2 DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  sort_order   INT           NOT NULL DEFAULT 0,
  is_active    TINYINT(1)    NOT NULL DEFAULT 1,
  created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_materials_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- price_type:
--   unit     -> precio fijo por unidad
--   m2       -> precio por m² facturable (solo productos por área)
--   linear_m -> precio por metro lineal de perímetro (solo productos por área)
-- En productos de precio fijo, todos los acabados se cobran por unidad.
CREATE TABLE IF NOT EXISTS finishes (
  id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  name        VARCHAR(120)  NOT NULL,
  description VARCHAR(500)  NULL,
  price       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  price_type  ENUM('unit','m2','linear_m') NOT NULL DEFAULT 'unit',
  sort_order  INT           NOT NULL DEFAULT 0,
  is_active   TINYINT(1)    NOT NULL DEFAULT 1,
  created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_finishes_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- pricing_mode:
--   fixed -> precio por unidad = base_price + recargo de material + acabados
--   area  -> precio por unidad = base_price + (m² facturables × precio/m² del material) + acabados
--            m² facturables = MAX(ancho × alto, min_area)
CREATE TABLE IF NOT EXISTS products (
  id                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  category_id       INT UNSIGNED  NOT NULL,
  name              VARCHAR(160)  NOT NULL,
  slug              VARCHAR(180)  NOT NULL,
  short_description VARCHAR(255)  NULL,
  description       TEXT          NULL,
  pricing_mode      ENUM('fixed','area') NOT NULL DEFAULT 'fixed',
  base_price        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  min_area          DECIMAL(8,3)  NOT NULL DEFAULT 0.000 COMMENT 'm² mínimos cobrados (modo area)',
  min_width         DECIMAL(6,2)  NULL COMMENT 'metros',
  max_width         DECIMAL(6,2)  NULL,
  min_height        DECIMAL(6,2)  NULL,
  max_height        DECIMAL(6,2)  NULL,
  production_hours  SMALLINT UNSIGNED NOT NULL DEFAULT 48,
  is_featured       TINYINT(1)    NOT NULL DEFAULT 0,
  is_active         TINYINT(1)    NOT NULL DEFAULT 1,
  sort_order        INT           NOT NULL DEFAULT 0,
  created_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_slug (slug),
  KEY idx_products_category (category_id),
  KEY idx_products_active (is_active, is_featured, sort_order),
  CONSTRAINT fk_products_category FOREIGN KEY (category_id)
    REFERENCES categories (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_images (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  path       VARCHAR(255) NOT NULL COMMENT 'Relativo a public/uploads/',
  alt_text   VARCHAR(160) NULL,
  is_primary TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order INT          NOT NULL DEFAULT 0,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_product_images_product (product_id, is_primary, sort_order),
  CONSTRAINT fk_product_images_product FOREIGN KEY (product_id)
    REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- price_per_m2: sobrescribe el precio del material para este producto (NULL = usar el del material)
-- unit_surcharge: recargo fijo por unidad al elegir este material (útil en productos de precio fijo)
CREATE TABLE IF NOT EXISTS product_materials (
  product_id     INT UNSIGNED  NOT NULL,
  material_id    INT UNSIGNED  NOT NULL,
  price_per_m2   DECIMAL(10,2) NULL,
  unit_surcharge DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  is_default     TINYINT(1)    NOT NULL DEFAULT 0,
  PRIMARY KEY (product_id, material_id),
  KEY idx_product_materials_material (material_id),
  CONSTRAINT fk_pm_product  FOREIGN KEY (product_id)  REFERENCES products (id)  ON DELETE CASCADE,
  CONSTRAINT fk_pm_material FOREIGN KEY (material_id) REFERENCES materials (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- price: sobrescribe el precio del acabado para este producto (NULL = usar el del acabado)
CREATE TABLE IF NOT EXISTS product_finishes (
  product_id INT UNSIGNED  NOT NULL,
  finish_id  INT UNSIGNED  NOT NULL,
  price      DECIMAL(10,2) NULL,
  PRIMARY KEY (product_id, finish_id),
  KEY idx_product_finishes_finish (finish_id),
  CONSTRAINT fk_pf_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_pf_finish  FOREIGN KEY (finish_id)  REFERENCES finishes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Clientes y pedidos
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS customers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(150) NOT NULL,
  email          VARCHAR(190) NOT NULL,
  phone          VARCHAR(25)  NOT NULL,
  nit            VARCHAR(20)  NULL,
  oauth_provider VARCHAR(20)  NULL COMMENT 'google / facebook (futuro)',
  oauth_id       VARCHAR(190) NULL,
  external_id    INT          NULL COMMENT 'cliente.id_cliente en Sistema-Publiprim',
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customers_email (email),
  UNIQUE KEY uq_customers_oauth (oauth_provider, oauth_id),
  KEY idx_customers_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  order_number     VARCHAR(20)   NULL,
  public_token     CHAR(32)      NOT NULL COMMENT 'Token para que el cliente consulte su pedido',
  customer_id      INT UNSIGNED  NOT NULL,
  customer_name    VARCHAR(150)  NOT NULL,
  customer_email   VARCHAR(190)  NOT NULL,
  customer_phone   VARCHAR(25)   NOT NULL,
  customer_nit     VARCHAR(20)   NULL,
  delivery_method  ENUM('pickup','delivery') NOT NULL DEFAULT 'pickup',
  address          VARCHAR(255)  NULL,
  city             VARCHAR(100)  NULL,
  address_reference VARCHAR(255) NULL,
  notes            TEXT          NULL,
  payment_method   ENUM('transfer','cash','card_link') NOT NULL DEFAULT 'transfer',
  payment_status   ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  status           ENUM('pending','design','printing','cutting','finishing','ready','delivered','cancelled') NOT NULL DEFAULT 'pending',
  subtotal         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  shipping_cost    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  ip_address       VARCHAR(45)   NULL,
  external_id      INT           NULL COMMENT 'pedido.id_pedido en Sistema-Publiprim',
  synced_at        DATETIME      NULL,
  created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_number (order_number),
  UNIQUE KEY uq_orders_token (public_token),
  KEY idx_orders_customer (customer_id),
  KEY idx_orders_status (status, payment_status),
  KEY idx_orders_created (created_at),
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id)
    REFERENCES customers (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Los nombres y precios se copian (snapshot) para que el pedido no cambie
-- si luego se edita o elimina el producto en el catálogo.
CREATE TABLE IF NOT EXISTS order_items (
  id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  order_id      INT UNSIGNED  NOT NULL,
  product_id    INT UNSIGNED  NULL,
  product_name  VARCHAR(160)  NOT NULL,
  pricing_mode  ENUM('fixed','area') NOT NULL,
  material_id   INT UNSIGNED  NULL,
  material_name VARCHAR(120)  NULL,
  width         DECIMAL(6,2)  NULL,
  height        DECIMAL(6,2)  NULL,
  billable_area DECIMAL(8,3)  NULL,
  finishes      LONGTEXT      NULL COMMENT 'JSON: [{id,name,price_type,price,amount}]',
  unit_price    DECIMAL(12,2) NOT NULL,
  quantity      INT UNSIGNED  NOT NULL DEFAULT 1,
  line_total    DECIMAL(12,2) NOT NULL,
  notes         VARCHAR(500)  NULL,
  PRIMARY KEY (id),
  KEY idx_order_items_order (order_id),
  KEY idx_order_items_product (product_id),
  CONSTRAINT fk_order_items_order   FOREIGN KEY (order_id)   REFERENCES orders (id)   ON DELETE CASCADE,
  CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
  CONSTRAINT chk_order_items_finishes CHECK (finishes IS NULL OR JSON_VALID(finishes))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Archivos de diseño del cliente. Se guardan en storage/uploads/ (NO público).
CREATE TABLE IF NOT EXISTS order_files (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id      INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_path   VARCHAR(255) NOT NULL COMMENT 'Relativo a storage/uploads/',
  mime_type     VARCHAR(120) NULL,
  size_bytes    BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_order_files_order (order_id),
  CONSTRAINT fk_order_files_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id       INT UNSIGNED NOT NULL,
  status         VARCHAR(20)  NOT NULL,
  payment_status VARCHAR(20)  NULL,
  note           VARCHAR(500) NULL,
  changed_by     VARCHAR(150) NULL COMMENT 'Usuario del Sistema o "tienda"',
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_osh_order (order_id, created_at),
  CONSTRAINT fk_osh_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Solicitudes de cotización (formulario de contacto)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS quote_requests (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(150) NOT NULL,
  email       VARCHAR(190) NOT NULL,
  phone       VARCHAR(25)  NULL,
  message     TEXT         NOT NULL,
  product_id  INT UNSIGNED NULL,
  status      ENUM('new','contacted','quoted','closed') NOT NULL DEFAULT 'new',
  ip_address  VARCHAR(45)  NULL,
  external_id INT          NULL COMMENT 'cotizacion.id_cotizacion en Sistema-Publiprim',
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_quote_requests_status (status, created_at),
  CONSTRAINT fk_quote_requests_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Outbox de webhooks hacia Sistema-Publiprim
-- La tienda inserta el evento en la misma transacción que el pedido;
-- un despachador lo envía y reintenta si falla.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS webhook_outbox (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event           VARCHAR(60)  NOT NULL,
  aggregate_type  VARCHAR(30)  NOT NULL COMMENT 'order / quote',
  aggregate_id    INT UNSIGNED NOT NULL,
  payload         LONGTEXT     NOT NULL,
  status          ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_error      VARCHAR(500) NULL,
  next_attempt_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at         DATETIME     NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_outbox_pending (status, next_attempt_at),
  KEY idx_outbox_aggregate (aggregate_type, aggregate_id),
  CONSTRAINT chk_outbox_payload CHECK (JSON_VALID(payload))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
