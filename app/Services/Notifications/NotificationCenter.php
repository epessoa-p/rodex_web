<?php

namespace App\Services\Notifications;

use App\Models\Company;
use App\Models\SystemUpdate;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Campanita de notificaciones (web y app).
 *
 *  - Avisos: se CALCULAN con los datos existentes (no se guardan). Cada uno
 *    exige el permiso del usuario y el módulo en el plan de la empresa, igual
 *    que el menú, y desaparece solo cuando se resuelve. Caché de 2 minutos.
 *  - Novedades: tabla system_updates; "no leídas" = publicadas después de
 *    users.updates_seen_at (si está vacío, solo las de los últimos 30 días).
 *
 * Cada aviso va en su propio try: si a un módulo le falta su SQL, ese aviso se
 * omite y la campanita sigue funcionando.
 */
class NotificationCenter
{
    public const CACHE_SECONDS = 120;
    private const SEVERITY = ['danger' => 0, 'warning' => 1, 'info' => 2];

    public function __construct(private User $user, private ?Company $company)
    {
    }

    public static function forCurrentUser(): self
    {
        $u = auth()->user();

        return new self($u, $u->getCurrentCompany());
    }

    /** Total del badge: avisos + novedades sin leer. */
    public function badgeCount(): int
    {
        return count($this->alerts()) + $this->unreadUpdates();
    }

    /** @return array<int, array{key:string,icon:string,color:string,title:string,text:string,count:int,url:?string,app_route:?string,severity:string}> */
    public function alerts(): array
    {
        $key = 'notif:' . $this->user->id . ':' . ($this->company?->id ?? 0);

        return Cache::remember($key, self::CACHE_SECONDS, function () {
            $items = $this->user->is_super_admin && ! $this->company
                ? $this->platformAlerts()
                : $this->companyAlerts();
            usort($items, fn ($a, $b) => [self::SEVERITY[$a['severity']], -$a['count']] <=> [self::SEVERITY[$b['severity']], -$b['count']]);

            return $items;
        });
    }

    public static function forget(int $userId, ?int $companyId): void
    {
        Cache::forget('notif:' . $userId . ':' . ($companyId ?? 0));
    }

    // ── Novedades ───────────────────────────────────────────────

    public function updates(int $limit = 20): array
    {
        if (! SystemUpdate::ready()) {
            return [];
        }
        SystemUpdateSync::maybeRun();
        $since = $this->seenSince();

        return SystemUpdate::published()->latest('published_at')->limit($limit)->get()
            ->map(fn (SystemUpdate $u) => [
                'id'      => $u->id,
                'title'   => $u->title,
                'kind'    => $u->kind,
                'kind_label' => $u->kindLabel(),
                'version' => $u->version,
                'body'    => $u->body,
                'date'    => $u->published_at->toIso8601String(),
                'ago'     => $u->published_at->diffForHumans(),
                'unread'  => $u->published_at->gt($since),
            ])->all();
    }

    public function unreadUpdates(): int
    {
        if (! SystemUpdate::ready()) {
            return 0;
        }

        SystemUpdateSync::maybeRun();

        return SystemUpdate::published()->where('published_at', '>', $this->seenSince())->count();
    }

    public function markUpdatesSeen(): void
    {
        if (SystemUpdate::ready() && \Illuminate\Support\Facades\Schema::hasColumn('users', 'updates_seen_at')) {
            $this->user->forceFill(['updates_seen_at' => now()])->saveQuietly();
        }
    }

    private function seenSince(): \Carbon\CarbonInterface
    {
        $seen = $this->user->updates_seen_at ?? null;

        return $seen ? \Illuminate\Support\Carbon::parse($seen) : now()->subDays(30);
    }

    // ── Avisos de la empresa ────────────────────────────────────

