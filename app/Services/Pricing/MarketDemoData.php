<?php

namespace App\Services\Pricing;

use App\Models\Company;
use App\Models\Pricing\Competitor;
use App\Models\Pricing\MarketCell;
use Illuminate\Support\Facades\DB;

/**
 * Datos de prueba de la sección Mercado para una empresa (botón del super
 * admin en la ficha de la empresa → tarjeta "Datos de prueba").
 *
 * Usa hasta 12 productos activos con precio de la empresa: crea 4 tiendas
 * de competencia, precios en 3 fechas (productos 1-3 → "Estás caro",
 * 4-6 → "Podrías subir", resto parecido), cotizaciones de sus proveedores
 * (si no tiene marcas/proveedores crea de prueba) y 4 celdas del Tablero con
 * comentarios y tareas. No cambia precios ni stock. Todo queda marcado con
 * [DEMO] y clear() borra solo eso. Re-ejecutable: si ya hay datos, no hace nada.
 */
class MarketDemoData
{
    public static function ready(): bool
    {
        return Competitor::ready() && MarketCell::ready();
    }

    /** @return array{competitors:int, prices:int, quotes:int, cells:int, products:int} */
    public static function status(Company $company): array
    {
        $cid = $company->id;
        $demoCompetitors = DB::table('competitors')->where('company_id', $cid)->where('notes', 'like', '[DEMO]%');

        return [
            'competitors' => (clone $demoCompetitors)->count(),
            'prices'      => DB::table('price_observations')->where('company_id', $cid)->where('notes', 'like', '[DEMO]%')->where('source_type', 'competitor')->count(),
            'quotes'      => DB::table('price_observations')->where('company_id', $cid)->where('notes', 'like', '[DEMO]%')->where('source_type', 'supplier_quote')->count(),
            'cells'       => DB::table('market_cells')->where('company_id', $cid)->whereIn('competitor_id', (clone $demoCompetitors)->select('id'))->count(),
            // Productos que podría usar (activos y con precio)
            'products'    => DB::table('products')->where('company_id', $cid)->where('active', 1)->whereNull('deleted_at')->where('price', '>', 0)->count(),
        ];
    }

    public static function load(Company $company): array
    {
        self::run(self::LOAD_SQL, $company);

        return self::status($company);
    }

    public static function clear(Company $company): array
    {
        self::run(self::CLEAR_SQL, $company);

        return self::status($company);
    }

    private static function run(string $sql, Company $company): void
    {
        $count = 0;
        $sql = preg_replace('/^SET @cid := \d+;.*$/m', 'SET @cid := ' . (int) $company->id . ';', $sql, 1, $count);
        if ($sql === null || $count !== 1) {
            throw new \RuntimeException('Falta la línea SET @cid en el SQL de datos de prueba.');
        }

        DB::transaction(fn () => DB::unprepared($sql));
    }

    // ── SQL (MySQL/MariaDB). @cid lo reemplaza run() ────────────────

