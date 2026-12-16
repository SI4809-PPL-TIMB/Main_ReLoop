<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrderCreateRequest;
use App\Models\Listing;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\WilayahKabupaten;
use App\Models\WilayahKecamatan;
use App\Models\WilayahKelurahan;
use App\Services\MidtransService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 7.1.3 — Backend order menunggu bayar dan kunci barang (PPLTIMB-95).
 */
class OrderController extends Controller
{
    /**
     * Tampilkan halaman checkout untuk barang (7.1.7).
     */
    public function checkout(Request $request, Listing $listing): View|RedirectResponse
    {
        $user = $request->user();

        // Pemilik tidak bisa membeli barang miliknya sendiri
        if ((int) $user->id === (int) $listing->user_id) {
            return redirect()->route('barang.detail', $listing)
                ->with('error', 'Anda tidak dapat membeli barang milik sendiri.');
        }

        // Hanya barang berstatus aktif yang bisa dicheckout
        if ($listing->status !== Listing::AKTIF) {
            return redirect()->route('barang.detail', $listing)
                ->with('error', 'Barang ini tidak tersedia untuk dibeli.');
        }

        $listing->load(['primaryPhoto', 'user.profile.kelurahan']); // 'photos' tidak dipakai tampilan checkout

        // Cek tawaran yang disepakati (offer diterima)
        $acceptedOffer = Offer::whereHas('conversation', function ($q) use ($listing, $user) {
            $q->where('listing_id', $listing->id)
                ->where('buyer_id', $user->id);
        })->whereIn('status', ['diterima', 'accepted'])->latest()->first();

        $isOffer = false;
        $agreedPrice = (int) $listing->price;

        if ($acceptedOffer) {
            $isOffer = true;
            $agreedPrice = (int) $acceptedOffer->amount;
        }

        $platformFee = (int) round($agreedPrice * Payment::KOMISI_RATE);
        $user->load(['profile.kelurahan.kecamatan.kabupaten']);

        // Muat hanya anak wilayah terpilih; seluruh kelurahan Indonesia terlalu besar
        // untuk dimasukkan ke HTML checkout sekaligus.
        $kecamatan = $user->profile?->kelurahan?->kecamatan;
        $kecamatans = $kecamatan?->kabupaten_id
            ? WilayahKecamatan::where('kabupaten_id', $kecamatan->kabupaten_id)->orderBy('nama')->get(['id', 'nama'])
            : collect();
        $kelurahans = $kecamatan?->id
            ? WilayahKelurahan::where('kecamatan_id', $kecamatan->id)->orderBy('nama')->get(['id', 'nama'])
            : collect();
        $kabupatens = WilayahKabupaten::orderBy('nama')->get(['id', 'nama']);

        return view('pesanan.checkout', compact(
            'listing',
            'agreedPrice',
            'isOffer',
            'platformFee',
            'user',
            'acceptedOffer',
            'kecamatans',
            'kelurahans',
            'kabupatens'
        ));
    }

    /**
     * Buat order baru dengan status menunggu_bayar dan kunci status barang menjadi dipesan.
     */
    public function store(OrderCreateRequest $request, Listing $listing): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        // 1. Validasi: Penjual tidak dapat membeli barangnya sendiri
        if ((int) $user->id === (int) $listing->user_id) {
            abort(403, 'Anda tidak dapat membeli barang milik sendiri.');
        }

        // 2. Tentukan harga yang disepakati (harga normal atau harga tawaran yang diterima)
        $agreedPrice = $this->resolveAgreedPrice($request, $listing, (int) $user->id);

        // 3. Jalankan transaksi database dengan pessimistic locking untuk mencegah race condition
        try {
            $order = DB::transaction(function () use ($request, $listing, $user, $agreedPrice) {
                // Kunci baris listing
                $lockedListing = Listing::where('id', $listing->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Pastikan barang masih berstatus aktif
                if ($lockedListing->status !== Listing::AKTIF) {
                    throw new \DomainException('Barang ini sudah tidak tersedia atau sedang dipesan.');
                }

                // Kunci barang menjadi dipesan
                $lockedListing->update(['status' => Listing::DIPESAN]);

                // Buat record pesanan
                $order = Order::create([
                    'order_number' => Order::generateOrderNumber(),
                    'listing_id' => $lockedListing->id,
                    'buyer_id' => $user->id,
                    'seller_id' => $lockedListing->user_id,
                    'agreed_price' => $agreedPrice,
                    'delivery_method' => $request->input('delivery_method'),
                    'delivery_address' => $request->input('delivery_address'),
                    'status' => Order::STATUS_MENUNGGU_BAYAR,
                ]);

                // Inisialisasi payment dengan komisi platform 3%
                $platformFee = round($agreedPrice * Payment::KOMISI_RATE);
                Payment::create([
                    'order_id' => $order->id,
                    'amount' => $agreedPrice,
                    'platform_fee' => $platformFee,
                    'status' => Payment::STATUS_MENUNGGU,
                ]);

                return $order;
            });
        } catch (\DomainException $e) {
            return $this->tolak($request, $e->getMessage());
        }

        $order->load(['listing.primaryPhoto', 'payment', 'seller.profile', 'buyer.profile']);
        app(NotificationService::class)->pesananDibuat($order);

        return $this->berhasil(
            $request,
            $order,
            'Pesanan berhasil dibuat, barang telah dikunci.',
            'Pesanan berhasil dibuat. Silakan selesaikan pembayaran.',
            201
        );
    }

