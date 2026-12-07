<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * "Mi empresa": la empresa activa edita sus propios datos (teléfono, dirección,
 * foto/logo y vigencia del enlace de seguimiento). Gateado por permiso.
 */
class CompanyProfileController extends Controller
{
    public function edit()
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 404);

        return view('company.profile', compact('company'));
    }

    public function update(Request $request)
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 404);

        $data = $request->validate([
            'phone'              => ['nullable', 'string', 'max:30'],
            'address'            => ['nullable', 'string', 'max:500'],
            'tracking_link_days' => ['required', 'integer', 'min:0', 'max:365'],
            'dashboard_order'    => ['nullable', 'string', 'max:60'],
            'logo'               => ['nullable', 'image', 'max:4096'],
            'pos_rounding_step'  => ['nullable', 'in:0.50,0.5,1,1.00'],
            'allow_credit_sales' => ['nullable', 'boolean'],
            'payment_methods'            => ['nullable', 'array'],
            'payment_methods.*'          => ['in:' . implode(',', \App\Models\CashMovement::SALE_METHODS)],
            'expenses_use_other_methods' => ['nullable', 'boolean'],
            'payment_accounts'           => ['nullable', 'array'],
            'payment_accounts.*'         => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('treasury_accounts', 'id')->where('company_id', $company->id)],
            'pos_card_fields'            => ['nullable', 'array'],
            'pos_card_fields.*'          => ['nullable', 'in:' . implode(',', array_keys(\App\Models\Company::POS_CARD_FIELDS))],
        ]);

        $update = [
            'phone'              => $data['phone'] ?? null,
            'address'            => $data['address'] ?? null,
            'tracking_link_days' => $data['tracking_link_days'],
            'dashboard_order'    => \App\Support\DashboardOrder::sanitize($data['dashboard_order'] ?? null),
        ];
        // Punto de venta (solo si el formulario los trae).
        if (array_key_exists('pos_rounding_step', $data) && $data['pos_rounding_step'] !== null) {
            $update['pos_rounding_step'] = (float) $data['pos_rounding_step'];
        }
        if ($request->has('allow_credit_sales')) {
            $update['allow_credit_sales'] = $request->boolean('allow_credit_sales');
        }
        if (array_key_exists('payment_methods', $data) && $data['payment_methods'] !== null) {
            $update['payment_methods'] = $data['payment_methods'];   // el modelo lo normaliza
        }
        if ($request->has('expenses_use_other_methods')) {
            $update['expenses_use_other_methods'] = $request->boolean('expenses_use_other_methods');
        }
        // Forma de pago → cuenta de tesorería (solo de las formas que quedan activas).
        if (array_key_exists('payment_accounts', $data) && \Illuminate\Support\Facades\Schema::hasColumn('companies', 'payment_accounts')) {
            $active = (array) ($data['payment_methods'] ?? $company->paymentMethods());
            $update['payment_accounts'] = array_intersect_key((array) $data['payment_accounts'], array_flip($active));
        }
        if (array_key_exists('pos_card_fields', $data) && \Illuminate\Support\Facades\Schema::hasColumn('companies', 'pos_card_fields')) {
            $update['pos_card_fields'] = array_filter((array) $data['pos_card_fields']);   // el modelo lo normaliza
        }

        if ($request->hasFile('logo')) {
            if ($company->logo) {
                Storage::disk('public')->delete($company->logo);
            }
            $update['logo'] = $request->file('logo')->store("company/{$company->id}/branding", 'public');
        }

        $company->update($update);

        return back()->with('success', 'Datos de tu empresa actualizados.');
    }
}
