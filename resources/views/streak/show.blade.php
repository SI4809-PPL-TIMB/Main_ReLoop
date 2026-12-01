<x-app-layout nav="list">
    <x-slot name="title">Reloop · Streak harian</x-slot>
    <header class="sticky top-0 z-20 flex items-center gap-3 bg-white px-4 py-4">
        <a href="{{ route('beranda') }}" aria-label="Kembali ke beranda" class="grid size-10 place-items-center rounded-full border border-slate-200"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></a>
        <h1 class="text-xl font-bold">Streak harian</h1>
    </header>
    <main class="space-y-4 px-4 pb-6">
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-r from-loop-soft via-white to-white p-4">
            <div class="flex items-center gap-4">
                <img src="{{ asset('assets/illust/onboarding/streak-level.png') }}" alt="" class="size-20 shrink-0 object-contain" width="80" height="80">
                <div><p class="text-xs font-semibold uppercase tracking-wide text-loop-dark">Streak harian</p><p class="text-5xl font-bold leading-none">{{ $count }} <span class="text-lg font-semibold text-slate-500">hari</span></p></div>
            </div>
            @if (in_array($today->toDateString(), $activeDates, true))
                <p class="mt-3 text-sm text-brand-700">Aktivitas hari ini sudah tercatat. Pertahankan besok, ya!</p>
            @elseif ($count > 0)
                <p class="mt-3 text-sm text-slate-600">Belum ada aktivitas hari ini. Satu aktivitas sah sebelum 23.59 WIB menjaga streak-mu.</p>
            @else
                <p class="mt-3 text-sm text-slate-600">Mulai streak dengan satu aktivitas sah hari ini.</p>
            @endif
            <ol class="mt-4 grid grid-cols-7 gap-1.5 text-center text-[10px] font-medium text-slate-400">
                @foreach ($days as $day)
                    @php($active = in_array($day->toDateString(), $activeDates, true))
                    <li @class(['text-ink' => $day->isSameDay($today)])>
                        <span @class(['mb-1 grid aspect-square place-items-center rounded-lg', 'bg-ink text-white' => $active, 'border-2 border-dashed border-slate-400 bg-white' => ! $active && $day->isSameDay($today), 'bg-slate-100' => ! $active && ! $day->isSameDay($today)]) aria-label="{{ $day->format('d/m') }}: {{ $active ? 'aktif' : ($day->greaterThan($today) ? 'belum tiba' : 'belum aktif') }}">{{ $active ? '✓' : ($day->isSameDay($today) ? '?' : '') }}</span>
                        {{ $day->isSameDay($today) ? 'Hari ini' : ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'][$day->dayOfWeekIso - 1] }}
                    </li>
                @endforeach
            </ol>
            <div class="mt-4 grid grid-cols-2 gap-2"><a href="{{ route('barang.create') }}" class="rounded-full bg-ink py-3 text-center text-sm font-semibold text-white">Pasang barang</a><a href="{{ route('pengepul.index') }}" class="rounded-full border border-slate-300 bg-white py-3 text-center text-sm font-semibold">Setor sampah</a></div>
        </section>
        <section class="rounded-2xl border border-slate-200 p-4 text-sm">
            <h2 class="font-bold">Apa yang dihitung?</h2>
            <ul class="mt-2 divide-y divide-slate-100">
                @if ($rules->order_enabled)<li class="py-2">✓ &nbsp;Pesanan barang bekas selesai (beli atau jual)</li>@endif
                @if ($rules->listing_enabled)<li class="py-2">✓ &nbsp;Pasang barang baru</li>@endif
                <li class="py-2 text-slate-500">Setoran selesai · Segera tersedia</li>
                <li class="py-2 text-slate-400">– &nbsp;Login dan chat tidak dihitung</li>
            </ul>
            <p class="mt-2 rounded-lg bg-slate-50 p-3 text-xs text-slate-500">Maksimal satu hari aktif per hari. Jika satu hari terlewat, streak kembali ke nol. Hari berganti pukul 00.00 WIB.</p>
        </section>
    </main>
</x-app-layout>
