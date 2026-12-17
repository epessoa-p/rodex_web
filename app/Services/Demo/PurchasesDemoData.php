<?php

namespace App\Services\Demo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compras de prueba (solo historial: NO suman stock ni mueven tesorería).
 * Varias líneas al costo del producto (±5 %). Las de hace más de 30 días
 * quedan casi todas pagadas; las recientes, pendientes o a medias (así
 * aparecen en Cuentas por pagar). Usa los proveedores de la empresa; si no
 * tiene, crea de prueba.
 */
class PurchasesDemoData extends DemoKit
{
    public static function ready(): bool
    {
        return Schema::hasTable('purchases') && Schema::hasTable('purchase_items') && Schema::hasTable('suppliers');
    }

    public function status(): array
    {
        $q = $this->demoPurchases();

        return [
            'count'   => (clone $q)->count(),
            'total'   => (float) (clone $q)->sum('total'),
            'pending' => (clone $q)->where('payment_status', '!=', 'paid')->count(),
            'from'    => (clone $q)->min('purchase_date'),
            'to'      => (clone $q)->max('purchase_date'),
        ];
    }

    protected function generate(Carbon $from, Carbon $to, float $perDay): void
    {
        $suppliers = $this->supplierPool();
        $num = $this->nextDemoNumber('purchases', 'COM');
        $items = [];
        $today = today();

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if ($day->dayOfWeekIso === 7) {
                continue;   // los domingos no se compra
            }
            $n = $this->countFor($day, $perDay);
            for ($k = 0; $k < $n; $k++) {
                $when = $this->at($day);
                $who  = $this->someone();

                $lines = [];
                $subtotal = 0.0;
                $used = [];
                for ($i = 0, $nl = mt_rand(2, 6); $i < $nl; $i++) {
                    $p = $this->someProduct();
                    if (isset($used[$p['id']])) {
                        continue;
                    }
                    $used[$p['id']] = true;
                    $qty  = [5, 6, 10, 12, 20, 24, 30][mt_rand(0, 6)];
                    $cost = round($p['cost'] * (0.95 + mt_rand(0, 10) / 100), 2);
                    $sub  = round($cost * $qty, 2);
                    $subtotal += $sub;
                    $lines[] = [$p['id'], $qty, $cost, $sub];
                }
                $total = round($subtotal, 2);

                $age = $when->copy()->startOfDay()->diffInDays($today);
                if ($age > 30) {
                    $paid = $this->chance(92) ? $total : round($total * 0.5, 2);
                } else {
                    $paid = $this->chance(40) ? $total : ($this->chance(50) ? round($total * 0.5, 2) : 0.0);
                }
                $status = $paid >= $total - 0.005 ? 'paid' : ($paid > 0 ? 'partial' : 'pending');

                $id = DB::table('purchases')->insertGetId([
                    'company_id'     => $this->cid,
                    'supplier_id'    => $suppliers[mt_rand(0, count($suppliers) - 1)],
                    'code'           => self::demoCode('COM', $num++),
                    'invoice_number' => (string) mt_rand(10000, 99999),
                    'purchase_date'  => $when->toDateString(),
                    'subtotal'       => $total,
                    'tax'            => 0,
                    'total'          => $total,
                    'paid_amount'    => $paid,
                    'payment_status' => $status,
                    'notes'          => self::MARK . ' Compra de prueba',
                    'created_by'     => $who['user_id'],
                    'created_at'     => $when, 'updated_at' => $when,
                ]);
                foreach ($lines as [$pid, $qty, $cost, $sub]) {
                    $items[] = [
                        'purchase_id' => $id, 'product_id' => $pid, 'quantity' => $qty,
                        'unit_cost' => $cost, 'subtotal' => $sub, 'created_at' => $when, 'updated_at' => $when,
                    ];
                }
                if (count($items) >= 1000) {
                    $this->bulkInsert('purchase_items', $items);
                }
            }
        }
        $this->bulkInsert('purchase_items', $items);
    }

    /** Proveedores activos de la empresa; si no hay, 3 de prueba. */
    private function supplierPool(): array
    {
        $ids = DB::table('suppliers')->where('company_id', $this->cid)->where('active', 1)->whereNull('deleted_at')->pluck('id')->all();
        if ($ids) {
            return $ids;
        }
        foreach (['DISTRIBUIDORA DEMO NORTE', 'IMPORTADORA DEMO SUR', 'REPUESTOS DEMO MAYORISTA'] as $name) {
            $ids[] = DB::table('suppliers')->insertGetId([
                'company_id' => $this->cid, 'name' => $name, 'notes' => self::MARK . ' Proveedor de prueba',
                'active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    public function clear(): void
    {
        DB::transaction(function () {
            $ids = $this->demoPurchases()->pluck('id');
            foreach ($ids->chunk(1000) as $chunk) {
                DB::table('purchase_items')->whereIn('purchase_id', $chunk)->delete();
                DB::table('purchases')->whereIn('id', $chunk)->delete();
            }
            // Proveedores de prueba que ya nadie usa (tampoco Mercado).
            $q = DB::table('suppliers')->where('company_id', $this->cid)->where('notes', 'like', self::MARK . '%')
                ->whereNotExists(fn ($s) => $s->from('purchases')->whereColumn('purchases.supplier_id', 'suppliers.id'));
            if (Schema::hasTable('price_observations')) {
                $q->whereNotExists(fn ($s) => $s->from('price_observations')->whereColumn('price_observations.supplier_id', 'suppliers.id'));
            }
            $q->delete();
        });
    }

    private function demoPurchases()
    {
        return DB::table('purchases')->where('company_id', $this->cid)
            ->where('code', 'like', 'COM-D%')->where('notes', 'like', self::MARK . '%');
    }
}
