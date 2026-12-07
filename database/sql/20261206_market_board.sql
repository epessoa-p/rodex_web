-- ==================================================================
--  RODEX · TABLERO DE MERCADO (matriz de precios con comentarios)  (2026-12-06)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si ya se ejecutó antes, no duplica ni borra nada.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de:
--        1. 20261205_price_intel.sql  (competidores y precios registrados)
--      y ANTES de subir el código nuevo al servidor.
--
--  QUÉ HACE
--    · Agrega price_observations.brand_id: la marca que ofrece la tienda
--      (vacío = la marca del producto).
--    · Crea market_cells: estado/etiqueta de cada celda del tablero
--      (ej. producto × tienda).
--    · Crea market_cell_comments: comentarios y tareas de cada celda.
--    · No crea permisos nuevos: usa los de Análisis de precios
--      (ver = price-intel.view, comentar/etiquetar = price-intel.capture).
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'price_observations' AND COLUMN_NAME = 'brand_id');
SET @sql := IF(@c1 = 0,
    'ALTER TABLE `price_observations` ADD COLUMN `brand_id` BIGINT UNSIGNED NULL AFTER `supplier_id`, ADD KEY `po_brand` (`brand_id`)',
    'SELECT "price_observations.brand_id ya existe" AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Una fila por celda que tenga etiqueta o comentarios.
-- cell_key: dimensiones ordenadas, ej. "c:3|p:12" (tienda 3 × producto 12).
CREATE TABLE IF NOT EXISTS `market_cells` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id`    BIGINT UNSIGNED NOT NULL,
    `cell_key`      VARCHAR(80) NOT NULL,
    `product_id`    BIGINT UNSIGNED NULL,
    `competitor_id` BIGINT UNSIGNED NULL,
    `brand_id`      BIGINT UNSIGNED NULL,
    `flag`          VARCHAR(20) NULL,
    `updated_by`    BIGINT UNSIGNED NULL,
    `created_at`    TIMESTAMP NULL DEFAULT NULL,
    `updated_at`    TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `mc_company_key` (`company_id`, `cell_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `market_cell_comments` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id`     BIGINT UNSIGNED NOT NULL,
    `market_cell_id` BIGINT UNSIGNED NOT NULL,
    `user_id`        BIGINT UNSIGNED NULL,
    `body`           TEXT NOT NULL,
    `is_task`        TINYINT(1) NOT NULL DEFAULT 0,
    `done_at`        TIMESTAMP NULL DEFAULT NULL,
    `done_by`        BIGINT UNSIGNED NULL,
    `created_at`     TIMESTAMP NULL DEFAULT NULL,
    `updated_at`     TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `mcc_cell` (`market_cell_id`),
    KEY `mcc_company_task` (`company_id`, `is_task`, `done_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verificación (opcional):
-- SHOW TABLES LIKE 'market_%';
