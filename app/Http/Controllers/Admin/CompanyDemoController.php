<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Pricing\MarketDemoData;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Ficha de empresa (super admin): cargar / borrar datos de prueba de Mercado. */
class CompanyDemoController extends Controller
{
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
}
