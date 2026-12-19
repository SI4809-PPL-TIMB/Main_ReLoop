<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\MitraPengepul;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Report;
use App\Models\User;
use App\Notifications\AppNotification;

/**
 * 11.2.2 · Service pengirim notifikasi dalam aplikasi berbasis fitur database notification Laravel.
 *
 * Dipakai oleh story yang sudah selesai (6.2, 7.1, 7.2, 8.1, 9.1, 9.2, 11.1)
 * serta disiapkan untuk disambungkan pada story berikutnya (9.3 pembayaran setoran & 9.4 rating setoran).
 */
class NotificationService
{
    /**
     * Kirim notifikasi dalam aplikasi ke satu penerima.
     *
     * @param  array<string, mixed>  $meta
     */
    public function send(
        ?User $recipient,
        string $category,
        string $event,
        string $title,
        string $body,
        string $url,
        ?string $targetType = null,
        string|int|null $targetId = null,
        array $meta = [],
    ): void {
        if (! $recipient) {
            return;
        }

        $recipient->notify(new AppNotification(
            category: $category,
            event: $event,
            title: $title,
            body: $body,
            url: $url,
            targetType: $targetType,
            targetId: $targetId,
            meta: $meta,
        ));
    }

    // =========================================================================
    // 6.2 · Tawaran harga
    // =========================================================================

    /**
     * Kirim notifikasi saat tawaran baru (atau tawaran balik) diajukan.
     */
    public function tawaranMasuk(Offer $offer): void
    {
        $offer->loadMissing(['conversation.listing', 'conversation.buyer', 'conversation.seller', 'offerer']);
        $conversation = $offer->conversation;
        if (! $conversation) {
            return;
        }

        $isFromBuyer = (int) $offer->offerer_id === (int) $conversation->buyer_id;
        $recipient = $isFromBuyer ? $conversation->seller : $conversation->buyer;
        $offererName = $offer->offerer?->name ?? ($isFromBuyer ? 'Pembeli' : 'Penjual');
        $listingTitle = $conversation->listing?->title ?? 'barang';
        $nominal = $this->rupiah($offer->amount);

        $this->send(
            recipient: $recipient,
            category: AppNotification::CATEGORY_TAWARAN,
            event: $isFromBuyer ? 'tawaran_baru' : 'tawaran_balik',
            title: $isFromBuyer ? 'Tawaran baru masuk' : 'Penjual mengajukan tawaran balik',
            body: "{$offererName} menawar {$listingTitle} sebesar {$nominal}.",
            url: route('pesan.show', $conversation, false),
            targetType: 'offer',
            targetId: $offer->id,
            meta: [
                'conversation_id' => $conversation->id,
                'amount'          => (int) $offer->amount,
                'status'          => $offer->status,
            ],
        );
    }

    /**
     * Kirim notifikasi ke pengaju tawaran saat tawaran diterima atau ditolak.
     */
    public function tawaranDirespons(Offer $offer): void
    {
        $offer->loadMissing(['conversation.listing', 'offerer']);
        $conversation = $offer->conversation;
        if (! $conversation || ! $offer->offerer) {
            return;
        }

        $listingTitle = $conversation->listing?->title ?? 'barang';
        $nominal = $this->rupiah($offer->amount);
        $diterima = $offer->status === Offer::DITERIMA;

        $this->send(
            recipient: $offer->offerer,
            category: AppNotification::CATEGORY_TAWARAN,
            event: $diterima ? 'tawaran_diterima' : 'tawaran_ditolak',
            title: $diterima ? 'Tawaran diterima' : 'Tawaran ditolak',
            body: $diterima
                ? "Tawaranmu {$nominal} untuk {$listingTitle} diterima. Lanjutkan ke checkout sekarang."
                : "Tawaranmu {$nominal} untuk {$listingTitle} ditolak.",
            url: route('pesan.show', $conversation, false),
            targetType: 'offer',
            targetId: $offer->id,
            meta: [
                'conversation_id' => $conversation->id,
                'amount'          => (int) $offer->amount,
                'status'          => $offer->status,
            ],
        );
    }

