<?php

namespace App\Http\Controllers;

use App\Models\SystemUpdate;
use App\Services\Notifications\NotificationCenter;

/** Campanita de la web: avisos + novedades. */
class NotificationController extends Controller
{
    /** JSON para el panel de la campanita. */
    public function index()
    {
        $nc = NotificationCenter::forCurrentUser();

        return response()->json([
            'alerts'         => $nc->alerts(),
            'updates'        => $nc->updates(10),
            'unread_updates' => $nc->unreadUpdates(),
        ]);
    }

    public function seen()
    {
        NotificationCenter::forCurrentUser()->markUpdatesSeen();

        return response()->json(['ok' => true]);
    }

    /** Página con todas las novedades publicadas. */
    public function updates()
    {
        $nc = NotificationCenter::forCurrentUser();
        $unreadIds = collect($nc->updates(200))->where('unread', true)->pluck('id')->all();
        $nc->markUpdatesSeen();

        return view('notifications.updates', [
            'updates'   => SystemUpdate::ready() ? SystemUpdate::published()->latest('published_at')->paginate(20) : collect(),
            'unreadIds' => $unreadIds,
            'kinds'     => SystemUpdate::KINDS,
        ]);
    }
}
