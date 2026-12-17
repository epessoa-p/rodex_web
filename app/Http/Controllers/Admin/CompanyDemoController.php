<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Demo\DemoException;
use App\Services\Demo\AppointmentsDemoData;
use App\Services\Demo\DemoKit;
use App\Services\Demo\PurchasesDemoData;
use App\Services\Demo\SalesDemoData;
use App\Services\Demo\WorkshopDemoData;
use App\Services\Pricing\MarketDemoData;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Super admin: pantalla «Datos de prueba» de una empresa.
 * Mercado (precios de la competencia) + Ventas, Taller y Compras (solo historial:
 * no mueve stock, caja ni tesorería). Todo lo generado lleva la marca [DEMO] y se puede borrar.
 */
class CompanyDemoController extends Controller
{
    /** módulo => [clase, título, valor por defecto de «aprox. por día»] */
    public const MODULES = [
        'sales'     => [SalesDemoData::class, 'Ventas', 8],
        'workshop'  => [WorkshopDemoData::class, 'Taller', 2],
        'appointments' => [AppointmentsDemoData::class, 'Citas', 3],
        'purchases' => [PurchasesDemoData::class, 'Compras', 1],
    ];

    public function show(Company $company)
    {
        $modules = [];
        foreach (self::MODULES as $key => [$class, $title, $default]) {
            $ready = $class::ready();
            $modules[$key] = [
                'title'   => $title,
                'default' => $default,
                'ready'   => $ready,
                'status'  => $ready ? (new $class($company))->status() : null,
            ];
        }

        $marketReady = MarketDemoData::ready();

        return view('admin.companies.demo', [
            'company'     => $company,
            'modules'     => $modules,
            'marketReady' => $marketReady,
            'market'      => $marketReady ? MarketDemoData::status($company) : null,
            'frequencies' => MarketDemoData::FREQUENCIES,
            'maxProducts' => MarketDemoData::MAX_PRODUCTS,
            'defaultProducts' => MarketDemoData::DEFAULT_PRODUCTS,
            'maxDays'     => DemoKit::MAX_DAYS,
            'staff'       => $this->staffNames($company),
        ]);
    }