    private function companyAlerts(): array
    {
        $c = $this->company;
        if (! $c) {
            return [];
        }
        $out = [];
        $add = function (?array $item) use (&$out) {
            if ($item && $item['count'] > 0) {
                $out[] = $item;
            }
        };
        $try = function (callable $fn) use ($add) {
            try {
                $add($fn());
            } catch (\Throwable $e) {
                report($e);
            }
        };

        // ── Inventario ──
        if ($this->can('products.view', 'inventory')) {
            $try(function () {
                $n = \App\Models\Product::where('active', true)->where('current_stock', '<=', 0)->count();

                return $this->item('stock_out', 'bi-box-seam', 'danger', 'Productos agotados', $n,
                    $n === 1 ? '1 producto sin stock' : "{$n} productos sin stock", route('inventory.stock'), '/products');
            });
            $try(function () {
                $n = \App\Models\Product::where('active', true)->where('min_stock', '>', 0)
                    ->where('current_stock', '>', 0)->whereColumn('current_stock', '<=', 'min_stock')->count();

                return $this->item('stock_low', 'bi-graph-down-arrow', 'warning', 'Stock bajo', $n,
                    ($n === 1 ? '1 producto llegó' : "{$n} productos llegaron") . ' al stock mínimo', route('inventory.stock'), '/products');
            });
        }

        // ── Ventas: préstamos y créditos ──
        if ($this->can('loans.view', 'sales')) {
            $try(function () {
                if (! \App\Models\Sales\ProductLoan::ready()) {
                    return null;
                }
                $n = \App\Models\Sales\ProductLoan::overdue()->count();

                return $this->item('loans_overdue', 'bi-arrow-left-right', 'danger', 'Préstamos vencidos', $n,
                    ($n === 1 ? '1 préstamo de repuestos' : "{$n} préstamos de repuestos") . ' sin devolver a tiempo',
                    route('loans.index', ['tab' => 'overdue']), '/loans');
            });
        }
        if ($this->canAny(['credit.view', 'credit.collect'], 'sales')) {
            $try(fn () => $this->installments(\App\Models\Sales\SaleInstallment::class, 'credit_overdue', 'Cuotas de crédito vencidas',
                route('credit.cuotas', ['status' => 'overdue']), null));
        }
        if ($this->can('workshop.view', 'workshop')) {
            $try(fn () => $this->installments(\App\Models\Workshop\WorkOrderInstallment::class, 'wo_overdue', 'Cuotas de OT vencidas',
                route('workshop.orders.index'), '/workshop'));
        }
        if ($this->can('rentals.view', 'rentals')) {
            $try(fn () => $this->installments(\App\Models\Rentals\RentalInstallment::class, 'rental_overdue', 'Cuotas de alquiler vencidas',
                route('rentals.collections'), null));
        }

        // ── Compras ──
        if ($this->can('accounts-payable.view', 'purchases')) {
            $try(function () {
                $q = \App\Models\Purchases\Purchase::where('payment_status', '!=', 'paid')
                    ->whereDate('purchase_date', '<=', today()->subDays(30));
                $n = (clone $q)->count();
                $due = $n ? (float) (clone $q)->selectRaw('SUM(total - paid_amount) as s')->value('s') : 0;

                return $this->item('payables_old', 'bi-cash-stack', 'warning', 'Compras por pagar', $n,
                    ($n === 1 ? '1 compra' : "{$n} compras") . ' sin pagar hace más de 30 días · ' . money($due),
                    route('accounts-payable.index'), '/payments');
            });
        }

        // ── Taller y agenda ──
        if ($this->can('appointments.view', 'workshop')) {
            $try(function () {
                $n = \App\Models\Workshop\Appointment::whereIn('status', \App\Models\Workshop\Appointment::ACTIVE_STATUSES)
                    ->whereDate('scheduled_at', today())->count();

                return $this->item('appointments_today', 'bi-calendar-event', 'info', 'Citas de hoy', $n,
                    $n === 1 ? '1 cita programada para hoy' : "{$n} citas programadas para hoy",
                    route('workshop.agenda.index'), '/agenda');
            });
        }
        if ($this->can('workshop.view', 'workshop')) {
            $try(function () {
                $n = \App\Models\Workshop\WorkOrder::where('status', 'terminada')->count();

                return $this->item('wo_finished', 'bi-check2-circle', 'info', 'OTs listas para entregar', $n,
                    ($n === 1 ? '1 orden terminada' : "{$n} órdenes terminadas") . ' esperando al cliente',
                    route('workshop.orders.index', ['status' => 'terminada']), '/workshop');
            });
        }

        // ── Caja ──
        if ($this->canAny(['cash-registers.view', 'pos.access'], 'cash')) {
            $try(function () use ($c) {
                $n = \App\Models\CashRegisterSession::whereNull('closed_at')
                    ->where('opened_at', '<', today())
                    ->whereHas('cashRegister', fn ($r) => $r->where('company_id', $c->id))
                    ->count();

                return $this->item('cash_open_old', 'bi-safe', 'warning', 'Caja sin cerrar', $n,
                    ($n === 1 ? '1 caja sigue abierta' : "{$n} cajas siguen abiertas") . ' desde un día anterior',
                    route('cash.movements'), '/cash');
            });
        }

        // ── Mercado ──
        if ($this->can('price-intel.view', 'inventory')) {
            $try(function () {
                if (! \App\Models\Pricing\Competitor::ready()) {
                    return null;
                }
                $alerts = app(\App\Services\Pricing\PriceIntelService::class)->alerts();
                $n = collect($alerts)->filter(fn ($r) => array_intersect(['expensive', 'margin'], $r['flags'] ?? []))->count();

                return $this->item('price_alerts', 'bi-graph-up-arrow', 'warning', 'Alertas de precio', $n,
                    ($n === 1 ? '1 producto' : "{$n} productos") . ' más caros que la competencia o con margen bajo',
                    route('price-intel.index', ['tab' => 'alerts']), '/price-intel');
            });
            $try(function () {
                if (! \App\Models\Pricing\MarketCell::ready()) {
                    return null;
                }
                $n = \App\Models\Pricing\MarketCellComment::where('is_task', true)->whereNull('done_at')->count();

                return $this->item('board_tasks', 'bi-check2-square', 'info', 'Tareas del tablero', $n,
                    $n === 1 ? '1 tarea pendiente en el Tablero de mercado' : "{$n} tareas pendientes en el Tablero de mercado",
                    route('price-intel.board'), null);
            });
        }

        // ── Suscripción ──
        if ($this->user->is_super_admin || $this->user->hasPermissionInCompany('company-profile.view', $c)) {
            $try(function () use ($c) {
                $sub = $c->subscription;
                $end = $sub?->endsAt();
                if (! $end) {
                    return null;
                }
                $days = (int) floor(now()->diffInDays($end, false));
                if ($days > 7) {
                    return null;
                }
                $text = $days < 0
                    ? 'Tu suscripción venció el ' . $end->format('d/m/Y') . '. Renuévala para no perder el acceso.'
                    : ($days === 0 ? 'Tu suscripción vence hoy.' : "Tu suscripción vence en {$days} día" . ($days === 1 ? '' : 's') . ' (' . $end->format('d/m/Y') . ').');

                return $this->item('subscription', 'bi-credit-card', $days < 0 ? 'danger' : 'warning', 'Suscripción', 1,
                    $text, route('company-profile.edit'), null);
            });
        }

        return $out;
    }

