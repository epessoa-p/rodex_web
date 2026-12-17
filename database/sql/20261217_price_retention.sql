-- ==================================================================
--  RODEX · MERCADO: limpieza automática de precios antiguos  (2026-12-17)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si ya se ejecutó antes, no duplica ni borra nada.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de:
--        1. 20261205_price_intel.sql  (Análisis de precios)
--      y ANTES de subir el código nuevo al servidor.
--
--  QUÉ HACE
--    · Agrega companies.price_retention_months: cada cuántos meses hacia
--      atrás se borran solos los precios de la competencia y las
--      cotizaciones (3, 4, 6, 12 o 24). Vacío = no borrar nada (así quedan
--      todas las empresas al ejecutarlo: no se borra nada hasta que lo
--      elijan en Mercado → Configuración).
--    · No crea permisos: la pantalla usa price-intel.apply.
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'price_retention_months');
SET @sql := IF(@c1 = 0,
    'ALTER TABLE `companies` ADD COLUMN `price_retention_months` TINYINT UNSIGNED NULL DEFAULT NULL',
    'SELECT "companies.price_retention_months ya existe" AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verificación (opcional):
-- SELECT id, name, price_retention_months FROM companies;
