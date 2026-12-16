-- ==================================================================
--  RODEX · NOTIFICACIONES: Novedades del sistema  (2026-12-15)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si ya se ejecutó antes, no duplica ni borra nada.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      No depende de ningún otro script: se puede correr en cualquier
--      momento, pero ANTES de subir el código nuevo al servidor.
--      Las novedades nuevas ya no llevan script: llegan solas desde
--      database/novedades/ (programadas para el día siguiente 09:00).
--
--  QUÉ HACE
--    · Crea system_updates: las novedades de Rodex que se muestran en la
--      campanita (las publica el super admin en Sistema → Novedades o
--      llegan solas con el código desde database/novedades/).
--    · Agrega users.updates_seen_at: hasta cuándo cada usuario ya vio las
--      novedades (para el contador de "no leídas").
--    · Los avisos de la campanita (stock bajo, cuotas vencidas, etc.) NO
--      necesitan tablas: se calculan con los datos que ya existen.
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

CREATE TABLE IF NOT EXISTS `system_updates` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`         VARCHAR(80) NOT NULL,
    `title`        VARCHAR(150) NOT NULL,
    `kind`         VARCHAR(20) NOT NULL DEFAULT 'feature',
    `version`      VARCHAR(20) NULL,
    `body`         TEXT NULL,
    `published_at` TIMESTAMP NULL DEFAULT NULL,
    `created_by`   BIGINT UNSIGNED NULL,
    `created_at`   TIMESTAMP NULL DEFAULT NULL,
    `updated_at`   TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `su_slug` (`slug`),
    KEY `su_published` (`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'updates_seen_at');
SET @sql := IF(@c1 = 0,
    'ALTER TABLE `users` ADD COLUMN `updates_seen_at` TIMESTAMP NULL DEFAULT NULL',
    'SELECT "users.updates_seen_at ya existe" AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Novedades iniciales (para que la campanita no arranque vacía).
INSERT IGNORE INTO `system_updates` (`slug`, `title`, `kind`, `version`, `body`, `published_at`, `created_at`, `updated_at`) VALUES
('2026-12-06-tablero-mercado', 'Nuevo: Tablero de mercado', 'feature', NULL,
 'En el menú Mercado → Tablero ves los precios de la competencia en una matriz (productos, tiendas o marcas).\nCada celda muestra si estás más caro o más barato, y puedes dejar comentarios, tareas y etiquetas para tu equipo.',
 '2026-12-06 09:00:00', NOW(), NOW()),
('2026-12-07-seguridad-login', 'Más seguridad al iniciar sesión', 'improvement', NULL,
 'Si alguien intenta adivinar contraseñas, el sistema frena los intentos y, si insiste, bloquea su conexión 24 horas.\nMientras dura la espera, el botón de ingresar queda desactivado con una cuenta regresiva.',
 '2026-12-07 09:00:00', NOW(), NOW());

-- Verificación (opcional):
-- SELECT slug, title, published_at FROM system_updates ORDER BY published_at DESC;