    // ── Avisos de la plataforma (super admin sin empresa activa) ──

    private function platformAlerts(): array
    {
        $out = [];
        try {
            $o = app(\App\Services\Admin\PlatformOverviewService::class)->build();
            $exp = count($o['expiring'] ?? []);
            $past = count($o['past_due'] ?? []);
            if ($past) {
                $out[] = $this->item('platform_past_due', 'bi-exclamation-octagon', 'danger', 'Suscripciones vencidas', $past,
                    ($past === 1 ? '1 empresa' : "{$past} empresas") . ' con la suscripción vencida', route('subscriptions.index'), null);
            }
            if ($exp) {
                $out[] = $this->item('platform_expiring', 'bi-hourglass-split', 'warning', 'Suscripciones por vencer', $exp,
                    ($exp === 1 ? '1 empresa' : "{$exp} empresas") . ' vencen pronto', route('subscriptions.index'), null);
            }
        } catch (\Throwable $e) {
            report($e);
        }
        try {
            if (\App\Services\Security\SecurityGuard::ready()) {
                $n = \App\Models\Security\BlockedIp::where('auto', true)->where('updated_at', '>=', now()->subDay())->count();
                if ($n) {
                    $out[] = $this->item('ip_blocks', 'bi-shield-exclamation', 'danger', 'Intentos de acceso bloqueados', $n,
                        ($n === 1 ? '1 IP bloqueada' : "{$n} IPs bloqueadas") . ' por intentar adivinar contraseñas (24 h)', route('security.index'), null);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $out;
    }

    // ── internos ────────────────────────────────────────────────

    private function installments(string $model, string $key, string $title, ?string $url, ?string $appRoute): ?array
    {
        $q = $model::where('status', '!=', 'pagada')->where('status', '!=', 'paid')
            ->whereDate('due_date', '<', today());
        $n = (clone $q)->count();
        if (! $n) {
            return null;
        }
        $due = (float) (clone $q)->selectRaw('SUM(amount - paid_amount) as s')->value('s');

        return $this->item($key, 'bi-calendar-x', 'danger', $title, $n,
            ($n === 1 ? '1 cuota vencida' : "{$n} cuotas vencidas") . ' · ' . money($due), $url, $appRoute);
    }

    private function item(string $key, string $icon, string $severity, string $title, int $count, string $text, ?string $url, ?string $appRoute): array
    {
        return [
            'key' => $key, 'icon' => $icon, 'color' => $severity, 'severity' => $severity,
            'title' => $title, 'text' => $text, 'count' => $count, 'url' => $url, 'app_route' => $appRoute,
        ];
    }

    private function can(string $permission, string $module): bool
    {
        return $this->canAny([$permission], $module);
    }

    private function canAny(array $permissions, string $module): bool
    {
        $c = $this->company;
        if (! $c || ! $c->planAllows($module)) {
            return false;
        }
        if ($this->user->is_super_admin) {
            return true;
        }
        foreach ($permissions as $p) {
            if ($this->user->hasPermissionInCompany($p, $c)) {
                return true;
            }
        }

        return false;
    }
}
