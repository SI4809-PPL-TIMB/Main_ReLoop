<?php

namespace App\Services;

use App\Models\MitraPengepul;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 11.3.2 · Layanan agregasi statistik dashboard admin, filter rentang tanggal, dan ekspor CSV.
 */
class AdminDashboardService
{
    public const PRESET_RENTANG = [
        'semua'     => 'Semua',
        '7hari'     => '7 Hari',
        '30hari'    => '30 Hari',
        'bulan_ini' => 'Bulan Ini',
    ];

    public const ORDER_STATUS_META = [
        Order::STATUS_MENUNGGU_BAYAR => ['label' => 'Menunggu bayar', 'dot' => 'bg-amber-400', 'bar' => 'bg-amber-400'],
        Order::STATUS_DIBAYAR        => ['label' => 'Dibayar (Escrow)', 'dot' => 'bg-sky-500', 'bar' => 'bg-sky-500'],
        Order::STATUS_DISERAHKAN     => ['label' => 'Diserahkan', 'dot' => 'bg-indigo-500', 'bar' => 'bg-indigo-500'],
        Order::STATUS_SELESAI        => ['label' => 'Selesai', 'dot' => 'bg-brand-500', 'bar' => 'bg-brand-500'],
        Order::STATUS_DIBATALKAN     => ['label' => 'Dibatalkan', 'dot' => 'bg-rose-400', 'bar' => 'bg-rose-400'],
    ];

    public const SETOR_STATUS_META = [
        OrderSetor::STATUS_MENUNGGU   => ['label' => 'Menunggu konfirmasi', 'dot' => 'bg-amber-400', 'bar' => 'bg-amber-400'],
        OrderSetor::STATUS_DITERIMA   => ['label' => 'Diterima pengepul', 'dot' => 'bg-sky-500', 'bar' => 'bg-sky-500'],
        OrderSetor::STATUS_DITIMBANG  => ['label' => 'Ditimbang & dibayar', 'dot' => 'bg-loop-dark', 'bar' => 'bg-loop-dark'],
        OrderSetor::STATUS_SELESAI    => ['label' => 'Selesai', 'dot' => 'bg-brand-500', 'bar' => 'bg-brand-500'],
        OrderSetor::STATUS_DIBATALKAN => ['label' => 'Dibatalkan', 'dot' => 'bg-slate-400', 'bar' => 'bg-slate-400'],
        OrderSetor::STATUS_DITOLAK    => ['label' => 'Ditolak', 'dot' => 'bg-rose-400', 'bar' => 'bg-rose-400'],
    ];

    public const PAID_ORDER_STATUSES = [
        Order::STATUS_DIBAYAR,
        Order::STATUS_DISERAHKAN,
        Order::STATUS_SELESAI,
    ];

    /**
     * Ubah input query filter (rentang preset / tanggal kustom) menjadi struktur rentang tanggal terstandar.
     */
    public function resolveFilter(array $input): array
    {
        $rentang = (string) ($input['rentang'] ?? '');
        $dariRaw = trim((string) ($input['dari'] ?? ''));
        $sampaiRaw = trim((string) ($input['sampai'] ?? ''));

        $start = null;
        $end = null;

        if ($dariRaw !== '' || $sampaiRaw !== '') {
            $start = $dariRaw !== '' ? Carbon::parse($dariRaw)->startOfDay() : null;
            $end = $sampaiRaw !== '' ? Carbon::parse($sampaiRaw)->endOfDay() : null;
            $rentang = 'kustom';
        } elseif ($rentang === '7hari') {
            $start = now()->subDays(6)->startOfDay();
            $end = now()->endOfDay();
        } elseif ($rentang === '30hari') {
            $start = now()->subDays(29)->startOfDay();
            $end = now()->endOfDay();
        } elseif ($rentang === 'bulan_ini') {
            $start = now()->startOfMonth()->startOfDay();
            $end = now()->endOfDay();
        } else {
            $rentang = 'semua';
        }

        $dari = $start?->toDateString();
        $sampai = $end?->toDateString();

        $label = match ($rentang) {
            '7hari'     => '7 hari terakhir',
            '30hari'    => '30 hari terakhir',
            'bulan_ini' => 'Bulan ini (' . now()->translatedFormat('M Y') . ')',
            'kustom'    => $this->formatCustomRangeLabel($start, $end),
            default     => 'Semua waktu',
        };

        return [
            'rentang'     => $rentang,
            'dari'        => $dari,
            'sampai'      => $sampai,
            'start'       => $start,
            'end'         => $end,
            'label'       => $label,
            'is_filtered' => $start !== null || $end !== null,
        ];
    }

