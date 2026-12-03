@php
    $rupiah = fn ($n) => 'Rp '.number_format((int) round((float) $n), 0, ',', '.');
    $formatKg = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',').' kg';
    $gambarMitra = $mitra->gambar();
    $kel = $mitra->kelurahan;
    $lokasiMitra = $kel ? $kel->nama.', '.$kel->kecamatan->nama : $mitra->alamat;

    $statusBadge = fn (string $s) => match ($s) {
        \App\Models\OrderSetor::STATUS_MENUNGGU  => ['Menunggu konfirmasi', 'bg-amber-50 text-amber-800 ring-amber-200'],
        \App\Models\OrderSetor::STATUS_DITERIMA  => ['Diterima', 'bg-loop-soft text-loop-dark ring-loop'],
        \App\Models\OrderSetor::STATUS_DITIMBANG => ['Ditimbang & Dibayar', 'bg-brand-50 text-brand-700 ring-brand-200'],
        \App\Models\OrderSetor::STATUS_SELESAI   => ['Selesai', 'bg-slate-100 text-slate-700 ring-slate-200'],
        \App\Models\OrderSetor::STATUS_DITOLAK   => ['Ditolak', 'bg-red-50 text-red-700 ring-red-200'],
        default                                  => ['Dibatalkan', 'bg-slate-100 text-slate-500 ring-slate-200'],
    };

    $tabStatus = [
        ['semua', 'Semua', $ringkasan['semua']],
        ['menunggu', 'Menunggu', $ringkasan['menunggu']],
        ['diterima', 'Diterima', $ringkasan['diterima']],
        ['ditimbang', 'Ditimbang', $ringkasan['ditimbang']],
        ['selesai', 'Selesai', $ringkasan['selesai']],
        ['ditolak', 'Ditolak', $ringkasan['ditolak']],
    ];
@endphp

