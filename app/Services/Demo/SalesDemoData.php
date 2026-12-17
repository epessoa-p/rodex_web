<?php

namespace App\Services\Demo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas de prueba (solo historial: no mueven stock ni caja).
 * ~85 % contado (pagadas), ~15 % a crédito con cuotas mensuales: las cuotas
 * ya vencidas casi siempre están pagadas, pero algunas quedan atrasadas
 * (así aparecen las alertas de cobranza).
 */
class SalesDemoData extends DemoKit
{
    public static function ready(): bool
    {
        return Schema::hasTable('sales') && Schema::hasTable('sale_items') && Schema::hasTable('sale_payments');
    }

    public function status(): array
    {
        $q = $this->demoSales();

        return [
            'count'  => (clone $q)->count(),
            'total'  => (float) (clone $q)->sum('total'),
            'credit' => (clone $q)->where('sale_type', 'credit')->count(),
            'from'   => (clone $q)->min('sale_date'),
            'to'     => (clone $q)->max('sale_date'),
        ];
    }

    protected function generate(Carbon $from, Carbon $to, float $perDay): void
    {
        $this->clientPool();
        $num = $this->nextDemoNumber('sales', 'VEN');
        $items = $payments = [];
        $hasInstallments = Schema::hasTable('sale_installments');
        $today = today();

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $n = $this->countFor($day, $perDay);
            for ($k = 0; $k < $n; $k++) {
                $when   = $this->at($day);
                $who    = $this->someone();
                $credit = $hasInstallments && $this->chance(15);

                // Líneas: 1 a 4 productos, casi siempre 1 unidad.
                $lines = [];
                $subtotal = 0.0;
                $nLines = $this->chance(55) ? 1 : mt_rand(2, 4);
                for ($l = 0; $l < $nLines; $l++) {
                    $p   = $this->someProduct();
                    $qty = $this->chance(75) ? 1 : mt_rand(2, 4);
                    $sub = round($p['price'] * $qty, 2);
                    $subtotal += $sub;
                    $lines[] = [$p, $qty, $sub];
                }
                $discount = $this->chance(12) ? round($subtotal * 0.05, 2) : 0.0;
                $total    = round($subtotal - $discount, 2);

                // Crédito: 3 a 6 cuotas mensuales.
                $plan = [];
                $paid = $total;
                if ($credit) {
                    $nq = mt_rand(3, 6);
                    $q  = round($total / $nq, 2);
                    $paid = 0.0;
                    for ($i = 1; $i <= $nq; $i++) {
                        $amount = $i === $nq ? round($total - $q * ($nq - 1), 2) : $q;
                        $due    = $when->copy()->startOfDay()->addMonthsNoOverflow($i);
                        // Vencida: 85 % pagada a tiempo; el resto queda atrasada.
                        $isPaid = $due->lt($today) && $this->chance(85);
                        $plan[] = [$i, $due, $amount, $isPaid];
                        $paid += $isPaid ? $amount : 0;
                    }
                }
                $status = $paid >= $total - 0.005 ? 'paid' : ($paid > 0 ? 'partial' : 'pending');

                $saleId = DB::table('sales')->insertGetId([
                    'company_id'    => $this->cid,
                    'branch_id'     => $who['branch_id'],
                    'client_id'     => ($credit || $this->chance(45)) ? $this->someClient() : null,
                    'code'          => self::demoCode('VEN', $num++),
                    'sale_type'     => $credit ? 'credit' : 'cash',
                    'sale_category' => 'producto',
                    'sale_date'     => $when,
                    'subtotal'      => round($subtotal, 2),
                    'discount'      => $discount,
                    'tax'           => 0,
                    'interest'      => 0,
                    'total'         => $total,
                    'paid_amount'   => round($paid, 2),
                    'payment_status' => $status,
                    'status'        => 'completed',
                    'notes'         => self::MARK . ' Venta de prueba',
                    'created_by'    => $who['user_id'],
                    'created_at'    => $when, 'updated_at' => $when,
                ]);

                foreach ($lines as [$p, $qty, $sub]) {
                    $items[] = [
                        'sale_id' => $saleId, 'product_id' => $p['id'], 'description' => $p['name'],
                        'quantity' => $qty, 'unit_price' => $p['price'], 'list_price' => $p['price'],
                        'discount' => 0, 'subtotal' => $sub, 'created_at' => $when, 'updated_at' => $when,
                    ];
                }

                if (! $credit) {
                    $payments[] = $this->payment($saleId, null, $total, $when, $who['user_id']);
                } else {
                    foreach ($plan as [$i, $due, $amount, $isPaid]) {
                        // Una a una (son pocas): el pago queda enlazado a su cuota.
                        $instId = DB::table('sale_installments')->insertGetId([
                            'company_id' => $this->cid, 'sale_id' => $saleId, 'number' => $i,
                            'due_date' => $due->toDateString(), 'amount' => $amount,
                            'paid_amount' => $isPaid ? $amount : 0, 'status' => $isPaid ? 'paid' : 'pending',
                            'created_at' => $when, 'updated_at' => $when,
                        ]);
                        if ($isPaid) {
                            $payDay = $due->copy()->subDays(mt_rand(0, 5))->setTime(mt_rand(9, 18), mt_rand(0, 59));
                            $payments[] = $this->payment($saleId, $instId, $amount, $payDay, $who['user_id'], "Cuota {$i}");
                        }
                    }
                }

                if (count($items) >= 1000) {
                    $this->bulkInsert('sale_items', $items);
                }
                if (count($payments) >= 1000) {
                    $this->bulkInsert('sale_payments', $payments);
                }
            }
        }
        $this->bulkInsert('sale_items', $items);
        $this->bulkInsert('sale_payments', $payments);
    }

    private function payment(int $saleId, ?int $installmentId, float $amount, Carbon $when, int $userId, ?string $note = null): array
    {
        return [
            'company_id' => $this->cid, 'sale_id' => $saleId, 'sale_installment_id' => $installmentId,
            'cash_register_session_id' => null, 'amount' => $amount, 'payment_date' => $when,
            'method' => $this->someMethod(), 'reference' => null,
            'notes' => self::MARK . ($note ? " {$note}" : ''), 'user_id' => $userId,
            'created_at' => $when, 'updated_at' => $when,
        ];
    }

    public function clear(): void
    {
        DB::transaction(function () {
            $ids = $this->demoSales()->pluck('id');
            foreach ($ids->chunk(1000) as $chunk) {
                DB::table('sale_payments')->whereIn('sale_id', $chunk)->delete();
                if (Schema::hasTable('sale_installments')) {
                    DB::table('sale_installments')->whereIn('sale_id', $chunk)->delete();
                }
                DB::table('sale_items')->whereIn('sale_id', $chunk)->delete();
                DB::table('sales')->whereIn('id', $chunk)->delete();
            }
            $this->clearOrphanClients();
        });
    }

    private function demoSales()
    {
        return DB::table('sales')->where('company_id', $this->cid)
            ->where('code', 'like', 'VEN-D%')->where('notes', 'like', self::MARK . '%');
    }
}