    private const LOAD_SQL = <<<'SQL'
SET @cid := 0;

-- ── Preparación ────────────────────────────────────────────────────
SET @ya  := (SELECT COUNT(*) FROM competitors WHERE company_id = @cid AND notes LIKE '[DEMO]%');
SET @uid := (SELECT user_id FROM company_user WHERE company_id = @cid AND active = 1 ORDER BY id LIMIT 1);

-- Marcas de prueba (solo si la empresa tiene menos de 2 marcas activas)
INSERT INTO product_brands (company_id, name, description, active, created_at, updated_at)
SELECT @cid, x.name, '[DEMO] Marca de prueba', 1, NOW(), NOW()
  FROM (SELECT 'PREMIUM DEMO' AS name UNION ALL SELECT 'ESTÁNDAR DEMO' UNION ALL SELECT 'ECONÓMICA DEMO') x
 WHERE @ya = 0
   AND (SELECT COUNT(*) FROM product_brands WHERE company_id = @cid AND active = 1 AND deleted_at IS NULL) < 2;

-- Proveedores de prueba (solo si la empresa no tiene proveedores activos)
INSERT INTO suppliers (company_id, name, notes, active, created_at, updated_at)
SELECT @cid, x.name, '[DEMO] Proveedor de prueba', 1, NOW(), NOW()
  FROM (SELECT 'DISTRIBUIDORA DEMO NORTE' AS name UNION ALL SELECT 'IMPORTADORA DEMO SUR') x
 WHERE @ya = 0
   AND (SELECT COUNT(*) FROM suppliers WHERE company_id = @cid AND active = 1 AND deleted_at IS NULL) = 0;

-- Tiendas de la competencia de prueba
INSERT INTO competitors (company_id, name, location, notes, active, created_at, updated_at)
SELECT @cid, x.name, x.loc, '[DEMO] Tienda de prueba', 1, NOW(), NOW()
  FROM (SELECT 'REPUESTOS EL RÁPIDO' AS name, 'Zona centro' AS loc
        UNION ALL SELECT 'MOTO CENTRO NORTE',   'Av. principal, zona norte'
        UNION ALL SELECT 'IMPORTADORA DEL SUR', 'Zona sur'
        UNION ALL SELECT 'TIENDA LA ECONÓMICA', 'Mercado central') x
 WHERE @ya = 0;

-- Tablas de trabajo (temporales: desaparecen solas)
DROP TEMPORARY TABLE IF EXISTS demo_p, demo_c, demo_b, demo_s, demo_d;
CREATE TEMPORARY TABLE demo_p (n INT AUTO_INCREMENT PRIMARY KEY, id BIGINT UNSIGNED, price DECIMAL(12,2), cost DECIMAL(12,2));
CREATE TEMPORARY TABLE demo_c (k INT AUTO_INCREMENT PRIMARY KEY, id BIGINT UNSIGNED);
CREATE TEMPORARY TABLE demo_b (n INT AUTO_INCREMENT PRIMARY KEY, id BIGINT UNSIGNED);
CREATE TEMPORARY TABLE demo_s (n INT AUTO_INCREMENT PRIMARY KEY, id BIGINT UNSIGNED);
CREATE TEMPORARY TABLE demo_d (n INT PRIMARY KEY, days INT, mult DECIMAL(5,3));

INSERT INTO demo_p (id, price, cost)
SELECT id, price, cost FROM products
 WHERE @ya = 0 AND company_id = @cid AND active = 1 AND deleted_at IS NULL AND price > 0
 ORDER BY (cost > 0) DESC, (current_stock > 0) DESC, id
 LIMIT 12;

INSERT INTO demo_c (id)
SELECT id FROM competitors WHERE company_id = @cid AND notes LIKE '[DEMO]%' AND deleted_at IS NULL ORDER BY id LIMIT 4;

INSERT INTO demo_b (id)
SELECT id FROM product_brands WHERE company_id = @cid AND active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 4;
SET @nb := (SELECT COUNT(*) FROM demo_b);

INSERT INTO demo_s (id)
SELECT id FROM suppliers WHERE company_id = @cid AND active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 3;

-- 3 visitas a las tiendas: hace 55, 28 y 4 días (los precios suben un poco con el tiempo)
INSERT INTO demo_d VALUES (1, 55, 0.970), (2, 28, 0.990), (3, 4, 1.000);

-- ── Precios de la competencia ──────────────────────────────────────
-- Productos 1-3: la competencia ~15 % más barata  → alerta "Estás caro".
-- Productos 4-6: la competencia ~15 % más cara    → alerta "Podrías subir".
-- Resto: parecido a tu precio (±5 %), y no todas las tiendas lo tienen.
INSERT INTO price_observations
    (company_id, product_id, source_type, competitor_id, supplier_id, brand_id, price, observed_at, notes, user_id, created_at, updated_at)
SELECT @cid, p.id, 'competitor', c.id, NULL, b.id,
       ROUND(p.price * d.mult *
             ((CASE WHEN p.n <= 3 THEN 0.85 WHEN p.n <= 6 THEN 1.15 ELSE 1.00 END)
              + (MOD(c.k * 3 + p.n, 5) - 2) * 0.025),
             IF(p.price >= 20, 0, 2)),
       CURDATE() - INTERVAL (d.days + c.k) DAY,
       '[DEMO] Precio de prueba', @uid, NOW(), NOW()
  FROM demo_p p
  JOIN demo_c c
  JOIN demo_d d
  LEFT JOIN demo_b b ON b.n = MOD(p.n + c.k, GREATEST(@nb, 1)) + 1
 WHERE p.n <= 6 OR MOD(p.n + c.k, 5) <> 0;

-- ── Cotizaciones de proveedores ────────────────────────────────────
INSERT INTO price_observations
    (company_id, product_id, source_type, competitor_id, supplier_id, brand_id, price, observed_at, notes, user_id, created_at, updated_at)
SELECT @cid, p.id, 'supplier_quote', NULL, s.id, NULL,
       ROUND(IF(p.cost > 0, p.cost, p.price * 0.65)
             * (CASE MOD(p.n + s.n, 3) WHEN 0 THEN 0.90 WHEN 1 THEN 1.00 ELSE 1.08 END), 2),
       CURDATE() - INTERVAL (10 + s.n * 15) DAY,
       '[DEMO] Cotización de prueba', @uid, NOW(), NOW()
  FROM demo_p p
  JOIN demo_s s
 WHERE MOD(p.n + s.n, 4) <> 0;

-- ── Tablero: etiquetas en 4 celdas (producto × tienda) ─────────────
INSERT IGNORE INTO market_cells (company_id, cell_key, product_id, competitor_id, brand_id, flag, updated_by, created_at, updated_at)
SELECT @cid, CONCAT('c:', c.id, '|p:', p.id), p.id, c.id, NULL,
       ELT(FIELD(p.n, 1, 4, 7, 8), 'alert', 'opportunity', 'review', 'negotiate'), @uid, NOW(), NOW()
  FROM demo_p p
  JOIN demo_c c ON c.k = MOD(p.n - 1, 4) + 1
 WHERE p.n IN (1, 4, 7, 8);

-- Comentarios (uno por celda)
INSERT INTO market_cell_comments (company_id, market_cell_id, user_id, body, is_task, done_at, done_by, created_at, updated_at)
SELECT @cid, mc.id, @uid,
       ELT(FIELD(p.n, 1, 4, 7, 8),
           'Están bastante más baratos que nosotros. ¿Es otra calidad o están liquidando?',
           'Aquí cobran más que nosotros: podríamos subir un poco sin perder ventas.',
           'El precio que vimos fue de oferta, confirmar la próxima semana.',
           'Con lo que cobra esta tienda, hay que pedir mejor precio al proveedor.'),
       0, NULL, NULL, NOW() - INTERVAL (9 - p.n) DAY, NOW() - INTERVAL (9 - p.n) DAY
  FROM market_cells mc
  JOIN demo_p p ON p.id = mc.product_id
  JOIN demo_c c ON c.id = mc.competitor_id AND c.k = MOD(p.n - 1, 4) + 1
 WHERE mc.company_id = @cid AND p.n IN (1, 4, 7, 8);

-- Tareas: 2 pendientes y 1 hecha
INSERT INTO market_cell_comments (company_id, market_cell_id, user_id, body, is_task, done_at, done_by, created_at, updated_at)
SELECT @cid, mc.id, @uid,
       ELT(FIELD(p.n, 1, 4, 7, 8),
           'Volver a la tienda el viernes y sacar foto de la etiqueta.',
           NULL,
           'Revisar si conviene bajar nuestro precio.',
           'Llamar al proveedor para negociar el precio.'),
       1,
       IF(p.n = 8, NOW() - INTERVAL 1 DAY, NULL),
       IF(p.n = 8, @uid, NULL),
       NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY
  FROM market_cells mc
  JOIN demo_p p ON p.id = mc.product_id
  JOIN demo_c c ON c.id = mc.competitor_id AND c.k = MOD(p.n - 1, 4) + 1
 WHERE mc.company_id = @cid AND p.n IN (1, 7, 8);

DROP TEMPORARY TABLE IF EXISTS demo_p, demo_c, demo_b, demo_s, demo_d;

-- ── Resumen ────────────────────────────────────────────────────────
SELECT IF(@ya > 0, 'Ya tenía datos de prueba: no se agregó nada', 'Datos de prueba cargados') AS resultado,
       (SELECT COUNT(*) FROM competitors        WHERE company_id = @cid AND notes LIKE '[DEMO]%') AS tiendas,
       (SELECT COUNT(*) FROM price_observations WHERE company_id = @cid AND notes LIKE '[DEMO]%' AND source_type = 'competitor')     AS precios_competencia,
       (SELECT COUNT(*) FROM price_observations WHERE company_id = @cid AND notes LIKE '[DEMO]%' AND source_type = 'supplier_quote') AS cotizaciones,
       (SELECT COUNT(*) FROM market_cells mc JOIN competitors c ON c.id = mc.competitor_id
         WHERE mc.company_id = @cid AND c.notes LIKE '[DEMO]%') AS celdas_tablero;
SQL;

