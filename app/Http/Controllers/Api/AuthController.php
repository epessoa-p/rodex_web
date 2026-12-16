<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\SecurityGuard;
use App\Support\LoginThrottle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login por token (email o nombre + contraseña). Devuelve el token y las
     * empresas activas del usuario para que la app elija cuál usar.
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => ['required', 'string'],   // acepta email o nombre de usuario
            'password' => ['required', 'string'],
            'device'   => ['nullable', 'string', 'max:255'],
        ]);

        $login = trim($data['email']);
        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'name';

        // Freno a la adivinación de contraseñas (mismo contador que la web).
        $throttle = new LoginThrottle($login, (string) $request->ip());
        $log = fn (bool $ok, ?int $uid = null) => SecurityGuard::record(
            $login, (string) $request->ip(), $ok, 'api', $uid, $request->userAgent()
        );
        // retry_after: la app desactiva el botón con cuenta regresiva.
        $locked = fn (int $wait, string $prefix = '') => response()->json([
            'message'     => $prefix . LoginThrottle::message($wait),
            'code'        => 'too_many_attempts',
            'retry_after' => $wait,
        ], 429)->header('Retry-After', (string) $wait);

        if ($wait = $throttle->blockedFor()) {
            $log(false);
            return $locked($wait);
        }

        $user = User::where($field, $login)->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            $wait = $throttle->failedAndCheck();
            $log(false, $user?->id);
            if ($wait) {
                return $locked($wait, 'Las credenciales no son válidas. ');
            }
            throw ValidationException::withMessages([
                'email' => ['Las credenciales no son válidas.'],
            ]);
        }

        if (! $user->active) {
            throw ValidationException::withMessages([
                'email' => ['Tu usuario ha sido desactivado.'],
            ]);
        }

        $throttle->succeeded();
        $log(true, $user->id);

        // Higiene: fuera los tokens ya vencidos de este usuario.
        $user->tokens()->where('expires_at', '<', now())->delete();

        // Ventana de inactividad (se renueva en cada petición; ver
        // Api\EnsureTokenFresh). La caducidad absoluta la pone sanctum.expiration.
        $token = $user->createToken(
            $data['device'] ?? 'mobile',
            ['*'],
            now()->addDays(\App\Http\Middleware\Api\EnsureTokenFresh::idleDays()),
        )->plainTextToken;

        $companies = $user->is_super_admin
            ? \App\Models\Company::where('active', true)->orderBy('name')->get()
            : $user->activeCompanies()->get();

        return response()->json([
            'token'        => $token,
            'user'         => $this->userPayload($user),
            'is_super_admin' => (bool) $user->is_super_admin,
            'companies'    => $companies->map(fn ($c) => $this->companyPayload($c))->values(),
        ]);
    }

    /** Revoca el token con el que se hizo la petición. */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    /**
     * Cambio de contraseña del propio usuario. Es una acción de CUENTA (no de
     * empresa): no depende del tenant ni del plan. Al cambiarla se revocan los
     * demás tokens del usuario, conservando el de esta sesión.
     */
    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password'         => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['La contraseña actual no es correcta.'],
            ]);
        }

        $user->forceFill(['password' => Hash::make($data['password'])])->save();

        // Cierra las demás sesiones: si alguien más tenía el token, deja de servir.
        $currentId = $request->user()->currentAccessToken()?->id;
        $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        return response()->json(['message' => 'Contraseña actualizada.']);
    }

    /**
     * Contexto de la sesión para la empresa activa (resuelta por el header
     * X-Company-Id vía el middleware api.tenant): usuario, empresa, permisos,
     * features del plan y estado de suscripción. La app lo usa para adaptar el menú.
     */
    public function me(Request $request)
    {
        $user    = $request->user();
        $company = $request->attributes->get('tenant_company');

        $permissions = $company
            ? $company->getPermissionsForUser($user)
            : [];

        $plan = $company?->subscription?->plan;

        $companies = $user->is_super_admin
            ? \App\Models\Company::where('active', true)->orderBy('name')->get()
            : $user->activeCompanies()->get();

        return response()->json([
            'user'           => $this->userPayload($user),
            'is_super_admin' => (bool) $user->is_super_admin,
            'company'        => $company ? $this->companyPayload($company) : null,
            'companies'      => $companies->map(fn ($c) => $this->companyPayload($c))->values(),
            'permissions'    => array_values($permissions),
            'plan'           => $plan ? [
                'name'     => $plan->name,
                'features' => $plan->features ?? [],
            ] : null,
            'subscription'   => $company?->subscription ? [
                'status'      => $company->subscription->effectiveStatus(),
                'allows_write'=> $company->subscription->allowsWrite(),
            ] : null,
        ]);
    }

    // ── Serializadores ────────────────────────────────────────────

    private function userPayload(User $user): array
    {
        return [
            'id'    => $user->id,
            'name'  => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
        ];
    }

    private function companyPayload($company): array
    {
        return [
            'id'            => $company->id,
            'name'          => $company->name,
            'currency'      => $company->currency ?: config('inventory.currency', 'Bs'),
            'logo_url'      => $company->logo_url,
            // Formas de cobro aceptadas (efectivo siempre) para el POS y el taller.
            'payment_methods' => $company->paymentMethods(),
            // Datos que se ven en cada producto del POS (code, brand, category, models, location, stock).
            'pos_card_fields' => $company->posCardFields(),
            'phone'         => $company->phone,
            'address'       => $company->address,
            'theme_primary' => $company->theme_primary,
            'theme_accent'  => $company->theme_accent,
            'dashboard_order' => $company->dashboard_order ?: 'ventas,taller,compras',
        ];
    }
}