    /**
     * Tampilkan detail status pesanan.
     */
    public function show(Request $request, string $orderNumber): JsonResponse|View
    {
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'participant',
            ['listing.primaryPhoto', 'payment', 'seller.profile', 'buyer.profile'],
            'Anda tidak memiliki akses ke pesanan ini.'
        );

        if ($request->expectsJson()) {
            return response()->json(['order' => $order]);
        }

        return view('pesanan.detail', compact('order'));
    }

    /**
     * Halaman status pembayaran pesanan (sukses, menunggu, gagal/kedaluwarsa).
     */
    public function paymentStatus(Request $request, string $orderNumber, MidtransService $midtransService): JsonResponse|View
    {
        $relations = ['listing.primaryPhoto', 'payment', 'seller.profile', 'buyer.profile'];
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'participant',
            $relations,
            'Anda tidak memiliki akses ke pesanan ini.'
        );

        // Otomatis sinkronkan status dengan Midtrans API jika pesanan masih menunggu bayar
        if ($order->status === Order::STATUS_MENUNGGU_BAYAR && ($order->payment?->snap_token || ! app()->environment('testing'))) {
            $midtransService->syncOrderWithMidtrans($order);
            $order->refresh();
            $order->load($relations);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'order_number' => $order->order_number,
                'status'       => $order->status,
                'is_paid'      => $order->status === Order::STATUS_DIBAYAR,
                'order'        => $order,
            ]);
        }

        return view('pesanan.status', compact('order'));
    }

    /**
     * Dapatkan Snap Token Midtrans untuk pembayaran pesanan.
     */
    public function getSnapToken(Request $request, string $orderNumber, MidtransService $midtransService): JsonResponse
    {
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'buyer',
            ['listing', 'buyer.profile', 'payment'],
            'Hanya pembeli yang dapat melakukan pembayaran.'
        );

        // Pesanan harus dalam status menunggu_bayar
        if ($order->status !== Order::STATUS_MENUNGGU_BAYAR) {
            return response()->json([
                'message' => 'Pesanan ini tidak dalam status menunggu pembayaran.',
            ], 422);
        }

        try {
            $snapData = $midtransService->createSnapToken($order);

            return response()->json([
                'token'        => $snapData['token'],
                'redirect_url' => $snapData['redirect_url'],
                'client_key'   => config('services.midtrans.client_key'),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 502);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal meminta Snap token', [
                'order_number' => $order->order_number,
                'error'        => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Terjadi kesalahan saat memproses pembayaran.',
            ], 502);
        }
    }

    /**
     * 7.2.2 — Penjual menandai barang pesanan telah diserahkan (PPLTIMB-99).
     */
    public function markDiserahkan(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'seller',
            ['listing', 'seller.profile', 'buyer.profile', 'payment'],
            'Hanya penjual yang dapat menandai barang telah diserahkan.'
        );

        $berubahDiserahkan = DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->status !== Order::STATUS_DIBAYAR) {
                return false;
            }

            $lockedOrder->update([
                'status'              => Order::STATUS_DISERAHKAN,
                'seller_confirmed_at' => now(),
                'auto_complete_at'    => now()->addDays(3),
            ]);

            return true;
        });

        if (! $berubahDiserahkan) {
            return $this->tolak($request, 'Hanya pesanan yang sudah dibayar yang dapat diserahkan.');
        }

        $order->refresh();
        app(NotificationService::class)->pesananDiserahkan($order);

        return $this->berhasil(
            $request,
            $order,
            'Barang berhasil ditandai diserahkan. Menunggu konfirmasi pembeli.',
            'Barang berhasil ditandai diserahkan. Pembeli diberi waktu 3 hari untuk konfirmasi.'
        );
    }

    /**
     * 7.2.2 — Pembeli mengonfirmasi penerimaan barang dan menyelesaikan pesanan (PPLTIMB-99).
     * Dana diteruskan ke penjual setelah komisi platform 3%.
     */
    public function markDiterima(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'buyer',
            ['listing', 'seller.profile', 'buyer.profile', 'payment'],
            'Hanya pembeli yang dapat mengonfirmasi penerimaan barang.'
        );

        // Pesanan harus dalam status diserahkan
        if ($order->status !== Order::STATUS_DISERAHKAN) {
            return $this->tolak($request, 'Pesanan belum diserahkan oleh penjual.');
        }

        $berubahSelesai = false;

        DB::transaction(function () use ($order, &$berubahSelesai) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== Order::STATUS_DISERAHKAN) {
                return;
            }
            $order->update([
                'status' => Order::STATUS_SELESAI,
                'buyer_confirmed_at' => now(),
            ]);

            $berubahSelesai = true;

            // Status barang berubah menjadi terjual
            $order->listing?->update(['status' => Listing::TERJUAL]);

            // Tambah riwayat penjualan dan poin penjual; streak dicatat saat status selesai.
            if ($order->seller?->profile) {
                $order->seller->profile->increment('total_sold');
                $order->seller->profile->increment('total_points', 50);
            }

            // Tambah poin pembeli.
            if ($order->buyer?->profile) {
                $order->buyer->profile->increment('total_points', 30);
            }
        });

        $order->refresh();
        if ($berubahSelesai) {
            app(NotificationService::class)->pesananSelesai($order, false);
        }

        return $this->berhasil(
            $request,
            $order,
            'Pesanan selesai! Dana telah dicairkan ke penjual.',
            'Pesanan selesai! Dana telah diteruskan ke penjual. Terima kasih telah bertransaksi di ReLoop.'
        );
    }

    /**
     * 7.2.2 — Batalkan pesanan sebelum serah terima barang (PPLTIMB-99).
     * Dapat dilakukan oleh pembeli atau penjual jika barang belum diserahkan.
     */
    public function cancel(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $user->id,
            'participant',
            ['listing', 'payment'],
            'Anda tidak memiliki akses untuk membatalkan pesanan ini.'
        );

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $berubahBatal = DB::transaction(function () use ($validated, $order, $user) {
            $lockedOrder = Order::with(['listing', 'payment'])->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $lockedOrder->canBeCancelled()) {
                return false;
            }

            $defaultReason = (int) $user->id === (int) $lockedOrder->buyer_id ? 'Dibatalkan oleh pembeli' : 'Dibatalkan oleh penjual';
            $inputReason = trim((string) ($validated['reason'] ?? ''));
            $reason = $inputReason !== '' ? $inputReason : $defaultReason;

            $lockedOrder->update([
                'status'        => Order::STATUS_DIBATALKAN,
                'cancelled_at'  => now(),
                'cancel_reason' => $reason,
            ]);

            // Kembalikan status barang menjadi aktif di marketplace
            $lockedOrder->listing?->update(['status' => Listing::AKTIF]);

            // Jika ada pembayaran yang masih menunggu, tandai gagal
            if ($lockedOrder->payment && $lockedOrder->payment->status === Payment::STATUS_MENUNGGU) {
                $lockedOrder->payment->update(['status' => Payment::STATUS_GAGAL]);
            }

            return true;
        });

        if (! $berubahBatal) {
            return $this->tolak($request, 'Pesanan yang sudah diserahkan atau selesai tidak dapat dibatalkan.');
        }

        $order->refresh();
        app(NotificationService::class)->pesananDibatalkan($order, $user);

        return $this->berhasil($request, $order, 'Pesanan berhasil dibatalkan.', 'Pesanan berhasil dibatalkan.');
    }

    /** Respons gagal: JSON 422 untuk permintaan API, atau kembali dengan pesan error untuk form web. */
    private function tolak(Request $request, string $pesan): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $pesan], 422)
            : back()->withErrors(['order' => $pesan]);
    }

    /** Respons sukses: JSON berisi pesanan untuk API, atau redirect ke detail pesanan untuk form web. */
    private function berhasil(Request $request, Order $order, string $pesanJson, string $pesanFlash, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $pesanJson, 'order' => $order], $status)
            : redirect()->route('order.show', $order->order_number)->with('success', $pesanFlash);
    }

    /** Ambil pesanan berdasarkan order_number dan pastikan user memiliki peran yang diizinkan. */
    private function findAuthorizedOrder(string $orderNumber, int $userId, string $role, array $with, string $forbiddenMessage): Order
    {
        $order = Order::with($with)->where('order_number', $orderNumber)->firstOrFail();

        $allowed = match ($role) {
            'buyer'  => (int) $order->buyer_id === $userId,
            'seller' => (int) $order->seller_id === $userId,
            default  => (int) $order->buyer_id === $userId || (int) $order->seller_id === $userId,
        };

        if (! $allowed) {
            abort(403, $forbiddenMessage);
        }

        return $order;
    }

    /** Tentukan harga disepakati dari listing atau tawaran yang diterima untuk pembeli terkait. */
    private function resolveAgreedPrice(OrderCreateRequest $request, Listing $listing, int $userId): float
    {
        if (! $request->filled('offer_id')) {
            return (float) $listing->price;
        }

        $offer = Offer::with('conversation')
            ->where('id', (int) $request->input('offer_id'))
            ->where('status', 'diterima')
            ->first();

        if (
            $offer?->conversation
            && (int) $offer->conversation->listing_id === (int) $listing->id
            && (int) $offer->conversation->buyer_id === $userId
        ) {
            return (float) $offer->amount;
        }

        return (float) $listing->price;
    }
}