    /**
     * Hitung seluruh statistik dashboard admin dalam rentang tanggal yang dipilih.
     */
    public function getStatistics(array $filter): array
    {
        return [
            'filter' => [
                'rentang'     => $filter['rentang'],
                'dari'        => $filter['dari'],
                'sampai'      => $filter['sampai'],
                'label'       => $filter['label'],
                'is_filtered' => $filter['is_filtered'],
            ],
            'pesanan'  => $this->buildOrderStats($filter),
            'setoran'  => $this->buildSetoranStats($filter),
            'pengguna' => $this->buildUserStats($filter),
        ];
    }

    /**
     * Ambil daftar ringkas pesanan dan setoran terbaru dalam rentang tanggal untuk pratinjau dashboard.
     */
    public function getRecentActivities(array $filter, int $limit = 5): array
    {
        $pesanan = $this->applyDateRange(
            Order::query()->with(['listing:id,title', 'buyer:id,name', 'seller:id,name', 'payment']),
            $filter,
            'created_at'
        )->latest()->limit($limit)->get();

        $setoran = $this->applyDateRange(
            OrderSetor::query()->with(['user:id,name', 'mitra:id,nama_usaha', 'category:id,name']),
            $filter,
            'created_at'
        )->latest()->limit($limit)->get();

        return [
            'pesanan' => $pesanan,
            'setoran' => $setoran,
        ];
    }

