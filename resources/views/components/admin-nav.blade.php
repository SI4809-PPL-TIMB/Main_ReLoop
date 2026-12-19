@props(['active' => null])

@php
    // Mengikuti components/bottom-nav.blade.php. Aktif = stroke hijau Reloop, label gelap.
    $tabs = [
        'dashboard' => ['label' => 'Dashboard', 'href' => route('admin.dashboard'), 'icon' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>'],
        'mitra' => ['label' => 'Mitra', 'href' => route('admin.mitra.index'), 'icon' => '<path d="M3 9l1.5-5h15L21 9"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M5 12v8h14v-8"/>'],
        'moderasi' => ['label' => 'Moderasi', 'href' => route('admin.moderasi.index'), 'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>'],
    ];
    if (Route::has('admin.badge.index')) {
        $tabs['badge'] = ['label' => 'Badge', 'href' => route('admin.badge.index'), 'icon' => '<circle cx="12" cy="9" r="6"/><path d="m9 14-2 7 5-3 5 3-2-7"/>'];
    }
    $tabs['streak'] = ['label' => 'Streak', 'href' => route('admin.streak.edit'), 'icon' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'];
    $n = count($tabs);
@endphp

<nav aria-label="Navigasi admin"
     {{ $attributes->merge(['class' => 'fixed inset-x-0 bottom-0 z-30 mx-auto w-full max-w-[420px] border-t border-slate-200 bg-white px-2 pt-2 pb-[max(12px,env(safe-area-inset-bottom))]']) }}>
    <ul class="grid {{ $n === 5 ? 'grid-cols-5' : 'grid-cols-4' }}">
        @foreach ($tabs as $key => $tab)
            @php($on = $active === $key)
            <li>
                <a href="{{ $tab['href'] }}" @if ($on) aria-current="page" @endif
                   class="flex flex-col items-center gap-1 text-[11px] leading-none {{ $on ? 'font-semibold text-ink' : 'font-medium text-slate-400' }}">
                    <span class="grid h-8 w-14 place-items-center">
                        <svg class="size-[22px]" viewBox="0 0 24 24" fill="none" stroke="{{ $on ? '#9be600' : 'currentColor' }}"
                             stroke-width="{{ $on ? 2 : 1.8 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $tab['icon'] !!}</svg>
                    </span>
                    {{ $tab['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
