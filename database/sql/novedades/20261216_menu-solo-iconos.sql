-- ==================================================================
--  RODEX · NOVEDAD: Menú lateral contraído con iconos  (2026-12-16)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si la novedad ya existe (mismo slug), no se duplica.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de 20261215_notifications.sql (crea la tabla
--      system_updates) y cuando el código del menú ya esté subido.
--
--  QUÉ HACE
--    · Publica en la campanita la novedad "Menú contraído con iconos".
--      Para corregir el texto después: Sistema → Novedades → Editar.
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

INSERT IGNORE INTO `system_updates` (`slug`, `title`, `kind`, `version`, `body`, `published_at`, `created_at`, `updated_at`) VALUES
('2026-12-16-menu-solo-iconos', 'Mejora: menú lateral contraído con iconos', 'improvement', NULL,
 'Al contraer el menú lateral con el botón ☰ (en computadora), ya no desaparece: queda una barra angosta con los iconos de cada opción.\n· Pasa el mouse sobre un icono para ver su nombre.\n· Un clic en el icono te lleva a esa pantalla.\n· Vuelve a tocar ☰ para ver el menú completo. Rodex recuerda cómo lo dejaste.',
 NOW(), NOW(), NOW());