    /**
     * Ekspor laporan dashboard ke CSV (UTF-8 dengan BOM) mengikuti rentang tanggal aktif.
     */
    public function streamCsv(array $filter, string $bagian = 'lengkap'): StreamedResponse
    {
        $bagian = in_array($bagian, ['lengkap', 'ringkasan', 'pesanan', 'setoran'], true) ? $bagian : 'lengkap';
        $stats = $this->getStatistics($filter);

        $suffix = $filter['is_filtered']
            ? ($filter['dari'] ? str_replace('-', '', $filter['dari']) : 'awal') . '-' . ($filter['sampai'] ? str_replace('-', '', $filter['sampai']) : 'akhir')
            : 'semua';

        $filename = "laporan-reloop-{$bagian}-{$suffix}.csv";

        return response()->streamDownload(function () use ($filter, $stats, $bagian) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel dan Google Sheets membaca karakter Bahasa Indonesia dengan benar
            fwrite($out, "\xEF\xBB\xBF");

            $writeRow = function (array $row) use ($out): void {
                $sanitized = array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $row);
                fputcsv($out, $sanitized);
            };

            $writeRow(['Laporan Dashboard Admin ReLoop']);
            $writeRow(['Periode', $stats['filter']['label']]);
            $writeRow(['Dari Tanggal', $stats['filter']['dari'] ?? '-']);
            $writeRow(['Sampai Tanggal', $stats['filter']['sampai'] ?? '-']);
            $writeRow(['Diekspor Pada', now()->format('Y-m-d H:i:s')]);
            $writeRow([]);

            if (in_array($bagian, ['lengkap', 'ringkasan'], true)) {
                $this->writeSummaryCsv($writeRow, $stats);
            }

            if (in_array($bagian, ['lengkap', 'pesanan'], true)) {
                $this->writeOrdersCsv($writeRow, $filter);
            }

            if (in_array($bagian, ['lengkap', 'setoran'], true)) {
                $this->writeSetoranCsv($writeRow, $filter);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildOrderStats(array $filter): array
    {
        $query = Order::query()
            ->leftJoin('payments', 'payments.order_id', '=', 'orders.id');

        $this->applyDateRange($query, $filter, 'orders.created_at');

        $rows = $query
            ->selectRaw('orders.status as status')
            ->selectRaw('COUNT(orders.id) as jumlah')
            ->selectRaw('COALESCE(SUM(orders.agreed_price), 0) as nilai')
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.platform_fee IS NOT NULL AND payments.platform_fee > 0 THEN payments.platform_fee ELSE ROUND(orders.agreed_price * ?) END), 0) as komisi', [Payment::KOMISI_RATE])
            ->groupBy('orders.status')
            ->get()
            ->keyBy('status');

        $perStatus = [];
        $total = 0;

        foreach (self::ORDER_STATUS_META as $status => $meta) {
            $row = $rows->get($status);
            $jumlah = (int) ($row->jumlah ?? 0);
            $nilai = (int) round((float) ($row->nilai ?? 0));
            $komisi = (int) round((float) ($row->komisi ?? 0));
            $total += $jumlah;

            $perStatus[$status] = [
                'status' => $status,
                'label'  => $meta['label'],
                'dot'    => $meta['dot'],
                'bar'    => $meta['bar'],
                'jumlah' => $jumlah,
                'nilai'  => $nilai,
                'komisi' => $komisi,
            ];
        }

        foreach ($perStatus as &$item) {
            $item['persen'] = $total > 0 ? round(($item['jumlah'] / $total) * 100, 1) : 0.0;
        }
        unset($item);

        $nilaiTransaksi = 0;
        $komisiTotal = 0;
        $totalDibayar = 0;

        foreach (self::PAID_ORDER_STATUSES as $paidStatus) {
            $nilaiTransaksi += $perStatus[$paidStatus]['nilai'];
            $komisiTotal += $perStatus[$paidStatus]['komisi'];
            $totalDibayar += $perStatus[$paidStatus]['jumlah'];
        }

        $nilaiSelesai = $perStatus[Order::STATUS_SELESAI]['nilai'];
        $nilaiEscrow = $perStatus[Order::STATUS_DIBAYAR]['nilai'] + $perStatus[Order::STATUS_DISERAHKAN]['nilai'];
        $komisiTerealisasi = $perStatus[Order::STATUS_SELESAI]['komisi'];
        $komisiEscrow = $perStatus[Order::STATUS_DIBAYAR]['komisi'] + $perStatus[Order::STATUS_DISERAHKAN]['komisi'];

        return [
            'total'                   => $total,
            'total_dibayar'           => $totalDibayar,
            'total_selesai'           => $perStatus[Order::STATUS_SELESAI]['jumlah'],
            'nilai_transaksi'         => $nilaiTransaksi,
            'nilai_transaksi_selesai' => $nilaiSelesai,
            'nilai_escrow'            => $nilaiEscrow,
            'komisi_total'            => $komisiTotal,
            'komisi_terealisasi'      => $komisiTerealisasi,
            'komisi_escrow'           => $komisiEscrow,
            'tarif_komisi_persen'     => (int) round(Payment::KOMISI_RATE * 100),
            'per_status'              => $perStatus,
        ];
    }

