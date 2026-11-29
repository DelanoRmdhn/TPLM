<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Menu Notifikasi (semua peran): tugas baru & nilai untuk siswa, pengumpulan untuk guru,
 * pendaftar guru untuk admin. Membuka notifikasi = tandai dibaca lalu menuju halamannya.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifikasi.index', [
            'notifications' => $request->user()->notifications()->paginate(30),
        ]);
    }

    public function read(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return redirect()->to(self::localPath($notification->data['url'] ?? null) ?? route('notifikasi.index', absolute: false));
    }

    /**
     * Ambil path + query saja, lalu arahkan di host yang sedang dipakai.
     * Notifikasi lama menyimpan URL absolut (mis. http://localhost:8000/...); kalau aplikasi dibuka lewat
     * host lain, pindah host = cookie sesi hilang = diminta login. Sekaligus mencegah redirect ke situs lain.
     */
    private static function localPath(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $query = parse_url($url, PHP_URL_QUERY);
        $fragment = parse_url($url, PHP_URL_FRAGMENT); // mis. #komentar: langsung ke bagian halaman yang dimaksud

        return $path.($query ? "?{$query}" : '').($fragment ? "#{$fragment}" : '');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
