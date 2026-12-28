{{-- 8.1 · Info pendaftaran pengepul mitra. Akun mitra dibuat dan diverifikasi admin (admin/mitra/tambah). --}}
@php
    $email = config('app.kontak_admin_email');
    $user = auth()->user();
    $subjek = 'Daftar jadi pengepul mitra ReLoop';
    $isi = "Halo admin ReLoop, saya ingin mendaftar sebagai pengepul mitra.\n\n"
        ."Nama pemilik: {$user->name}\n"
        ."Email akun ReLoop: {$user->email}\n"
        ."Nama usaha / bank sampah: \n"
        ."Nomor telepon: \n"
        ."Alamat lapak (kelurahan, kecamatan, kota): \n"
        ."Jenis sampah dan harga per kg: \n"
        ."Layanan (jemput / antar sendiri): \n";
    // HP: mailto membuka aplikasi email. Laptop: script di bawah mengganti ke halaman tulis Gmail.
    $mailto = $email ? 'mailto:'.$email.'?subject='.rawurlencode($subjek).'&body='.rawurlencode($isi) : null;
    $gmail = $email ? 'https://mail.google.com/mail/?'.http_build_query(
        ['view' => 'cm', 'fs' => 1, 'to' => $email, 'su' => $subjek, 'body' => $isi], '', '&', PHP_QUERY_RFC3986
    ) : null;
    $siapkan = [
        'Nama usaha atau bank sampah',
        'Nomor telepon yang bisa dihubungi',
        'Alamat lapak',
        'Jenis sampah dan harga per kg',
        'Layanan jemput, antar sendiri, atau keduanya',
    ];
@endphp

@component('layouts.app', ['title' => 'ReLoop · Jadi pengepul mitra', 'nav' => 'user'])
    <x-top-bar title="Jadi pengepul mitra" :back="route('account')" :border="false" />

    <main class="px-4 pt-2 pb-8">
        <div class="text-center">
            <img src="{{ asset('assets/illust/onboarding/setor-sampah.png') }}" alt="" width="144" height="144" class="mx-auto size-36 object-contain">
            <h2 class="mt-4 text-lg font-bold leading-snug">Punya lapak atau bank sampah?</h2>
            <p class="mx-auto mt-1 max-w-[300px] text-sm leading-relaxed text-slate-500">
                Gabung jadi pengepul mitra supaya warga sekitar bisa setor sampah ke tempatmu.
            </p>
        </div>

        <section aria-labelledby="judul-siapkan" class="mt-6 rounded-2xl border border-slate-200">
            <h2 id="judul-siapkan" class="px-4 pt-4 text-sm font-semibold">Siapkan data ini</h2>
            <ul class="mt-1 divide-y divide-slate-100 px-4">
                @foreach ($siapkan as $item)
                    <li class="flex items-center gap-3 py-3 text-sm">
                        <svg class="size-4 shrink-0 text-loop-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                        {{ $item }}
                    </li>
                @endforeach
            </ul>
        </section>
        <p class="mt-3 px-1 text-[13px] leading-relaxed text-slate-500">
            Admin ReLoop yang membuatkan akun mitramu. Setelah diverifikasi, lapakmu muncul di Cari pengepul.
        </p>

        @if ($mailto)
            <a href="{{ $mailto }}" id="kontak-admin" data-gmail="{{ $gmail }}"
               class="mt-6 flex w-full items-center justify-center gap-2 rounded-full bg-ink py-3.5 text-[15px] font-semibold text-white transition hover:bg-ink/90 active:scale-[.98]">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                Kirim email ke admin
            </a>
            <p class="mt-2 text-center text-[13px] text-slate-500">{{ $email }}</p>
            <script>
                // Laptop/desktop biasanya tidak punya aplikasi email terpasang: buka halaman tulis Gmail di tab baru.
                (() => {
                    const tombol = document.getElementById('kontak-admin');
                    const hp = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent) || matchMedia('(pointer: coarse)').matches;
                    if (!hp) {
                        tombol.href = tombol.dataset.gmail;
                        tombol.target = '_blank';
                        tombol.rel = 'noopener';
                    }
                })();
            </script>
        @else
            <p class="mt-6 rounded-2xl bg-slate-100 p-4 text-center text-sm text-slate-600">Kontak admin belum tersedia. Coba lagi nanti.</p>
        @endif
    </main>
@endcomponent
