<?php

namespace App\Http\Controllers;

use App\Notifications\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * 11.2.2 & 11.2.3 · Controller notifikasi dalam aplikasi.
 *
 * Seluruh query dan aksi dibatasi strictly pada pengguna yang sedang login
 * sehingga notifikasi milik pengguna lain tidak pernah terlihat atau bisa diakses.
 */
class NotificationController extends Controller
{
    /**
     * Tampilkan daftar notifikasi milik pengguna login.
     */
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        $filter = $request->query('filter') === 'belum_dibaca' ? 'belum_dibaca' : null;
        $kategori = $request->query('kategori');
        $allowedKategori = array_merge(['transaksi', 'pesan', 'streak'], array_keys(AppNotification::CATEGORIES));
        if (! is_string($kategori) || ! in_array($kategori, $allowedKategori, true)) {
            $kategori = null;
        }

        $query = $user->notifications()->latest();

        if ($filter === 'belum_dibaca') {
            $query->whereNull('read_at');
        }

        if ($kategori === 'transaksi') {
            $query->whereIn('data->category', [
                AppNotification::CATEGORY_TAWARAN,
                AppNotification::CATEGORY_PESANAN,
                AppNotification::CATEGORY_PEMBAYARAN,
            ]);
        } elseif ($kategori === 'pesan') {
            $query->whereIn('data->category', [
                AppNotification::CATEGORY_TAWARAN,
                'pesan',
            ]);
        } elseif ($kategori !== null) {
            $query->where('data->category', $kategori);
        }

        $notifications = $query->paginate(20)->withQueryString();
        $unreadCount = $user->unreadNotifications()->count();

        if ($request->wantsJson()) {
            return response()->json([
                'unread_count'  => $unreadCount,
                'notifications' => $notifications,
            ]);
        }

        $kembaliUrl = match (true) {
            $user->isAdmin()    => route('admin.mitra.index'),
            $user->isPengepul() => route('mitra.order-setor.index'),
            default             => route('beranda'),
        };

        return view('notifikasi.index', [
            'notifications' => $notifications,
            'unreadCount'   => $unreadCount,
            'filter'        => $filter,
            'kategori'      => $kategori,
            'categories'    => AppNotification::CATEGORIES,
            'kembaliUrl'    => $kembaliUrl,
        ]);
    }

    /**
     * Tandai notifikasi sebagai dibaca lalu arahkan ke objek terkait.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $record = $this->findOwnedNotification($request, $notification);

        if ($record->unread()) {
            $record->markAsRead();
        }

        $targetUrl = $this->safeInternalUrl($record->data['url'] ?? null);

        return redirect($targetUrl);
    }

    /**
     * Tandai satu notifikasi milik pengguna sebagai sudah dibaca.
     */
    public function markAsRead(Request $request, string $notification): RedirectResponse|JsonResponse
    {
        $record = $this->findOwnedNotification($request, $notification);

        if ($record->unread()) {
            $record->markAsRead();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message'      => 'Notifikasi ditandai dibaca.',
                'id'           => $record->id,
                'read_at'      => $record->read_at,
                'unread_count' => $request->user()->unreadNotifications()->count(),
            ]);
        }

        return back()->with('sukses', 'Notifikasi ditandai dibaca.');
    }

    /**
     * Tandai seluruh notifikasi belum dibaca milik pengguna sebagai sudah dibaca.
     */
    public function markAllAsRead(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        if ($request->wantsJson()) {
            return response()->json([
                'message'      => 'Semua notifikasi ditandai dibaca.',
                'unread_count' => 0,
            ]);
        }

        return back()->with('sukses', 'Semua notifikasi telah ditandai dibaca.');
    }

    /**
     * Ambil jumlah notifikasi belum dibaca milik pengguna login (untuk ikon lonceng / polling).
     */
    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Pastikan notifikasi ada dan benar-benar milik pengguna yang sedang login.
     */
    private function findOwnedNotification(Request $request, string $notificationId): DatabaseNotification
    {
        $record = DatabaseNotification::findOrFail($notificationId);
        $user = $request->user();

        abort_unless(
            (int) $record->notifiable_id === (int) $user->id
                && $record->notifiable_type === $user->getMorphClass(),
            403,
            'Anda tidak memiliki akses ke notifikasi ini.'
        );

        return $record;
    }

    /**
     * Pastikan URL tujuan adalah path internal yang aman (mencegah open redirect).
     */
    private function safeInternalUrl(mixed $url): string
    {
        if (is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        return route('notifikasi.index');
    }
}

