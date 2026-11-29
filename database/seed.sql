-- =====================================================================
-- Publiprim Store - Configuración base (aplica a TODAS las bases)
-- Producción (VPS): schema.sql + seed.sql  -> tienda vacía, el catálogo
--                   lo carga Sistema-Publiprim.
-- Local / pruebas:  schema.sql + seed.sql + seed_demo.sql
--
--   mysql -uroot publiprim_store < database/seed.sql
-- =====================================================================

-- INSERT IGNORE: no sobrescribe valores ya editados desde el Sistema si se vuelve a ejecutar
INSERT IGNORE INTO settings (key_name, value, description) VALUES
  ('company_name',          'Publiprim', 'Nombre comercial'),
  ('company_slogan',        'Impresión a gran formato y diseño digital.', 'Eslogan del pie de página'),
  ('company_address',       'Guatemala', 'Dirección física'),
  ('company_map_url',       '#', 'Enlace a Google Maps'),
  ('company_email',         'publiprimgln16@gmail.com', 'Correo de contacto'),
  ('company_phone',         '50233848226', 'Teléfono en formato internacional sin + (también se usa en WhatsApp)'),
  ('company_phone_display', '3384-8226', 'Teléfono como se muestra al público'),
  ('social_facebook',       '#', 'URL de Facebook'),
  ('social_instagram',      '#', 'URL de Instagram'),
  ('social_whatsapp',       'https://wa.me/50233848226', 'URL de WhatsApp'),
  ('shipping_flat_rate',    '35.00', 'Costo de envío a domicilio (Q)'),
  ('shipping_free_from',    '0', 'Envío gratis desde este subtotal (Q). 0 = desactivado'),
  ('bank_transfer_info',    'Banco: Banrural\nTipo de cuenta: Ahorro\nNo. de cuenta: 4069139994', 'Instrucciones para transferencia o depósito'),
  ('store_open',            '1', '1 = la tienda acepta pedidos, 0 = solo catálogo');
