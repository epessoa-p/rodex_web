-- ==================================================================
--  RODEX · NOVEDAD: Análisis de precios (sección Mercado)  (2026-12-05)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si la novedad ya existe (mismo slug), no se duplica.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de:
--        1. 20261215_notifications.sql  (crea la tabla system_updates)
--        2. 20261205_price_intel.sql    (módulo Análisis de precios)
--      y cuando el código de Análisis de precios ya esté subido.
--
--  QUÉ HACE
--    · Publica en la campanita la novedad "Análisis de precios".
--      Para corregir el texto después: Sistema → Novedades → Editar.
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

INSERT IGNORE INTO `system_updates` (`slug`, `title`, `kind`, `version`, `body`, `published_at`, `created_at`, `updated_at`) VALUES
('2026-12-05-analisis-precios', 'Nuevo: Análisis de precios (sección Mercado)', 'feature', NULL,
 'En el menú hay una sección nueva, Mercado, para saber si tus precios son competitivos y si compras al mejor proveedor.\n· Registra los precios que ves en otras tiendas desde la app, en segundos y con foto de la etiqueta.\n· Guarda también las cotizaciones de tus proveedores.\n· Alertas de precio: te avisa si estás más caro que la competencia, si estás muy barato o si tu margen quedó bajo.\n· Mejor proveedor: compara lo que te cobra cada proveedor y cuánto podrías ahorrar.\n· Precio sugerido: te propone un precio que nunca baja de tu costo más el margen mínimo, y lo aplicas con un clic.',
 NOW(), NOW(), NOW());
