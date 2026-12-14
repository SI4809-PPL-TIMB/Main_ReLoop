@php
    $baru = ! $badge->exists;
    $field = 'mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-ink';
@endphp
<x-app-layout :title="$baru ? 'Reloop · Tambah badge' : 'Reloop · Ubah badge'" nav="user">
    <x-top-bar :title="$baru ? 'Tambah badge' : 'Ubah badge'" :back="route('admin.badge.index')" />

    <main class="space-y-4 px-4 pb-8 pt-4">
        @if (session('error'))
            <p role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-600">{{ session('error') }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert" class="space-y-1 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-600">
                @foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
            </ul>
        @endif

        <form method="POST" action="{{ $baru ? route('admin.badge.store') : route('admin.badge.update', $badge) }}" class="space-y-4">
            @csrf
            @unless ($baru) @method('PUT') @endunless

            <label class="block text-sm font-semibold">Nama badge
                <input name="name" value="{{ old('name', $badge->name) }}" maxlength="40" required class="{{ $field }}">
            </label>
            <label class="block text-sm font-semibold">Cara mendapatkan
                <textarea name="description" rows="2" maxlength="200" required class="{{ $field }}">{{ old('description', $badge->description) }}</textarea>
            </label>
            <label class="block text-sm font-semibold">Kriteria
                <select name="metric" required class="{{ $field }}">
                    @foreach (\App\Models\Badge::METRICS as $kode => $label)
                        <option value="{{ $kode }}" @selected(old('metric', $badge->metric) === $kode)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-sm font-semibold">Target
                <input type="number" name="target" value="{{ old('target', $badge->target) }}" min="1" max="10000" required class="{{ $field }}">
            </label>

            <fieldset>
                <legend class="text-sm font-semibold">Gambar</legend>
                <div class="mt-1.5 grid grid-cols-5 gap-2">
                    @foreach (\App\Models\Badge::IMAGES as $file => $label)
                        <label class="cursor-pointer rounded-xl border border-slate-200 p-2 has-[:checked]:border-ink has-[:checked]:bg-loop-soft">
                            <input type="radio" name="image" value="{{ $file }}" @checked(old('image', $badge->image ?? 'streak-7') === $file) class="sr-only">
                            <img src="{{ asset('assets/illust/badges/'.$file.'.png') }}" alt="{{ $label }}" class="mx-auto size-10 object-contain">
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <label class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 px-4 py-3">
                <span><span class="block text-sm font-semibold">Aktif</span><span class="block text-xs text-slate-500">Badge nonaktif tidak diberikan lagi. Yang sudah dimiliki tetap ada.</span></span>
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $badge->is_active)) class="size-5 shrink-0 accent-green-600">
            </label>

            <button type="submit" data-loading-text="Menyimpan…" class="w-full rounded-full bg-ink py-3.5 text-sm font-semibold text-white">Simpan badge</button>
        </form>

        @if (! $baru && $badge->users_count === 0)
            <button type="button" onclick="document.getElementById('hapus').showModal()" class="w-full rounded-full border border-slate-300 py-3 text-sm font-semibold text-red-500">Hapus badge</button>

            <dialog id="hapus" class="m-auto w-[min(92vw,360px)] rounded-3xl p-0">
                <div class="p-6 text-center">
                    <h2 class="text-lg font-bold">Hapus badge {{ $badge->name }}?</h2>
                    <p class="mt-1 text-sm text-slate-500">Belum ada pengguna yang memilikinya. Badge yang dihapus tidak bisa dikembalikan.</p>
                    <div class="mt-5 grid gap-2">
                        <form method="POST" action="{{ route('admin.badge.destroy', $badge) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" data-loading-text="Menghapus…" class="w-full rounded-full bg-red-500 py-3 font-semibold text-white">Ya, hapus</button>
                        </form>
                        <button type="button" onclick="document.getElementById('hapus').close()" class="rounded-full border border-slate-300 py-3 font-semibold">Batal</button>
                    </div>
                </div>
            </dialog>
        @endif
    </main>
</x-app-layout>
