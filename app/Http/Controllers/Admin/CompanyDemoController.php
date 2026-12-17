<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Pricing\MarketDemoData;

/** Ficha de empresa (super admin): cargar / borrar datos de prueba de Mercado. */
class CompanyDemoController extends Controller
{
    public function loadMarket(Company $company)
    {
        abort_unless(MarketDemoData::ready(), 503, 'Faltan los SQL de Mercado (20261205_price_intel.sql y 20261206_market_board.sql).');

        $before = MarketDemoData::status($company);
        if ($before['competitors'] > 0) {
            return back()->with('success', "«{$company->name}» ya tiene datos de prueba de Mercado.");
        }
        if ($before['products'] === 0) {
            return back()->with('error', "«{$company->name}» no tiene productos activos con precio: carga productos primero.");
        }

        $s = MarketDemoData::load($company);

        return back()->with('success', "Datos de prueba de Mercado cargados en «{$company->name}»: {$s['competitors']} tiendas, {$s['prices']} precios de la competencia, {$s['quotes']} cotizaciones y {$s['cells']} celdas del tablero.");
    }

    public function clearMarket(Company $company)
    {
        abort_unless(MarketDemoData::ready(), 503);
        MarketDemoData::clear($company);

        return back()->with('success', "Datos de prueba de Mercado borrados de «{$company->name}».");
    }
}
