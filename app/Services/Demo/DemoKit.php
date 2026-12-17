<?php

namespace App\Services\Demo;

use App\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Base de los datos de prueba (ficha de empresa → Datos de prueba).
 *
 * Reglas comunes:
 *  · Todo lo creado lleva la marca [DEMO] (en notes / description) y los
 *    documentos un código propio (VEN-D00001, OT-D00001, COM-D00001), así se
 *    borra sin tocar nada real y no gasta la numeración real.
 *  · Es SOLO HISTORIAL: no mueve stock, caja ni tesorería.
 *  · Los responsables (vendedor, quien recibe la OT, quien compra) son
 *    usuarios de la empresa al azar, solo los que tienen un cargo.
 *  · Cantidades "aprox. N por día", con días flojos (domingo) y fuertes
 *    (sábado) y variación al azar, para que se vea real.
 */
abstract class DemoKit
{
    public const MARK = '[DEMO]';
    public const MAX_DAYS = 366;

    protected Company $company;
    protected int $cid;
    /** @var array<int, array{user_id:int, branch_id:?int}> */
    protected array $staff = [];
    /** @var int[] */
    protected array $clients = [];
    /** @var array<int, array{id:int, price:float, cost:float, name:string}> */
    protected array $products = [];
    protected array $methods = ['efectivo'];

    public function __construct(Company $company)
    {
        $this->company = $company;
        $this->cid = (int) $company->id;
    }

    abstract public static function ready(): bool;

    /** @return array<string, mixed> resumen para la tarjeta */
    abstract public function status(): array;

    abstract public function clear(): void;

    /** Genera los datos entre $from y $to (aprox. $perDay por día). Devuelve status(). */
    abstract protected function generate(Carbon $from, Carbon $to, float $perDay): void;

    public function load(Carbon $from, Carbon $to, float $perDay): array
    {
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > self::MAX_DAYS) {
            $from = $to->copy()->subDays(self::MAX_DAYS);
        }
        mt_srand($this->cid * 7919 + (int) $from->format('Ymd'));   // repetible por empresa/período

        DB::transaction(function () use ($from, $to, $perDay) {
            $this->boot();
            $this->generate($from->copy()->startOfDay(), $to->copy()->startOfDay(), max(0.05, $perDay));
        });

