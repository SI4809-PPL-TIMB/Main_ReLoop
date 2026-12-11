@php
    $filter = $stats['filter'];
    $pesanan = $stats['pesanan'];
    $setoran = $stats['setoran'];
    $pengguna = $stats['pengguna'];

    $rp = fn (int|float $nominal): string => 'Rp ' . number_format((float) $nominal, 0, ',', '.');
    $kg = fn (int|float $berat): string => rtrim(rtrim(number_format((float) $berat, 2, ',', '.'), '0'), ',') . ' kg';

    $exportParams = array_filter([
        'rentang' => $filter['rentang'] !== 'semua' ? $filter['rentang'] : null,
        'dari'    => $filter['rentang'] === 'kustom' ? $filter['dari'] : null,
        'sampai'  => $filter['rentang'] === 'kustom' ? $filter['sampai'] : null,
    ]);

    $exportUrl = fn (string $bagian = 'lengkap'): string => route('admin.dashboard.export', array_merge($exportParams, [
        'bagian' => $bagian,
    ]));

    $hasData = ($pesanan['total'] + $setoran['total']) > 0;
@endphp

@component('layouts.app', ['title' => 'ReLoop · Dashboard Admin'])
    <x-slot name="header">
        <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3.5">
            <a href="{{ route('account') }}" aria-label="Kembali"
               class="flex size-10 shrink-0 items-center justify-center rounded-full border border-slate-200 text-ink transition-colors hover:bg-slate-50">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M15 18l-6-6 6-6" />
                </svg>
            </a>
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-1.5">
                    <h1 class="truncate text-lg font-bold leading-tight text-ink">Dashboard Admin</h1>
                    <span class="shrink-0 rounded-full bg-loop-soft px-2 py-0.5 text-[10px] font-bold text-loop-dark ring-1 ring-inset ring-loop/60">Admin</span>
                </div>
                <p class="truncate text-xs text-slate-500">Statistik transaksi, komisi &amp; setoran</p>
            </div>
            <div class="flex shrink-0 items-center gap-1.5">
                <x-notification-bell size="sm" />
                <a href="{{ $exportUrl('lengkap') }}" download aria-label="Ekspor laporan CSV"
                   class="flex items-center gap-1.5 rounded-full bg-ink px-3.5 py-2 text-xs font-semibold text-white hover:bg-slate-800">
                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3v12m0 0-4-4m4 4 4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                    </svg>
                    CSV
                </a>
            </div>
        </header>
    </x-slot>

    <main class="space-y-4 px-4 pb-12 pt-4">
        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-3.5 text-xs font-medium text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Filter Rentang Tanggal --}}
        <section aria-label="Filter rentang tanggal" class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 text-xs font-semibold text-ink">
                    <svg class="size-4 text-loop-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" />
                    </svg>
                    <span>Rentang tanggal</span>
                </div>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">{{ $filter['label'] }}</span>
            </div>

            <nav aria-label="Preset rentang tanggal" class="no-scrollbar -mx-3.5 mt-2.5 flex gap-1.5 overflow-x-auto px-3.5">
                @foreach ($presets as $kode => $label)
                    @php
                        $aktif = $filter['rentang'] === $kode;
                    @endphp
                    <a href="{{ route('admin.dashboard', $kode === 'semua' ? [] : ['rentang' => $kode]) }}"
                       @if ($aktif) aria-current="page" @endif
                       class="shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold {{ $aktif ? 'border-ink bg-ink text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('admin.dashboard') }}" class="mt-3 grid grid-cols-2 gap-2">
                <label class="block">
                    <span class="text-[11px] font-medium text-slate-500">Dari tanggal</span>
                    <input type="date" name="dari" value="{{ old('dari', $filter['dari']) }}"
                           class="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-2 text-xs font-medium text-ink outline-none focus:border-ink focus:bg-white">
                </label>
                <label class="block">
                    <span class="text-[11px] font-medium text-slate-500">Sampai tanggal</span>
                    <input type="date" name="sampai" value="{{ old('sampai', $filter['sampai']) }}"
                           class="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-2 text-xs font-medium text-ink outline-none focus:border-ink focus:bg-white">
                </label>
                <div class="col-span-2 flex gap-2 pt-1">
                    <button type="submit" data-loading-text="Memuat…" class="flex-1 rounded-full bg-ink py-2 text-xs font-semibold text-white hover:bg-slate-800">
                        Terapkan filter
                    </button>
                    @if ($filter['is_filtered'])
                        <a href="{{ route('admin.dashboard') }}" class="rounded-full border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Hero Ringkasan Finansial Platform --}}
        <section aria-label="Ringkasan transaksi dan komisi"
                 class="relative overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-br from-loop-soft via-white to-white p-4 shadow-card">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <img src="{{ asset('assets/reloop-wordmark-dark.svg') }}" alt="Reloop" class="h-3.5 w-fit">
                    <p class="mt-3 text-xs font-medium text-slate-500">Nilai transaksi berhasil (GMV)</p>
                    <p class="mt-0.5 text-[26px] font-extrabold leading-tight tracking-tight text-ink">{{ $rp($pesanan['nilai_transaksi']) }}</p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $pesanan['total_dibayar'] }} pesanan dibayar · {{ $rp($pesanan['nilai_transaksi_selesai']) }} selesai
                    </p>
                </div>
                <img src="{{ asset('assets/illust/coin-stack-poin.png') }}" alt="" width="72" height="72"
                     class="size-[72px] shrink-0 object-contain drop-shadow-sm">
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2.5 border-t border-slate-200/70 pt-3.5">
                <div class="rounded-xl bg-white/90 p-2.5 ring-1 ring-inset ring-slate-200/80">
                    <p class="text-[11px] font-medium text-slate-500">Komisi platform ({{ $pesanan['tarif_komisi_persen'] }}%)</p>
                    <p class="mt-0.5 text-base font-extrabold text-brand-700">{{ $rp($pesanan['komisi_total']) }}</p>
                    <p class="mt-0.5 text-[10px] text-slate-500">
                        {{ $rp($pesanan['komisi_terealisasi']) }} cair · {{ $rp($pesanan['komisi_escrow']) }} escrow
                    </p>
                </div>
                <div class="rounded-xl bg-white/90 p-2.5 ring-1 ring-inset ring-slate-200/80">
                    <p class="text-[11px] font-medium text-slate-500">Nilai setoran (0% komisi)</p>
                    <p class="mt-0.5 text-base font-extrabold text-ink">{{ $rp($setoran['total_nilai_dibayarkan']) }}</p>
                    <p class="mt-0.5 text-[10px] text-slate-500">{{ $kg($setoran['total_berat_aktual']) }} daur ulang terkumpul</p>
                </div>
            </div>
        </section>

        {{-- Ringkasan 3 Kolom --}}
        <section aria-label="Ringkasan jumlah utama" class="grid grid-cols-3 gap-2.5">
            <div class="rounded-2xl border border-slate-200 bg-white p-3">
                <p class="text-[11px] font-medium text-slate-500">Total pesanan</p>
                <p class="mt-1 text-2xl font-extrabold leading-none text-ink">{{ $pesanan['total'] }}</p>
                <p class="mt-1 text-[11px] font-medium text-brand-700">{{ $pesanan['total_selesai'] }} selesai</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-3">
                <p class="text-[11px] font-medium text-slate-500">Total setoran</p>
                <p class="mt-1 text-2xl font-extrabold leading-none text-ink">{{ $setoran['total'] }}</p>
                <p class="mt-1 text-[11px] font-medium text-loop-dark">{{ $setoran['total_selesai'] }} selesai</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-3">
                <p class="text-[11px] font-medium text-slate-500">{{ $filter['is_filtered'] ? 'Pengguna baru' : 'Pengguna' }}</p>
                <p class="mt-1 text-2xl font-extrabold leading-none text-ink">{{ $pengguna['total'] }}</p>
                <p class="mt-1 text-[11px] text-slate-500">
                    @if ($filter['is_filtered'])
                        Total {{ $pengguna['total_keseluruhan'] }}
                    @else
                        {{ $pengguna['mitra']['terverifikasi'] }} mitra aktif
                    @endif
                </p>
            </div>
        </section>

        @if (! $hasData)
            <section class="rounded-2xl border border-dashed border-slate-300 px-6 py-8 text-center">
                <img src="{{ asset('assets/illust/coin-poin.png') }}" alt="" width="56" height="56" class="mx-auto size-14 object-contain opacity-75">
                <p class="mt-3 text-sm font-bold text-ink">Belum ada transaksi atau setoran pada rentang ini</p>
                <p class="mt-1 text-xs text-slate-500">Perluas rentang tanggal atau pilih "Semua" untuk melihat data keseluruhan platform.</p>
                @if ($filter['is_filtered'])
                    <a href="{{ route('admin.dashboard') }}" class="mt-4 inline-block rounded-full bg-ink px-5 py-2 text-xs font-semibold text-white">
                        Tampilkan semua waktu
                    </a>
                @endif
            </section>
        @endif

        {{-- Statistik Pesanan Barang Bekas per Status --}}
        <section aria-label="Statistik pesanan per status" class="rounded-2xl border border-slate-200 bg-white p-4">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold text-ink">Pesanan Barang Bekas</h2>
                    <p class="text-xs text-slate-500">Distribusi {{ $pesanan['total'] }} pesanan berdasarkan status</p>
                </div>
                <img src="{{ asset('assets/illust/promo-jual.png') }}" alt="" width="44" height="44" class="size-11 shrink-0 object-contain">
            </div>

            <div class="mt-3 flex h-2.5 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                @foreach ($pesanan['per_status'] as $item)
                    @if ($item['persen'] > 0)
                        <div class="{{ $item['bar'] }}" style="width: {{ $item['persen'] }}%"></div>
                    @endif
                @endforeach
            </div>

            <ul class="mt-3.5 divide-y divide-slate-100 text-sm">
                @foreach ($pesanan['per_status'] as $kode => $item)
                    <li class="flex items-center justify-between gap-2 py-2.5">
                        <span class="flex items-center gap-2 font-medium text-slate-700">
                            <i class="size-2.5 shrink-0 rounded-full {{ $item['dot'] }}" aria-hidden="true"></i>
                            {{ $item['label'] }}
                        </span>
                        <span class="text-right">
                            <strong class="font-bold {{ $kode === \App\Models\Order::STATUS_SELESAI ? 'text-brand-700' : ($kode === \App\Models\Order::STATUS_DIBATALKAN ? 'text-slate-500' : 'text-ink') }}">
                                {{ $item['jumlah'] }}
                            </strong>
                            <span class="ml-1.5 text-xs {{ $kode === \App\Models\Order::STATUS_DIBATALKAN ? 'text-slate-400' : 'text-slate-500' }}">
                                {{ $rp($item['nilai']) }}
                            </span>
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Statistik Setoran Daur Ulang per Status --}}
        <section aria-label="Statistik setoran per status" class="rounded-2xl border border-slate-200 bg-white p-4">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold text-ink">Setoran Daur Ulang</h2>
                    <p class="text-xs text-slate-500">Distribusi {{ $setoran['total'] }} setoran ke mitra pengepul</p>
                </div>
                <img src="{{ asset('assets/illust/promo-daur.png') }}" alt="" width="44" height="44" class="size-11 shrink-0 object-contain">
            </div>

            <div class="mt-3 flex h-2.5 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                @foreach ($setoran['per_status'] as $item)
                    @if ($item['persen'] > 0)
                        <div class="{{ $item['bar'] }}" style="width: {{ $item['persen'] }}%"></div>
                    @endif
                @endforeach
            </div>

            <ul class="mt-3.5 divide-y divide-slate-100 text-sm">
                @foreach ($setoran['per_status'] as $kode => $item)
                    @php
                        $isDitimbangAtauSelesai = in_array($kode, [\App\Models\OrderSetor::STATUS_DITIMBANG, \App\Models\OrderSetor::STATUS_SELESAI], true);
                        $isAktifAwal = in_array($kode, [\App\Models\OrderSetor::STATUS_MENUNGGU, \App\Models\OrderSetor::STATUS_DITERIMA], true);
                    @endphp
                    <li class="flex items-center justify-between gap-2 py-2.5">
                        <span class="flex items-center gap-2 font-medium text-slate-700">
                            <i class="size-2.5 shrink-0 rounded-full {{ $item['dot'] }}" aria-hidden="true"></i>
                            {{ $item['label'] }}
                        </span>
                        <span class="text-right">
                            <strong class="font-bold {{ $kode === \App\Models\OrderSetor::STATUS_SELESAI ? 'text-brand-700' : (in_array($kode, [\App\Models\OrderSetor::STATUS_DIBATALKAN, \App\Models\OrderSetor::STATUS_DITOLAK], true) ? 'text-slate-500' : 'text-ink') }}">
                                {{ $item['jumlah'] }}
                            </strong>
                            @if ($isDitimbangAtauSelesai && $item['jumlah'] > 0)
                                <span class="ml-1.5 text-xs text-slate-500">{{ $kg($item['berat_aktual']) }} · {{ $rp($item['nilai_aktual']) }}</span>
                            @elseif ($isAktifAwal && $item['jumlah'] > 0)
                                <span class="ml-1.5 text-xs text-slate-500">Est. {{ $kg($item['berat_estimasi']) }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Statistik Pengguna & Mitra --}}
        <section aria-label="Statistik pengguna platform" class="rounded-2xl border border-slate-200 bg-white p-4">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold text-ink">Pengguna &amp; Mitra</h2>
                    <p class="text-xs text-slate-500">
                        @if ($filter['is_filtered'])
                            {{ $pengguna['total'] }} pengguna baru di periode ini · {{ $pengguna['total_keseluruhan'] }} total platform
                        @else
                            Total {{ $pengguna['total_keseluruhan'] }} akun terdaftar ({{ $pengguna['keseluruhan']['aktif'] }} aktif, {{ $pengguna['keseluruhan']['nonaktif'] }} nonaktif)
                        @endif
                    </p>
                </div>
                <img src="{{ asset('assets/illust/auth/account-ready.png') }}" alt="" width="44" height="44" class="size-11 shrink-0 object-contain">
            </div>

            <div class="mt-3.5 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-xl font-extrabold text-ink">{{ $pengguna['per_peran'][\App\Models\User::PENGGUNA] }}</p>
                    <p class="mt-0.5 text-[11px] font-medium text-slate-500">Pengguna</p>
                </div>
                <div class="rounded-xl bg-loop-soft p-3">
                    <p class="text-xl font-extrabold text-loop-dark">{{ $pengguna['per_peran'][\App\Models\User::PENGEPUL] }}</p>
                    <p class="mt-0.5 text-[11px] font-medium text-loop-dark">Pengepul</p>
                </div>
                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-xl font-extrabold text-ink">{{ $pengguna['per_peran'][\App\Models\User::ADMIN] }}</p>
                    <p class="mt-0.5 text-[11px] font-medium text-slate-500">Admin</p>
                </div>
            </div>

            <div class="mt-3 flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50/70 px-3.5 py-2.5 text-xs">
                <span class="text-slate-600">
                    Mitra terverifikasi: <strong class="text-brand-700">{{ $pengguna['mitra']['terverifikasi'] }}</strong>
                    · Menunggu: <strong class="text-amber-700">{{ $pengguna['mitra']['menunggu'] }}</strong>
                </span>
                <a href="{{ route('admin.mitra.index') }}" class="font-semibold text-ink underline underline-offset-2">Kelola</a>
            </div>
        </section>

        {{-- Ekspor Laporan CSV --}}
        <section aria-label="Ekspor laporan CSV" class="rounded-2xl border border-slate-200 bg-[#f7f8f5] p-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-ink">Ekspor Laporan CSV</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Unduh data sesuai filter <strong class="text-ink">{{ $filter['label'] }}</strong> dalam format CSV.</p>
                </div>
                <span class="rounded-full bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 ring-1 ring-slate-200">.CSV</span>
            </div>
            <div class="mt-3 grid grid-cols-3 gap-2">
                <a href="{{ $exportUrl('lengkap') }}" download
                   class="rounded-full bg-ink py-2.5 text-center text-xs font-semibold text-white hover:bg-slate-800">
                    Lengkap
                </a>
                <a href="{{ $exportUrl('pesanan') }}" download
                   class="rounded-full border border-slate-200 bg-white py-2.5 text-center text-xs font-semibold text-ink hover:bg-slate-50">
                    Pesanan
                </a>
                <a href="{{ $exportUrl('setoran') }}" download
                   class="rounded-full border border-slate-200 bg-white py-2.5 text-center text-xs font-semibold text-ink hover:bg-slate-50">
                    Setoran
                </a>
            </div>
        </section>

        {{-- Aktivitas Terbaru dalam Periode --}}
        @if ($terbaru['pesanan']->isNotEmpty() || $terbaru['setoran']->isNotEmpty())
            <section aria-label="Aktivitas terbaru" class="rounded-2xl border border-slate-200 bg-white p-4">
                <h2 class="text-base font-bold text-ink">Aktivitas Terbaru</h2>
                <p class="text-xs text-slate-500">Transaksi &amp; setoran terakhir pada periode aktif</p>

                @if ($terbaru['pesanan']->isNotEmpty())
                    <p class="mt-3 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Pesanan</p>
                    <ul class="mt-1.5 divide-y divide-slate-100 text-xs">
                        @foreach ($terbaru['pesanan'] as $order)
                            <li class="flex items-center justify-between gap-2 py-2">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold text-ink">{{ $order->listing?->title ?? $order->order_number }}</p>
                                    <p class="truncate text-[11px] text-slate-500">#{{ $order->order_number }} · {{ $order->buyer?->name ?? '-' }}</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="font-bold text-ink">{{ $rp($order->agreed_price) }}</p>
                                    <p class="text-[10px] text-slate-500">{{ \App\Services\AdminDashboardService::ORDER_STATUS_META[$order->status]['label'] ?? $order->status }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($terbaru['setoran']->isNotEmpty())
                    <p class="mt-3 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Setoran Daur Ulang</p>
                    <ul class="mt-1.5 divide-y divide-slate-100 text-xs">
                        @foreach ($terbaru['setoran'] as $setor)
                            <li class="flex items-center justify-between gap-2 py-2">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold text-ink">{{ $setor->category?->name ?? 'Daur ulang' }} · {{ $setor->mitra?->nama_usaha ?? '-' }}</p>
                                    <p class="truncate text-[11px] text-slate-500">#{{ $setor->order_number }} · {{ $setor->user?->name ?? '-' }}</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="font-bold text-ink">{{ $setor->total_aktual ? $rp($setor->total_aktual) : $kg($setor->perkiraan_berat) }}</p>
                                    <p class="text-[10px] text-slate-500">{{ $setor->statusLabel() }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        {{-- Navigasi Cepat Admin --}}
        <section aria-label="Panel admin lainnya">
            <h2 class="px-1 pb-2 text-xs font-medium text-slate-500">Panel Admin Lainnya</h2>
            <div class="grid grid-cols-2 gap-2">
                <a href="{{ route('admin.mitra.index') }}" class="flex items-center gap-2.5 rounded-2xl border border-slate-200 p-3 text-xs font-semibold text-ink hover:bg-slate-50">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-loop-soft text-loop-dark">
                        <x-category-icon name="recycle" class="size-4" />
                    </span>
                    <span class="truncate">Mitra Pengepul</span>
                </a>
                <a href="{{ route('admin.moderasi.index') }}" class="flex items-center gap-2.5 rounded-2xl border border-slate-200 p-3 text-xs font-semibold text-ink hover:bg-slate-50">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-red-50 text-red-600">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                    </span>
                    <span class="truncate">Moderasi</span>
                </a>
                @if (Route::has('admin.badge.index'))
                    <a href="{{ route('admin.badge.index') }}" class="flex items-center gap-2.5 rounded-2xl border border-slate-200 p-3 text-xs font-semibold text-ink hover:bg-slate-50">
                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-amber-50 text-amber-700">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="9" r="6"/><path d="m9 14-2 7 5-3 5 3-2-7"/></svg>
                        </span>
                        <span class="truncate">Kelola Badge</span>
                    </a>
                @endif
                <a href="{{ route('admin.streak.edit') }}" class="flex items-center gap-2.5 rounded-2xl border border-slate-200 p-3 text-xs font-semibold text-ink hover:bg-slate-50">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-700">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    </span>
                    <span class="truncate">Aturan Streak</span>
                </a>
            </div>
        </section>
    </main>
@endcomponent

