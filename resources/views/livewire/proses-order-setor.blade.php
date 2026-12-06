@use('App\Models\OrderSetor')
@php
    $rupiah = fn ($n) => 'Rp '.number_format((int) round((float) $n), 0, ',', '.');
    $formatKg = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',').' kg';

    $cat = $order->category;
    $slug = $cat?->slug;
    $hasImg = $slug && file_exists(public_path('assets/illust/categories/'.$slug.'.png'));
    $penyetor = $order->user;
    $kelPenyetor = $penyetor?->profile?->kelurahan;
    $mitra = $order->mitra;

    $step = match ($order->status) {
        OrderSetor::STATUS_MENUNGGU  => 1,
        OrderSetor::STATUS_DITERIMA  => 2,
        OrderSetor::STATUS_DITIMBANG => 3,
        OrderSetor::STATUS_SELESAI   => 4,
        default                      => 0,
    };

    [$badgeLabel, $badgeClass] = match ($order->status) {
        OrderSetor::STATUS_MENUNGGU  => ['Menunggu', 'bg-amber-50 text-amber-800 ring-amber-200'],
        OrderSetor::STATUS_DITERIMA  => ['Diterima', 'bg-loop-soft text-loop-dark ring-loop'],
        OrderSetor::STATUS_DITIMBANG => ['Ditimbang', 'bg-brand-50 text-brand-700 ring-brand-200'],
        OrderSetor::STATUS_SELESAI   => ['Selesai', 'bg-slate-100 text-slate-700 ring-slate-200'],
        OrderSetor::STATUS_DITOLAK   => ['Ditolak', 'bg-red-50 text-red-700 ring-red-200'],
        default                      => ['Dibatalkan', 'bg-slate-100 text-slate-500 ring-slate-200'],
    };

    $selisihBerat = round($this->beratNumerik - (float) $order->perkiraan_berat, 2);
    $tampilFormTimbang = $order->status === OrderSetor::STATUS_DITERIMA
        || ($order->status === OrderSetor::STATUS_DITIMBANG && $sedangEditTimbang);

    $kembaliUrl = route('aktivitas', [
        'tab' => in_array($order->status, [OrderSetor::STATUS_SELESAI, OrderSetor::STATUS_DIBATALKAN, OrderSetor::STATUS_DITOLAK], true)
            ? 'riwayat'
            : 'berjalan',
    ]);

    $pilihanAlasan = [
        'Kuota penjemputan hari ini sudah penuh.' => 'Kuota hari ini penuh',
        'Kendala armada penjemputan sementara tidak tersedia.' => 'Kendala armada',
        'Permintaan berada di luar jam operasional lapak.' => 'Di luar jam buka',
        'Jenis atau kondisi sampah belum sesuai kriteria penerimaan.' => 'Sampah tidak sesuai',
    ];
@endphp

