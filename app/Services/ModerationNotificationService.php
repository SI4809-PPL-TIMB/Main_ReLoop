<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\MitraPengepul;
use App\Models\Order;
use App\Models\Report;
use App\Notifications\AppNotification;

/**
 * Service notifikasi domain moderasi admin (8.1 verifikasi mitra & 11.1 laporan/sengketa).
 */
class ModerationNotificationService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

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

        $this->notifications->send(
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

            $this->notifications->send(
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
                $this->notifications->send(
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
            $this->notifications->send(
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
                $this->notifications->send(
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
        $this->notifications->send(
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
}
