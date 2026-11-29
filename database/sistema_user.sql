-- =====================================================================
-- Usuario MySQL para que Sistema-Publiprim gestione la tienda.
-- Ejecutar UNA vez como root, cambiando la contraseña.
-- Permisos mínimos según la propiedad de cada tabla.
-- =====================================================================

CREATE USER IF NOT EXISTS 'pp_sistema_store'@'localhost' IDENTIFIED BY 'CAMBIAR_ESTA_CONTRASEÑA';

-- Catálogo y configuración: el Sistema es dueño (CRUD completo)
GRANT SELECT, INSERT, UPDATE, DELETE ON publiprim_store.settings          TO 'pp_sistema_store'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON publiprim_store.categories        TO 'pp_sistema_store'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON publiprim_store.materials         TO 'pp_sistema_store'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON publiprim_store.finishes          TO 'pp_sistema_store'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON publiprim_store.products          TO 'pp_sistema_store'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON publiprim_store.product_images    TO 'pp_sistema_store'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON publiprim_store.product_materials TO 'pp_sistema_store'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON publiprim_store.product_finishes  TO 'pp_sistema_store'@'localhost';

-- Pedidos/clientes/cotizaciones: los crea la tienda; el Sistema lee y actualiza estados
GRANT SELECT                 ON publiprim_store.customers      TO 'pp_sistema_store'@'localhost';
GRANT UPDATE (external_id)   ON publiprim_store.customers      TO 'pp_sistema_store'@'localhost';
GRANT SELECT                 ON publiprim_store.orders         TO 'pp_sistema_store'@'localhost';
GRANT UPDATE (status, payment_status, external_id, synced_at) ON publiprim_store.orders TO 'pp_sistema_store'@'localhost';
GRANT SELECT                 ON publiprim_store.order_items    TO 'pp_sistema_store'@'localhost';
GRANT SELECT                 ON publiprim_store.order_files    TO 'pp_sistema_store'@'localhost';
GRANT SELECT, INSERT         ON publiprim_store.order_status_history TO 'pp_sistema_store'@'localhost';
GRANT SELECT                 ON publiprim_store.quote_requests TO 'pp_sistema_store'@'localhost';
GRANT UPDATE (status, external_id) ON publiprim_store.quote_requests TO 'pp_sistema_store'@'localhost';

-- Monitoreo y reintento manual de webhooks
GRANT SELECT                 ON publiprim_store.webhook_outbox TO 'pp_sistema_store'@'localhost';
GRANT UPDATE (status, next_attempt_at, attempts) ON publiprim_store.webhook_outbox TO 'pp_sistema_store'@'localhost';

FLUSH PRIVILEGES;