    private const CLEAR_SQL = <<<'SQL'
SET @cid := 0;

-- Comentarios y celdas del Tablero de las tiendas de prueba
DELETE mcc FROM market_cell_comments mcc
  JOIN market_cells mc ON mc.id = mcc.market_cell_id
  JOIN competitors c   ON c.id = mc.competitor_id
 WHERE mc.company_id = @cid AND c.notes LIKE '[DEMO]%';

DELETE mc FROM market_cells mc
  JOIN competitors c ON c.id = mc.competitor_id
 WHERE mc.company_id = @cid AND c.notes LIKE '[DEMO]%';

-- Precios y cotizaciones de prueba
DELETE FROM price_observations WHERE company_id = @cid AND notes LIKE '[DEMO]%';

-- Tiendas de prueba (sin precios reales cargados a mano)
DELETE c FROM competitors c
 WHERE c.company_id = @cid AND c.notes LIKE '[DEMO]%'
   AND NOT EXISTS (SELECT 1 FROM price_observations po WHERE po.competitor_id = c.id);

-- Marcas de prueba que nadie usa
DELETE b FROM product_brands b
 WHERE b.company_id = @cid AND b.description LIKE '[DEMO]%'
   AND NOT EXISTS (SELECT 1 FROM products p WHERE p.brand_id = b.id)
   AND NOT EXISTS (SELECT 1 FROM price_observations po WHERE po.brand_id = b.id);

-- Proveedores de prueba que nadie usa
DELETE s FROM suppliers s
 WHERE s.company_id = @cid AND s.notes LIKE '[DEMO]%'
   AND NOT EXISTS (SELECT 1 FROM purchases pu WHERE pu.supplier_id = s.id)
   AND NOT EXISTS (SELECT 1 FROM price_observations po WHERE po.supplier_id = s.id);

SELECT 'Datos de prueba de Mercado borrados' AS resultado,
       (SELECT COUNT(*) FROM competitors WHERE company_id = @cid AND notes LIKE '[DEMO]%') AS tiendas_demo_restantes;
SQL;
}