<div class="pb-12">
    {{-- Header Dashboard Pengepul --}}
    <header class="sticky top-0 z-20 flex items-center gap-2.5 border-b border-slate-200 bg-white px-4 py-3.5">
        <a href="{{ route('aktivitas') }}" aria-label="Kembali ke Aktivitas"
           class="grid size-9 shrink-0 place-items-center rounded-full border border-slate-200 text-ink transition hover:bg-slate-50">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 18-6-6 6-6"/>
            </svg>
        </a>

        @if ($gambarMitra)
            <img src="{{ asset('assets/illust/collectors/'.$gambarMitra.'.png') }}" alt="{{ $mitra->nama_usaha }}"
                 class="size-9 shrink-0 rounded-xl border border-slate-200 bg-[#fbfdfa] p-1 object-contain">
        @else
            <span class="grid size-9 shrink-0 place-items-center rounded-xl border border-slate-200 bg-loop-soft text-sm font-bold text-loop-dark" aria-hidden="true">♻</span>
        @endif

        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-1.5">
                <h1 class="truncate text-base font-bold leading-tight text-ink">Order Setor Masuk</h1>
                <span class="shrink-0 rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-bold text-brand-700 ring-1 ring-inset ring-brand-200">Mitra</span>
            </div>
            <p class="truncate text-xs text-slate-500">{{ $mitra->nama_usaha }} · {{ $lokasiMitra }}</p>
        </div>

        <x-notification-bell size="sm" />

        <a href="{{ route('mitra.pengaturan') }}" aria-label="Pengaturan Mitra" title="Pengaturan Mitra"
           class="grid size-9 shrink-0 place-items-center rounded-full border border-slate-200 text-ink transition hover:bg-slate-50">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="3"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l-.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
            </svg>
        </a>
    </header>

    <main class="space-y-4 px-4 pt-4">
        @if (session('status'))
            <div role="status" class="rounded-2xl border border-brand-200 bg-brand-50 p-3.5 text-xs font-medium text-brand-800">
                {{ session('status') }}
            </div>
        @endif

        {{-- Ringkasan Antrean --}}
        <section aria-label="Ringkasan order setor" class="grid grid-cols-3 gap-2">
            <button type="button" wire:click="pilihStatus('menunggu')"
                    class="rounded-2xl border border-amber-200 bg-amber-50 p-3 text-left transition hover:brightness-95">
                <p class="truncate text-[11px] font-semibold text-amber-800">Konfirmasi</p>
                <p class="mt-1 text-2xl font-extrabold leading-none text-amber-900">{{ $ringkasan['menunggu'] }}</p>
                <p class="mt-1 truncate text-[11px] text-amber-700">Order baru</p>
            </button>
            <button type="button" wire:click="pilihStatus('diproses')"
                    class="rounded-2xl border border-loop bg-loop-soft p-3 text-left transition hover:brightness-95">
                <p class="truncate text-[11px] font-semibold text-loop-dark">Diproses</p>
                <p class="mt-1 text-2xl font-extrabold leading-none text-ink">{{ $ringkasan['diproses'] }}</p>
                <p class="mt-1 truncate text-[11px] text-slate-600">Jemput &amp; timbang</p>
            </button>
            <button type="button" wire:click="pilihStatus('selesai')"
                    class="rounded-2xl border border-slate-200 bg-slate-50 p-3 text-left transition hover:bg-slate-100">
                <p class="truncate text-[11px] font-semibold text-slate-500">Selesai</p>
                <p class="mt-1 text-2xl font-extrabold leading-none text-ink">{{ $ringkasan['selesai'] }}</p>
                <p class="mt-1 truncate text-[11px] text-slate-500">{{ $formatKg($ringkasan['kg_selesai']) }}</p>
            </button>
        </section>

        {{-- Pencarian --}}
        <label class="flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 focus-within:border-ink">
            <svg class="size-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
            </svg>
            <input type="search" wire:model.live.debounce.250ms="cari"
                   placeholder="Cari nomor order, penyetor, atau sampah"
                   class="w-full min-w-0 bg-transparent py-2.5 text-sm outline-none placeholder:text-slate-400">
        </label>

        {{-- Filter Status --}}
        <nav aria-label="Filter status order" class="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4">
            @foreach ($tabStatus as [$val, $label, $jumlah])
                @php
                    $aktif = $status === $val;
                @endphp
                <button type="button" wire:key="tab-{{ $val }}" wire:click="pilihStatus('{{ $val }}')"
                        class="shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $aktif ? 'border-ink bg-ink text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
                    {{ $label }} <span class="ml-1 {{ $aktif ? 'opacity-75' : ($val === 'menunggu' && $jumlah > 0 ? 'text-amber-600' : 'text-slate-400') }}">{{ $jumlah }}</span>
                </button>
            @endforeach
        </nav>

        {{-- Filter Metode --}}
        <div class="flex items-center justify-between gap-2">
            <p class="text-xs font-medium text-slate-500">
                Menampilkan {{ $orders->count() }} order setor
            </p>
            <div class="inline-flex rounded-full border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-semibold">
                @foreach (['semua' => 'Semua', 'jemput' => 'Jemput', 'antar' => 'Antar'] as $val => $label)
                    <button type="button" wire:click="pilihMetode('{{ $val }}')"
                            class="rounded-full px-2.5 py-1 transition {{ $metode === $val ? 'bg-white text-ink shadow-sm' : 'text-slate-500 hover:text-ink' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Daftar Order Setor --}}
        @if ($ringkasan['semua'] === 0)
            <div class="rounded-2xl border border-dashed border-slate-200 px-6 py-12 text-center">
                <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-loop-soft text-2xl" aria-hidden="true">♻️</div>
                <p class="mt-3 text-base font-bold text-ink">Belum ada order setor masuk</p>
                <p class="mt-1 text-xs text-slate-500">Order setoran dari pengguna di area layananmu akan muncul otomatis di sini.</p>
                <a href="{{ route('mitra.pengaturan') }}"
                   class="mt-4 inline-block rounded-full bg-ink px-5 py-2.5 text-xs font-semibold text-white">
                    Cek Pengaturan Mitra
                </a>
            </div>
        @elseif ($orders->isEmpty())
            <div class="rounded-2xl border border-dashed border-slate-200 px-6 py-10 text-center">
                <p class="text-sm font-bold text-ink">Tidak ada order yang cocok</p>
                <p class="mt-1 text-xs text-slate-500">Coba ubah filter status, metode, atau kata kunci pencarian.</p>
                <button type="button" wire:click="resetFilter"
                        class="mt-4 rounded-full border border-slate-300 px-4 py-2 text-xs font-semibold text-ink hover:bg-slate-50">
                    Tampilkan Semua Order
                </button>
            </div>
        @else
            <div class="space-y-3" wire:loading.class="opacity-60">
                @foreach ($orders as $order)
                    @php
                        [$badgeLabel, $badgeClass] = $statusBadge($order->status);
                        $cat = $order->category;
                        $slug = $cat?->slug;
                        $hasImg = $slug && file_exists(public_path('assets/illust/categories/'.$slug.'.png'));
                        $isMenunggu = $order->isMenunggu();
                        $isAktual = $order->berat_aktual !== null && $order->total_aktual !== null;
                    @endphp
                    <article wire:key="order-{{ $order->id }}"
                             class="rounded-2xl border p-4 transition hover:border-ink/40 {{ $isMenunggu ? 'border-amber-200 bg-white shadow-sm' : 'border-slate-200 bg-white' }}">
                        <a href="{{ route('mitra.order-setor.show', $order->order_number) }}" class="block">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate font-mono text-xs font-bold text-slate-500">#{{ $order->order_number }}</span>
                                <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $badgeClass }}">
                                    {{ $badgeLabel }}
                                </span>
                            </div>

                            <div class="mt-3 flex items-start gap-3">
                                @if ($hasImg)
                                    <img src="{{ asset('assets/illust/categories/'.$slug.'.png') }}" alt="{{ $cat?->name }}"
                                         class="size-11 shrink-0 rounded-xl border border-slate-100 bg-slate-50 p-1 object-contain">
                                @else
                                    <span class="grid size-11 shrink-0 place-items-center rounded-xl border border-slate-100 bg-loop-soft text-lg" aria-hidden="true">♻️</span>
                                @endif

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <h2 class="truncate text-sm font-bold text-ink">
                                            {{ $cat?->name ?? 'Daur Ulang' }} ·
                                            @if ($isAktual)
                                                {{ $formatKg($order->berat_aktual) }} aktual
                                            @else
                                                ~{{ $formatKg($order->perkiraan_berat) }}
                                            @endif
                                        </h2>
                                        <span class="shrink-0 text-sm font-bold {{ $order->status === \App\Models\OrderSetor::STATUS_DITOLAK ? 'text-slate-400 line-through' : 'text-brand-700' }}">
                                            {{ $rupiah($isAktual ? $order->total_aktual : $order->total_estimasi) }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        Harga terkunci {{ $rupiah($order->harga_per_kg) }}/kg · {{ $isAktual ? 'Nilai bayar final' : 'Estimasi' }}
                                    </p>
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 font-semibold {{ $order->isJemput() ? 'bg-loop-soft text-loop-dark' : 'bg-slate-100 text-slate-700' }}">
                                            {{ $order->metodeLabel() }}
                                        </span>
                                        <span class="text-slate-400">·</span>
                                        <span class="truncate font-medium text-slate-600">{{ $order->user?->name ?? 'Penyetor' }}</span>
                                    </div>
                                </div>
                            </div>

                            @if ($order->status === \App\Models\OrderSetor::STATUS_DITOLAK && $order->cancel_reason)
                                <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-xs text-red-700">
                                    <span class="font-semibold">Alasan:</span> {{ $order->cancel_reason }}
                                </p>
                            @elseif ($order->jadwalJemputLabel() && $order->status === \App\Models\OrderSetor::STATUS_DITERIMA)
                                <div class="mt-3 flex items-center justify-between gap-2 rounded-xl bg-brand-50/70 px-3 py-2 text-xs text-brand-800">
                                    <span class="truncate font-medium">Jadwal jemput: {{ $order->jadwalJemputLabel() }}</span>
                                    <span class="shrink-0 font-bold text-ink">Timbang ›</span>
                                </div>
                            @else
                                <div class="mt-3 flex items-center justify-between gap-2 rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                    <span class="truncate">
                                        {{ $order->isJemput() ? ($order->alamat_jemput ?: 'Lokasi sesuai profil penyetor') : 'Diantar ke lapak pengepul' }}
                                    </span>
                                    <span class="shrink-0 text-[11px] text-slate-400">{{ $order->created_at->diffForHumans() }}</span>
                                </div>
                            @endif
                        </a>

                        @if ($isMenunggu)
                            <div class="mt-3 flex gap-2 border-t border-slate-100 pt-3">
                                <a href="{{ route('mitra.order-setor.show', ['orderNumber' => $order->order_number, 'aksi' => 'tolak']) }}"
                                   class="flex-1 rounded-full border border-red-200 py-2 text-center text-xs font-semibold text-red-600 transition hover:bg-red-50">
                                    Tolak
                                </a>
                                <a href="{{ route('mitra.order-setor.show', ['orderNumber' => $order->order_number, 'aksi' => 'terima']) }}"
                                   class="flex-[1.5] rounded-full bg-ink py-2 text-center text-xs font-semibold text-white transition hover:bg-ink/90">
                                    Terima Order
                                </a>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </main>
</div>
