{{-- 8.1 · Info pendaftaran pengepul mitra. Akun mitra dibuat dan diverifikasi admin (admin/mitra/tambah). --}}
@php
    $email = config('app.kontak_admin_email');
    $subjek = 'Daftar jadi pengepul mitra ReLoop';
    $isi = "Halo admin ReLoop, saya ingin mendaftar sebagai pengepul mitra.\n\n"
        ."Nama pemilik: ".auth()->user()->name."\n"
        ."Email akun ReLoop: ".auth()->user()->email."\n"
        ."Nama usaha / bank sampah: \n"
        ."Nomor telepon: \n"
        ."Alamat lapak (kelurahan, kecamatan, kota): \n"
        ."Jenis sampah yang diterima: \n"
        ."Layanan (jemput / antar sendiri): \n";
    $mailto = $email ? 'mailto:'.$email.'?subject='.rawurlencode($subjek).'&body='.rawurlencode($isi) : null;
@endphp

@component('layouts.app', ['title' => 'ReLoop · Jadi pengepul mitra', 'nav' => 'user'])
    <x-top-bar title="Jadi pengepul mitra" :back="route('account')" />

    <main class="space-y-5 px-4 pt-5 pb-8">
        <section class="rounded-2xl border border-brand-200 bg-brand-50 p-4">
            <h2 class="font-bold text-brand-800">Mau jadi pengepul mitra?</h2>
            <p class="mt-1 text-sm text-slate-600">
                Pendaftaran pengepul mitra dilakukan oleh admin ReLoop. Kirim data usahamu ke admin,
                nanti admin yang membuatkan akun mitra dan memverifikasinya.
            </p>
        </section>

        <section aria-label="Langkah pendaftaran">
            <h2 class="text-sm font-semibold text-slate-500">Langkahnya</h2>
            <ol class="mt-2 space-y-3">
                @foreach ([
                    ['Hubungi admin', 'Kirim nama usaha, nomor telepon, alamat lapak, jenis sampah yang diterima, dan layanan (jemput atau antar sendiri).'],
                    ['Admin membuat akun mitra', 'Admin mendaftarkan usahamu dan mengirim info login akun mitra.'],
                    ['Verifikasi', 'Setelah diverifikasi admin, usahamu tampil di Cari pengepul dan bisa menerima setoran.'],
                ] as $i => [$judul, $teks])
                    <li class="flex gap-3 rounded-2xl border border-slate-200 p-4">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full bg-ink text-sm font-bold text-white">{{ $i + 1 }}</span>
                        <div>
                            <p class="font-semibold">{{ $judul }}</p>
                            <p class="mt-0.5 text-sm text-slate-600">{{ $teks }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        @if ($mailto)
            <a href="{{ $mailto }}" id="kontak-admin"
               class="block w-full rounded-full bg-ink py-3.5 text-center font-semibold text-white shadow-sm transition active:scale-95">
                Kirim email ke admin
            </a>
            <p class="text-center text-xs text-slate-500">Email ke {{ $email }}</p>
        @else
            <p class="rounded-2xl bg-slate-100 p-4 text-center text-sm text-slate-600">Kontak admin belum tersedia. Coba lagi nanti.</p>
        @endif
    </main>
@endcomponent
