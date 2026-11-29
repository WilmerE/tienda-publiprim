-- =====================================================================
-- Usuario MySQL de la TIENDA (lo usa tienda-publiprim en su .env).
-- Ejecutar UNA vez como root, cambiando la contraseña.
-- La tienda solo lee el catálogo y crea pedidos/cotizaciones. Nunca borra.
-- (El Sistema usa otro usuario: ver sistema_user.sql)
-- =====================================================================

CREATE USER IF NOT EXISTS 'pp_tienda'@'localhost' IDENTIFIED BY 'CAMBIAR_ESTA_CONTRASEÑA';

-- Catálogo y configuración: solo lectura
GRANT SELECT ON publiprim_store.settings          TO 'pp_tienda'@'localhost';
GRANT SELECT ON publiprim_store.categories        TO 'pp_tienda'@'localhost';
GRANT SELECT ON publiprim_store.materials         TO 'pp_tienda'@'localhost';
GRANT SELECT ON publiprim_store.finishes          TO 'pp_tienda'@'localhost';
GRANT SELECT ON publiprim_store.products          TO 'pp_tienda'@'localhost';
GRANT SELECT ON publiprim_store.product_images    TO 'pp_tienda'@'localhost';
GRANT SELECT ON publiprim_store.product_materials TO 'pp_tienda'@'localhost';
GRANT SELECT ON publiprim_store.product_finishes  TO 'pp_tienda'@'localhost';

-- Pedidos, clientes y cotizaciones: crear y actualizar (sin DELETE)
GRANT SELECT, INSERT, UPDATE ON publiprim_store.customers            TO 'pp_tienda'@'localhost';
GRANT SELECT, INSERT, UPDATE ON publiprim_store.orders               TO 'pp_tienda'@'localhost';
GRANT SELECT, INSERT         ON publiprim_store.order_items          TO 'pp_tienda'@'localhost';
GRANT SELECT, INSERT         ON publiprim_store.order_files          TO 'pp_tienda'@'localhost';
GRANT SELECT, INSERT         ON publiprim_store.order_status_history TO 'pp_tienda'@'localhost';
GRANT SELECT, INSERT, UPDATE ON publiprim_store.quote_requests       TO 'pp_tienda'@'localhost';
GRANT SELECT, INSERT, UPDATE ON publiprim_store.webhook_outbox       TO 'pp_tienda'@'localhost';

FLUSH PRIVILEGES;