        return $this->status();
    }

    protected function boot(): void
    {
        $this->staff    = $this->staffPool();
        $this->products = $this->productPool();
        $m = method_exists($this->company, 'paymentMethods') ? array_values(array_filter((array) $this->company->paymentMethods())) : [];
        $this->methods  = $m ?: ['efectivo'];
    }

    // ── Calendario ─────────────────────────────────────────────────

    /**
     * Cuántos documentos hay un día: aprox. $perDay, con domingo flojo,
     * sábado fuerte y ±40 % al azar (los decimales se reparten al azar).
     */
    protected function countFor(Carbon $day, float $perDay): int
    {
        $factor = match ($day->dayOfWeekIso) { 7 => 0.35, 6 => 1.3, 1 => 0.9, default => 1.0 };
        $x = $perDay * $factor * (0.6 + mt_rand(0, 80) / 100);
        $n = (int) floor($x);

        return $n + ((mt_rand(0, 999) / 1000) < ($x - $n) ? 1 : 0);
    }

    /** Hora al azar en horario de atención (08:30–19:30). */
    protected function at(Carbon $day): Carbon
    {
        return $day->copy()->setTime(8, 30)->addMinutes(mt_rand(0, 660));
    }

    // ── Personas ───────────────────────────────────────────────────

    /** Nombres de quienes figurarán como responsables (para mostrarlos en pantalla). */
    public function staffNames(): array
    {
        $ids = array_unique(array_column($this->staffPool(), 'user_id'));

        return DB::table('users')->whereIn('id', $ids)->orderBy('name')->pluck('name')->all();
    }

    /** Usuarios de la empresa con cargo (personal activo con cargo y usuario). */
    protected function staffPool(): array
    {
        $pool = [];
        if (Schema::hasTable('personals')) {
            $pool = DB::table('personals')->where('company_id', $this->cid)->whereNull('deleted_at')
                ->where('active', 1)->whereNotNull('cargo_id')->whereNotNull('user_id')
                ->get(['user_id', 'branch_id'])
                ->map(fn ($r) => ['user_id' => (int) $r->user_id, 'branch_id' => $r->branch_id ? (int) $r->branch_id : null])
                ->all();
        }
        if (! $pool) {   // sin personal con cargo: usuarios de la empresa con rol
            $pool = DB::table('company_user')->where('company_id', $this->cid)->where('active', 1)->whereNotNull('role_id')
                ->pluck('user_id')->map(fn ($id) => ['user_id' => (int) $id, 'branch_id' => null])->all();
        }
        if (! $pool) {
            throw new DemoException('La empresa no tiene usuarios con cargo: crea primero su personal (Administración → Personal) con un cargo.');
        }
        $defaultBranch = DB::table('branches')->where('company_id', $this->cid)->whereNull('deleted_at')->orderBy('id')->value('id');

        return array_map(fn ($s) => ['user_id' => $s['user_id'], 'branch_id' => $s['branch_id'] ?? ($defaultBranch ? (int) $defaultBranch : null)], $pool);
    }

    /** @return array{user_id:int, branch_id:?int} */
    protected function someone(): array
    {
        return $this->staff[mt_rand(0, count($this->staff) - 1)];
    }

    /** Clientes de prueba (se crean una vez y se comparten entre Ventas y Taller). */
    protected function clientPool(int $min = 25): array
    {
        $ids = DB::table('clients')->where('company_id', $this->cid)->where('notes', 'like', self::MARK . '%')
            ->whereNull('deleted_at')->pluck('id')->all();
        $names = ['JUAN PÉREZ', 'MARÍA LÓPEZ', 'CARLOS GUTIÉRREZ', 'ANA FLORES', 'LUIS MAMANI', 'ROSA QUISPE', 'JORGE VARGAS',
            'PATRICIA ROJAS', 'MIGUEL CHOQUE', 'CARMEN CONDORI', 'DIEGO SALAZAR', 'LUCÍA MENDOZA', 'PEDRO TORREZ', 'SOFÍA CRUZ',
            'RAÚL APAZA', 'ELENA RAMOS', 'FERNANDO SUÁREZ', 'GABRIELA MORALES', 'HUGO VELASCO', 'IRENE PAREDES', 'JAVIER AGUILAR',
            'KAREN TICONA', 'MARCO CALLE', 'NATALIA RÍOS', 'OSCAR HUANCA', 'PAOLA CORTEZ', 'RENÉ VILLCA', 'SANDRA LIMA'];
        $creator = $this->staff[0]['user_id'] ?? null;
        for ($i = count($ids); $i < $min; $i++) {
            $ids[] = DB::table('clients')->insertGetId([
                'company_id' => $this->cid,
                'full_name'  => $names[$i % count($names)] . ($i >= count($names) ? ' ' . ($i + 1) : ''),
                'id_number'  => (string) mt_rand(3000000, 9999999),
                'phone'      => '7' . mt_rand(1000000, 9999999),
                'notes'      => self::MARK . ' Cliente de prueba',
                'active'     => 1,
                'created_by' => $creator,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $this->clients = $ids;
    }

    protected function someClient(): int
    {
        return $this->clients[mt_rand(0, count($this->clients) - 1)];
    }

    // ── Productos ──────────────────────────────────────────────────

    protected function productPool(): array
    {
        $rows = DB::table('products')->where('company_id', $this->cid)->where('active', 1)->whereNull('deleted_at')
            ->where('price', '>', 0)->orderByDesc('current_stock')->limit(150)->get(['id', 'name', 'price', 'cost']);
        if ($rows->isEmpty()) {
            throw new DemoException('La empresa no tiene productos activos con precio: carga productos primero.');
        }

        return $rows->map(fn ($p) => [
            'id' => (int) $p->id, 'name' => $p->name,
            'price' => (float) $p->price,
            'cost' => (float) $p->cost > 0 ? (float) $p->cost : round((float) $p->price * 0.65, 2),
        ])->all();
    }

    /** Un producto al azar, con más chance para los primeros (los que más se mueven). */
    protected function someProduct(): array
    {
        $n = count($this->products);
        $i = (int) floor($n * (mt_rand(0, 1000) / 1000) ** 2);

        return $this->products[min($i, $n - 1)];
    }

    protected function someMethod(): string
    {
        return $this->methods[mt_rand(0, count($this->methods) - 1)];
    }

    protected function chance(int $pct): bool
    {
        return mt_rand(1, 100) <= $pct;
    }

    /** Inserta en bloques (rápido con muchos registros). */
    protected function bulkInsert(string $table, array &$rows, int $size = 500): void
    {
        foreach (array_chunk($rows, $size) as $chunk) {
            DB::table($table)->insert($chunk);
        }
        $rows = [];
    }

    /** Siguiente número de prueba: PREFIX-D00001… */
    protected function nextDemoNumber(string $table, string $prefix): int
    {
        $max = DB::table($table)->where('company_id', $this->cid)->where('code', 'like', $prefix . '-D%')
            ->selectRaw('MAX(CAST(SUBSTRING(code, ' . (strlen($prefix) + 3) . ') AS UNSIGNED)) m')->value('m');

        return (int) $max + 1;
    }

    protected static function demoCode(string $prefix, int $n): string
    {
        return $prefix . '-D' . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }

    /** Borra clientes de prueba que ya nadie usa. */
    protected function clearOrphanClients(): void
    {
        $q = DB::table('clients')->where('company_id', $this->cid)->where('notes', 'like', self::MARK . '%');
        foreach ([['sales', 'client_id'], ['work_orders', 'client_id'], ['vehicles', 'client_id'], ['appointments', 'client_id']] as [$t, $col]) {
            if (Schema::hasTable($t)) {
                $q->whereNotExists(fn ($s) => $s->from($t)->whereColumn("{$t}.{$col}", 'clients.id'));
            }
        }
        $q->delete();
    }
}
