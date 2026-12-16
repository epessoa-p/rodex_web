<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemUpdate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sistema → Novedades (solo super admin): lo que aparece en la campanita. */
class SystemUpdateController extends Controller
{
    public function index()
    {
        abort_unless(SystemUpdate::ready(), 503, 'Falta aplicar el SQL de Notificaciones (20261215_notifications.sql).');

        return view('admin.system-updates.index', [
            'updates' => SystemUpdate::orderByRaw('published_at IS NULL DESC')->latest('published_at')->latest('id')->paginate(30),
            'kinds'   => SystemUpdate::KINDS,
        ]);
    }

    public function create()
    {
        return view('admin.system-updates.form', ['update' => new SystemUpdate(['kind' => 'feature']), 'kinds' => SystemUpdate::KINDS]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $u = SystemUpdate::create($data + [
            'slug'         => SystemUpdate::makeSlug($data['title']),
            'created_by'   => auth()->id(),
            'published_at' => $request->boolean('publish') ? now() : null,
        ]);

        return redirect()->route('system-updates.index')
            ->with('success', $u->published_at ? "Novedad «{$u->title}» publicada." : "Borrador «{$u->title}» guardado.");
    }

    public function edit(SystemUpdate $systemUpdate)
    {
        return view('admin.system-updates.form', ['update' => $systemUpdate, 'kinds' => SystemUpdate::KINDS]);
    }

    public function update(Request $request, SystemUpdate $systemUpdate)
    {
        $data = $this->validated($request);
        if ($request->boolean('publish') && ! $systemUpdate->published_at) {
            $data['published_at'] = now();
        }
        $systemUpdate->update($data);

        return redirect()->route('system-updates.index')->with('success', "Novedad «{$systemUpdate->title}» actualizada.");
    }

    /** Publicar ahora / volver a borrador. */
    public function toggle(SystemUpdate $systemUpdate)
    {
        $systemUpdate->update(['published_at' => $systemUpdate->published_at ? null : now()]);

        return back()->with('success', $systemUpdate->published_at
            ? "«{$systemUpdate->title}» publicada: ya aparece en la campanita."
            : "«{$systemUpdate->title}» pasó a borrador.");
    }

    public function destroy(SystemUpdate $systemUpdate)
    {
        $systemUpdate->delete();

        return redirect()->route('system-updates.index')->with('success', 'Novedad eliminada.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title'   => 'required|string|max:150',
            'kind'    => ['required', Rule::in(array_keys(SystemUpdate::KINDS))],
            'version' => 'nullable|string|max:20',
            'body'    => 'nullable|string|max:5000',
        ]);
    }
}
