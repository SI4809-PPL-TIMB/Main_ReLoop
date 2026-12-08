@php
    $kel = $profil?->kelurahan;
    $lokasi = $kel ? $kel->nama.', '.$kel->kecamatan->nama : 'Belum atur lokasi';

    // Tautan '#' = halamannya belum dibuat di Sprint 1.
    $grup = [
        'Jual beli' => [
            ['Barang saya', route('barang.index'), '<path d="m12 3 9 5-9 5-9-5z"/><path d="M3 8v9l9 5 9-5V8M12 13v9M7.5 5.5l9 5"/>'],
            ['Pesanan saya', '#', '<path d="M6 4h12v17l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>'],
        ],
        'Daur ulang' => [
            ['Riwayat setoran', '#', '<path d="M3 11a9 9 0 1 1 2.6 7.4M3 4v7h7"/><path d="M12 7v5l3 2"/>'],
            $user->isPengepul()
                ? ['Pengaturan mitra', route('mitra.pengaturan'), '<path d="M3 9 5 4h14l2 5M3 9h18v11H3zM9 20v-6h6v6"/>']
                : ['Jadi pengepul mitra', '#', '<path d="M3 9 5 4h14l2 5M3 9h18v11H3zM9 20v-6h6v6"/>'],
        ],
        'Akun' => [
            ['Laporan saya', route('laporan.index'), '<path d="M5 21V4h11l-1.5 4L16 12H5"/>'],
            ['Lokasi & alamat', route('lokasi', ['from' => 'profil']), '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>'],
            ['Notifikasi', route('notifikasi.index'), '<path d="M6 16V10a6 6 0 0 1 12 0v6l2 2H4zM10 21h4M12 2v2"/>'],
            ['Bantuan', '#', '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 4 2c-1 .6-1.5 1-1.5 2.5M12 17h.01"/>'],
            ['Syarat & privasi', '#', '<path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/>'],
        ],
    ];

    if (! $user->isAdmin()) {
        array_unshift($grup['Jual beli'], ['Streak harian', route('streak'), '<path d="M12 22c4.4 0 7-2.6 7-6.2 0-2.9-1.8-5.1-3.5-6.9.1 2.5-.9 3.1-1.8 3.4.3-3.7-1.4-6.6-4.1-8.3.3 3.1-.5 4.7-1.8 6.4C6.1 12.5 5 14 5 16c0 3.4 2.8 6 7 6Z"/>']);
    }

    // 8.1 · Menu khusus admin
    if ($user->isAdmin()) {
        $grup = ['Admin' => [
            ['Aturan streak', route('admin.streak.edit'), '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
            ['Kelola mitra pengepul', route('admin.mitra.index'), '<path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6z"/><path d="M9 12h6M12 9v6"/>'],
            ['Kelola badge', route('admin.badge.index'), '<circle cx="12" cy="9" r="6"/><path d="m9 14-2 7 5-3 5 3-2-7"/>'],
            ['Moderasi & sengketa', route('admin.moderasi.index'), '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>'],
        ]] + $grup;
    }
@endphp

@component('layouts.app', ['title' => 'ReLoop · Akun', 'nav' => 'user'])
    <x-top-bar title="Akun" :border="false" large />

    <div class="flex items-center gap-3 px-4 pt-1">
        @if ($user->avatarUrl())
            <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" class="size-16 shrink-0 rounded-full object-cover">
        @else
            <div class="flex size-16 shrink-0 items-center justify-center rounded-full bg-brand-100 text-lg font-bold uppercase text-brand-800" aria-label="Avatar inisial: {{ $user->initials() }}">
                {{ $user->initials() }}
            </div>
        @endif
        <div class="min-w-0 flex-1">
            <p class="truncate text-lg font-bold">{{ $user->name }}</p>
            <p class="truncate text-sm text-slate-500">{{ $lokasi }}</p>
        </div>
        <a href="{{ route('account.edit') }}" class="shrink-0 rounded-full border border-slate-200 px-4 py-2 text-sm font-semibold">Ubah profil</a>
    </div>

    <main class="space-y-5 px-4 pt-5">
        @if (session('sukses'))
            <div role="alert" class="rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm font-medium text-brand-800">{{ session('sukses') }}</div>
        @endif

        @if ($user->role !== 'admin' && $user->role !== 'pengepul')
        <section aria-label="Level dan pencapaian" class="rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-bold">Level {{ $achievement['level'] }}</h2>
                <span class="text-xs text-slate-500">{{ $achievement['progress'] }} dari {{ $achievement['goal'] }} aktivitas</span>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label="Progres level" aria-valuenow="{{ $achievement['progress'] }}" aria-valuemin="0" aria-valuemax="{{ $achievement['goal'] }}">
                <div class="h-full rounded-full bg-loop" style="width: {{ $achievement['progress'] / $achievement['goal'] * 100 }}%"></div>
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ $achievement['goal'] - $achievement['progress'] }} aktivitas lagi ke Level {{ $achievement['level'] + 1 }}</p>
            <div class="mt-4 grid grid-cols-2 divide-x divide-slate-100 border-t border-slate-100 pt-3 text-center">
                <a href="{{ route('streak') }}">
                    <p class="text-xl font-bold">{{ $achievement['streak'] }} hari</p>
                    <p class="text-xs text-slate-500">Streak</p>
                </a>
                <a href="{{ route('streak') }}">
                    <p class="text-xl font-bold">{{ $achievement['badgeCount'] }}</p>
                    <p class="text-xs text-slate-500">Badge</p>
                </a>
            </div>
            @php($didapat = array_filter($achievement['badges'], fn ($b) => $b[3] >= $b[2]))
            <div class="mt-3 border-t border-slate-100 pt-3">
                @if ($didapat)
                    <ul aria-label="Badge yang didapat" class="no-scrollbar flex gap-3 overflow-x-auto">
                        @foreach ($didapat as [$nama, $gambar])
                            <li class="w-16 shrink-0 text-center">
                                <img src="{{ asset('assets/illust/badges/'.$gambar.'.png') }}" alt="" width="48" height="48" class="mx-auto size-12 object-contain">
                                <p class="mt-1 text-[10px] font-semibold leading-tight">{{ $nama }}</p>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-center text-xs text-slate-500">Belum ada badge. Setoran pertamamu langsung membuka satu.</p>
                @endif
            </div>
        </section>
        @endif

        @foreach ($grup as $judul => $menu)
            <section>
                <h2 class="px-1 pb-2 text-xs font-medium text-slate-500">{{ $judul }}</h2>
                <ul class="divide-y divide-slate-100 rounded-2xl border border-slate-200">
                    @foreach ($menu as [$label, $href, $ikon])
                        <li>
                            <a href="{{ $href }}" class="flex items-center gap-3 px-4 py-3.5 text-sm font-medium">
                                <svg class="size-5 shrink-0" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $ikon !!}</svg>
                                <span class="flex-1">{{ $label }}</span>
                                @if ($label === 'Notifikasi' && ($unreadNotificationsCount ?? 0) > 0)
                                    <span data-testid="account-notification-badge" class="rounded-full bg-red-500 px-2 py-0.5 text-[11px] font-bold leading-none text-white">
                                        {{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}
                                    </span>
                                @endif
                                <svg class="size-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="m9 6 6 6-6 6"/></svg>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        <ul class="rounded-2xl border border-slate-200">
            <li>
                <button type="button" data-open="keluar" class="flex w-full items-center gap-3 px-4 py-3.5 text-left text-sm font-semibold text-red-500">
                    <svg class="size-5 shrink-0" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4H4v16h5M9 12h12M17 8l4 4-4 4"/></svg>
                    <span class="flex-1">Keluar</span>
                </button>
            </li>
        </ul>

        <p class="pb-2 text-center text-xs text-slate-400">Reloop v0.1.0</p>
    </main>

    <dialog id="keluar" class="m-auto w-[min(92vw,360px)] rounded-3xl p-0">
        <div class="p-6 text-center">
            <h2 class="text-lg font-bold">Keluar dari Reloop?</h2>
            <p class="mt-1 text-sm text-slate-500">Streak dan barangmu tetap aman. Masuk lagi kapan saja dengan emailmu.</p>
            <div class="mt-5 grid gap-2">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" data-loading-text="Keluar…" class="w-full rounded-full bg-red-500 py-3 font-semibold text-white">Ya, keluar</button>
                </form>
                <button type="button" data-close class="rounded-full border border-slate-300 py-3 font-semibold">Batal</button>
            </div>
        </div>
    </dialog>

    @push('scripts')
        <script>
            document.querySelectorAll('[data-open]').forEach((tombol) =>
                tombol.addEventListener('click', () => document.getElementById(tombol.dataset.open)?.showModal()));
            document.querySelectorAll('dialog').forEach((dialog) =>
                dialog.addEventListener('click', (e) => {
                    if (e.target === dialog || e.target.closest('[data-close]')) dialog.close();
                }));
        </script>
    @endpush
@endcomponent
