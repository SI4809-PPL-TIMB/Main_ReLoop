<x-app-layout title="Reloop · Kelola badge">
    <x-top-bar title="Badge" :back="route('account')">
        <x-slot name="actions">
            <a href="{{ route('admin.badge.create') }}" class="rounded-full bg-ink px-4 py-2 text-sm font-semibold text-white">Tambah</a>
        </x-slot>
    </x-top-bar>

    <main class="space-y-3 px-4 pb-28 pt-4">
        @if (session('sukses'))
            <p role="status" class="rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm font-medium text-brand-800">{{ session('sukses') }}</p>
        @endif

        <p class="text-sm text-slate-500">Badge diberikan otomatis saat pengguna memenuhi kriteria. Badge hanya penanda pencapaian, tidak bisa ditukar uang.</p>

        @forelse ($badges as $badge)
            <a href="{{ route('admin.badge.edit', $badge) }}" class="flex items-center gap-3 rounded-2xl border border-slate-200 p-4 hover:bg-slate-50">
                <img src="{{ asset('assets/illust/badges/'.$badge->image.'.png') }}" alt="" width="44" height="44" class="size-11 shrink-0 object-contain {{ $badge->is_active ? '' : 'grayscale opacity-50' }}">
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-semibold">{{ $badge->name }}</span>
                    <span class="block truncate text-xs text-slate-500">{{ \App\Models\Badge::METRICS[$badge->metric] ?? $badge->metric }} ≥ {{ $badge->target }} · {{ $badge->users_count }} penerima</span>
                </span>
                <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $badge->is_active ? 'bg-brand-50 text-brand-800' : 'bg-slate-100 text-slate-500' }}">{{ $badge->is_active ? 'Aktif' : 'Nonaktif' }}</span>
            </a>
        @empty
            <p class="rounded-2xl border border-dashed border-slate-300 px-6 py-10 text-center text-sm text-slate-500">Belum ada badge.</p>
        @endforelse
    </main>
    <x-admin-nav active="badge" />
</x-app-layout>
