-- ==================================================================
--  RODEX · SEGURIDAD: registro de inicios de sesión y bloqueo de IPs  (2026-12-07)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si ya se ejecutó antes, no duplica ni borra nada.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      No depende de ningún otro script: se puede correr en cualquier
--      momento, pero ANTES de subir el código nuevo al servidor.
--
--  QUÉ HACE
--    · Crea login_attempts: cada intento de inicio de sesión (web y app),
--      correcto o fallido, con IP y navegador. Se borran solos a los 90 días.
--    · Crea blocked_ips: IPs bloqueadas (automático tras muchos fallos,
--      o a mano desde Sistema → Seguridad).
--    · Crea trusted_ips: IPs de confianza (ej. la oficina) que nunca se
--      bloquean.
--    · No crea permisos: la pantalla Seguridad es solo del super admin.
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip`         VARCHAR(45) NOT NULL,
    `login`      VARCHAR(190) NOT NULL,
    `user_id`    BIGINT UNSIGNED NULL,
    `success`    TINYINT(1) NOT NULL DEFAULT 0,
    `channel`    VARCHAR(10) NOT NULL DEFAULT 'web',
    `user_agent` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `la_ip_date` (`ip`, `created_at`),
    KEY `la_date` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `blocked_ips` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip`            VARCHAR(45) NOT NULL,
    `reason`        VARCHAR(255) NULL,
    `auto`          TINYINT(1) NOT NULL DEFAULT 0,
    `blocked_until` TIMESTAMP NULL DEFAULT NULL,
    `blocked_by`    BIGINT UNSIGNED NULL,
    `hits`          INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`    TIMESTAMP NULL DEFAULT NULL,
    `updated_at`    TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `bi_ip` (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `trusted_ips` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip`         VARCHAR(45) NOT NULL,
    `label`      VARCHAR(100) NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ti_ip` (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verificación (opcional):
-- SHOW TABLES LIKE '%_ips'; SHOW TABLES LIKE 'login_attempts';
