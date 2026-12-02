<x-app-layout>
    <x-slot name="title">Reloop · Aturan streak</x-slot>
    <x-top-bar title="Aturan streak" :back="route('account')" />
    <main class="space-y-4 px-4 pb-8 pt-4">
        @if (session('sukses'))<div role="status" class="rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm text-brand-800">{{ session('sukses') }}</div>@endif
        <div><h1 class="text-lg font-bold">Aktivitas sah</h1><p class="mt-1 text-sm text-slate-500">Pilih aktivitas yang menambah streak harian pengguna. Perubahan berlaku untuk aktivitas berikutnya.</p></div>
        <form method="POST" action="{{ route('admin.streak.update') }}" class="space-y-4">
            @csrf @method('PUT')
            <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200 px-4">
                @foreach (['listing_enabled' => 'Pasang barang baru', 'order_enabled' => 'Pesanan barang bekas selesai', 'deposit_enabled' => 'Setoran selesai'] as $field => $label)
                    <label class="flex items-center gap-3 py-4"><span class="flex-1 text-sm font-semibold">{{ $label }}@if ($field === 'deposit_enabled')<span class="mt-1 block text-xs font-normal text-slate-500">Belum tersedia untuk dicatat.</span>@endif</span><input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $rules->$field)) class="size-5 accent-green-600"></label>
                @endforeach
            </div>
            @if ($errors->any())<p role="alert" class="text-sm text-red-600">Periksa kembali aturan yang dipilih.</p>@endif
            <div class="rounded-2xl bg-slate-50 p-4 text-sm text-slate-600"><p class="font-semibold text-ink">Ketentuan harian</p><p class="mt-2">Maksimal satu kali per hari. Streak kembali nol setelah satu hari terlewat. Login dan chat tidak dihitung.</p></div>
            <button type="submit" class="w-full rounded-full bg-ink py-3.5 text-sm font-semibold text-white">Simpan aturan</button>
        </form>
    </main>
</x-app-layout>
