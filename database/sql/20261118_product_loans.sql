-- ==================================================================
--  RODEX · PRÉSTAMOS DE REPUESTOS  (2026-11-18)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si ya se ejecutó antes, no duplica ni borra nada.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de:
--        1. sales_v1.sql     (ventas)
--        2. clients_v1.sql   (clientes)
--        3. workshop_v1.sql  (mecánicos; si la empresa no usa Taller,
--                             igual se puede ejecutar)
--      y ANTES de subir el código nuevo al servidor.
--
--  QUÉ HACE
--    · Crea las tablas de préstamos: product_loans, product_loan_items
--      y product_loan_settlements (cómo se cerró cada repuesto).
--    · Crea los permisos loans.view / loans.create / loans.settle y los
--      asigna a quien ya vende (POS o crear ventas) o ve ventas.
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

CREATE TABLE IF NOT EXISTS `product_loans` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id`     BIGINT UNSIGNED NOT NULL,
    `branch_id`      BIGINT UNSIGNED NULL,
    `warehouse_id`   BIGINT UNSIGNED NOT NULL,
    `code`           VARCHAR(20) NOT NULL,
    `client_id`      BIGINT UNSIGNED NULL,
    `mechanic_id`    BIGINT UNSIGNED NULL,
    `borrower_name`  VARCHAR(255) NOT NULL,
    `borrower_phone` VARCHAR(30) NULL,
    `loan_date`      DATETIME NOT NULL,
    `due_date`       DATE NULL,
    `status`         VARCHAR(10) NOT NULL DEFAULT 'open',
    `notes`          TEXT NULL,
    `user_id`        BIGINT UNSIGNED NULL,
    `closed_at`      DATETIME NULL,
    `created_at`     TIMESTAMP NULL DEFAULT NULL,
    `updated_at`     TIMESTAMP NULL DEFAULT NULL,
    `deleted_at`     TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `pln_company_code` (`company_id`, `code`),
    KEY `pln_company_status_due` (`company_id`, `status`, `due_date`),
    KEY `pln_client` (`client_id`),
    KEY `pln_mechanic` (`mechanic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_loan_items` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `product_loan_id` BIGINT UNSIGNED NOT NULL,
    `product_id`      BIGINT UNSIGNED NOT NULL,
    `quantity`        INT UNSIGNED NOT NULL,
    `unit_price`      DECIMAL(12,2) NOT NULL DEFAULT 0,
    `returned_qty`    INT UNSIGNED NOT NULL DEFAULT 0,
    `sold_qty`        INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`      TIMESTAMP NULL DEFAULT NULL,
    `updated_at`      TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `pli_loan` (`product_loan_id`),
    KEY `pli_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_loan_settlements` (
    `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `product_loan_item_id` BIGINT UNSIGNED NOT NULL,
    `type`                 VARCHAR(10) NOT NULL,
    `quantity`             INT UNSIGNED NOT NULL,
    `sale_id`              BIGINT UNSIGNED NULL,
    `user_id`              BIGINT UNSIGNED NULL,
    `created_at`           TIMESTAMP NULL DEFAULT NULL,
    `updated_at`           TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `pls_item` (`product_loan_item_id`),
    KEY `pls_sale` (`sale_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Permisos ─────────────────────────────────────────────────
INSERT IGNORE INTO `permissions` (`name`, `slug`, `module`, `description`, `created_at`, `updated_at`) VALUES
('Ver Préstamos',     'loans.view',   'loans', NULL, NOW(), NOW()),
('Prestar repuestos', 'loans.create', 'loans', NULL, NOW(), NOW()),
('Cerrar Préstamos (devolver / vender)', 'loans.settle', 'loans', NULL, NOW(), NOW());

INSERT IGNORE INTO `role_permission` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r, `permissions` p
WHERE r.slug IN ('admin', 'manager')
  AND p.slug IN ('loans.view', 'loans.create', 'loans.settle');

INSERT IGNORE INTO `role_permission` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r, `permissions` p
WHERE r.slug = 'cashier'
  AND p.slug IN ('loans.view', 'loans.create');

-- Roles de los cargos de cada empresa (slugs propios): quien ya puede vender
-- (POS o crear ventas) recibe todo; quien solo ve ventas, puede ver préstamos.
INSERT IGNORE INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.role_id, p.id
FROM `role_permission` rp
JOIN `permissions` src ON src.id = rp.permission_id AND src.slug IN ('pos.access', 'sales.create')
JOIN `permissions` p ON p.slug IN ('loans.view', 'loans.create', 'loans.settle');

INSERT IGNORE INTO `role_permission` (`role_id`, `permission_id`)
SELECT DISTINCT rp.role_id, p.id
FROM `role_permission` rp
JOIN `permissions` src ON src.id = rp.permission_id AND src.slug = 'sales.view'
JOIN `permissions` p ON p.slug = 'loans.view';

-- Verificación (opcional):
-- SELECT slug FROM permissions WHERE module = 'loans';