    private function buildSetoranStats(array $filter): array
    {
        $query = OrderSetor::query();
        $this->applyDateRange($query, $filter, 'created_at');

        $rows = $query
            ->selectRaw('status')
            ->selectRaw('COUNT(*) as jumlah')
            ->selectRaw('COALESCE(SUM(perkiraan_berat), 0) as berat_estimasi')
            ->selectRaw('COALESCE(SUM(COALESCE(berat_aktual, 0)), 0) as berat_aktual')
            ->selectRaw('COALESCE(SUM(total_estimasi), 0) as nilai_estimasi')
            ->selectRaw('COALESCE(SUM(COALESCE(total_aktual, 0)), 0) as nilai_aktual')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $perStatus = [];
        $total = 0;

        foreach (self::SETOR_STATUS_META as $status => $meta) {
            $row = $rows->get($status);
            $jumlah = (int) ($row->jumlah ?? 0);
            $beratEstimasi = round((float) ($row->berat_estimasi ?? 0), 2);
            $beratAktual = round((float) ($row->berat_aktual ?? 0), 2);
            $nilaiEstimasi = (int) ($row->nilai_estimasi ?? 0);
            $nilaiAktual = (int) ($row->nilai_aktual ?? 0);
            $total += $jumlah;

            $perStatus[$status] = [
                'status'         => $status,
                'label'          => $meta['label'],
                'dot'            => $meta['dot'],
                'bar'            => $meta['bar'],
                'jumlah'         => $jumlah,
                'berat_estimasi' => $beratEstimasi,
                'berat_aktual'   => $beratAktual,
                'nilai_estimasi' => $nilaiEstimasi,
                'nilai_aktual'   => $nilaiAktual,
            ];
        }

        foreach ($perStatus as &$item) {
            $item['persen'] = $total > 0 ? round(($item['jumlah'] / $total) * 100, 1) : 0.0;
        }
        unset($item);

        $totalBeratAktual = round(
            $perStatus[OrderSetor::STATUS_DITIMBANG]['berat_aktual'] + $perStatus[OrderSetor::STATUS_SELESAI]['berat_aktual'],
            2
        );
        $totalNilaiDibayarkan = $perStatus[OrderSetor::STATUS_DITIMBANG]['nilai_aktual'] + $perStatus[OrderSetor::STATUS_SELESAI]['nilai_aktual'];

        return [
            'total'                  => $total,
            'total_selesai'          => $perStatus[OrderSetor::STATUS_SELESAI]['jumlah'],
            'total_berjalan'         => $perStatus[OrderSetor::STATUS_MENUNGGU]['jumlah']
                + $perStatus[OrderSetor::STATUS_DITERIMA]['jumlah']
                + $perStatus[OrderSetor::STATUS_DITIMBANG]['jumlah'],
            'total_berat_aktual'     => $totalBeratAktual,
            'total_nilai_dibayarkan' => $totalNilaiDibayarkan,
            'nilai_selesai'          => $perStatus[OrderSetor::STATUS_SELESAI]['nilai_aktual'],
            'per_status'             => $perStatus,
        ];
    }

    private function buildUserStats(array $filter): array
    {
        $filteredQuery = User::query();
        $this->applyDateRange($filteredQuery, $filter, 'created_at');

        $filteredByRole = $filteredQuery
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $overallByRole = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $aktif = (int) User::query()->where('is_active', true)->count();
        $nonaktif = (int) User::query()->where('is_active', false)->count();

        $mitraByStatus = MitraPengepul::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $perPeran = [
            User::PENGGUNA => (int) ($filteredByRole[User::PENGGUNA] ?? 0),
            User::PENGEPUL => (int) ($filteredByRole[User::PENGEPUL] ?? 0),
            User::ADMIN    => (int) ($filteredByRole[User::ADMIN] ?? 0),
        ];

        $keseluruhanPerPeran = [
            User::PENGGUNA => (int) ($overallByRole[User::PENGGUNA] ?? 0),
            User::PENGEPUL => (int) ($overallByRole[User::PENGEPUL] ?? 0),
            User::ADMIN    => (int) ($overallByRole[User::ADMIN] ?? 0),
        ];

        return [
            'total'             => array_sum($perPeran),
            'per_peran'         => $perPeran,
            'total_keseluruhan' => array_sum($keseluruhanPerPeran),
            'keseluruhan'       => [
                'per_peran' => $keseluruhanPerPeran,
                'aktif'     => $aktif,
                'nonaktif'  => $nonaktif,
            ],
            'mitra'             => [
                'total'         => (int) $mitraByStatus->sum(),
                'terverifikasi' => (int) ($mitraByStatus[MitraPengepul::TERVERIFIKASI] ?? 0),
                'menunggu'      => (int) ($mitraByStatus[MitraPengepul::MENUNGGU] ?? 0),
                'ditolak'       => (int) ($mitraByStatus[MitraPengepul::DITOLAK] ?? 0),
            ],
        ];
    }

