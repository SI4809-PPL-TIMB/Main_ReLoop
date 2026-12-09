<?php

namespace App\Livewire;

use App\Models\OrderSetor;
use App\Services\MidtransService;
use App\Services\NotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * 9.2.3 · Livewire Proses Order Setor (sisi pengepul):
 * - Detail order & linimasa progres
 * - Dialog terima / tolak (wajib alasan)
 * - Dialog jadwal penjemputan (khusus metode Jemput)
 * - Form timbang berat aktual & tampilan nilai bayar (harga terkunci dari 9.1)
 */
class ProsesOrderSetor extends Component
{
    public OrderSetor $order;

    public ?string $modal = null; // null | 'terima' | 'tolak' | 'jadwal' | 'bayar'

    public bool $lanjutJadwal = true;

    public string $alasanTolak = '';

    public string $tanggal = '';

    public string $jamMulai = '14:00';

    public string $jamSelesai = '17:00';

    public string $catatanJemput = '';

    public string $beratAktual = '';

    public string $metodeBayar = OrderSetor::METODE_BAYAR_TUNAI;

    public string $catatanTimbang = '';

    public bool $sedangEditTimbang = false;

    public ?string $pesanSukses = null;

    public ?string $pesanError = null;

    public function mount(OrderSetor $order, ?string $aksi = null): void
    {
        $user = Auth::user();
        abort_unless($user && $user->isPengepul() && $order->isMitra($user), 403, 'Anda tidak berhak memproses order setor ini.');

        $this->order = $order->loadMissing([
            'user.profile.kelurahan.kecamatan.kabupaten',
            'category',
            'mitra.kelurahan.kecamatan.kabupaten',
            'pembayaran',
        ]);

        // 9.3 · Webhook Midtrans tidak sampai ke localhost, jadi cek transaksi setoran yang masih menunggu.
        if ($this->order->pembayaran?->snap_token && ! app()->environment('testing')) {
            app(MidtransService::class)->syncSetorWithMidtrans($this->order);
            $this->order->load('pembayaran');
        }

        $this->lanjutJadwal = $this->order->isJemput();
        $this->sinkronkanFormDariOrder();

        if ($aksi === 'terima' && $this->order->canBeAccepted()) {
            $this->modal = 'terima';
        } elseif ($aksi === 'tolak' && $this->order->canBeRejected()) {
            $this->modal = 'tolak';
        } elseif ($aksi === 'jadwal' && $this->order->canSetPickupSchedule()) {
            $this->modal = 'jadwal';
        }
    }

    private function sinkronkanFormDariOrder(): void
    {
        $this->tanggal = $this->order->jadwal_jemput_tanggal?->toDateString() ?? now()->toDateString();
        $this->jamMulai = $this->order->jadwal_jemput_mulai ?: '14:00';
        $this->jamSelesai = $this->order->jadwal_jemput_selesai ?: '17:00';
        $this->catatanJemput = (string) ($this->order->catatan_jemput ?? '');

        $beratAwal = $this->order->berat_aktual ?? $this->order->perkiraan_berat;
        $this->beratAktual = (string) $beratAwal;
        $this->metodeBayar = $this->order->metode_bayar ?: OrderSetor::METODE_BAYAR_TUNAI;
        $this->catatanTimbang = (string) ($this->order->catatan_timbang ?? '');
    }

    public function bukaModal(string $nama): void
    {
        $this->resetErrorBag();
        $this->pesanError = null;

        if ($nama === 'terima' && ! $this->order->canBeAccepted()) {
            $this->pesanError = 'Order hanya dapat diterima saat berstatus menunggu konfirmasi.';
            return;
        }
        if ($nama === 'tolak' && ! $this->order->canBeRejected()) {
            $this->pesanError = 'Order hanya dapat ditolak saat berstatus menunggu konfirmasi.';
            return;
        }
        if ($nama === 'jadwal' && ! $this->order->canSetPickupSchedule()) {
            $this->pesanError = 'Jadwal penjemputan hanya berlaku untuk order Jemput yang sudah diterima.';
            return;
        }
        if ($nama === 'bayar' && ! $this->order->canBePaid()) {
            $this->pesanError = 'Pembayaran hanya bisa dilakukan setelah ditimbang dan belum dibayar.';
            return;
        }

        $this->modal = $nama;
    }

    public function tutupModal(): void
    {
        $this->modal = null;
        $this->resetErrorBag();
    }

    public function pilihAlasan(string $alasan): void
    {
        $this->alasanTolak = $alasan;
        $this->resetErrorBag('alasanTolak');
    }

    public function pilihHari(string $pilihan): void
    {
        $this->tanggal = $pilihan === 'besok'
            ? now()->addDay()->toDateString()
            : now()->toDateString();
        $this->resetErrorBag('tanggal');
    }

    public function pilihSlot(string $mulai, string $selesai): void
    {
        $this->jamMulai = $mulai;
        $this->jamSelesai = $selesai;
        $this->resetErrorBag(['jamMulai', 'jamSelesai']);
    }

