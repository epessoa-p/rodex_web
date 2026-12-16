<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Support\LoginThrottle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request)
    {
        try {
            $login = trim((string) $request->email);
            $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'name';

            // Freno a la adivinación de contraseñas (mismo contador que la API).
            $throttle = new LoginThrottle($login, (string) $request->ip());
            $log = fn (bool $ok, ?int $uid = null) => \App\Services\Security\SecurityGuard::record(
                $login, (string) $request->ip(), $ok, 'web', $uid, $request->userAgent()
            );
            if ($wait = $throttle->blockedFor()) {
                $log(false);
                return back()->withInput($request->only('email'))
                    ->withErrors(['email' => LoginThrottle::message($wait)])
                    ->with('login_wait', $wait); // la vista desactiva el botón con cuenta regresiva
            }

            if (!Auth::attempt([$field => $login, 'password' => $request->password], $request->boolean('remember'))) {
                $wait = $throttle->failedAndCheck();
                $log(false);
                if ($wait) {
                    return back()->withInput($request->only('email'))
                        ->withErrors(['email' => 'Las credenciales no son válidas. ' . LoginThrottle::message($wait)])
                        ->with('login_wait', $wait);
                }
                return back()->withInput($request->only('email'))->withErrors(['email' => 'Las credenciales no son válidas']);
            }

            $throttle->succeeded();
            $log(true, Auth::id());
            // Sesión nueva al autenticarse (evita fijación de sesión).
            $request->session()->regenerate();

            $user = Auth::user();

            if (!$user->active) {
                Auth::logout();
                return back()->withErrors(['email' => 'Tu usuario ha sido desactivado']);
            }

            if ($user->is_super_admin) {
                session(['current_company_id' => null]);
                return redirect()->route('dashboard');
            }

            $companies = $user->activeCompanies()->get();

            if ($companies->isEmpty()) {
                Auth::logout();
                return back()->withErrors(['email' => 'No tienes acceso a ninguna empresa']);
            }

            if ($companies->count() === 1) {
                session(['current_company_id' => $companies->first()->id]);
                return redirect()->route('dashboard');
            }

            return redirect()->route('select-company')->with('companies', $companies);
        } catch (\Throwable $exception) {
            Log::error('Error al iniciar sesión', [
                'login' => $request->email,
                'message' => $exception->getMessage(),
            ]);

            return back()->withErrors(['email' => 'No fue posible iniciar sesión en este momento.']);
        }
    }

    public function selectCompany()
    {
        $user = auth()->user();
        $companies = $user->activeCompanies()->get();

        if ($companies->isEmpty()) {
            Auth::logout();
            return redirect('login')->with('error', 'No tienes acceso a ninguna empresa');
        }

        return view('auth.select-company', compact('companies'));
    }

    public function setCompany($companyId)
    {
        $user = auth()->user();
        $company = $user->activeCompanies()->findOrFail($companyId);

        session(['current_company_id' => $company->id]);

        return redirect()->route('dashboard');
    }

    public function logout()
    {
        Auth::logout();
        session()->flush();

        return redirect('/login');
    }
}
