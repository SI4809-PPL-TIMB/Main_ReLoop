# Pengujian 12.3 · PWA (PPLTIMB-186)

Skenario uji manual untuk pemasangan aplikasi, cache service worker, halaman offline, dan pembayaran dalam mode standalone.

## Persiapan

- Uji di https://si4809-reloop.laravel.cloud/ (PWA butuh HTTPS).
- Perangkat: Chrome di laptop dan Chrome di Android. Jangan pakai mode Incognito.
- DevTools di laptop: `Cmd+Option+I` atau `F12`, tab **Application** dan **Network**.
- Akun demo (kata sandi `password`): `pembeli@reloop.test`.

## Skenario

| No | Perangkat | Langkah | Hasil yang diharapkan | Hasil |
|----|-----------|---------|-----------------------|-------|
| 1 | Laptop | Buka Application > Manifest | Nama, warna, ikon 192 px dan 512 px tampil tanpa peringatan installability | |
| 2 | Laptop | Klik Pasang di banner atau ikon install di address bar | ReLoop terpasang dan terbuka di jendela sendiri | |
| 3 | Laptop | Buka Application > Service workers | `sw.js` berstatus activated | |
| 4 | Laptop | Login, buka chat dan pesanan, lalu periksa Application > Cache storage | Hanya aset statis dan `offline.html`; tidak ada halaman login atau request Livewire | |
| 5 | Laptop | Network > Offline, lalu muat ulang | Halaman "Koneksi internet terputus" tampil | |
| 6 | Laptop | Kembali online, tekan tombol muat ulang | Halaman semula tampil lagi | |
| 7 | Android | Pasang lewat banner atau menu ⋮ > Install app | Ikon ReLoop ada di layar utama | |
| 8 | Android | Buka dari ikon di layar utama | Terbuka tanpa address bar | |
| 9 | Android | Buat pesanan dan bayar lewat Midtrans Snap di aplikasi terpasang | Popup Snap muncul dan status pesanan menjadi Dibayar | |
| 10 | Android | Nyalakan mode pesawat, lalu pindah halaman | Halaman offline tampil | |

## Catatan

- Lighthouse versi baru tidak lagi punya kategori PWA, jadi installability dibuktikan lewat skenario 1 dan 2.
