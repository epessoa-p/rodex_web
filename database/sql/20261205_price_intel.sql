-- ==================================================================
--  RODEX · ANÁLISIS DE PRECIOS (competencia y proveedores)  (2026-12-05)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si ya se ejecutó antes, no duplica ni borra nada.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de:
--        1. purchases_v1.sql            (proveedores y compras)
--        2. 20261012_price_history.sql  (historial de precios)
--      y ANTES de subir el código nuevo al servidor.
--      No depende de 20261205_payment_accounts.sql: da igual cuál va primero.
--
--  QUÉ HACE
--    · Crea competitors (tiendas de la competencia) y
--      price_observations (precios vistos o cotizados, con foto).
--    · Agrega companies.min_margin_pct (margen mínimo del sugerido;
--      vacío = 15 %).
--    · Crea los permisos price-intel.view / capture / apply y los
--      asigna a quien ya ve productos (aplicar: a quien cambia precios).
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

CREATE TABLE IF NOT EXISTS `competitors` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` BIGINT UNSIGNED NOT NULL,
    `name`       VARCHAR(150) NOT NULL,
    `location`   VARCHAR(255) NULL,
    `notes`      VARCHAR(500) NULL,
    `active`     TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `cmp_company_name` (`company_id`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `price_observations` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id`    BIGINT UNSIGNED NOT NULL,
    `product_id`    BIGINT UNSIGNED NOT NULL,
    `source_type`   VARCHAR(20) NOT NULL,
    `competitor_id` BIGINT UNSIGNED NULL,
    `supplier_id`   BIGINT UNSIGNED NULL,
    `price`         DECIMAL(12,2) NOT NULL,
    `observed_at`   DATE NOT NULL,
    `photo_path`    VARCHAR(255) NULL,
    `notes`         VARCHAR(500) NULL,
    `user_id`       BIGINT UNSIGNED NULL,
    `created_at`    TIMESTAMP NULL DEFAULT NULL,
    `updated_at`    TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `po_company_product_date` (`company_id`, `product_id`, `observed_at`),
    KEY `po_competitor` (`competitor_id`),
    KEY `po_supplier` (`supplier_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'min_margin_pct');
SET @sql := IF(@c1 = 0,
    'ALTER TABLE `companies` ADD COLUMN `min_margin_pct` DECIMAL(5,2) NULL',
    'SELECT "companies.min_margin_pct ya existe" AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ── Permisos ─────────────────────────────────────────────────
INSERT IGNORE INTO `permissions` (`name`, `slug`, `module`, `description`, `created_at`, `updated_at`) VALUES
('Ver Análisis de precios',            'price-intel.view',    'price_intel', NULL, NOW(), NOW()),
('Registrar precios de competencia',   'price-intel.capture', 'price_intel', NULL, NOW(), NOW()),
('Aplicar precio sugerido',            'price-intel.apply',   'price_intel', NULL, NOW(), NOW());

INSERT IGNORE INTO `role_permission` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r, `permissions` p
WHERE r.slug IN ('admin', 'manager')
  AND p.slug IN ('price-intel.view', 'price-intel.capture', 'price-intel.apply');

-- Cargos de cada empresa: quien ve productos, ve y registra; quien puede
-- cambiar precios, además aplica el sugerido.
INSERT IGNORE INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.role_id, p.id
FROM `role_permission` rp
JOIN `permissions` src ON src.id = rp.permission_id AND src.slug = 'products.view'
JOIN `permissions` p ON p.slug IN ('price-intel.view', 'price-intel.capture');

INSERT IGNORE INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.role_id, p.id
FROM `role_permission` rp
JOIN `permissions` src ON src.id = rp.permission_id AND src.slug = 'products.prices'
JOIN `permissions` p ON p.slug = 'price-intel.apply';

-- Verificación (opcional):
-- SELECT slug FROM permissions WHERE module = 'price_intel';
