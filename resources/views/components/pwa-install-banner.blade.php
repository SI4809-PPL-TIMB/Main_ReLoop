@props(['hasNav' => false])

<aside
    id="pwa-install-banner"
    data-pwa-install-banner
    hidden
    role="region"
    aria-label="Pasang aplikasi ReLoop"
    class="pointer-events-none fixed inset-x-0 z-40 mx-auto w-full max-w-[420px] px-4 {{ $hasNav ? 'bottom-[calc(76px+env(safe-area-inset-bottom))]' : 'bottom-[max(16px,env(safe-area-inset-bottom))]' }}"
>
    <div class="pointer-events-auto flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
        <img
            src="/images/icons/icon-192x192.png"
            alt="Ikon ReLoop"
            width="40"
            height="40"
            class="size-10 shrink-0 rounded-xl"
        >
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-bold leading-tight text-ink">Pasang ReLoop</p>
            <p class="mt-0.5 truncate text-xs text-slate-500">Akses lebih cepat dari layar utama</p>
        </div>
        <button
            type="button"
            data-pwa-install-trigger
            aria-label="Pasang ReLoop"
            class="shrink-0 rounded-full bg-ink px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-ink/90 active:scale-[.98]"
        >
            Pasang
        </button>
        <button
            type="button"
            data-pwa-install-dismiss
            aria-label="Tutup banner pasang ReLoop"
            class="grid size-7 shrink-0 place-items-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-ink"
        >
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M18 6 6 18M6 6l12 12"/>
            </svg>
        </button>
    </div>
</aside>