    private function writeSummaryCsv(callable $writeRow, array $stats): void
    {
        $writeRow(['RINGKASAN STATISTIK']);
        $writeRow(['Kategori', 'Metrik', 'Jumlah', 'Nilai / Keterangan']);

        $p = $stats['pesanan'];
        $writeRow(['Pesanan', 'Total Pesanan', $p['total'], 'Rp ' . number_format($p['nilai_transaksi'], 0, ',', '.') . ' (GMV dibayar)']);
        $writeRow(['Pesanan', 'Nilai Transaksi Berhasil (GMV)', $p['total_dibayar'], $p['nilai_transaksi']]);
        $writeRow(['Pesanan', 'Nilai Transaksi Selesai', $p['total_selesai'], $p['nilai_transaksi_selesai']]);
        $writeRow(['Pesanan', 'Nilai Dana Tertahan (Escrow)', $p['per_status'][Order::STATUS_DIBAYAR]['jumlah'] + $p['per_status'][Order::STATUS_DISERAHKAN]['jumlah'], $p['nilai_escrow']]);
        $writeRow(['Komisi', 'Total Komisi Platform (3%)', $p['total_dibayar'], $p['komisi_total']]);
        $writeRow(['Komisi', 'Komisi Terealisasi (Selesai)', $p['total_selesai'], $p['komisi_terealisasi']]);
        $writeRow(['Komisi', 'Komisi Escrow (Berjalan)', $p['per_status'][Order::STATUS_DIBAYAR]['jumlah'] + $p['per_status'][Order::STATUS_DISERAHKAN]['jumlah'], $p['komisi_escrow']]);

        foreach ($p['per_status'] as $item) {
            $writeRow(['Pesanan per Status', $item['label'], $item['jumlah'], $item['nilai']]);
        }

        $s = $stats['setoran'];
        $writeRow(['Setoran', 'Total Order Setor', $s['total'], $s['total_berat_aktual'] . ' kg aktual']);
        $writeRow(['Setoran', 'Nilai Setoran Dibayarkan (0% komisi)', $s['per_status'][OrderSetor::STATUS_DITIMBANG]['jumlah'] + $s['total_selesai'], $s['total_nilai_dibayarkan']]);

        foreach ($s['per_status'] as $item) {
            $writeRow(['Setoran per Status', $item['label'], $item['jumlah'], $item['nilai_aktual'] > 0 ? $item['nilai_aktual'] : $item['nilai_estimasi']]);
        }

        $u = $stats['pengguna'];
        $writeRow(['Pengguna', 'Pengguna Terdaftar (Periode)', $u['total'], 'Pengguna: ' . $u['per_peran'][User::PENGGUNA] . ', Pengepul: ' . $u['per_peran'][User::PENGEPUL] . ', Admin: ' . $u['per_peran'][User::ADMIN]]);
        $writeRow(['Pengguna', 'Total Pengguna Keseluruhan', $u['total_keseluruhan'], 'Aktif: ' . $u['keseluruhan']['aktif'] . ', Nonaktif: ' . $u['keseluruhan']['nonaktif']]);
        $writeRow(['Mitra', 'Mitra Pengepul Terverifikasi', $u['mitra']['terverifikasi'], 'Menunggu: ' . $u['mitra']['menunggu'] . ', Ditolak: ' . $u['mitra']['ditolak']]);
        $writeRow([]);
    }

