-- ==================================================================
--  RODEX · NOVEDAD: Sección Mercado completa  (2026-12-06)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si la novedad ya existe (mismo slug), no se duplica.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de:
--        1. 20261215_notifications.sql  (crea la tabla system_updates)
--        2. 20261205_price_intel.sql    (Análisis de precios)
--        3. 20261206_market_board.sql   (Tablero de mercado)
--      y cuando el código de la sección Mercado ya esté subido.
--
--  QUÉ HACE
--    · Publica en la campanita UNA sola novedad con toda la sección
--      Mercado (análisis de precios + tablero).
--    · Pasa a borrador las dos novedades sueltas que hablaban de lo mismo
--      ("Análisis de precios" y "Tablero de mercado"), para que no se
--      repita. Si existen, quedan guardadas: se pueden volver a publicar
--      en Sistema → Novedades.
--    · Para corregir el texto después: Sistema → Novedades → Editar.
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

INSERT IGNORE INTO `system_updates` (`slug`, `title`, `kind`, `version`, `body`, `published_at`, `created_at`, `updated_at`) VALUES
('2026-12-06-seccion-mercado', 'Nuevo: sección Mercado (precios de la competencia y proveedores)', 'feature', NULL,
 'En el menú hay una sección nueva, Mercado, para saber si tus precios son competitivos y si compras al mejor proveedor.\n· Tablero: una matriz para ver de un vistazo los precios de la competencia. Puedes cruzar productos, tiendas o marcas. Cada celda indica si estás más caro o más barato, y puedes dejar comentarios, tareas y etiquetas para tu equipo.\n· Alertas de precio: te avisa si estás más caro que la competencia, si estás muy barato o si tu margen quedó bajo.\n· Competencia: compara tu precio con el de otras tiendas, producto por producto.\n· Mejor proveedor: compara lo que te cobra cada proveedor y cuánto podrías ahorrar.\n· Precios registrados: anota los precios que ves en otras tiendas, también desde la app en segundos, con foto de la etiqueta y la marca. Guarda también las cotizaciones de tus proveedores.\n· Competidores: la lista de tiendas que sigues.\n· Precio sugerido: te propone un precio que nunca baja de tu costo más el margen mínimo, y lo aplicas con un clic.\nLa ven los usuarios con permiso de Análisis de precios en su cargo.',
 NOW(), NOW(), NOW());

-- Las novedades sueltas de lo mismo pasan a borrador (no se borran).
UPDATE `system_updates`
   SET `published_at` = NULL, `updated_at` = NOW()
 WHERE `slug` IN ('2026-12-05-analisis-precios', '2026-12-06-tablero-mercado')
   AND `published_at` IS NOT NULL;

-- Verificación (opcional):
-- SELECT slug, title, published_at FROM system_updates ORDER BY published_at DESC;
