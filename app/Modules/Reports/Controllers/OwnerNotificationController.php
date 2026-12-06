<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Lonceng Owner (Slice 12C, 6a): daftar notifikasi, tandai sudah dibaca. */
class OwnerNotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()->latest()->paginate(30);

        // Dibuka = dibaca (tampilan halaman ini tetap menandai yang baru).
        $unread = $notifications->getCollection()->whereNull('read_at')->pluck('id');
        if ($unread->isNotEmpty()) {
            $request->user()->notifications()->whereKey($unread)->update(['read_at' => now()]);
        }

        return view('owner.notifikasi', [
            'notifications' => $notifications,
            'moreUnread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('owner.notifikasi')->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