    private function writeOrdersCsv(callable $writeRow, array $filter): void
    {
        $writeRow(['DAFTAR PESANAN BARANG BEKAS']);
        $writeRow([
            'No. Pesanan',
            'Tanggal Dibuat',
            'Barang',
            'Pembeli',
            'Penjual',
            'Status',
            'Metode Serah Terima',
            'Nilai Transaksi (Rp)',
            'Komisi Platform 3% (Rp)',
            'Dana Bersih Penjual (Rp)',
        ]);

        $query = Order::query()->with(['listing:id,title', 'buyer:id,name', 'seller:id,name', 'payment']);
        $this->applyDateRange($query, $filter, 'created_at');

        $query->latest()->chunk(200, function ($orders) use ($writeRow) {
            foreach ($orders as $order) {
                $statusLabel = self::ORDER_STATUS_META[$order->status]['label'] ?? $order->status;
                $komisi = in_array($order->status, self::PAID_ORDER_STATUSES, true) ? (int) round($order->platformFee()) : 0;
                $bersih = in_array($order->status, self::PAID_ORDER_STATUSES, true) ? (int) round($order->netSellerAmount()) : 0;

                $writeRow([
                    $order->order_number,
                    $order->created_at?->format('Y-m-d H:i:s'),
                    $order->listing?->title ?? '-',
                    $order->buyer?->name ?? '-',
                    $order->seller?->name ?? '-',
                    $statusLabel,
                    $order->deliveryLabel(),
                    (int) $order->agreed_price,
                    $komisi,
                    $bersih,
                ]);
            }
        });

        $writeRow([]);
    }

    private function writeSetoranCsv(callable $writeRow, array $filter): void
    {
        $writeRow(['DAFTAR SETORAN DAUR ULANG']);
        $writeRow([
            'No. Setoran',
            'Tanggal Dibuat',
            'Penyetor',
            'Mitra Pengepul',
            'Jenis Sampah',
            'Metode',
            'Status',
            'Perkiraan Berat (kg)',
            'Berat Aktual (kg)',
            'Nilai Dibayarkan (Rp)',
        ]);

        $query = OrderSetor::query()->with(['user:id,name', 'mitra:id,nama_usaha', 'category:id,name']);
        $this->applyDateRange($query, $filter, 'created_at');

        $query->latest()->chunk(200, function ($setorans) use ($writeRow) {
            foreach ($setorans as $setor) {
                $writeRow([
                    $setor->order_number,
                    $setor->created_at?->format('Y-m-d H:i:s'),
                    $setor->user?->name ?? '-',
                    $setor->mitra?->nama_usaha ?? '-',
                    $setor->category?->name ?? '-',
                    $setor->metodeLabel(),
                    $setor->statusLabel(),
                    $setor->perkiraan_berat,
                    $setor->berat_aktual ?? 0,
                    $setor->total_aktual ?? 0,
                ]);
            }
        });
    }

    private function applyDateRange(Builder $query, array $filter, string $column): Builder
    {
        if ($filter['start']) {
            $query->where($column, '>=', $filter['start']);
        }
        if ($filter['end']) {
            $query->where($column, '<=', $filter['end']);
        }

        return $query;
    }

    private function formatCustomRangeLabel(?Carbon $start, ?Carbon $end): string
    {
        if ($start && $end) {
            return $start->translatedFormat('d M Y') . ' – ' . $end->translatedFormat('d M Y');
        }
        if ($start) {
            return 'Mulai ' . $start->translatedFormat('d M Y');
        }
        if ($end) {
            return 'Sampai ' . $end->translatedFormat('d M Y');
        }

        return 'Semua waktu';
    }

    /**
     * Cegah CSV formula injection saat file dibuka di Excel/Sheets.
     */
    private function sanitizeCsvCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        if (in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}

