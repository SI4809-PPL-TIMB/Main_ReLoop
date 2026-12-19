<x-app-layout title="Reloop · Aturan streak">
    <x-top-bar title="Aturan streak" :back="route('account')" />

    <main class="space-y-5 px-4 pb-28 pt-5">
        @if (session('sukses'))
            <p role="status" class="rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm font-medium text-brand-800">{{ session('sukses') }}</p>
        @endif
        @if ($errors->any())
            <p role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-600">{{ $errors->first() }}</p>
        @endif

        <section>
            <p class="text-xs font-semibold uppercase tracking-wide text-loop-dark">Pengaturan admin</p>
            <h2 class="mt-1 text-xl font-bold">Aktivitas yang dihitung</h2>
            <p class="mt-2 text-sm text-slate-500">Aktifkan aktivitas yang boleh menjaga streak harian pengguna. Perubahan berlaku untuk aktivitas berikutnya.</p>
        </section>

        <form method="POST" action="{{ route('admin.streak.update') }}" class="space-y-5">
            @csrf
            @method('PUT')
            <fieldset class="overflow-hidden rounded-2xl border border-slate-200">
                <legend class="sr-only">Aktivitas sah untuk streak</legend>
                @foreach ([
                    'listing_published' => ['Pasang barang baru', 'Saat barang pertama kali diterbitkan. Draft dan edit tidak dihitung.'],
                    'order_completed' => ['Pesanan barang bekas selesai', 'Berlaku untuk pembeli dan penjual setelah pesanan selesai.'],
                    'deposit_completed' => ['Setoran selesai', 'Saat penyetor mengonfirmasi pembayaran dan setoran selesai.'],
                ] as $key => [$label, $description])
                    <label class="flex cursor-pointer items-start gap-3 border-b border-slate-100 px-4 py-4 last:border-b-0">
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold">{{ $label }}</span>
                            <span class="mt-1 block text-xs leading-relaxed text-slate-500">{{ $description }}</span>
                        </span>
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input type="checkbox" name="{{ $key }}" value="1" class="mt-0.5 size-5 shrink-0 accent-green-600" @checked(old($key, $rules->$key))>
                    </label>
                @endforeach
            </fieldset>

            <section class="rounded-2xl bg-loop-soft p-4 text-sm">
                <h3 class="font-bold">Cara streak dihitung</h3>
                <ul class="mt-2 space-y-2 text-slate-600">
                    <li>• Maksimal satu hari aktif per pengguna, meskipun beberapa aktivitas selesai pada hari yang sama.</li>
                    <li>• Hari berganti pukul 00.00 WIB. Jika satu hari terlewat, streak kembali ke nol.</li>
                    <li>• Login dan chat tidak pernah dihitung. Riwayat yang sudah tercatat tetap tersimpan.</li>
                </ul>
            </section>

            <button type="submit" class="w-full rounded-full bg-ink py-3.5 text-sm font-semibold text-white">Simpan aturan</button>
        </form>
    </main>
    <x-admin-nav active="streak" />
</x-app-layout>
