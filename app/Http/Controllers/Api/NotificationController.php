<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Http\Request;

/** Campanita de la app: avisos (con app_route) + novedades. */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $nc = new NotificationCenter($request->user(), $request->attributes->get('tenant_company'));

        return response()->json([
            'alerts'         => $nc->alerts(),
            'updates'        => $nc->updates(20),
            'unread_updates' => $nc->unreadUpdates(),
        ]);
    }

    public function seen(Request $request)
    {
        (new NotificationCenter($request->user(), $request->attributes->get('tenant_company')))->markUpdatesSeen();

        return response()->json(['ok' => true]);
    }
}
