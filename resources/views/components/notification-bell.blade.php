@props([
    'size' => 'md',
    'count' => null,
])

@php
    $unread = $count ?? ($unreadNotificationsCount ?? 0);
    $badgeText = $unread > 99 ? '99+' : (string) $unread;
    $dim = $size === 'sm' ? 'size-9' : 'size-10';
    $iconDim = $size === 'sm' ? 'size-[18px]' : 'size-5';
@endphp

<a href="{{ route('notifikasi.index') }}"
   aria-label="{{ $unread > 0 ? 'Notifikasi ('.$unread.' belum dibaca)' : 'Notifikasi' }}"
   title="Notifikasi"
   data-testid="notification-bell"
   {{ $attributes->class([
       'relative grid shrink-0 place-items-center rounded-full border border-slate-200 bg-white text-ink transition hover:bg-slate-50',
       $dim,
   ]) }}>
    <svg class="{{ $iconDim }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/>
        <path d="M10 20a2 2 0 0 0 4 0"/>
    </svg>
    @if ($unread > 0)
        <span data-testid="notification-badge"
              class="absolute -right-1 -top-1 flex min-w-[18px] items-center justify-center rounded-full bg-red-500 px-1 py-0.5 text-[10px] font-bold leading-none text-white ring-2 ring-white">
            {{ $badgeText }}
        </span>
    @endif
</a>

