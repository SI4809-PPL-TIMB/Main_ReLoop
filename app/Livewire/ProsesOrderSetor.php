<?php

namespace App\Livewire;

use App\Models\OrderSetor;
use App\Services\MidtransService;
use App\Services\OrderSetorNotificationService;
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
    private const RELASI_ORDER = [
        'user.profile.kelurahan.kecamatan.kabupaten',
        'category',
        'mitra.kelurahan.kecamatan.kabupaten',
        'pembayaran',
    ];

    private const ATURAN_TOLAK = [
        'alasanTolak' => ['required', 'string', 'min:5', 'max:500'],
    ];

    private const PESAN_TOLAK = [
        'alasanTolak.required' => 'Alasan penolakan wajib diisi.',
        'alasanTolak.min'      => 'Alasan penolakan minimal 5 karakter.',
        'alasanTolak.max'      => 'Alasan penolakan maksimal 500 karakter.',
    ];

    private const ATURAN_JADWAL = [
        'tanggal'       => ['required', 'date', 'after_or_equal:today'],
        'jamMulai'      => ['required', 'date_format:H:i'],
        'jamSelesai'    => ['required', 'date_format:H:i', 'after:jamMulai'],
        'catatanJemput' => ['nullable', 'string', 'max:255'],
    ];

    private const PESAN_JADWAL = [
        'tanggal.required'       => 'Tanggal penjemputan wajib diisi.',
        'tanggal.date'           => 'Format tanggal penjemputan tidak valid.',
        'tanggal.after_or_equal' => 'Tanggal penjemputan tidak boleh sebelum hari ini.',
        'jamMulai.required'      => 'Jam mulai penjemputan wajib diisi.',
        'jamMulai.date_format'   => 'Format jam mulai harus HH:MM.',
        'jamSelesai.required'    => 'Jam selesai penjemputan wajib diisi.',
        'jamSelesai.date_format' => 'Format jam selesai harus HH:MM.',
        'jamSelesai.after'       => 'Jam selesai harus lebih akhir dari jam mulai.',
        'catatanJemput.max'      => 'Catatan penjemputan maksimal 255 karakter.',
    ];

    private const ATURAN_TIMBANG = [
        'beratAktual'    => ['required', 'numeric', 'min:0.1', 'max:5000'],
        'metodeBayar'    => ['required', 'string', 'in:tunai,transfer'],
        'catatanTimbang' => ['nullable', 'string', 'max:255'],
    ];

    private const PESAN_TIMBANG = [
        'beratAktual.required' => 'Berat aktual hasil timbangan wajib diisi.',
        'beratAktual.numeric'  => 'Berat aktual harus berupa angka.',
        'beratAktual.min'      => 'Berat aktual minimal 0,1 kg.',
        'beratAktual.max'      => 'Berat aktual maksimal 5.000 kg.',
        'metodeBayar.in'       => 'Metode pembayaran harus tunai atau transfer.',
        'catatanTimbang.max'   => 'Catatan penimbangan maksimal 255 karakter.',
    ];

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
        $this->pastikanAksesPengepul($order);

        $this->order = $order->loadMissing(self::RELASI_ORDER);
        $this->sinkronkanPembayaranMidtrans();
        $this->lanjutJadwal = $this->order->isJemput();
        $this->sinkronkanFormDariOrder();
        $this->bukaModalAwal($aksi);
    }

    private function pastikanAksesPengepul(OrderSetor $order): void
    {
        $user = Auth::user();
        $berhak = $user !== null && $user->isPengepul() && $order->isMitra($user);
        abort_unless($berhak, 403, 'Anda tidak berhak memproses order setor ini.');
    }

    private function sinkronkanPembayaranMidtrans(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        // 9.3 · Webhook Midtrans tidak sampai ke localhost, jadi cek transaksi setoran yang masih menunggu.
        if ($this->order->pembayaran?->snap_token) {
            app(MidtransService::class)->syncSetorWithMidtrans($this->order);
            $this->order->load('pembayaran');
        }
    }

    private function bukaModalAwal(?string $aksi): void
    {
        if ($aksi === null || ! in_array($aksi, ['terima', 'tolak', 'jadwal'], true)) {
            return;
        }

        if ($this->alasanModalDitolak($aksi) === null) {
            $this->modal = $aksi;
        }
    }

    private function sinkronkanFormDariOrder(): void
    {
        $this->sinkronkanFormJadwal();
        $this->sinkronkanFormTimbang();
    }

    private function sinkronkanFormJadwal(): void
    {
        $this->tanggal = $this->order->jadwal_jemput_tanggal?->toDateString() ?? now()->toDateString();
        $this->jamMulai = $this->order->jadwal_jemput_mulai ?: '14:00';
        $this->jamSelesai = $this->order->jadwal_jemput_selesai ?: '17:00';
        $this->catatanJemput = (string) ($this->order->catatan_jemput ?? '');
    }

    private function sinkronkanFormTimbang(): void
    {
        $this->beratAktual = (string) ($this->order->berat_aktual ?? $this->order->perkiraan_berat);
        $this->metodeBayar = $this->order->metode_bayar ?: OrderSetor::METODE_BAYAR_TUNAI;
        $this->catatanTimbang = (string) ($this->order->catatan_timbang ?? '');
    }

    public function bukaModal(string $nama): void
    {
        $this->resetErrorBag();
        $this->pesanError = null;

        $error = $this->alasanModalDitolak($nama);
        if ($error !== null) {
            $this->pesanError = $error;
            return;
        }

        $this->modal = $nama;
    }

    private function alasanModalDitolak(string $nama): ?string
    {
        $aturan = [
            'terima' => [$this->order->canBeAccepted(), 'Order hanya dapat diterima saat berstatus menunggu konfirmasi.'],
            'tolak'  => [$this->order->canBeRejected(), 'Order hanya dapat ditolak saat berstatus menunggu konfirmasi.'],
            'jadwal' => [$this->order->canSetPickupSchedule(), 'Jadwal penjemputan hanya berlaku untuk order Jemput yang sudah diterima.'],
            'bayar'  => [$this->order->canBePaid(), 'Pembayaran hanya bisa dilakukan setelah ditimbang dan belum dibayar.'],
        ];

        if (! isset($aturan[$nama])) {
            return null;
        }

        [$boleh, $pesan] = $aturan[$nama];

        return $boleh ? null : $pesan;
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

        $hasil = $this->jalankanMutasi(fn (OrderSetor $order) => $this->prosesTerimaOrder($order));
        if (! $this->terapkanHasilMutasi($hasil)) {
            return;
        }

        app(OrderSetorNotificationService::class)->orderSetorDiterima($this->order);
        $this->modal = ($this->order->isJemput() && $this->lanjutJadwal) ? 'jadwal' : null;
    }

    private function prosesTerimaOrder(OrderSetor $order): array
    {
        if (! $order->canBeAccepted()) {
            return ['ok' => false, 'pesan' => 'Order hanya dapat diterima saat berstatus menunggu konfirmasi.'];
        }

        $order->update([
            'status'       => OrderSetor::STATUS_DITERIMA,
            'confirmed_at' => now(),
        ]);

        return ['ok' => true, 'pesan' => 'Order setor berhasil diterima.'];
    }

    public function tolakOrder(): void
    {
        $this->pesanError = null;
        $this->validate(self::ATURAN_TOLAK, self::PESAN_TOLAK);

        $alasan = trim($this->alasanTolak);
        $hasil = $this->jalankanMutasi(fn (OrderSetor $order) => $this->prosesTolakOrder($order, $alasan));
        if (! $this->terapkanHasilMutasi($hasil)) {
            return;
        }

        app(OrderSetorNotificationService::class)->orderSetorDitolak($this->order);
    }

    private function prosesTolakOrder(OrderSetor $order, string $alasan): array
    {
        if (! $order->canBeRejected()) {
            return ['ok' => false, 'pesan' => 'Order hanya dapat ditolak saat berstatus menunggu konfirmasi.'];
        }

        $order->update([
            'status'        => OrderSetor::STATUS_DITOLAK,
            'cancel_reason' => $alasan,
            'cancelled_at'  => now(),
        ]);

        return ['ok' => true, 'pesan' => 'Order setor ditolak dan alasan telah dikirim ke penyetor.'];
    }

    public function simpanJadwal(): void
    {
        $this->pesanError = null;
        $this->validate(self::ATURAN_JADWAL, self::PESAN_JADWAL);

        $hasil = $this->jalankanMutasi(fn (OrderSetor $order) => $this->prosesSimpanJadwal($order));
        if (! $this->terapkanHasilMutasi($hasil)) {
            return;
        }

        app(OrderSetorNotificationService::class)->orderSetorJadwalDiatur($this->order);
    }

    private function prosesSimpanJadwal(OrderSetor $order): array
    {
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
            'catatan_jemput'        => $this->teksAtauNull($this->catatanJemput),
        ]);

        return ['ok' => true, 'pesan' => 'Jadwal penjemputan berhasil disimpan.'];
    }

    public function simpanTimbang(): void
    {
        $this->pesanError = null;
        $this->beratAktual = str_replace(',', '.', trim($this->beratAktual));
        $this->validate(self::ATURAN_TIMBANG, self::PESAN_TIMBANG);

        $berat = round((float) $this->beratAktual, 2);
        $hasil = $this->jalankanMutasi(fn (OrderSetor $order) => $this->prosesSimpanTimbang($order, $berat));
        if (! $this->terapkanHasilMutasi($hasil, tutupModal: false)) {
            return;
        }

        app(OrderSetorNotificationService::class)->orderSetorDitimbang($this->order);
        $this->sedangEditTimbang = false;
    }

    private function prosesSimpanTimbang(OrderSetor $order, float $berat): array
    {
        if (! $order->canBeWeighed()) {
            return ['ok' => false, 'pesan' => 'Berat aktual hanya dapat diinput setelah order diterima pengepul.'];
        }

        $order->update([
            'status'          => OrderSetor::STATUS_DITIMBANG,
            'berat_aktual'    => $berat,
            'total_aktual'    => $order->hitungNilaiBayar($berat),
            'metode_bayar'    => $this->metodeBayar,
            'catatan_timbang' => $this->teksAtauNull($this->catatanTimbang),
            'weighed_at'      => now(),
        ]);

        return ['ok' => true, 'pesan' => 'Berat aktual dan nilai bayar berhasil disimpan.'];
    }

    /**
     * 9.3.2 · Bayar setoran ke penyetor. Tunai langsung tercatat; transfer membuka Snap Midtrans.
     * Order baru selesai setelah penyetor mengonfirmasi penerimaan.
     */
    public function bayarSetoran(): void
    {
        $this->pesanError = null;

        $hasil = $this->jalankanMutasi(fn (OrderSetor $order) => $this->prosesBayarSetoran($order));
        if (! $this->terapkanHasilMutasi($hasil)) {
            return;
        }

        if ($hasil['tunai']) {
            app(OrderSetorNotificationService::class)->pembayaranSetoranTercatat($this->order);
            return;
        }

        $this->bukaSnapMidtrans();
    }

    private function prosesBayarSetoran(OrderSetor $order): array
    {
        if (! $order->canBePaid()) {
            return ['ok' => false, 'pesan' => 'Pembayaran hanya bisa dilakukan setelah ditimbang dan belum dibayar.'];
        }

        if ($order->metode_bayar !== OrderSetor::METODE_BAYAR_TRANSFER) {
            $order->catatPembayaranTunai();
            return ['ok' => true, 'tunai' => true, 'pesan' => 'Pembayaran tunai tercatat. Menunggu konfirmasi penyetor.'];
        }

        return ['ok' => true, 'tunai' => false, 'pesan' => null];
    }

    private function bukaSnapMidtrans(): void
    {
        try {
            $snap = app(MidtransService::class)->createSetorSnapToken($this->order);
        } catch (\RuntimeException $e) {
            $this->pesanError = $e->getMessage();
            return;
        }

        $this->order->load('pembayaran');
        $this->dispatch('bayar-snap', token: $snap['token'], url: $snap['redirect_url']);
    }

    private function terapkanHasilMutasi(array $hasil, bool $tutupModal = true): bool
    {
        if ($tutupModal) {
            $this->modal = null;
        }

        if (! $hasil['ok']) {
            $this->pesanError = $hasil['pesan'];
            return false;
        }

        if (! empty($hasil['pesan'])) {
            $this->pesanSukses = $hasil['pesan'];
        }

        return true;
    }

    private function teksAtauNull(string $nilai): ?string
    {
        $bersih = trim($nilai);

        return $bersih !== '' ? $bersih : null;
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

        $this->order = $this->order->fresh(self::RELASI_ORDER);

        return $hasil;
    }

    public function render(): View
    {
        return view('livewire.proses-order-setor');
    }
}
