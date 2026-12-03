@use('App\Notifications\AppNotification')

@php
    $groupDateLabel = fn ($tgl) => $tgl->isToday()
        ? 'Hari ini'
        : ($tgl->isYesterday() ? 'Kemarin' : $tgl->locale('id')->translatedFormat('j M Y'));

    $grouped = $notifications->getCollection()->groupBy(fn ($n) => $groupDateLabel($n->created_at));

    $metaKategori = fn (?string $cat) => match ($cat) {
        AppNotification::CATEGORY_TAWARAN => [
            'label' => 'Tawaran',
            'iconBg' => 'bg-amber-100 text-amber-700',
            'pill' => 'text-amber-700 ring-amber-200',
            'icon' => '<path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1.5"/>',
        ],
        AppNotification::CATEGORY_PEMBAYARAN => [
            'label' => 'Pembayaran',
            'iconBg' => 'bg-brand-100 text-brand-700',
            'pill' => 'text-brand-700 ring-brand-200',
            'icon' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        ],
        AppNotification::CATEGORY_ORDER_SETOR => [
            'label' => 'Order Setor',
            'iconBg' => 'bg-emerald-100 text-emerald-700',
            'pill' => 'text-emerald-700 ring-emerald-200',
            'icon' => '<path d="M4 12a8 8 0 0 1 14-5.3L20 9"/><path d="M20 4v5h-5"/><path d="M20 12a8 8 0 0 1-14 5.3L4 15"/><path d="M4 20v-5h5"/>',
        ],
        AppNotification::CATEGORY_VERIFIKASI_MITRA => [
            'label' => 'Verifikasi Mitra',
            'iconBg' => 'bg-sky-100 text-sky-700',
            'pill' => 'text-sky-700 ring-sky-200',
            'icon' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 4.5-5"/>',
        ],
        AppNotification::CATEGORY_LAPORAN => [
            'label' => 'Laporan',
            'iconBg' => 'bg-rose-50 text-rose-600',
            'pill' => 'text-rose-700 ring-rose-200',
            'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        ],
        default => [
            'label' => 'Pesanan',
            'iconBg' => 'bg-slate-100 text-slate-700',
            'pill' => 'text-slate-600 ring-slate-200',
            'icon' => '<path d="m12 3 9 5-9 5-9-5z"/><path d="M3 8v9l9 5 9-5V8"/><path d="M12 13v9"/>',
        ],
    };

    $filterUrl = fn (?string $f, ?string $k) => route('notifikasi.index', array_filter([
        'filter'   => $f,
        'kategori' => $k,
    ]));
@endphp

<x-app-layout title="ReLoop · Notifikasi" nav="home">
    <x-slot name="header">
        <header class="sticky top-0 z-20 border-b border-slate-200 bg-white">
            <div class="flex items-center gap-3 px-4 py-3.5">
                <a href="{{ $kembaliUrl }}" aria-label="Kembali"
                   class="grid size-10 shrink-0 place-items-center rounded-full border border-slate-200 text-ink transition hover:bg-slate-50">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m15 18-6-6 6-6"/>
                    </svg>
                </a>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h1 class="truncate text-xl font-bold text-ink">Notifikasi</h1>
                        @if ($unreadCount > 0)
                            <span data-testid="unread-pill" class="shrink-0 rounded-full bg-loop px-2 py-0.5 text-[11px] font-bold text-ink">
                                {{ $unreadCount }} baru
                            </span>
                        @endif
                    </div>
                </div>

                @if ($unreadCount > 0)
                    <form method="POST" action="{{ route('notifikasi.baca_semua') }}" class="shrink-0">
                        @csrf
                        <button type="submit"
                                class="rounded-full border border-slate-200 px-3 py-1.5 text-xs font-semibold text-ink transition hover:bg-slate-50">
                            Tandai semua
                        </button>
                    </form>
                @endif
            </div>

            {{-- Filter Chips --}}
            <nav aria-label="Filter notifikasi" class="no-scrollbar flex gap-2 overflow-x-auto px-4 pb-3">
                @php
                    $semuaAktif = $filter === null && $kategori === null;
                    $belumAktif = $filter === 'belum_dibaca';
                @endphp
                <a href="{{ $filterUrl(null, null) }}"
                   @if ($semuaAktif) aria-current="page" @endif
                   class="shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold {{ $semuaAktif ? 'border-ink bg-ink text-white' : 'border-slate-200 bg-white text-slate-600' }}">
                    Semua
                </a>

                <a href="{{ $filterUrl($belumAktif ? null : 'belum_dibaca', $kategori) }}"
                   @if ($belumAktif) aria-current="page" @endif
                   class="shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold {{ $belumAktif ? 'border-ink bg-ink text-white' : 'border-slate-200 bg-white text-slate-600' }}">
                    Belum dibaca
                    @if ($unreadCount > 0)
                        <span class="ml-1 {{ $belumAktif ? 'text-white/80' : 'text-slate-400' }}">{{ $unreadCount }}</span>
                    @endif
                </a>

                @foreach ($categories as $kode => $label)
                    @php
                        $aktif = $kategori === $kode;
                    @endphp
                    <a href="{{ $filterUrl($filter, $aktif ? null : $kode) }}"
                       @if ($aktif) aria-current="page" @endif
                       class="shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold {{ $aktif ? 'border-ink bg-ink text-white' : 'border-slate-200 bg-white text-slate-600' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </nav>
        </header>
    </x-slot>

    <main class="space-y-5 px-4 pt-4">
        @if (session('sukses'))
            <div role="status" class="rounded-2xl border border-brand-200 bg-brand-50 px-4 py-3 text-xs font-medium text-brand-800">
                {{ session('sukses') }}
            </div>
        @endif

        @forelse ($grouped as $tanggalLabel => $items)
            <section class="space-y-2.5">
                <h2 class="px-1 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ $tanggalLabel }}</h2>
                <ul class="space-y-2.5">
                    @foreach ($items as $notif)
                        @php
                            $data = $notif->data ?? [];
                            $isUnread = $notif->unread();
                            $meta = $metaKategori($data['category'] ?? null);
                            $judul = $data['title'] ?? 'Notifikasi baru';
                            $isi = $data['body'] ?? '';
                        @endphp
                        <li @class([
                            'rounded-2xl border p-3.5 transition',
                            'border-loop bg-loop-soft/60' => $isUnread,
                            'border-slate-200 bg-white' => ! $isUnread,
                        ])>
                            <div class="flex items-start gap-3">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $meta['iconBg'] }}" aria-hidden="true">
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                        {!! $meta['icon'] !!}
                                    </svg>
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <a href="{{ route('notifikasi.open', $notif->id) }}"
                                           @class([
                                               'text-sm leading-snug hover:underline',
                                               'font-bold text-ink' => $isUnread,
                                               'font-semibold text-slate-700' => ! $isUnread,
                                           ])>
                                            {{ $judul }}
                                        </a>
                                        @if ($isUnread)
                                            <span class="mt-1.5 size-2 shrink-0 rounded-full bg-loop-dark" aria-label="Belum dibaca"></span>
                                        @endif
                                    </div>

                                    @if ($isi !== '')
                                        <a href="{{ route('notifikasi.open', $notif->id) }}"
                                           class="mt-0.5 block text-xs leading-relaxed {{ $isUnread ? 'text-slate-600' : 'text-slate-500' }}">
                                            {{ $isi }}
                                        </a>
                                    @endif

                                    <div class="mt-2 flex items-center justify-between gap-2">
                                        <span class="inline-flex items-center gap-1.5 text-[11px] text-slate-400">
                                            <span class="rounded-full bg-white px-2 py-0.5 font-semibold ring-1 {{ $meta['pill'] }}">{{ $meta['label'] }}</span>
                                            <span>{{ $notif->created_at->locale('id')->diffForHumans() }}</span>
                                        </span>

                                        @if ($isUnread)
                                            <form method="POST" action="{{ route('notifikasi.baca', $notif->id) }}">
                                                @csrf
                                                <button type="submit" class="text-[11px] font-semibold text-loop-dark hover:underline">
                                                    Tandai dibaca
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 px-6 py-12 text-center">
                <div class="mx-auto grid size-14 place-items-center rounded-full bg-slate-100 text-slate-400" aria-hidden="true">
                    <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/>
                        <path d="M10 20a2 2 0 0 0 4 0"/>
                    </svg>
                </div>
                <p class="mt-3 font-bold text-ink">
                    {{ $filter || $kategori ? 'Tidak ada notifikasi di filter ini' : 'Belum ada notifikasi' }}
                </p>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">
                    {{ $filter || $kategori
                        ? 'Coba pilih filter lain atau lihat semua notifikasimu.'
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
            <div class="pt-2">
                {{ $notifications->links() }}
            </div>
        @endif
    </main>
</x-app-layout>
