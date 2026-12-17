<?php

namespace App\Services\Demo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Citas de prueba de la agenda del taller.
 * Las pasadas quedan completadas (alguna cancelada o "no asistió"); además, si el
 * período llega hasta hoy, se agendan las próximas 2 semanas (programadas /
 * confirmadas) para que la agenda se vea con movimiento.
 * Reutiliza los clientes, vehículos, mecánicos y servicios del taller (o los de prueba).
 */
class AppointmentsDemoData extends WorkshopDemoData
{
    /** Días hacia adelante que se agendan cuando el período termina hoy. */
    public const AHEAD_DAYS = 14;

    public static function ready(): bool
    {
        return Schema::hasTable('appointments') && Schema::hasTable('services') && Schema::hasTable('mechanics');
    }

    public function status(): array
    {
        $q = $this->demoAppointments();

        return [
            'count'    => (clone $q)->count(),
            'upcoming' => (clone $q)->where('scheduled_at', '>=', now())->whereIn('status', ['programada', 'confirmada'])->count(),
            'from'     => (clone $q)->min('scheduled_at'),
            'to'       => (clone $q)->max('scheduled_at'),
        ];
    }

    protected function generate(Carbon $from, Carbon $to, float $perDay): void
    {
        $this->clientPool();
        $this->mechanics = $this->mechanicPool();
        $this->services  = $this->servicePool();
        $this->vehiclePool();

        $today = today();
        $end   = $to->gte($today->copy()->subDay()) ? $today->copy()->addDays(self::AHEAD_DAYS) : $to->copy();
        $hasPivot  = Schema::hasTable('appointment_services');
        $durations = [30, 60, 60, 60, 90, 120, 120, 180];
        $walkIns   = ['CLIENTE DE PASO', 'VECINO DEL BARRIO', 'MOTOTAXISTA', 'REPARTIDOR'];
        $notes     = ['', '', '', 'Trae su propio aceite', 'Llamar antes de llegar', 'Pidió presupuesto', 'Viene por garantía'];

        for ($day = $from->copy(); $day->lte($end); $day->addDay()) {
            if ($day->dayOfWeekIso === 7 && $this->chance(70)) {
                continue;   // casi no hay citas los domingos
            }
            $taken = [];
            for ($k = 0, $n = $this->countFor($day, $perDay); $k < $n; $k++) {
                // Turnos de media hora entre 08:30 y 18:00, sin repetir hora en el día.
                $slot = mt_rand(0, 19);
                for ($try = 0; isset($taken[$slot]) && $try < 20; $try++) {
                    $slot = ($slot + 1) % 20;
                }
                $taken[$slot] = true;
                $when = $day->copy()->setTime(8, 30)->addMinutes($slot * 30);
                $dur  = $durations[mt_rand(0, count($durations) - 1)];

                if ($when->lt(now())) {
                    $r = mt_rand(1, 100);
                    $status = $r <= 72 ? 'completada' : ($r <= 85 ? 'cancelada' : 'no_asistio');
                } else {
                    $r = mt_rand(1, 100);
                    $status = $r <= 55 ? 'programada' : ($r <= 95 ? 'confirmada' : 'cancelada');
                }

                $svc = [$this->services[mt_rand(0, count($this->services) - 1)]];
                if ($this->chance(25)) {
                    $other = $this->services[mt_rand(0, count($this->services) - 1)];
                    if ($other['id'] !== $svc[0]['id']) {
                        $svc[] = $other;
                    }
                }

                $who     = $this->someone();
                $walkIn  = $this->chance(20);
                $client  = $walkIn ? null : $this->someClient();
                $created = $when->copy()->subDays(mt_rand(0, 6))->subHours(mt_rand(1, 8));
                if ($created->gt(now())) {
                    $created = now()->subMinutes(mt_rand(5, 600));
                }
                $note = $notes[mt_rand(0, count($notes) - 1)];

                $id = DB::table('appointments')->insertGetId([
                    'company_id'       => $this->cid,
                    'branch_id'        => $who['branch_id'],
                    'client_id'        => $client,
                    'vehicle_id'       => $client ? ($this->vehicles[$client] ?? null) : null,
                    'service_id'       => $svc[0]['id'],
                    'mechanic_id'      => $this->chance(80) ? $this->mechanics[mt_rand(0, count($this->mechanics) - 1)] : null,
                    'work_order_id'    => null,
                    'customer_name'    => $walkIn ? $walkIns[mt_rand(0, count($walkIns) - 1)] : null,
                    'customer_phone'   => $walkIn ? '7' . mt_rand(1000000, 9999999) : null,
                    'title'            => implode(', ', array_column($svc, 'name')),
                    'scheduled_at'     => $when,
                    'duration_minutes' => $dur,
                    'status'           => $status,
                    'notes'            => self::MARK . ' Cita de prueba' . ($note ? ". {$note}" : ''),
                    'created_by'       => $who['user_id'],
                    'created_at'       => $created,
                    'updated_at'       => $when->lt(now()) ? $when->copy()->addMinutes($dur) : $created,
                ]);
                if ($hasPivot) {
                    $pivot = array_map(fn ($s) => [
                        'appointment_id' => $id, 'service_id' => $s['id'], 'created_at' => $created, 'updated_at' => $created,
                    ], $svc);
                    $this->bulkInsert('appointment_services', $pivot);
                }
            }
        }
    }

    public function clear(): void
    {
        DB::transaction(function () {
            $ids = $this->demoAppointments()->pluck('id');
            foreach ($ids->chunk(1000) as $chunk) {
                if (Schema::hasTable('appointment_services')) {
                    DB::table('appointment_services')->whereIn('appointment_id', $chunk)->delete();
                }
                DB::table('appointments')->whereIn('id', $chunk)->delete();
            }
            // Vehículos, mecánicos, servicios y clientes de prueba que ya nadie usa
            // (si el Taller de prueba sigue cargado, se conservan).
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

    private function demoAppointments()
    {
        return DB::table('appointments')->where('company_id', $this->cid)->whereNull('deleted_at')
            ->where('notes', 'like', self::MARK . '%');
    }
}
