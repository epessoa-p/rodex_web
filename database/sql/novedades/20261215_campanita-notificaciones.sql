-- ==================================================================
--  RODEX · NOVEDAD: Campanita de notificaciones  (2026-12-15)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si la novedad ya existe (mismo slug), no se duplica.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de:
--        1. 20261215_notifications.sql  (crea la tabla system_updates)
--      y cuando el código de esta función ya esté subido (si no, los
--      usuarios leerían sobre algo que todavía no ven).
--
--  QUÉ HACE
--    · Publica en la campanita la novedad "Campanita de notificaciones".
--      Para corregir el texto después: Sistema → Novedades → Editar.
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

INSERT IGNORE INTO `system_updates` (`slug`, `title`, `kind`, `version`, `body`, `published_at`, `created_at`, `updated_at`) VALUES
('2026-12-15-campanita-notificaciones', 'Nuevo: campanita de notificaciones', 'feature', NULL,
 'Arriba a la derecha (en la web y en la app) tienes una campanita que te avisa de lo importante: productos agotados o con stock bajo, cuotas y préstamos vencidos, compras por pagar, citas de hoy, OTs terminadas sin entregar, caja abierta desde ayer y alertas de precio.\nCada aviso te lleva directo a la pantalla para resolverlo. En la pestaña Novedades verás las mejoras de Rodex.',
 NOW(), NOW(), NOW());