    /** Cargar un módulo (sales|workshop|purchases) o todos (all, con la cantidad por defecto de cada uno). */
    public function load(Request $request, Company $company, string $module)
    {
        abort_unless($module === 'all' || isset(self::MODULES[$module]), 404);

        $data = $request->validate([
            'from'    => ['required', 'date', 'before_or_equal:to'],
            'to'      => ['required', 'date', 'before_or_equal:today'],
            'per_day' => ['nullable', 'numeric', 'min:0.1', 'max:50'],
        ], [
            'from.before_or_equal' => 'La fecha "desde" no puede ser posterior a "hasta".',
            'to.before_or_equal'   => 'La fecha "hasta" no puede ser futura.',
            'per_day.max'          => 'Como máximo 50 por día.',
            'per_day.min'          => 'Como mínimo 0,1 por día (uno cada 10 días).',
        ]);
        $from = Carbon::parse($data['from']);
        $to   = Carbon::parse($data['to']);
        if ($from->diffInDays($to) > DemoKit::MAX_DAYS) {
            return back()->withInput()->with('error', 'El período puede ser de hasta un año (' . DemoKit::MAX_DAYS . ' días).');
        }

        $keys = $module === 'all' ? array_keys(self::MODULES) : [$module];
        $done = [];
        $skipped = [];
        try {
            foreach ($keys as $key) {
                [$class, $title, $default] = self::MODULES[$key];
                if (! $class::ready()) {
                    $skipped[] = "{$title} (faltan tablas)";
                    continue;
                }
                $svc = new $class($company);
                if ($svc->status()['count'] > 0) {
                    $skipped[] = "{$title} (ya tenía datos)";
                    continue;
                }
                $perDay = $module === 'all' ? (float) $default : (float) ($data['per_day'] ?? $default);
                $s = $svc->load($from, $to, $perDay);
                $done[] = "{$title}: {$s['count']}";
            }
        } catch (DemoException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if (! $done) {
            return back()->with('error', 'No se cargó nada: ' . implode(', ', $skipped) . '.');
        }
        $msg = 'Datos de prueba cargados en «' . $company->name . '» del ' . $from->format('d/m/Y') . ' al ' . $to->format('d/m/Y') . ' — ' . implode(', ', $done) . '.';
        if ($skipped) {
            $msg .= ' Omitido: ' . implode(', ', $skipped) . '.';
        }

        return back()->with('success', $msg);
    }

    /** Borrar un módulo, o todos (all, incluye Mercado). */
    public function clear(Company $company, string $module)
    {
        abort_unless($module === 'all' || isset(self::MODULES[$module]), 404);

        $keys = $module === 'all' ? array_keys(self::MODULES) : [$module];
        $titles = [];
        foreach ($keys as $key) {
            [$class, $title] = self::MODULES[$key];
            if ($class::ready()) {
                (new $class($company))->clear();
                $titles[] = $title;
            }
        }
        if ($module === 'all' && MarketDemoData::ready()) {
            MarketDemoData::clear($company);
            $titles[] = 'Mercado';
        }

        return back()->with('success', 'Datos de prueba borrados de «' . $company->name . '»: ' . implode(', ', $titles) . '.');
    }

    public function loadMarket(Request $request, Company $company)
    {
        abort_unless(MarketDemoData::ready(), 503, 'Faltan los SQL de Mercado (20261205_price_intel.sql y 20261206_market_board.sql).');

        $data = $request->validate([
            'from'      => ['required', 'date', 'before_or_equal:to'],
            'to'        => ['required', 'date', 'before_or_equal:today'],
            'frequency' => ['nullable', Rule::in(array_keys(MarketDemoData::FREQUENCIES))],
            'products'  => ['nullable', 'integer', 'min:1', 'max:' . MarketDemoData::MAX_PRODUCTS],
        ], [
            'from.before_or_equal' => 'La fecha "desde" no puede ser posterior a "hasta".',
            'to.before_or_equal'   => 'La fecha "hasta" no puede ser futura.',
            'products.max'         => 'Como máximo ' . MarketDemoData::MAX_PRODUCTS . ' productos.',
        ]);
        $to   = Carbon::parse($data['to'] ?? today());
        $from = Carbon::parse($data['from'] ?? $to->copy()->subDays(90));
        if ($from->diffInDays($to) > MarketDemoData::MAX_DAYS) {
            return back()->withInput()->with('error', 'El período puede ser de hasta un año (' . MarketDemoData::MAX_DAYS . ' días).');
        }

        $before = MarketDemoData::status($company);
        if ($before['competitors'] > 0) {
            return back()->with('success', "«{$company->name}» ya tiene datos de prueba de Mercado.");
        }
        if ($before['products'] === 0) {
            return back()->with('error', "«{$company->name}» no tiene productos activos con precio: carga productos primero.");
        }

        $s = MarketDemoData::load($company, $from, $to, $data['frequency'] ?? 'twice_week', (int) ($data['products'] ?? MarketDemoData::DEFAULT_PRODUCTS));

        return back()->with('success', "Datos de prueba de Mercado cargados en «{$company->name}» del " . Carbon::parse($s['from'])->format('d/m/Y') . ' al ' . Carbon::parse($s['to'])->format('d/m/Y') . ": {$s['competitors']} tiendas, {$s['prices']} precios de la competencia, {$s['quotes']} cotizaciones y {$s['cells']} celdas del tablero.");
    }

    public function clearMarket(Company $company)
    {
        abort_unless(MarketDemoData::ready(), 503);
        MarketDemoData::clear($company);

        return back()->with('success', "Datos de prueba de Mercado borrados de «{$company->name}».");
    }

    /** Nombres de los usuarios con cargo que figurarán como responsables (vacío = no se puede cargar). */
    private function staffNames(Company $company): array
    {
        try {
            return (new SalesDemoData($company))->staffNames();
        } catch (\Throwable) {
            return [];
        }
    }
}