    public function ubahBerat(float $delta): void
    {
        $saat = (float) str_replace(',', '.', $this->beratAktual);
        $baru = max(0.1, min(5000, round($saat + $delta, 1)));
        $this->beratAktual = (string) $baru;
        $this->resetErrorBag('beratAktual');
    }

    public function mulaiUbahTimbang(): void
    {
        if (! $this->order->canBeWeighed()) {
            return;
        }

        $this->sedangEditTimbang = true;
        $this->pesanError = null;
    }

    #[Computed]
    public function beratNumerik(): float
    {
        $val = (float) str_replace(',', '.', trim($this->beratAktual));

        return max(0.0, $val);
    }

    #[Computed]
    public function nilaiBayarPreview(): int
    {
        return $this->order->hitungNilaiBayar($this->beratNumerik);
    }

    public function terimaOrder(): void
    {
        $this->resetErrorBag();
        $this->pesanError = null;

        $hasil = $this->jalankanMutasi(function (OrderSetor $order) {
            if (! $order->canBeAccepted()) {
                return ['ok' => false, 'pesan' => 'Order hanya dapat diterima saat berstatus menunggu konfirmasi.'];
            }

            $order->update([
                'status'       => OrderSetor::STATUS_DITERIMA,
                'confirmed_at' => now(),
            ]);

            return ['ok' => true, 'pesan' => 'Order setor berhasil diterima.'];
        });

        if (! $hasil['ok']) {
            $this->pesanError = $hasil['pesan'];
            $this->modal = null;
            return;
        }

        app(NotificationService::class)->orderSetorDiterima($this->order);

        $this->pesanSukses = $hasil['pesan'];
        $this->modal = ($this->order->isJemput() && $this->lanjutJadwal) ? 'jadwal' : null;
    }