<div class="relative pb-36">
    {{-- Header --}}
    <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3.5">
        <a href="{{ $kembaliUrl }}" aria-label="Kembali ke Aktivitas"
           class="grid size-10 shrink-0 place-items-center rounded-full border border-slate-200 transition hover:bg-slate-50">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 18-6-6 6-6"/>
            </svg>
        </a>
        <div class="min-w-0 flex-1">
            <h1 class="truncate text-lg font-bold leading-tight text-ink">Detail Order Setor</h1>
            <p class="truncate font-mono text-xs text-slate-500">#{{ $order->order_number }}</p>
        </div>
        <span class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset {{ $badgeClass }}">
            {{ $badgeLabel }}
        </span>
    </header>

    <main class="space-y-4 px-4 pt-4">
        {{-- Notifikasi Sukses / Error --}}
        @if ($pesanSukses || session('status'))
            <div role="status" class="rounded-2xl border border-brand-200 bg-brand-50 p-3.5 text-xs font-medium text-brand-800">
                {{ $pesanSukses ?: session('status') }}
            </div>
        @endif

        @if ($pesanError || session('error'))
            <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-3.5 text-xs font-medium text-red-700">
                {{ $pesanError ?: session('error') }}
            </div>
        @endif

        {{-- Banner Status --}}
        @if ($order->status === OrderSetor::STATUS_DITOLAK)
            <section class="rounded-2xl border border-red-200 bg-red-50 p-4">
                <div class="flex items-start gap-3">
                    <svg class="mt-0.5 size-7 shrink-0 text-red-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>
                    </svg>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold uppercase tracking-wide text-red-700">Order Ditolak</p>
                        <p class="mt-0.5 text-sm font-bold text-ink">Setoran tidak dapat diproses</p>
                        @if ($order->cancel_reason)
                            <div class="mt-2 rounded-xl border border-red-200/80 bg-white p-3 text-xs text-slate-700">
                                <span class="font-semibold text-red-700">Alasan penolakan:</span>
                                <p class="mt-0.5">{{ $order->cancel_reason }}</p>
                            </div>
                        @endif
                        @if ($order->cancelled_at)
                            <p class="mt-2 text-[11px] text-red-700/80">Ditolak pada {{ $order->cancelled_at->translatedFormat('d M Y, H.i') }}</p>
                        @endif
                    </div>
                </div>
            </section>
        @elseif ($order->status === OrderSetor::STATUS_DIBATALKAN)
            <section class="flex items-start gap-3.5 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <svg class="mt-0.5 size-7 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>
                </svg>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Order Dibatalkan</p>
                    <p class="mt-0.5 text-sm font-bold text-ink">Dibatalkan oleh penyetor</p>
                    <p class="mt-0.5 text-xs text-slate-600">{{ $order->cancel_reason ?: 'Penyetor membatalkan pesanan sebelum diproses.' }}</p>
                </div>
            </section>
        @else
            @if ($step === 1)
                <section class="flex items-start gap-3.5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-amber-900">
                    <svg class="mt-0.5 size-7 shrink-0 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                    </svg>
                    <div>
                        <p class="text-sm font-bold">Order Baru · Perlu Konfirmasi</p>
                        <p class="mt-0.5 text-xs text-amber-800">Tinjau rincian sampah dan lokasi penyetor, lalu terima atau tolak order ini.</p>
                    </div>
                </section>
            @elseif ($step === 2)
                <section class="flex items-start gap-3.5 rounded-2xl border border-loop bg-loop-soft p-4">
                    <svg class="mt-0.5 size-7 shrink-0 text-loop-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>
                    </svg>
                    <div>
                        <p class="text-sm font-bold text-ink">Order Diterima · Siap Diproses</p>
                        <p class="mt-0.5 text-xs text-slate-600">
                            {{ $order->isJemput()
                                ? 'Atur jadwal penjemputan dan isi berat aktual saat sampah ditimbang di lokasi.'
                                : 'Penyetor akan mengantar sampah ke lapak. Isi berat aktual saat penimbangan.' }}
                        </p>
                    </div>
                </section>
            @elseif ($step === 3)
                <section class="flex items-start gap-3.5 rounded-2xl border border-brand-200 bg-brand-50 p-4">
                    <svg class="mt-0.5 size-7 shrink-0 text-brand-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>
                    </svg>
                    <div>
                        @if ($order->sudahDibayar())
                            <p class="text-sm font-bold text-brand-900">Pembayaran Tercatat</p>
                            <p class="mt-0.5 text-xs text-brand-800">
                                {{ $rupiah($order->pembayaran->amount) }} lewat {{ $order->pembayaran->metodeLabel() }}.
                                Menunggu penyetor mengonfirmasi uang sudah diterima.
                            </p>
                        @else
                            <p class="text-sm font-bold text-brand-900">Sudah Ditimbang &amp; Dihitung</p>
                            <p class="mt-0.5 text-xs text-brand-800">
                                Berat aktual <strong>{{ $formatKg($order->berat_aktual) }}</strong> · Nilai bayar <strong>{{ $rupiah($order->total_aktual) }}</strong>
                                @if ($order->metodeBayarLabel()) ({{ $order->metodeBayarLabel() }}) @endif.
                                Bayar penyetor, lalu penyetor mengonfirmasi penerimaan.
                            </p>
                        @endif
                    </div>
                </section>
            @elseif ($step === 4)
                <section class="flex items-start gap-3.5 rounded-2xl border border-loop bg-loop-soft p-4">
                    <svg class="mt-0.5 size-7 shrink-0 text-loop-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <path d="m5 12 5 5 9-10"/>
                    </svg>
                    <div>
                        <p class="text-sm font-bold text-ink">Setoran Selesai</p>
                        <p class="mt-0.5 text-xs text-slate-600">Pembayaran penuh {{ $rupiah($order->total_aktual) }} telah diterima penyetor dan tercatat dalam riwayat transaksi mitra.</p>
                    </div>
                </section>
            @endif

            {{-- Linimasa Progres --}}
            <section class="rounded-2xl border border-slate-200 p-4">
                <h2 class="text-sm font-bold text-ink">Progres Order</h2>
                <ol class="mt-3.5 space-y-3.5 text-sm">
                    <li class="flex gap-3">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full border-2 {{ $step > 1 ? 'border-ink bg-ink text-white' : 'border-ink' }}">
                            @if ($step > 1)
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="m5 12 5 5 9-10"/></svg>
                            @else
                                <span class="size-2 rounded-full bg-ink"></span>
                            @endif
                        </span>
                        <div>
                            <p class="font-semibold text-ink">Order Masuk</p>
                            <p class="text-xs text-slate-500">{{ $order->created_at->translatedFormat('d M, H.i') }} · Menunggu konfirmasi mitra</p>
                        </div>
                    </li>

                    <li class="flex gap-3 {{ $step < 2 ? 'text-slate-400' : '' }}">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full border-2 {{ $step > 2 ? 'border-ink bg-ink text-white' : ($step === 2 ? 'border-ink' : 'border-slate-200') }}">
                            @if ($step > 2)
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="m5 12 5 5 9-10"/></svg>
                            @elseif ($step === 2)
                                <span class="size-2 rounded-full bg-ink"></span>
                            @endif
                        </span>
                        <div>
                            <p class="font-semibold">Diterima &amp; Jadwal</p>
                            @if ($step === 1)
                                <p class="text-xs text-amber-600">Menunggu keputusan terima atau tolak</p>
                            @else
                                <p class="text-xs text-slate-500">
                                    {{ $order->confirmed_at?->translatedFormat('d M, H.i') }}
                                    @if ($order->jadwalJemputLabel())
                                        · Jemput {{ $order->jadwalJemputLabel() }}
                                    @else
                                        · Diterima pengepul
                                    @endif
                                </p>
                            @endif
                        </div>
                    </li>

                    <li class="flex gap-3 {{ $step < 3 ? 'text-slate-400' : '' }}">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full border-2 {{ $step > 3 ? 'border-ink bg-ink text-white' : ($step === 3 ? 'border-ink' : 'border-slate-200') }}">
                            @if ($step > 3)
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="m5 12 5 5 9-10"/></svg>
                            @elseif ($step === 3)
                                <span class="size-2 rounded-full bg-ink"></span>
                            @endif
                        </span>
                        <div>
                            <p class="font-semibold">Timbang Aktual &amp; Bayar</p>
                            @if ($step < 3)
                                <p class="text-xs">Input berat hasil timbangan dan nilai bayar</p>
                            @else
                                <p class="text-xs text-slate-500">{{ $formatKg($order->berat_aktual) }} × {{ $rupiah($order->harga_per_kg) }} = {{ $rupiah($order->total_aktual) }}</p>
                            @endif
                        </div>
                    </li>

                    <li class="flex gap-3 {{ $step < 4 ? 'text-slate-400' : '' }}">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full border-2 {{ $step === 4 ? 'border-ink bg-ink text-white' : 'border-slate-200' }}">
                            @if ($step === 4)
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="m5 12 5 5 9-10"/></svg>
                            @endif
                        </span>
                        <div>
                            <p class="font-semibold">Selesai</p>
                            <p class="text-xs {{ $step === 4 ? 'text-slate-500' : '' }}">
                                {{ $step === 4 ? ($order->completed_at?->translatedFormat('d M, H.i').' · Transaksi selesai') : 'Pembayaran tuntas, setoran tercatat' }}
                            </p>
                        </div>
                    </li>
                </ol>
            </section>

            {{-- Kartu Jadwal Penjemputan (khusus metode Jemput, mulai Step 2) --}}
            @if ($order->isJemput() && $step >= 2)
                <section class="rounded-2xl border border-slate-200 bg-[#fbfdfa] p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-loop-soft text-loop-dark" aria-hidden="true">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Jadwal Penjemputan</p>
                                <p class="mt-0.5 text-sm font-bold text-ink">
                                    {{ $order->jadwalJemputLabel() ?: 'Belum dijadwalkan' }}
                                </p>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ $order->catatan_jemput ?: ($order->jadwalJemputLabel() ? 'Penyetor akan mendapat pengingat jadwal ini.' : 'Tentukan hari & rentang waktu agar penyetor siap di rumah.') }}
                                </p>
                            </div>
                        </div>
                        @if ($order->canSetPickupSchedule())
                            <button type="button" wire:click="bukaModal('jadwal')"
                                    class="shrink-0 rounded-full border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50">
                                {{ $order->jadwalJemputLabel() ? 'Ubah Jadwal' : 'Atur Jadwal' }}
                            </button>
                        @endif
                    </div>
                </section>
            @endif

            {{-- Form Timbang Berat Aktual & Tampilan Nilai Bayar --}}
            @if ($tampilFormTimbang)
                <section id="sec-timbang" class="rounded-2xl border-2 border-ink bg-white p-4 shadow-card">
                    <div>
                        <span class="inline-block rounded-full bg-loop-soft px-2.5 py-0.5 text-[11px] font-bold text-loop-dark">Langkah Penimbangan</span>
                        <h2 class="mt-1.5 text-base font-bold text-ink">Timbang Berat Aktual &amp; Nilai Bayar</h2>
                        <p class="mt-0.5 text-xs text-slate-500">Masukkan berat hasil timbangan asli di hadapan penyetor.</p>
                    </div>

                    <form wire:submit="simpanTimbang" class="mt-4 space-y-4">
                        <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-3 text-xs">
                            <div>
                                <p class="text-slate-500">Perkiraan Penyetor</p>
                                <p class="mt-0.5 font-bold text-ink">{{ $formatKg($order->perkiraan_berat) }} <span class="font-normal text-slate-500">({{ $rupiah($order->total_estimasi) }})</span></p>
                            </div>
                            <div class="border-l border-slate-200 pl-3">
                                <p class="text-slate-500">Harga Terkunci</p>
                                <p class="mt-0.5 font-bold text-brand-700">{{ $rupiah($order->harga_per_kg) }} / kg</p>
                            </div>
                        </div>

                        <div>
                            <div class="flex items-baseline justify-between gap-2">
                                <label for="input-berat-aktual" class="text-sm font-semibold text-ink">Berat Aktual *</label>
                                <span class="text-xs font-semibold {{ $selisihBerat > 0 ? 'text-brand-700' : ($selisihBerat < 0 ? 'text-amber-700' : 'text-slate-500') }}">
                                    @if ($selisihBerat > 0)
                                        +{{ rtrim(rtrim(number_format($selisihBerat, 2, ',', '.'), '0'), ',') }} kg dari perkiraan
                                    @elseif ($selisihBerat < 0)
                                        {{ rtrim(rtrim(number_format($selisihBerat, 2, ',', '.'), '0'), ',') }} kg dari perkiraan
                                    @else
                                        Sesuai perkiraan
                                    @endif
                                </span>
                            </div>

                            <div class="mt-2 flex items-center gap-2">
                                <button type="button" wire:click="ubahBerat(-0.5)" aria-label="Kurangi 0,5 kg"
                                        class="grid size-11 shrink-0 place-items-center rounded-xl border border-slate-200 text-lg font-bold text-ink hover:bg-slate-50">−</button>
                                <div class="flex min-w-0 flex-1 items-center rounded-xl border border-slate-300 px-3 py-2 focus-within:border-ink">
                                    <input id="input-berat-aktual" type="number" step="0.1" min="0.1" max="5000" inputmode="decimal"
                                           wire:model.live="beratAktual" required
                                           class="w-full min-w-0 text-center text-xl font-extrabold text-ink outline-none tabular-nums">
                                    <span class="ml-1 shrink-0 text-sm font-semibold text-slate-500">kg</span>
                                </div>
                                <button type="button" wire:click="ubahBerat(0.5)" aria-label="Tambah 0,5 kg"
                                        class="grid size-11 shrink-0 place-items-center rounded-xl border border-slate-200 text-lg font-bold text-ink hover:bg-slate-50">+</button>
                            </div>
                            @error('beratAktual')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Tampilan Nilai Bayar Final Real-time --}}
                        <div class="rounded-2xl border border-loop bg-loop-soft p-3.5">
                            <div class="flex items-baseline justify-between gap-2">
                                <span class="text-xs font-semibold text-slate-600">Nilai Bayar Final</span>
                                <span class="text-xs text-slate-500 tabular-nums">{{ $formatKg($this->beratNumerik) }} × {{ $rupiah($order->harga_per_kg) }}</span>
                            </div>
                            <p class="mt-1 text-2xl font-extrabold text-ink tabular-nums">{{ $rupiah($this->nilaiBayarPreview) }}</p>
                            <p class="mt-1 text-[11px] font-medium text-loop-dark">Bebas komisi platform · Dibayar penuh ke penyetor.</p>
                        </div>

                        <fieldset>
                            <legend class="text-sm font-semibold text-ink">Metode Bayar ke Penyetor *</legend>
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                @foreach (OrderSetor::METODE_BAYAR as $kode => $label)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="metode_bayar" value="{{ $kode }}" wire:model="metodeBayar" class="peer sr-only">
                                        <span class="block rounded-xl border border-slate-200 px-3 py-2.5 text-center text-xs font-semibold text-slate-700 transition peer-checked:border-ink peer-checked:bg-ink peer-checked:text-white">
                                            {{ $label }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('metodeBayar')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </fieldset>

                        <label class="block">
                            <span class="text-sm font-semibold text-ink">Catatan Penimbangan <span class="font-normal text-slate-400">(opsional)</span></span>
                            <input type="text" maxlength="255" wire:model="catatanTimbang"
                                   placeholder="mis. Botol plastik bersih dan sudah dipilah"
                                   class="mt-1.5 w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-ink">
                            @error('catatanTimbang')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </label>

                        <button type="submit" wire:loading.attr="disabled"
                                class="w-full rounded-full bg-ink py-3 text-sm font-semibold text-white transition hover:bg-ink/90 active:scale-[.98] disabled:opacity-60">
                            <span wire:loading.remove wire:target="simpanTimbang">Simpan Timbangan &amp; Hitung Bayar</span>
                            <span wire:loading wire:target="simpanTimbang">Menyimpan…</span>
                        </button>
                    </form>
                </section>
            @endif
        @endif

        {{-- Informasi Penyetor --}}
        <section class="rounded-2xl border border-slate-200 p-4">
            <h2 class="text-xs font-bold uppercase tracking-wide text-slate-400">Informasi Penyetor</h2>
            <div class="mt-3 flex items-center gap-3">
                <div class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-100 text-sm font-bold uppercase text-brand-800" aria-hidden="true">
                    {{ $penyetor ? $penyetor->initials() : 'P' }}
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-bold text-ink">{{ $penyetor?->name ?? 'Penyetor' }}</p>
                    <p class="truncate text-xs text-slate-500">
                        {{ $penyetor?->phone ?: 'Nomor HP belum diisi' }}
                        @if ($kelPenyetor) · {{ $kelPenyetor->nama }}, {{ $kelPenyetor->kecamatan->nama }} @endif
                    </p>
                </div>
                @if ($penyetor?->phone)
                    <button type="button"
                            onclick="navigator.clipboard?.writeText(@js($penyetor->phone)); this.dataset.copied='1'; setTimeout(() => delete this.dataset.copied, 1500);"
                            aria-label="Salin nomor HP penyetor"
                            class="grid size-9 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-600 hover:bg-slate-50">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
                        </svg>
                    </button>
                @endif
            </div>
        </section>

        {{-- Metode & Lokasi --}}
        <section class="space-y-2 rounded-2xl border border-slate-200 p-4 text-sm">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-xs font-bold uppercase tracking-wide text-slate-400">Metode &amp; Lokasi</h2>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $order->isJemput() ? 'bg-loop-soft text-loop-dark' : 'bg-slate-100 text-slate-700' }}">
                    {{ $order->metodeLabel() }}
                </span>
            </div>

            @if ($order->isJemput())
                <div class="space-y-1.5">
                    <p class="font-semibold text-ink">{{ $order->alamat_jemput ?: 'Sesuai profil penyetor' }}</p>
                    @if ($order->patokan)
                        <p class="text-xs text-slate-600"><strong class="text-ink">Patokan:</strong> {{ $order->patokan }}</p>
                    @endif
                </div>
            @else
                <div class="space-y-1.5">
                    <p class="font-semibold text-ink">Penyetor akan mengantar langsung ke lapakmu</p>
                    <p class="text-xs text-slate-600">Lapak: {{ $mitra->alamat }}@if ($mitra->kelurahan) · {{ $mitra->kelurahan->breadcrumb() }}@endif</p>
                </div>
            @endif

            @if ($order->catatan)
                <p class="border-t border-slate-100 pt-2 text-xs text-slate-500">
                    <strong class="text-slate-700">Catatan penyetor:</strong> {{ $order->catatan }}
                </p>
            @endif
        </section>

        {{-- Rincian Sampah & Nilai Transaksi --}}
        <section class="space-y-3 rounded-2xl border border-slate-200 p-4 text-sm">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-3">
                @if ($hasImg)
                    <img src="{{ asset('assets/illust/categories/'.$slug.'.png') }}" alt="{{ $cat?->name }}"
                         class="size-11 shrink-0 rounded-xl border border-slate-100 bg-slate-50 p-1 object-contain">
                @else
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-loop-soft text-lg" aria-hidden="true">♻️</span>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="truncate text-base font-bold text-ink">{{ $cat?->name ?? 'Daur Ulang' }}</p>
                    <p class="text-xs text-slate-500">Harga terkunci saat order dibuat</p>
                </div>
                <span class="shrink-0 rounded-full bg-brand-50 px-2.5 py-1 text-xs font-bold text-brand-700">{{ $rupiah($order->harga_per_kg) }}/kg</span>
            </div>

            <dl class="space-y-2">
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">Harga Terkunci</dt>
                    <dd class="font-semibold text-brand-700">{{ $rupiah($order->harga_per_kg) }} / kg</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">Perkiraan Berat</dt>
                    <dd class="font-semibold">{{ $formatKg($order->perkiraan_berat) }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">Estimasi Awal</dt>
                    <dd class="font-semibold text-slate-700">{{ $rupiah($order->total_estimasi) }}</dd>
                </div>

                @if ($order->berat_aktual !== null && $order->total_aktual !== null)
                    <div class="space-y-2 border-t border-dashed border-slate-200 pt-2">
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Berat Aktual (Timbangan)</dt>
                            <dd class="font-bold text-ink">{{ $formatKg($order->berat_aktual) }}</dd>
                        </div>
                        @if ($order->metodeBayarLabel())
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Metode Bayar</dt>
                                <dd class="font-semibold text-ink">{{ $order->metodeBayarLabel() }}</dd>
                            </div>
                        @endif
                        @if ($order->catatan_timbang)
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Catatan Timbang</dt>
                                <dd class="text-right text-xs text-slate-600">{{ $order->catatan_timbang }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-2 text-base font-extrabold">
                            <dt class="text-ink">Total Nilai Bayar</dt>
                            <dd class="text-brand-700">{{ $rupiah($order->total_aktual) }}</dd>
                        </div>
                    </div>
                @endif
            </dl>

            <p class="rounded-xl bg-[#f7f8f4] p-2.5 text-xs text-slate-600">
                Harga per kg dikunci saat order dibuat. Pembayaran setoran bebas komisi platform.
            </p>
        </section>
    </main>

    {{-- Fixed Bottom Action Bar --}}
    <div class="fixed inset-x-0 bottom-0 z-30 mx-auto w-full max-w-[420px] border-t border-slate-200 bg-white px-4 pb-[max(14px,env(safe-area-inset-bottom))] pt-3">
        @if ($order->status === OrderSetor::STATUS_MENUNGGU)
            <div class="flex gap-2">
                <button type="button" wire:click="bukaModal('tolak')"
                        class="flex-1 rounded-full border border-red-200 py-3 text-sm font-semibold text-red-600 transition hover:bg-red-50">
                    Tolak Order
                </button>
                <button type="button" wire:click="bukaModal('terima')"
                        class="flex-[1.5] rounded-full bg-ink py-3 text-sm font-semibold text-white transition hover:bg-ink/90 active:scale-[.98]">
                    Terima Order
                </button>
            </div>
        @elseif ($order->status === OrderSetor::STATUS_DITERIMA)
            <div class="flex gap-2">
                @if ($order->isJemput())
                    <button type="button" wire:click="bukaModal('jadwal')"
                            class="flex-1 rounded-full border border-slate-300 py-3 text-sm font-semibold text-ink transition hover:bg-slate-50">
                        Jadwal Jemput
                    </button>
                @endif
                <button type="button"
                        onclick="const s = document.getElementById('sec-timbang'); if (s) { s.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(() => document.getElementById('input-berat-aktual')?.focus(), 250); }"
                        class="flex-[1.4] rounded-full bg-ink py-3 text-sm font-semibold text-white transition hover:bg-ink/90 active:scale-[.98]">
                    Timbang &amp; Bayar
                </button>
            </div>
        @elseif ($order->status === OrderSetor::STATUS_DITIMBANG && $order->sudahDibayar())
            <p class="py-3 text-center text-sm font-medium text-slate-500">Menunggu konfirmasi penyetor</p>
        @elseif ($order->status === OrderSetor::STATUS_DITIMBANG)
            <div class="flex gap-2">
                <button type="button" wire:click="mulaiUbahTimbang"
                        class="flex-1 rounded-full border border-slate-300 py-3 text-sm font-semibold text-ink transition hover:bg-slate-50">
                    Ubah Timbang
                </button>
                <button type="button" wire:click="bukaModal('bayar')"
                        class="flex-[1.5] rounded-full bg-ink py-3 text-sm font-semibold text-white transition hover:bg-ink/90 active:scale-[.98]">
                    Bayar {{ $rupiah($order->total_aktual) }}
                </button>
            </div>
        @else
            <a href="{{ $kembaliUrl }}"
               class="block w-full rounded-full bg-ink py-3.5 text-center text-sm font-semibold text-white transition hover:bg-ink/90">
                Kembali ke Aktivitas
            </a>
        @endif
    </div>

    {{-- =========================================================
         DIALOG 1: TERIMA ORDER
         ========================================================= --}}
    @if ($modal === 'terima')
        <div role="dialog" aria-modal="true" aria-labelledby="judul-dlg-terima"
             class="fixed inset-0 z-50 flex items-center justify-center bg-ink/45 p-4"
             wire:click.self="tutupModal">
            <div class="w-full max-w-[380px] rounded-3xl bg-white p-6 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="judul-dlg-terima" class="text-lg font-bold text-ink">Terima order setoran?</h2>
                        <p class="mt-1 text-xs text-slate-500">Penyetor akan mendapat pemberitahuan bahwa order telah dikonfirmasi.</p>
                    </div>
                    <button type="button" wire:click="tutupModal" aria-label="Tutup"
                            class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-500">✕</button>
                </div>

                <div class="mt-4 space-y-1.5 rounded-2xl bg-slate-50 p-3.5 text-xs">
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Penyetor</span><span class="font-semibold text-ink">{{ $penyetor?->name }}</span></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Sampah</span><span class="font-semibold text-ink">{{ $cat?->name }} · ~{{ $formatKg($order->perkiraan_berat) }}</span></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Harga Terkunci</span><span class="font-semibold text-brand-700">{{ $rupiah($order->harga_per_kg) }} / kg</span></div>
                </div>

                @if ($order->isJemput())
                    <label class="mt-4 flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 p-3 text-xs">
                        <input type="checkbox" wire:model="lanjutJadwal" class="mt-0.5 size-4 accent-[#15181c]">
                        <span>
                            <strong class="block text-ink">Lanjut atur jadwal penjemputan</strong>
                            <span class="text-slate-500">Langsung buka dialog hari &amp; jam jemput setelah menerima order.</span>
                        </span>
                    </label>
                @endif

                <div class="mt-5 grid gap-2">
                    <button type="button" wire:click="terimaOrder" wire:loading.attr="disabled"
                            class="rounded-full bg-ink py-3 text-sm font-semibold text-white hover:bg-ink/90 disabled:opacity-60">
                        <span wire:loading.remove wire:target="terimaOrder">Ya, Terima Order</span>
                        <span wire:loading wire:target="terimaOrder">Memproses…</span>
                    </button>
                    <button type="button" wire:click="tutupModal"
                            class="rounded-full border border-slate-300 py-3 text-sm font-semibold text-slate-700">
                        Batal
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- =========================================================
         DIALOG 2: TOLAK ORDER (ALASAN WAJIB)
         ========================================================= --}}
    @if ($modal === 'tolak')
        <div role="dialog" aria-modal="true" aria-labelledby="judul-dlg-tolak"
             class="fixed inset-0 z-50 flex items-center justify-center bg-ink/45 p-4"
             wire:click.self="tutupModal">
            <form wire:submit="tolakOrder" class="w-full max-w-[380px] rounded-3xl bg-white p-6 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="judul-dlg-tolak" class="text-lg font-bold text-ink">Tolak order ini?</h2>
                        <p class="mt-1 text-xs text-slate-500">Alasan penolakan wajib diisi dan akan ditampilkan ke penyetor.</p>
                    </div>
                    <button type="button" wire:click="tutupModal" aria-label="Tutup"
                            class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-500">✕</button>
                </div>

                <div class="mt-4">
                    <p class="text-xs font-semibold text-slate-500">Pilih alasan cepat</p>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($pilihanAlasan as $teks => $label)
                            <button type="button" wire:click="pilihAlasan(@js($teks))"
                                    class="rounded-full border px-3 py-1.5 text-xs font-medium transition {{ $alasanTolak === $teks ? 'border-ink bg-ink text-white' : 'border-slate-200 text-slate-700 hover:border-ink' }}">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <label class="mt-4 block">
                    <span class="text-sm font-semibold text-ink">Alasan penolakan *</span>
                    <textarea wire:model="alasanTolak" rows="3" maxlength="500"
                              placeholder="Tulis alasan jelas untuk penyetor..."
                              class="mt-1.5 w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-ink"></textarea>
                    @error('alasanTolak')
                        <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span>
                    @enderror
                </label>

                <div class="mt-5 grid gap-2">
                    <button type="submit" wire:loading.attr="disabled"
                            class="rounded-full bg-red-600 py-3 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-60">
                        <span wire:loading.remove wire:target="tolakOrder">Tolak Order</span>
                        <span wire:loading wire:target="tolakOrder">Memproses…</span>
                    </button>
                    <button type="button" wire:click="tutupModal"
                            class="rounded-full border border-slate-300 py-3 text-sm font-semibold text-slate-700">
                        Kembali
                    </button>
                </div>
            </form>
        </div>
    @endif

    {{-- =========================================================
         DIALOG 3: JADWAL PENJEMPUTAN
         ========================================================= --}}
    @if ($modal === 'jadwal')
        <div role="dialog" aria-modal="true" aria-labelledby="judul-dlg-jadwal"
             class="fixed inset-0 z-50 flex items-center justify-center bg-ink/45 p-4"
             wire:click.self="tutupModal">
            <form wire:submit="simpanJadwal" class="w-full max-w-[380px] rounded-3xl bg-white p-6 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="judul-dlg-jadwal" class="text-lg font-bold text-ink">Atur Jadwal Penjemputan</h2>
                        <p class="mt-1 text-xs text-slate-500">Jadwal akan ditampilkan ke penyetor sebagai pengingat penjemputan.</p>
                    </div>
                    <button type="button" wire:click="tutupModal" aria-label="Tutup"
                            class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-500">✕</button>
                </div>

                <div class="mt-4">
                    <span class="text-sm font-semibold text-ink">Tanggal Penjemputan *</span>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <button type="button" wire:click="pilihHari('hari-ini')"
                                class="rounded-xl border py-2 text-xs font-semibold transition {{ $tanggal === now()->toDateString() ? 'border-ink bg-ink text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                            Hari Ini
                        </button>
                        <button type="button" wire:click="pilihHari('besok')"
                                class="rounded-xl border py-2 text-xs font-semibold transition {{ $tanggal === now()->addDay()->toDateString() ? 'border-ink bg-ink text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                            Besok
                        </button>
                    </div>
                    <input type="date" wire:model="tanggal" min="{{ now()->toDateString() }}" required
                           class="mt-2 w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-ink">
                    @error('tanggal')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mt-4">
                    <span class="text-sm font-semibold text-ink">Rentang Waktu Jemput *</span>
                    <div class="mt-2 grid grid-cols-3 gap-1.5 text-xs">
                        @foreach ([['08:00', '11:00', 'Pagi', '08.00–11.00'], ['11:00', '14:00', 'Siang', '11.00–14.00'], ['14:00', '17:00', 'Sore', '14.00–17.00']] as [$m, $s, $nm, $rng])
                            @php
                                $slotAktif = $jamMulai === $m && $jamSelesai === $s;
                            @endphp
                            <button type="button" wire:click="pilihSlot('{{ $m }}', '{{ $s }}')"
                                    class="rounded-xl border py-2 font-semibold transition {{ $slotAktif ? 'border-ink bg-slate-100 text-ink' : 'border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                                {{ $nm }}<span class="block text-[10px] font-normal text-slate-500">{{ $rng }}</span>
                            </button>
                        @endforeach
                    </div>

                    <div class="mt-2.5 flex items-center gap-2">
                        <input type="time" wire:model="jamMulai" required aria-label="Jam mulai penjemputan"
                               class="min-w-0 flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-ink">
                        <span class="text-xs font-semibold text-slate-400">s/d</span>
                        <input type="time" wire:model="jamSelesai" required aria-label="Jam selesai penjemputan"
                               class="min-w-0 flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-ink">
                    </div>
                    @error('jamMulai') <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                    @error('jamSelesai') <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                </div>

                <label class="mt-4 block">
                    <span class="text-sm font-semibold text-ink">Catatan penjemputan <span class="font-normal text-slate-400">(opsional)</span></span>
                    <input type="text" maxlength="255" wire:model="catatanJemput"
                           placeholder="mis. Petugas akan menelepon 15 menit sebelum tiba"
                           class="mt-1.5 w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-ink">
                    @error('catatanJemput') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
                </label>

                <div class="mt-5 grid gap-2">
                    <button type="submit" wire:loading.attr="disabled"
                            class="rounded-full bg-ink py-3 text-sm font-semibold text-white hover:bg-ink/90 disabled:opacity-60">
                        <span wire:loading.remove wire:target="simpanJadwal">Simpan Jadwal Jemput</span>
                        <span wire:loading wire:target="simpanJadwal">Menyimpan…</span>
                    </button>
                    <button type="button" wire:click="tutupModal"
                            class="rounded-full border border-slate-300 py-3 text-sm font-semibold text-slate-700">
                        Batal
                    </button>
                </div>
            </form>
        </div>
    @endif

    {{-- =========================================================
         DIALOG 4: BAYAR SETORAN KE PENYETOR (9.3)
         ========================================================= --}}
    @if ($modal === 'bayar')
        <div role="dialog" aria-modal="true" aria-labelledby="judul-dlg-bayar"
             class="fixed inset-0 z-50 flex items-center justify-center bg-ink/45 p-4"
             wire:click.self="tutupModal">
            <div class="w-full max-w-[360px] rounded-3xl bg-white p-6 text-center shadow-xl">
                <h2 id="judul-dlg-bayar" class="text-lg font-bold text-ink">Bayar {{ $rupiah($order->total_aktual) }} ke penyetor?</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $formatKg($order->berat_aktual) }} × {{ $rupiah($order->harga_per_kg) }}/kg.
                    @if ($order->metode_bayar === OrderSetor::METODE_BAYAR_TRANSFER)
                        Pembayaran lewat Midtrans (sandbox): QRIS, virtual account, atau e-wallet.
                    @else
                        Catat hanya jika uang tunai sudah diserahkan ke penyetor.
                    @endif
                    Nilai bayar tidak bisa diubah setelah dibayar.
                </p>
                <div class="mt-5 grid gap-2">
                    <button type="button" wire:click="bayarSetoran" wire:loading.attr="disabled"
                            class="rounded-full bg-ink py-3 text-sm font-semibold text-white hover:bg-ink/90 disabled:opacity-60">
                        <span wire:loading.remove wire:target="bayarSetoran">{{ $order->metode_bayar === OrderSetor::METODE_BAYAR_TRANSFER ? 'Bayar lewat Midtrans' : 'Ya, Sudah Dibayar Tunai' }}</span>
                        <span wire:loading wire:target="bayarSetoran">Memproses…</span>
                    </button>
                    <button type="button" wire:click="tutupModal"
                            class="rounded-full border border-slate-300 py-3 text-sm font-semibold text-slate-700">
                        Kembali
                    </button>
                </div>
            </div>
        </div>
    @endif
    @if ($order->status === OrderSetor::STATUS_DITIMBANG && $order->metode_bayar === OrderSetor::METODE_BAYAR_TRANSFER && ! $order->sudahDibayar())
        <script src="{{ config('services.midtrans.is_production') ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js' }}" data-client-key="{{ config('services.midtrans.client_key') }}"></script>
    @endif
</div>

@script
<script>
    // 9.3 · Buka Snap Midtrans; setelah selesai muat ulang supaya status pembayaran disinkronkan.
    $wire.on('bayar-snap', ({ token, url }) => {
        if (typeof window.snap?.pay !== 'function') return (location.href = url);
        const muatUlang = () => location.reload();
        window.snap.pay(token, { onSuccess: muatUlang, onPending: muatUlang, onError: muatUlang, onClose: muatUlang });
    });
</script>
@endscript
