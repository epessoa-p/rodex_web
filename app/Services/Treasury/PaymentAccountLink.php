<?php

namespace App\Services\Treasury;

use App\Models\CashMovement;
use App\Models\Company;
use App\Models\Purchases\TreasuryAccount;
use App\Models\Purchases\TreasuryMovement;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Forma de pago → cuenta de tesorería (Mi empresa → POS).
 *
 * Cada movimiento de caja por QR, transferencia o tarjeta cuyo método está
 * vinculado a una cuenta se refleja en esa cuenta: un ingreso sube su saldo
 * ("Cobro por caja") y un egreso lo baja ("Pago por caja"). En la caja sigue
 * igual (reporte del día; el cajón solo cuenta efectivo). Se llama desde
 * CashMovement::created, así cubre ventas, cobros de crédito, taller,
 * alquileres y devoluciones sin tocar cada flujo.
 */
class PaymentAccountLink
{
    /** @var array<int, array<string, int>> company_id => [método => cuenta] */
    private static array $cache = [];

    private static ?bool $ready = null;

    public static function mirror(CashMovement $m): void
    {
        if (CashMovement::isCash($m->method) || ! in_array($m->type, ['income', 'expense'], true) || (float) $m->amount <= 0) {
            return;
        }
        if (! (self::$ready ??= Schema::hasColumn('companies', 'payment_accounts'))) {
            return;
        }

        $accounts = self::$cache[$m->company_id] ??= (Company::find($m->company_id)?->paymentAccounts() ?? []);
        $accountId = $accounts[$m->method] ?? null;
        if (! $accountId) {
            return;
        }

        $account = TreasuryAccount::withoutGlobalScopes()
            ->where('company_id', $m->company_id)->where('active', true)->find($accountId);
        if (! $account) {
            Log::warning('Forma de pago vinculada a una cuenta de tesorería que no existe o está inactiva', [
                'company' => $m->company_id, 'method' => $m->method, 'account' => $accountId,
            ]);
            return;
        }

        $in = $m->type === 'income';
        TreasuryMovement::create([
            'company_id'          => $m->company_id,
            'treasury_account_id' => $account->id,
            'user_id'             => $m->user_id ?? auth()->id(),
            'type'                => $in ? 'in' : 'out',
            'category'            => $in ? 'pos_deposit' : 'pos_withdrawal',
            'amount'              => $m->amount,
            'reference_type'      => CashMovement::class,
            'reference_id'        => $m->id,
            'description'         => CashMovement::shortLabel($m->method) . ' · ' . ($m->description ?: 'Caja'),
            'movement_date'       => $m->movement_date ?? now(),
        ]);
        $account->increment('balance', $in ? (float) $m->amount : -(float) $m->amount);
    }

    /** Para pruebas o tras cambiar la configuración en la misma petición. */
    public static function forget(): void
    {
        self::$cache = [];
    }
}