    // =========================================================================
    // 7.1 & 7.2 · Pesanan dan Pembayaran
    // =========================================================================

    /**
     * Kirim notifikasi ke penjual saat pembeli membuat pesanan baru (menunggu bayar).
     */
    public function pesananDibuat(Order $order): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller']);

        $buyerName = $order->buyer?->name ?? 'Pembeli';
        $listingTitle = $order->listing?->title ?? 'barang';
        $nominal = $this->rupiah($order->agreed_price);

        $this->send(
            recipient: $order->seller,
            category: AppNotification::CATEGORY_PESANAN,
            event: 'pesanan_dibuat',
            title: 'Pesanan baru masuk',
            body: "{$buyerName} membuat pesanan #{$order->order_number} untuk {$listingTitle} ({$nominal}). Menunggu pembayaran.",
            url: route('order.show', $order->order_number, false),
            targetType: 'order',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'amount' => (int) $order->agreed_price],
        );
    }

    /**
     * Kirim notifikasi pembayaran berhasil ke pembeli dan penjual.
     */
    public function pembayaranBerhasil(Order $order): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller', 'payment']);

        $listingTitle = $order->listing?->title ?? 'barang';
        $nominal = $this->rupiah($order->agreed_price);
        $url = route('order.show', $order->order_number, false);

        $this->send(
            recipient: $order->buyer,
            category: AppNotification::CATEGORY_PEMBAYARAN,
            event: 'pembayaran_berhasil',
            title: 'Pembayaran berhasil dikonfirmasi',
            body: "Pembayaran pesanan #{$order->order_number} ({$listingTitle}) sebesar {$nominal} berhasil. Dana ditahan aman di ReLoop.",
            url: $url,
            targetType: 'payment',
            targetId: $order->order_number,
            meta: ['order_number' => $order->order_number, 'amount' => (int) $order->agreed_price],
        );

        $this->send(
            recipient: $order->seller,
            category: AppNotification::CATEGORY_PEMBAYARAN,
            event: 'pembayaran_diterima',
            title: 'Pesanan sudah dibayar pembeli',
            body: "Pesanan #{$order->order_number} ({$listingTitle}, {$nominal}) sudah lunas. Silakan siapkan serah terima barang.",
            url: $url,
            targetType: 'payment',
            targetId: $order->order_number,
            meta: ['order_number' => $order->order_number, 'amount' => (int) $order->agreed_price],
        );
    }

    /**
     * Kirim notifikasi saat pembayaran pesanan kedaluwarsa atau gagal/ditolak.
     */
    public function pembayaranGagalAtauKedaluwarsa(Order $order, string $jenis = 'kedaluwarsa'): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller']);

        $listingTitle = $order->listing?->title ?? 'barang';
        $url = route('order.show', $order->order_number, false);
        $kedaluwarsa = $jenis === 'kedaluwarsa';

        $this->send(
            recipient: $order->buyer,
            category: AppNotification::CATEGORY_PEMBAYARAN,
            event: $kedaluwarsa ? 'pembayaran_kedaluwarsa' : 'pembayaran_gagal',
            title: $kedaluwarsa ? 'Pembayaran kedaluwarsa' : 'Pembayaran dibatalkan',
            body: $kedaluwarsa
                ? "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan karena batas waktu pembayaran berakhir."
                : "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan karena pembayaran ditolak atau dibatalkan.",
            url: $url,
            targetType: 'payment',
            targetId: $order->order_number,
            meta: ['order_number' => $order->order_number, 'status' => $order->status],
        );

        $this->send(
            recipient: $order->seller,
            category: AppNotification::CATEGORY_PESANAN,
            event: 'pesanan_dibatalkan',
            title: 'Pesanan dibatalkan',
            body: "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan karena pembayaran tidak selesai. Barang kembali aktif.",
            url: $url,
            targetType: 'order',
            targetId: $order->order_number,
            meta: ['order_number' => $order->order_number, 'status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi ke pembeli saat penjual menandai barang diserahkan.
     */
    public function pesananDiserahkan(Order $order): void
    {
        $order->loadMissing(['listing', 'buyer']);

        $listingTitle = $order->listing?->title ?? 'barang';

        $this->send(
            recipient: $order->buyer,
            category: AppNotification::CATEGORY_PESANAN,
            event: 'pesanan_diserahkan',
            title: 'Barang telah diserahkan penjual',
            body: "Penjual menandai pesanan #{$order->order_number} ({$listingTitle}) sudah diserahkan. Konfirmasi penerimaan dalam 3 hari.",
            url: route('order.show', $order->order_number, false),
            targetType: 'order',
            targetId: $order->order_number,
            meta: ['status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi saat pesanan selesai (manual oleh pembeli atau otomatis 3 hari).
     */
    public function pesananSelesai(Order $order, bool $otomatis = false): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller', 'payment']);

        $listingTitle = $order->listing?->title ?? 'barang';
        $danaBersih = $this->rupiah($order->netSellerAmount());
        $url = route('order.show', $order->order_number, false);

        $this->send(
            recipient: $order->seller,
            category: AppNotification::CATEGORY_PESANAN,
            event: 'pesanan_selesai',
            title: 'Pesanan selesai, dana dicairkan',
            body: ($otomatis
                ? "Pesanan #{$order->order_number} ({$listingTitle}) selesai otomatis. "
                : "Pembeli mengonfirmasi penerimaan pesanan #{$order->order_number} ({$listingTitle}). ")
                ."Dana bersih {$danaBersih} diteruskan ke penjual.",
            url: $url,
            targetType: 'order',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'net_amount' => (int) round($order->netSellerAmount())],
        );

        if ($otomatis) {
            $this->send(
                recipient: $order->buyer,
                category: AppNotification::CATEGORY_PESANAN,
                event: 'pesanan_selesai_otomatis',
                title: 'Pesanan selesai otomatis',
                body: "Pesanan #{$order->order_number} ({$listingTitle}) diselesaikan otomatis karena melewati batas 3 hari.",
                url: $url,
                targetType: 'order',
                targetId: $order->order_number,
                meta: ['status' => $order->status],
            );
        }
    }

    /**
     * Kirim notifikasi saat pesanan dibatalkan oleh pembeli, penjual, atau sistem.
     */
    public function pesananDibatalkan(Order $order, ?User $aktor = null): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller']);

        $listingTitle = $order->listing?->title ?? 'barang';
        $url = route('order.show', $order->order_number, false);
        $alasan = $order->cancel_reason ? " Alasan: {$order->cancel_reason}" : '';

        if ($aktor) {
            $isBuyer = (int) $aktor->id === (int) $order->buyer_id;
            $recipient = $isBuyer ? $order->seller : $order->buyer;
            $pelaku = $isBuyer ? 'pembeli' : 'penjual';

            $this->send(
                recipient: $recipient,
                category: AppNotification::CATEGORY_PESANAN,
                event: 'pesanan_dibatalkan',
                title: 'Pesanan dibatalkan',
                body: "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan oleh {$pelaku}.{$alasan}",
                url: $url,
                targetType: 'order',
                targetId: $order->order_number,
                meta: ['status' => $order->status],
            );

            return;
        }

        foreach ([$order->buyer, $order->seller] as $recipient) {
            $this->send(
                recipient: $recipient,
                category: AppNotification::CATEGORY_PESANAN,
                event: 'pesanan_dibatalkan',
                title: 'Pesanan dibatalkan sistem',
                body: "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan otomatis.{$alasan}",
                url: $url,
                targetType: 'order',
                targetId: $order->order_number,
                meta: ['status' => $order->status],
            );
        }
    }

    // =========================================================================
    // 8.1 · Hasil Verifikasi Mitra Pengepul
    // =========================================================================

    /**
     * Kirim notifikasi hasil verifikasi mitra ke akun pengepul.
     */
    public function hasilVerifikasiMitra(MitraPengepul $mitra): void
    {
        $mitra->loadMissing('user');

        [$event, $title, $body] = match ($mitra->status) {
            MitraPengepul::TERVERIFIKASI => [
                'mitra_terverifikasi',
                'Verifikasi mitra disetujui',
                "Selamat! Usaha {$mitra->nama_usaha} kini terverifikasi dan tampil di pencarian pengepul.",
            ],
            MitraPengepul::DITOLAK => [
                'mitra_ditolak',
                'Verifikasi mitra ditolak',
                "Verifikasi usaha {$mitra->nama_usaha} ditolak admin."
                    .($mitra->catatan_verifikasi ? " Catatan: {$mitra->catatan_verifikasi}" : ''),
            ],
            default => [
                'mitra_menunggu',
                'Status verifikasi mitra diperbarui',
                "Status verifikasi usaha {$mitra->nama_usaha} dikembalikan ke menunggu tinjauan admin.",
            ],
        };

        $this->send(
            recipient: $mitra->user,
            category: AppNotification::CATEGORY_VERIFIKASI_MITRA,
            event: $event,
            title: $title,
            body: $body,
            url: route('mitra.pengaturan', [], false),
            targetType: 'mitra',
            targetId: $mitra->id,
            meta: ['status' => $mitra->status],
        );
    }

    // =========================================================================
    // 9.1 & 9.2 · Order Setor Sampah Daur Ulang
    // =========================================================================

    /**
     * Kirim notifikasi ke mitra pengepul saat ada order setor baru masuk.
     */
    public function orderSetorMasuk(OrderSetor $order): void
    {
        $order->loadMissing(['mitra.user', 'user', 'category']);

        $penyetor = $order->user?->name ?? 'Pengguna';
        $kategori = $order->category?->name ?? 'sampah daur ulang';
        $berat = $this->kg($order->perkiraan_berat);
        $metode = $order->metodeLabel();

        $this->send(
            recipient: $order->mitra?->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_baru',
            title: 'Order setor baru masuk',
            body: "{$penyetor} membuat order setor #{$order->order_number} ({$kategori}, perkiraan {$berat}, {$metode}).",
            url: route('mitra.order-setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'metode' => $order->metode],
        );
    }

    /**
     * Kirim notifikasi ke mitra pengepul saat penyetor membatalkan order setor.
     */
    public function orderSetorDibatalkan(OrderSetor $order): void
    {
        $order->loadMissing(['mitra.user', 'user', 'category']);

        $penyetor = $order->user?->name ?? 'Penyetor';
        $kategori = $order->category?->name ?? 'sampah';

        $this->send(
            recipient: $order->mitra?->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_dibatalkan',
            title: 'Order setor dibatalkan penyetor',
            body: "{$penyetor} membatalkan order setor #{$order->order_number} ({$kategori}).",
            url: route('mitra.order-setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat mitra menerima order setor.
     */
    public function orderSetorDiterima(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user', 'category']);

        $mitraNama = $order->mitra?->nama_usaha ?? 'Pengepul';
        $kategori = $order->category?->name ?? 'sampah';

        $this->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_diterima',
            title: 'Order setor diterima pengepul',
            body: "{$mitraNama} menerima order setor #{$order->order_number} ({$kategori}).",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat mitra menolak order setor.
     */
    public function orderSetorDitolak(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $mitraNama = $order->mitra?->nama_usaha ?? 'Pengepul';
        $alasan = $order->cancel_reason ? " Alasan: {$order->cancel_reason}" : '';

        $this->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_ditolak',
            title: 'Order setor ditolak pengepul',
            body: "{$mitraNama} menolak order setor #{$order->order_number}.{$alasan}",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat mitra mengatur jadwal penjemputan.
     */
    public function orderSetorJadwalDiatur(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $mitraNama = $order->mitra?->nama_usaha ?? 'Pengepul';
        $jadwal = $order->jadwalJemputLabel() ?? 'sesuai kesepakatan';

        $this->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_jadwal',
            title: 'Jadwal penjemputan setoran diatur',
            body: "{$mitraNama} menjadwalkan penjemputan order #{$order->order_number} pada {$jadwal}.",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['jadwal' => $jadwal],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat berat aktual dan nilai bayar setoran dicatat.
     */
    public function orderSetorDitimbang(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $berat = $this->kg($order->berat_aktual ?? 0);
        $total = $this->rupiah($order->total_aktual ?? 0);

        $this->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_ditimbang',
            title: 'Setoran selesai ditimbang',
            body: "Order setor #{$order->order_number} ditimbang seberat {$berat} dengan nilai bayar {$total}.",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: [
                'status'       => $order->status,
                'berat_aktual' => $order->berat_aktual,
                'total_aktual' => $order->total_aktual,
            ],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat order setor selesai.
     */
    public function orderSetorSelesai(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $mitraNama = $order->mitra?->nama_usaha ?? 'Pengepul';
        $total = $this->rupiah($order->total_aktual ?? $order->total_estimasi);

        $this->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_selesai',
            title: 'Order setor selesai',
            body: "Order setor #{$order->order_number} bersama {$mitraNama} telah selesai dengan nilai bayar {$total}.",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'total_aktual' => $order->total_aktual],
        );
    }

    /**
     * 9.3 · Kirim notifikasi ke mitra pengepul saat penyetor mengonfirmasi uang setoran sudah diterima.
     */
    public function setoranDikonfirmasiPenyetor(OrderSetor $order): void
    {
        $order->loadMissing(['mitra.user', 'user']);

        $penyetor = $order->user?->name ?? 'Penyetor';
        $total = $this->rupiah($order->total_aktual ?? $order->total_estimasi);

        $this->send(
            recipient: $order->mitra?->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'setoran_dikonfirmasi',
            title: 'Pembayaran dikonfirmasi penyetor',
            body: "{$penyetor} mengonfirmasi sudah menerima {$total} untuk order setor #{$order->order_number}. Order selesai.",
            url: route('mitra.order-setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'total_aktual' => $order->total_aktual],
        );
    }

    // =========================================================================
    // 9.3 & 9.4 · Hook siap pakai untuk pembayaran setoran & rating setoran
    // =========================================================================

    /**
     * 9.3 · Kirim notifikasi ke penyetor saat pembayaran setoran tercatat / dikonfirmasi.
     */
    public function pembayaranSetoranTercatat(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $total = $this->rupiah($order->total_aktual ?? $order->total_estimasi);
        $metode = $order->metodeBayarLabel() ?? 'pembayaran langsung';

        $this->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_PEMBAYARAN,
            event: 'pembayaran_setoran',
            title: 'Pembayaran setoran tercatat',
            body: "Pembayaran order setor #{$order->order_number} sebesar {$total} ({$metode}) telah tercatat.",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['total_aktual' => $order->total_aktual, 'metode_bayar' => $order->metode_bayar],
        );
    }

    /**
     * 9.4 · Kirim notifikasi ke mitra pengepul saat penyetor memberi rating setoran.
     */
    public function ratingSetoranDiterima(OrderSetor $order, int $rating): void
    {
        $order->loadMissing(['mitra.user', 'user']);

        $penyetor = $order->user?->name ?? 'Penyetor';

        $this->send(
            recipient: $order->mitra?->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'rating_setoran',
            title: 'Ulasan setoran baru diterima',
            body: "{$penyetor} memberi rating {$rating}/5 untuk order setor #{$order->order_number}.",
            url: route('mitra.order-setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['rating' => $rating],
        );
    }

    // =========================================================================
    // 11.1 · Hasil Laporan & Moderasi Sengketa
    // =========================================================================

    /**
     * Kirim notifikasi hasil penanganan laporan / putusan sengketa kepada pelapor dan pihak terkait.
     */
    public function hasilLaporan(Report $report): void
    {
        $report->loadMissing('reporter');

        $catatan = $report->admin_notes ? " Catatan admin: {$report->admin_notes}" : '';
        $defaultUrl = route('laporan.index', [], false);

        if ($report->action_taken === Report::ACTION_DEACTIVATE_LISTING) {
            $listing = Listing::with('user')->find($report->reportable_id);
            $judulBarang = $listing?->title ?? 'barang yang dilaporkan';

            $this->send(
                recipient: $report->reporter,
                category: AppNotification::CATEGORY_LAPORAN,
                event: 'laporan_ditindak',
                title: 'Hasil laporan: barang dinonaktifkan',
                body: "Laporanmu terhadap {$judulBarang} telah ditindak admin.{$catatan}",
                url: $defaultUrl,
                targetType: 'report',
                targetId: $report->id,
                meta: ['action_taken' => $report->action_taken, 'status' => $report->status],
            );

            if ($listing?->user && (int) $listing->user->id !== (int) $report->reporter_id) {
                $this->send(
                    recipient: $listing->user,
                    category: AppNotification::CATEGORY_LAPORAN,
                    event: 'barang_dinonaktifkan',
                    title: 'Barangmu dinonaktifkan admin',
                    body: "Barang {$judulBarang} dinonaktifkan berdasarkan hasil moderasi.{$catatan}",
                    url: route('barang.index', [], false),
                    targetType: 'listing',
                    targetId: $listing->id,
                    meta: ['action_taken' => $report->action_taken],
                );
            }

            return;
        }

        if ($report->action_taken === Report::ACTION_DEACTIVATE_USER) {
            $this->send(
                recipient: $report->reporter,
                category: AppNotification::CATEGORY_LAPORAN,
                event: 'laporan_ditindak',
                title: 'Hasil laporan: akun ditindak',
                body: "Laporanmu terhadap akun pengguna telah ditindak oleh tim moderasi.{$catatan}",
                url: $defaultUrl,
                targetType: 'report',
                targetId: $report->id,
                meta: ['action_taken' => $report->action_taken, 'status' => $report->status],
            );

            return;
        }

        if (in_array($report->action_taken, [Report::ACTION_PAYOUT_SELLER, Report::ACTION_REFUND_BUYER], true)) {
            $order = Order::with(['buyer', 'seller'])->find($report->reportable_id);
            $url = $order ? route('order.show', $order->order_number, false) : $defaultUrl;
            $ringkas = $report->action_taken === Report::ACTION_PAYOUT_SELLER
                ? 'Dana pesanan diputuskan cair ke penjual.'
                : 'Dana pesanan diputuskan dikembalikan (refund) ke pembeli.';
            $nomor = $order ? " #{$order->order_number}" : '';

            $penerima = collect([$report->reporter, $order?->buyer, $order?->seller])
                ->filter()
                ->unique('id');

            foreach ($penerima as $user) {
                $this->send(
                    recipient: $user,
                    category: AppNotification::CATEGORY_LAPORAN,
                    event: 'sengketa_diputuskan',
                    title: 'Putusan sengketa pesanan',
                    body: "Sengketa pesanan{$nomor} telah diputuskan admin. {$ringkas}{$catatan}",
                    url: $url,
                    targetType: 'report',
                    targetId: $report->id,
                    meta: [
                        'action_taken' => $report->action_taken,
                        'status'       => $report->status,
                        'order_number' => $order?->order_number,
                    ],
                );
            }

            return;
        }

        // Laporan diabaikan / ditolak
        $this->send(
            recipient: $report->reporter,
            category: AppNotification::CATEGORY_LAPORAN,
            event: 'laporan_ditolak',
            title: 'Hasil laporan telah ditinjau',
            body: "Laporanmu telah selesai ditinjau oleh admin.{$catatan}",
            url: $defaultUrl,
            targetType: 'report',
            targetId: $report->id,
            meta: ['action_taken' => $report->action_taken, 'status' => $report->status],
        );
    }

    private function rupiah(int|float|string|null $angka): string
    {
        return 'Rp '.number_format((int) round((float) $angka), 0, ',', '.');
    }

    private function kg(int|float|string|null $berat): string
    {
        return rtrim(rtrim(number_format((float) $berat, 2, ',', '.'), '0'), ',').' kg';
    }
}

