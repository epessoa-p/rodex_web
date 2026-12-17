<?php

namespace App\Services\Demo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Órdenes de trabajo de prueba (solo historial: no mueven stock ni caja).
 * Las viejas quedan entregadas y pagadas (alguna anulada); las de los
 * últimos días quedan recibidas / en proceso / terminadas, así el taller se
 * ve "en marcha". ~10 % a crédito con cuotas.
 * Usa los mecánicos y servicios de la empresa; si no tiene, crea de prueba.
 */
class WorkshopDemoData extends DemoKit
{
    protected array $mechanics = [];
    protected array $services = [];
    /** client_id ⇒ vehicle_id */
    protected array $vehicles = [];

    public static function ready(): bool
    {
        return Schema::hasTable('work_orders') && Schema::hasTable('work_order_services') && Schema::hasTable('work_order_parts');
    }

    public function status(): array
    {
        $q = $this->demoOrders();

        return [
            'count'  => (clone $q)->count(),
            'total'  => (float) (clone $q)->sum('total'),
            'open'   => (clone $q)->whereNotIn('status', ['entregada', 'anulada'])->count(),
            'from'   => (clone $q)->min('reception_date'),
            'to'     => (clone $q)->max('reception_date'),
        ];
    }

    protected function generate(Carbon $from, Carbon $to, float $perDay): void
    {
        $this->clientPool();
        $this->mechanics = $this->mechanicPool();
        $this->services  = $this->servicePool();
        $this->vehiclePool();

        $num = $this->nextDemoNumber('work_orders', 'OT');
        $svcRows = $partRows = $payRows = [];
        $hasToken = Schema::hasColumn('work_orders', 'public_token');
        $hasInst  = Schema::hasTable('work_order_installments');
        $hasPay   = Schema::hasTable('work_order_payments');
        $today = today();
        $issues = ['No arranca en frío', 'Ruido en el motor', 'Frenos gastados', 'Cambio de aceite y revisión', 'Falla eléctrica',
            'Pierde fuerza en subida', 'Mantenimiento general', 'Cadena floja', 'Luces no encienden', 'Revisión de suspensión'];

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $n = $this->countFor($day, $perDay);
            for ($k = 0; $k < $n; $k++) {
                $when   = $this->at($day);
                $who    = $this->someone();
                $client = $this->someClient();
                $age    = $when->copy()->startOfDay()->diffInDays($today);

                // Estado según antigüedad.
                if ($age > 3) {
                    $status = $this->chance(4) ? 'anulada' : 'entregada';
                } else {
                    $status = ['recibida', 'en_proceso', 'en_proceso', 'terminada', 'entregada'][mt_rand(0, 4)];
                }

                // Servicios (1 a 3) y repuestos (0 a 3).
                $svc = [];
                $subS = 0.0;
                for ($i = 0, $ns = mt_rand(1, 3); $i < $ns; $i++) {
                    $s = $this->services[mt_rand(0, count($this->services) - 1)];
                    $svc[] = $s;
                    $subS += $s['price'];
                }
                $parts = [];
                $subP = 0.0;
                for ($i = 0, $np = $this->chance(35) ? 0 : mt_rand(1, 3); $i < $np; $i++) {
                    $p = $this->someProduct();
                    $q = $this->chance(80) ? 1 : 2;
                    $parts[] = [$p, $q];
                    $subP += $p['price'] * $q;
                }
                $total  = round($subS + $subP, 2);
                $credit = $hasInst && $status === 'entregada' && $this->chance(10);
                $mech   = $this->mechanics[mt_rand(0, count($this->mechanics) - 1)];

                // Pago: contado se paga al entregar; crédito en cuotas.
                $plan = [];
                $paid = 0.0;
                if ($status === 'entregada' && ! $credit) {
                    $paid = $total;
                } elseif ($credit) {
                    $nq = mt_rand(2, 4);
                    $qa = round($total / $nq, 2);
                    for ($i = 1; $i <= $nq; $i++) {
                        $amount = $i === $nq ? round($total - $qa * ($nq - 1), 2) : $qa;
                        $due    = $when->copy()->startOfDay()->addMonthsNoOverflow($i);
                        $isPaid = $due->lt($today) && $this->chance(85);
                        $plan[] = [$i, $due, $amount, $isPaid];
                        $paid += $isPaid ? $amount : 0;
                    }
                } elseif ($status === 'terminada' && $this->chance(30)) {
                    $paid = round($total * 0.5, 2);   // adelanto
                }
                if ($status === 'anulada') {
                    $paid = 0.0;
                }
                $payStatus = $paid >= $total - 0.005 && $total > 0 ? 'pagada' : ($paid > 0 ? 'parcial' : 'pendiente');
                $delivered = $status === 'entregada' ? $when->copy()->addHours(mt_rand(3, 72)) : null;
                if ($delivered && $delivered->gt(now())) {
                    $delivered = now()->subMinutes(mt_rand(5, 120));
                }

                $row = [
                    'company_id'        => $this->cid,
                    'branch_id'         => $who['branch_id'],
                    'client_id'         => $client,
                    'vehicle_id'        => $this->vehicles[$client] ?? null,
                    'mechanic_id'       => $mech,
                    'code'              => self::demoCode('OT', $num++),
                    'status'            => $status,
                    'mileage'           => mt_rand(1500, 60000),
                    'fuel_level'        => ['1/4', '1/2', '3/4', 'lleno'][mt_rand(0, 3)],
                    'reported_issue'    => $issues[mt_rand(0, count($issues) - 1)],
                    'reception_date'    => $when,
                    'diagnosis'         => $status === 'recibida' ? null : 'Revisado por el mecánico.',
                    'diagnosis_date'    => $status === 'recibida' ? null : $when->copy()->addHours(2),
                    'payment_type'      => $credit ? 'credito' : 'contado',
                    'subtotal_services' => round($subS, 2),
                    'subtotal_parts'    => round($subP, 2),
                    'discount'          => 0,
                    'tax'               => 0,
                    'total'             => $total,
                    'paid_amount'       => round($paid, 2),
                    'payment_status'    => $payStatus,
                    'delivered_at'      => $delivered,
                    'notes'             => self::MARK . ' OT de prueba',
                    'created_by'        => $who['user_id'],
                    'created_at'        => $when, 'updated_at' => $delivered ?? $when,
                ];
                if ($hasToken) {
                    $row['public_token'] = Str::random(40);
                }
                $otId = DB::table('work_orders')->insertGetId($row);

                foreach ($svc as $s) {
                    $svcRows[] = [
                        'work_order_id' => $otId, 'service_id' => $s['id'], 'mechanic_id' => $mech,
                        'description' => $s['name'], 'price' => $s['price'], 'quantity' => 1, 'subtotal' => $s['price'],
                        'created_at' => $when, 'updated_at' => $when,
                    ];
                }
                foreach ($parts as [$p, $q]) {
                    $partRows[] = [
                        'work_order_id' => $otId, 'product_id' => $p['id'], 'quantity' => $q,
                        'unit_price' => $p['price'], 'subtotal' => round($p['price'] * $q, 2),
                        'created_at' => $when, 'updated_at' => $when,
                    ];
                }

                if ($hasPay && $paid > 0 && ! $credit) {
                    $payRows[] = $this->payment($otId, null, $paid, $delivered ?? $when->copy()->addHours(1), $who['user_id']);
                }
                foreach ($plan as [$i, $due, $amount, $isPaid]) {
                    $instId = DB::table('work_order_installments')->insertGetId([
                        'company_id' => $this->cid, 'work_order_id' => $otId, 'number' => $i,
                        'due_date' => $due->toDateString(), 'amount' => $amount,
                        'paid_amount' => $isPaid ? $amount : 0, 'status' => $isPaid ? 'pagada' : 'pendiente',
                        'created_at' => $when, 'updated_at' => $when,
                    ]);
                    if ($hasPay && $isPaid) {
                        $payRows[] = $this->payment($otId, $instId, $amount, $due->copy()->setTime(mt_rand(9, 18), mt_rand(0, 59)), $who['user_id'], "Cuota {$i}");
                    }
                }

                if (count($svcRows) >= 1000) {
                    $this->bulkInsert('work_order_services', $svcRows);
                }
                if (count($partRows) >= 1000) {
                    $this->bulkInsert('work_order_parts', $partRows);
                }
                if (count($payRows) >= 1000) {
                    $this->bulkInsert('work_order_payments', $payRows);
                }
            }
        }
        $this->bulkInsert('work_order_services', $svcRows);
        $this->bulkInsert('work_order_parts', $partRows);
        if ($hasPay) {
            $this->bulkInsert('work_order_payments', $payRows);
        }
    }

    private function payment(int $otId, ?int $instId, float $amount, Carbon $when, int $userId, ?string $note = null): array
    {
        return [
            'company_id' => $this->cid, 'work_order_id' => $otId, 'work_order_installment_id' => $instId,
            'cash_register_session_id' => null, 'amount' => $amount, 'payment_date' => $when,
            'method' => $this->someMethod(), 'reference' => null,
            'notes' => self::MARK . ($note ? " {$note}" : ''), 'user_id' => $userId,
            'created_at' => $when, 'updated_at' => $when,
        ];
    }

    /** Mecánicos activos de la empresa; si no hay, 3 de prueba. */
    protected function mechanicPool(): array
    {
        $ids = DB::table('mechanics')->where('company_id', $this->cid)->where('active', 1)->whereNull('deleted_at')->pluck('id')->all();
        if ($ids) {
            return $ids;
        }
        foreach (['MECÁNICO DEMO 1', 'MECÁNICO DEMO 2', 'MECÁNICO DEMO 3'] as $name) {
            $ids[] = DB::table('mechanics')->insertGetId([
                'company_id' => $this->cid, 'name' => $name, 'specialty' => self::MARK . ' Mecánico de prueba',
                'active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    /** Servicios activos de la empresa; si no hay, 6 de prueba. */
    protected function servicePool(): array
    {
        $rows = DB::table('services')->where('company_id', $this->cid)->where('active', 1)->whereNull('deleted_at')
            ->where('price', '>', 0)->get(['id', 'name', 'price']);
        if ($rows->isEmpty()) {
            foreach ([['CAMBIO DE ACEITE', 30], ['AFINADO DE MOTOR', 120], ['CAMBIO DE PASTILLAS', 40], ['REVISIÓN ELÉCTRICA', 60],
                ['MANTENIMIENTO GENERAL', 150], ['AJUSTE DE CADENA', 20]] as [$name, $price]) {
                DB::table('services')->insert([
                    'company_id' => $this->cid, 'name' => $name, 'price' => $price,
                    'description' => self::MARK . ' Servicio de prueba', 'active' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $rows = DB::table('services')->where('company_id', $this->cid)->where('description', 'like', self::MARK . '%')->get(['id', 'name', 'price']);
        }

        return $rows->map(fn ($s) => ['id' => (int) $s->id, 'name' => $s->name, 'price' => (float) $s->price])->all();
    }

    /** Un vehículo de prueba por cliente de prueba. */
    protected function vehiclePool(): void
    {
        $existing = DB::table('vehicles')->where('company_id', $this->cid)->where('notes', 'like', self::MARK . '%')
            ->whereNull('deleted_at')->pluck('id', 'client_id')->all();
        $models = [['HONDA', 'XR 150'], ['YAMAHA', 'FZ 2.0'], ['SUZUKI', 'GN 125'], ['BAJAJ', 'PULSAR 180'], ['KAWASAKI', 'KLX 150'], ['TVS', 'APACHE 160']];
        foreach ($this->clients as $client) {
            if (isset($existing[$client])) {
                continue;
            }
            [$brand, $model] = $models[mt_rand(0, count($models) - 1)];
            $existing[$client] = DB::table('vehicles')->insertGetId([
                'company_id' => $this->cid, 'client_id' => $client, 'brand' => $brand, 'model' => $model,
                'year' => mt_rand(2012, 2025), 'plate' => mt_rand(1000, 9999) . strtoupper(Str::random(3)),
                'notes' => self::MARK . ' Vehículo de prueba', 'active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->vehicles = $existing;
    }

    public function clear(): void
    {
        DB::transaction(function () {
            $ids = $this->demoOrders()->pluck('id');
            foreach ($ids->chunk(1000) as $chunk) {
                foreach (['work_order_payments', 'work_order_installments', 'work_order_services', 'work_order_parts'] as $t) {
                    if (Schema::hasTable($t)) {
                        DB::table($t)->whereIn('work_order_id', $chunk)->delete();
                    }
                }
                DB::table('work_orders')->whereIn('id', $chunk)->delete();
            }
            // Vehículos, mecánicos y servicios de prueba que ya nadie usa.
            DB::table('vehicles')->where('company_id', $this->cid)->where('notes', 'like', self::MARK . '%')
                ->whereNotExists(fn ($s) => $s->from('work_orders')->whereColumn('work_orders.vehicle_id', 'vehicles.id'))
                ->whereNotExists(fn ($s) => $s->from('appointments')->whereColumn('appointments.vehicle_id', 'vehicles.id'))->delete();
            DB::table('mechanics')->where('company_id', $this->cid)->where('specialty', 'like', self::MARK . '%')
                ->whereNotExists(fn ($s) => $s->from('work_orders')->whereColumn('work_orders.mechanic_id', 'mechanics.id'))
                ->whereNotExists(fn ($s) => $s->from('appointments')->whereColumn('appointments.mechanic_id', 'mechanics.id'))->delete();
            DB::table('services')->where('company_id', $this->cid)->where('description', 'like', self::MARK . '%')
                ->whereNotExists(fn ($s) => $s->from('work_order_services')->whereColumn('work_order_services.service_id', 'services.id'))
                ->whereNotExists(fn ($s) => $s->from('appointments')->whereColumn('appointments.service_id', 'services.id'))->delete();
            $this->clearOrphanClients();
        });
    }

    private function demoOrders()
    {
        return DB::table('work_orders')->where('company_id', $this->cid)
            ->where('code', 'like', 'OT-D%')->where('notes', 'like', self::MARK . '%');
    }
}
