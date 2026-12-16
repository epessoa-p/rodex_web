<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemUpdate;
use App\Services\Notifications\SystemUpdateSync;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Sistema → Novedades (solo super admin): lo que aparece en la campanita.
 * Estados: borrador (published_at null), programada (fecha futura) y publicada.
 * Las novedades de database/novedades/*.php llegan solas, programadas para
 * el día siguiente 09:00 (SystemUpdateSync).
 */
class SystemUpdateController extends Controller
{
    public function index()
    {
        abort_unless(SystemUpdate::ready(), 503, 'Falta aplicar el SQL de Notificaciones (20261215_notifications.sql).');
        SystemUpdateSync::maybeRun();

        return view('admin.system-updates.index', [
            'updates' => SystemUpdate::orderByRaw('published_at IS NULL DESC')->latest('published_at')->latest('id')->paginate(30),
            'kinds'   => SystemUpdate::KINDS,
        ]);
    }

    public function create()
    {
        return view('admin.system-updates.form', [
            'update'          => new SystemUpdate(['kind' => 'feature']),
            'kinds'           => SystemUpdate::KINDS,
            'defaultSchedule' => SystemUpdateSync::defaultPublishAt(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $u = SystemUpdate::create($data + [
            'slug'         => SystemUpdate::makeSlug($data['title']),
            'created_by'   => auth()->id(),
            'published_at' => $this->publishAtFrom($request),
        ]);

        return redirect()->route('system-updates.index')->with('success', $this->savedMessage($u));
    }

    public function edit(SystemUpdate $systemUpdate)
    {
        return view('admin.system-updates.form', [
            'update'          => $systemUpdate,
            'kinds'           => SystemUpdate::KINDS,
            'defaultSchedule' => $systemUpdate->isScheduled() ? $systemUpdate->published_at : SystemUpdateSync::defaultPublishAt(),
        ]);
    }

    public function update(Request $request, SystemUpdate $systemUpdate)
    {
        $data = $this->validated($request);
        // Sin "publish" = solo guardar: publicada sigue publicada; borrador/programada igual.
        if ($request->filled('publish')) {
            $data['published_at'] = $this->publishAtFrom($request);
        }
        $systemUpdate->update($data);

        return redirect()->route('system-updates.index')->with('success', $this->savedMessage($systemUpdate));
    }

    /** Publicar ahora / volver a borrador (una programada pasa a borrador). */
    public function toggle(SystemUpdate $systemUpdate)
    {
        $systemUpdate->update(['published_at' => $systemUpdate->published_at ? null : now()]);

        return back()->with('success', $systemUpdate->published_at
            ? "«{$systemUpdate->title}» publicada: ya aparece en la campanita."
            : "«{$systemUpdate->title}» pasó a borrador.");
    }

    public function destroy(SystemUpdate $systemUpdate)
    {
        // Las que vienen del código volverían a crearse solas: se dejan en borrador.
        if (SystemUpdateSync::isFromCode($systemUpdate->slug)) {
            $systemUpdate->update(['published_at' => null]);

            return redirect()->route('system-updates.index')
                ->with('success', "«{$systemUpdate->title}» viene con el código de Rodex: no se elimina, quedó en borrador y ya no se muestra.");
        }
        $systemUpdate->delete();

        return redirect()->route('system-updates.index')->with('success', 'Novedad eliminada.');
    }

    /** publish = now (o 1) → ahora · schedule → publish_at · draft/vacío → borrador. */
    private function publishAtFrom(Request $request): ?Carbon
    {
        return match ((string) $request->input('publish')) {
            'now', '1' => now(),
            'schedule' => Carbon::parse($request->input('publish_at')),
            default    => null,
        };
    }

    private function savedMessage(SystemUpdate $u): string
    {
        if ($u->isScheduled()) {
            return "«{$u->title}» programada para el " . $u->published_at->translatedFormat('d/m/Y \a \l\a\s H:i') . '.';
        }

        return $u->published_at ? "«{$u->title}» publicada." : "Borrador «{$u->title}» guardado.";
    }

    private function validated(Request $request): array
    {
        $request->validate([
            'publish'    => ['nullable', Rule::in(['now', '1', 'schedule', 'draft'])],
            'publish_at' => ['exclude_unless:publish,schedule', 'required', 'date', 'after:now'],
        ], [
            'publish_at.required' => 'Elige la fecha y hora en que se publicará.',
            'publish_at.after'       => 'La fecha programada tiene que ser futura.',
        ]);

        return $request->validate([
            'title'   => 'required|string|max:150',
            'kind'    => ['required', Rule::in(array_keys(SystemUpdate::KINDS))],
            'version' => 'nullable|string|max:20',
            'body'    => 'nullable|string|max:5000',
        ]);
    }
}