    public function tolakOrder(): void
    {
        $this->pesanError = null;

        $this->validate([
            'alasanTolak' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'alasanTolak.required' => 'Alasan penolakan wajib diisi.',
            'alasanTolak.min'      => 'Alasan penolakan minimal 5 karakter.',
            'alasanTolak.max'      => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        $alasan = trim($this->alasanTolak);

        $hasil = $this->jalankanMutasi(function (OrderSetor $order) use ($alasan) {
            if (! $order->canBeRejected()) {
                return ['ok' => false, 'pesan' => 'Order hanya dapat ditolak saat berstatus menunggu konfirmasi.'];
            }

            $order->update([
                'status'        => OrderSetor::STATUS_DITOLAK,
                'cancel_reason' => $alasan,
                'cancelled_at'  => now(),
            ]);

            return ['ok' => true, 'pesan' => 'Order setor ditolak dan alasan telah dikirim ke penyetor.'];
        });

        $this->modal = null;

        if (! $hasil['ok']) {
            $this->pesanError = $hasil['pesan'];
            return;
        }

        app(NotificationService::class)->orderSetorDitolak($this->order);

        $this->pesanSukses = $hasil['pesan'];
    }

    public function simpanJadwal(): void
    {
        $this->pesanError = null;

        $this->validate([
            'tanggal'       => ['required', 'date', 'after_or_equal:today'],
            'jamMulai'      => ['required', 'date_format:H:i'],
            'jamSelesai'    => ['required', 'date_format:H:i', 'after:jamMulai'],
            'catatanJemput' => ['nullable', 'string', 'max:255'],
        ], [
            'tanggal.required'       => 'Tanggal penjemputan wajib diisi.',
            'tanggal.date'           => 'Format tanggal penjemputan tidak valid.',
            'tanggal.after_or_equal' => 'Tanggal penjemputan tidak boleh sebelum hari ini.',
            'jamMulai.required'      => 'Jam mulai penjemputan wajib diisi.',
            'jamMulai.date_format'   => 'Format jam mulai harus HH:MM.',
            'jamSelesai.required'    => 'Jam selesai penjemputan wajib diisi.',
            'jamSelesai.date_format' => 'Format jam selesai harus HH:MM.',
            'jamSelesai.after'       => 'Jam selesai harus lebih akhir dari jam mulai.',
            'catatanJemput.max'      => 'Catatan penjemputan maksimal 255 karakter.',
        ]);

        $hasil = $this->jalankanMutasi(function (OrderSetor $order) {
            if (! $order->isJemput()) {
                return ['ok' => false, 'pesan' => 'Jadwal penjemputan hanya berlaku untuk order dengan metode Jemput.'];
            }

            if (! $order->canSetPickupSchedule()) {
                return ['ok' => false, 'pesan' => 'Jadwal penjemputan hanya dapat diatur saat order berstatus diterima.'];
            }

            $order->update([
                'jadwal_jemput_tanggal' => $this->tanggal,
                'jadwal_jemput_mulai'   => $this->jamMulai,
                'jadwal_jemput_selesai' => $this->jamSelesai,
                'catatan_jemput'        => trim($this->catatanJemput) !== '' ? trim($this->catatanJemput) : null,
            ]);

            return ['ok' => true, 'pesan' => 'Jadwal penjemputan berhasil disimpan.'];
        });

        $this->modal = null;

        if (! $hasil['ok']) {
            $this->pesanError = $hasil['pesan'];
            return;
        }

        app(NotificationService::class)->orderSetorJadwalDiatur($this->order);

        $this->pesanSukses = $hasil['pesan'];
    }

    public function simpanTimbang(): void
    {
        $this->pesanError = null;
        $this->beratAktual = str_replace(',', '.', trim($this->beratAktual));

        $this->validate([
            'beratAktual'    => ['required', 'numeric', 'min:0.1', 'max:5000'],
            'metodeBayar'    => ['required', 'string', 'in:tunai,transfer'],
            'catatanTimbang' => ['nullable', 'string', 'max:255'],
        ], [
            'beratAktual.required' => 'Berat aktual hasil timbangan wajib diisi.',
            'beratAktual.numeric'  => 'Berat aktual harus berupa angka.',
            'beratAktual.min'      => 'Berat aktual minimal 0,1 kg.',
            'beratAktual.max'      => 'Berat aktual maksimal 5.000 kg.',
            'metodeBayar.in'       => 'Metode pembayaran harus tunai atau transfer.',
            'catatanTimbang.max'   => 'Catatan penimbangan maksimal 255 karakter.',
        ]);

        $berat = round((float) $this->beratAktual, 2);

        $hasil = $this->jalankanMutasi(function (OrderSetor $order) use ($berat) {
            if (! $order->canBeWeighed()) {
                return ['ok' => false, 'pesan' => 'Berat aktual hanya dapat diinput setelah order diterima pengepul.'];
            }

            // Nilai bayar selalu dihitung dari harga_per_kg terkunci (9.1).
            $nilaiBayar = $order->hitungNilaiBayar($berat);

            $order->update([
                'status'          => OrderSetor::STATUS_DITIMBANG,
                'berat_aktual'    => $berat,
                'total_aktual'    => $nilaiBayar,
                'metode_bayar'    => $this->metodeBayar,
                'catatan_timbang' => trim($this->catatanTimbang) !== '' ? trim($this->catatanTimbang) : null,
                'weighed_at'      => now(),
            ]);

            return ['ok' => true, 'pesan' => 'Berat aktual dan nilai bayar berhasil disimpan.'];
        });

        if (! $hasil['ok']) {
            $this->pesanError = $hasil['pesan'];
            return;
        }

        app(NotificationService::class)->orderSetorDitimbang($this->order);

        $this->sedangEditTimbang = false;
        $this->pesanSukses = $hasil['pesan'];
    }

    /**
     * 9.3.2 · Bayar setoran ke penyetor. Tunai langsung tercatat; transfer membuka Snap Midtrans.
     * Order baru selesai setelah penyetor mengonfirmasi penerimaan.
     */
    public function bayarSetoran(): void
    {
        $this->pesanError = null;

        $hasil = $this->jalankanMutasi(function (OrderSetor $order) {
            if (! $order->canBePaid()) {
                return ['ok' => false, 'pesan' => 'Pembayaran hanya bisa dilakukan setelah ditimbang dan belum dibayar.'];
            }
            if ($order->metode_bayar !== OrderSetor::METODE_BAYAR_TRANSFER) {
                $order->catatPembayaranTunai();

                return ['ok' => true, 'tunai' => true, 'pesan' => 'Pembayaran tunai tercatat. Menunggu konfirmasi penyetor.'];
            }

            return ['ok' => true, 'tunai' => false];
        });

        $this->modal = null;

        if (! $hasil['ok']) {
            $this->pesanError = $hasil['pesan'];
            return;
        }

        if ($hasil['tunai']) {
            app(NotificationService::class)->pembayaranSetoranTercatat($this->order);
            $this->pesanSukses = $hasil['pesan'];
            return;
        }

        try {
            $snap = app(MidtransService::class)->createSetorSnapToken($this->order);
        } catch (\RuntimeException $e) {
            $this->pesanError = $e->getMessage();
            return;
        }

        $this->order->load('pembayaran');
        $this->dispatch('bayar-snap', token: $snap['token'], url: $snap['redirect_url']);
    }

    private function jalankanMutasi(callable $aksi): array
    {
        $user = Auth::user();
        abort_unless($user && $user->isPengepul(), 403, 'Halaman ini hanya untuk akun pengepul.');

        $hasil = DB::transaction(function () use ($user, $aksi) {
            $locked = OrderSetor::with('mitra')->lockForUpdate()->findOrFail($this->order->id);
            abort_unless($locked->isMitra($user), 403, 'Anda tidak berhak memproses order setor milik pengepul lain.');

            return $aksi($locked);
        });

        $this->order = $this->order->fresh([
            'user.profile.kelurahan.kecamatan.kabupaten',
            'category',
            'mitra.kelurahan.kecamatan.kabupaten',
            'pembayaran',
        ]);

        return $hasil;
    }

    public function render(): View
    {
        return view('livewire.proses-order-setor');
    }
}
