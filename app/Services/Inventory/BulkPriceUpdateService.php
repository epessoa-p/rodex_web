<?php

namespace App\Services\Inventory;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Ajuste masivo de precios: sube o baja un PORCENTAJE o un MONTO FIJO (en la
 * moneda de la empresa) a los productos seleccionados (los que el usuario
 * está viendo con sus filtros), con redondeo opcional. Lo usan la vista de
 * Stock y su vista previa.
 *
 * Al bajar un monto fijo, los productos cuyo precio quedaría en 0 o menos
 * NO se tocan (se informan como "omitidos"): un precio en 0 sería regalarlo.
 */
class BulkPriceUpdateService
{
    /** Redondeos ofrecidos: valor => paso (0 = sin redondeo). */
    public const ROUNDINGS = ['none' => 0, '0.50' => 0.5, '1' => 1, '5' => 5];

    /** Formas de ajustar. */
    public const TYPES = ['percent', 'amount'];

    /**
     * Calcula los precios resultantes sin guardar nada (vista previa).
     *
     * @param  string  $type  'percent' (value = %) o 'amount' (value = monto fijo)
     * @return array{rows: array<int, array>, count: int, skipped: int}
     */
    public function preview(int $companyId, array $ids, float $value, string $mode, bool $withCost, string $rounding, string $type = 'percent'): array
    {
        $type = in_array($type, self::TYPES, true) ? $type : 'percent';
        $step = self::ROUNDINGS[$rounding] ?? 0;

        $rows = Product::where('company_id', $companyId)
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'cost', 'price'])
            ->map(function (Product $p) use ($value, $mode, $withCost, $step, $type) {
                $newPrice = $this->adjust((float) $p->price, $value, $mode, $type, $step);
                // Bajar un monto que deja el precio en 0 o negativo: no se toca.
                $skip = $type === 'amount' && $mode === 'decrease' && $newPrice <= 0;
                $newCost = ($withCost && ! $skip)
                    ? $this->adjust((float) $p->cost, $value, $mode, $type, $step)
                    : (float) $p->cost;
                // Con monto fijo, un costo que quedaría en 0 o menos se deja como estaba.
                if ($type === 'amount' && $newCost <= 0 && (float) $p->cost > 0) {
                    $newCost = (float) $p->cost;
                }

                return [
                    'id'        => $p->id,
                    'name'      => $p->name,
                    'sku'       => $p->sku,
                    'price'     => (float) $p->price,
                    'new_price' => $skip ? (float) $p->price : $newPrice,
                    'cost'      => (float) $p->cost,
                    'new_cost'  => $newCost,
                    'skipped'   => $skip,
                ];
            });

        // Los omitidos van al final para que la muestra enseñe primero los que cambian.
        $rows = $rows->sortBy(fn ($r) => $r['skipped'] ? 1 : 0)->values();

        return [
            'rows'    => $rows->all(),
            'count'   => $rows->where('skipped', false)->count(),
            'skipped' => $rows->where('skipped', true)->count(),
        ];
    }

    /**
     * Aplica el ajuste. Devuelve el mapa id => [price, cost] para refrescar
     * la tabla sin recargar.
     *
     * @return array{updated: int, skipped: int, products: array<int, array{price: float, cost: float}>}
     */
    public function apply(int $companyId, array $ids, float $value, string $mode, bool $withCost, string $rounding, string $type = 'percent'): array
    {
        $preview = $this->preview($companyId, $ids, $value, $mode, $withCost, $rounding, $type);
        $map     = [];

        DB::transaction(function () use ($preview, $withCost, &$map) {
            foreach ($preview['rows'] as $row) {
                if ($row['skipped']) {
                    continue;
                }
                $data = ['price' => $row['new_price']];
                if ($withCost) {
                    $data['cost'] = $row['new_cost'];
                }
                // Por el modelo (no update() masivo) para que quede en el historial de precios.
                Product::whereKey($row['id'])->first()?->update($data);
                $map[$row['id']] = [
                    'price' => $row['new_price'],
                    'cost'  => $withCost ? $row['new_cost'] : $row['cost'],
                ];
            }
        });

        return ['updated' => count($map), 'skipped' => $preview['skipped'], 'products' => $map];
    }

    /**
     * Porcentaje: +5 % → ×1.05 · −5 % → ×0.95.
     * Monto: +3 → precio + 3 · −3 → precio − 3.
     * Luego redondea al paso elegido (nunca negativo).
     */
    private function adjust(float $current, float $value, string $mode, string $type, float $step): float
    {
        $value = max(0, $value);
        if ($type === 'amount') {
            $new = $mode === 'decrease' ? $current - $value : $current + $value;
        } else {
            $p   = $value / 100;
            $new = $current * ($mode === 'decrease' ? max(0, 1 - $p) : 1 + $p);
        }
        if ($step > 0) {
            $new = round($new / $step) * $step;
        }

        return round(max(0, $new), 2);
    }
}
