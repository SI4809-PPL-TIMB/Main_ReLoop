@use('App\Notifications\AppNotification')

@php
    $groupDateLabel = function ($tgl) {
        if ($tgl->isToday()) {
            return 'Hari ini';
        }
        if ($tgl->isYesterday()) {
            return 'Kemarin';
        }
        if ($tgl->greaterThanOrEqualTo(now()->startOfWeek())) {
            return 'Minggu ini';
        }

        return $tgl->locale('id')->translatedFormat('j M Y');
    };

    $formatWaktu = fn ($tgl) => ($tgl->isToday() || $tgl->isYesterday())
        ? $tgl->format('H.i')
        : $tgl->locale('id')->translatedFormat('j M');

    $grouped = $notifications->getCollection()->groupBy(fn ($n) => $groupDateLabel($n->created_at));

    $tabs = [
        'semua'                                  => 'Semua',
        'transaksi'                              => 'Transaksi',
        'pesan'                                  => 'Pesan',
        AppNotification::CATEGORY_ORDER_SETOR    => 'Setor',
        'streak'                                 => 'Streak',
        AppNotification::CATEGORY_VERIFIKASI_MITRA => 'Mitra',
        AppNotification::CATEGORY_LAPORAN        => 'Laporan',
    ];

    $ikonKategori = fn (?string $cat) => match ($cat) {
        AppNotification::CATEGORY_TAWARAN => [
            'bg'   => 'bg-slate-200/80 text-slate-600',
            'icon' => '<path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1.5"/>',
        ],
        AppNotification::CATEGORY_PEMBAYARAN => [
            'bg'   => 'bg-slate-200/80 text-slate-600',
            'icon' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        ],
        AppNotification::CATEGORY_ORDER_SETOR => [
            'bg'   => 'bg-slate-200/80 text-slate-600',
            'icon' => '<path d="M4 12a8 8 0 0 1 14-5.3L20 9"/><path d="M20 4v5h-5"/><path d="M20 12a8 8 0 0 1-14 5.3L4 15"/><path d="M4 20v-5h5"/>',
        ],
        AppNotification::CATEGORY_VERIFIKASI_MITRA => [
            'bg'   => 'bg-slate-200/80 text-slate-600',
            'icon' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 4.5-5"/>',
        ],
        AppNotification::CATEGORY_LAPORAN => [
            'bg'   => 'bg-slate-200/80 text-slate-600',
            'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        ],
        default => [
            'bg'   => 'bg-slate-200/80 text-slate-600',
            'icon' => '<path d="m12 3 9 5-9 5-9-5z"/><path d="M3 8v9l9 5 9-5V8"/><path d="M12 13v9"/>',
        ],
    };

    $filterUrl = fn (?string $f, ?string $k) => route('notifikasi.index', array_filter([
        'filter'   => $f,
        'kategori' => $k,
    ]));
@endphp

<x-app-layout title="ReLoop · Notifikasi">
    <x-slot name="header">
        <header class="sticky top-0 z-20 bg-white">
            <div class="flex items-center gap-3 px-4 pb-3 pt-5">
                <a href="{{ $kembaliUrl }}" aria-label="Kembali"
                   class="grid size-10 shrink-0 place-items-center rounded-full border border-slate-200 text-ink transition hover:bg-slate-50">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m15 18-6-6 6-6"/>
                    </svg>
                </a>

                <h1 class="flex-1 truncate text-xl font-bold text-ink">Notifikasi</h1>

                <form method="POST" action="{{ route('notifikasi.baca_semua') }}" class="shrink-0">
                    @csrf
                    <button type="submit"
                            @disabled($unreadCount === 0)
                            class="text-sm font-semibold transition {{ $unreadCount > 0 ? 'text-brand-600 hover:text-brand-700' : 'cursor-default text-slate-300' }}">
                        Tandai semua dibaca
                    </button>
                </form>
            </div>

            {{-- Filter Chips --}}
            <nav aria-label="Filter notifikasi" class="no-scrollbar flex gap-2 overflow-x-auto px-4 pb-3 pt-1">
                @foreach ($tabs as $kode => $label)
                    @php
                        $isSemua = $kode === 'semua';
                        $aktif = $isSemua
                            ? ($kategori === null && $filter === null)
                            : ($kategori === $kode);
                    @endphp
                    <a href="{{ $filterUrl(null, $isSemua ? null : $kode) }}"
                       @if ($aktif) aria-current="page" @endif
                       class="shrink-0 rounded-full px-4 py-2 text-sm transition {{ $aktif ? 'bg-ink font-semibold text-white' : 'bg-slate-100 font-medium text-ink hover:bg-slate-200/70' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </nav>
        </header>
    </x-slot>

    <main class="pb-10">
        @if (session('sukses'))
            <div role="status" class="mx-4 mb-2 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-3 text-xs font-medium text-brand-800">
                {{ session('sukses') }}
            </div>
        @endif

        @forelse ($grouped as $tanggalLabel => $items)
            <section>
                <h2 class="px-4 pb-2 pt-3 text-xs font-medium text-slate-400">{{ $tanggalLabel }}</h2>
                <ul class="divide-y divide-slate-100/80">
                    @foreach ($items as $notif)
                        @php
                            $data = $notif->data ?? [];
                            $isUnread = $notif->unread();
                            $meta = $ikonKategori($data['category'] ?? null);
                            $judul = $data['title'] ?? 'Notifikasi baru';
                            $isi = $data['body'] ?? '';
                            $waktu = $formatWaktu($notif->created_at);
                        @endphp
                        <li>
                            <a href="{{ route('notifikasi.open', $notif->id) }}"
                               @class([
                                   'flex items-start gap-3 px-4 py-3.5 transition',
                                   'bg-loop-soft/75 hover:bg-loop-soft' => $isUnread,
                                   'bg-white hover:bg-slate-50' => ! $isUnread,
                               ])>
                                <span class="grid size-11 shrink-0 place-items-center rounded-full {{ $meta['bg'] }}" aria-hidden="true">
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        {!! $meta['icon'] !!}
                                    </svg>
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="text-[15px] font-bold leading-snug text-ink">{{ $judul }}</p>
                                        <span class="flex shrink-0 items-center gap-2 pt-0.5">
                                            <span class="text-xs tabular-nums text-slate-400">{{ $waktu }}</span>
                                            @if ($isUnread)
                                                <span class="size-2 shrink-0 rounded-full bg-loop" aria-label="Belum dibaca"></span>
                                            @endif
                                        </span>
                                    </div>

                                    @if ($isi !== '')
                                        <p class="mt-0.5 text-[13px] leading-snug text-slate-500">{{ $isi }}</p>
                                    @endif
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <div class="mx-4 mt-6 rounded-2xl border border-dashed border-slate-300 px-6 py-12 text-center">
                <div class="mx-auto grid size-14 place-items-center rounded-full bg-slate-100 text-slate-400" aria-hidden="true">
                    <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/>
                        <path d="M10 20a2 2 0 0 0 4 0"/>
                    </svg>
                </div>
                <p class="mt-3 font-bold text-ink">
                    {{ $filter || $kategori ? 'Tidak ada notifikasi di kategori ini' : 'Belum ada notifikasi' }}
                </p>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">
                    {{ $filter || $kategori
                        ? 'Coba pilih kategori lain atau lihat semua notifikasimu.'
                        : 'Perkembangan tawaran, pesanan, pembayaran, order setor, verifikasi mitra, dan laporan akan muncul di sini.' }}
                </p>
                @if ($filter || $kategori)
                    <a href="{{ route('notifikasi.index') }}" class="mt-4 inline-block rounded-full bg-ink px-5 py-2.5 text-xs font-semibold text-white">
                        Lihat semua notifikasi
                    </a>
                @endif
            </div>
        @endforelse

        @if ($notifications->hasPages())
            <div class="px-4 pt-4">
                {{ $notifications->links() }}
            </div>
        @endif
    </main>
</x-app-layout>
