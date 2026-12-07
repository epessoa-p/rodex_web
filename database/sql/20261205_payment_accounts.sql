-- ==================================================================
--  RODEX · FORMA DE PAGO → CUENTA DE TESORERÍA  (2026-12-05)
-- ==================================================================
--
--  >>> SEGURO DE RE-EJECUTAR: SÍ <<<
--      Si la columna ya existe, solo muestra un aviso y no cambia nada.
--
--  >>> ORDEN DE EJECUCIÓN <<<
--      Ejecutar DESPUÉS de:
--        1. purchases_v1.sql                   (cuentas de tesorería)
--        2. 20260929_company_pos_settings.sql  (ajustes del POS)
--        3. 20260930_company_payment_methods.sql (formas de pago)
--      y ANTES de subir el código nuevo al servidor.
--      No depende de 20261205_price_intel.sql: da igual cuál va primero.
--
--  QUÉ HACE
--    · Agrega companies.payment_accounts ("qr:5,transferencia:7").
--      Lo cobrado por QR/transferencia/tarjeta sigue en la caja (no en
--      el cajón) y además sube el saldo de la cuenta vinculada.
--    · Vacío = sin vincular (funciona como antes).
--
--  CÓMO: phpMyAdmin → elegir la base → pestaña SQL → pegar TODO el
--        archivo → Continuar.
-- ==================================================================

SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'payment_accounts');
SET @sql := IF(@c1 = 0,
    'ALTER TABLE `companies` ADD COLUMN `payment_accounts` VARCHAR(255) NULL',
    'SELECT "companies.payment_accounts ya existe" AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
