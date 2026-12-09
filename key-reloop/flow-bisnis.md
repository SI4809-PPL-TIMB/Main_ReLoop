# Flow Bisnis — ReLoop

Alur proses utama ReLoop beserta perubahan status di database. Detail tabel ada di [ERD.md](ERD.md), daftar fitur di [feature.md](feature.md).

## 1. Pendaftaran dan masuk

```mermaid
flowchart LR
    A[Daftar] --> B[Kode OTP ke email]
    B -->|benar, < 5 menit| C[Akun aktif]
    B -->|salah / kedaluwarsa| B2[Kirim ulang kode] --> B
    C --> D[Atur lokasi kelurahan / GPS]
    D --> E{Peran}
    E -->|pengguna| F[Beranda]
    E -->|pengepul| G[Dashboard order setor]
    E -->|admin| H[Menu admin]
```

- Akun pengepul **tidak** dibuat lewat pendaftaran. Admin yang membuatnya (lihat alur 4), dan akun langsung aktif tanpa OTP.
- Akun yang dinonaktifkan admin (`is_active = false`) seharusnya tidak bisa dipakai lagi.

## 2. Pilih alur dari kategori

Pengguna memilih kategori barang terlebih dahulu.

| Jenis kategori | Diarahkan ke |
|---|---|
| `bekas` (Perabot, Pakaian, Buku, Elektronik & Gadget, Mainan, Sepeda, Lainnya) | Pasang barang (jual beli) |
| `daur_ulang` (Plastik, Kertas, Logam, Kaca, Elektronik bekas) | Daftar pengepul terdekat (setor sampah) |

## 3. Jual beli barang bekas

```mermaid
sequenceDiagram
    actor Penjual
    actor Pembeli
    participant App as ReLoop
    participant MT as Midtrans

    Penjual->>App: Pasang barang (listing aktif)
    Pembeli->>App: Cari / lihat detail barang
    Pembeli->>App: Chat penjual
    opt Tawar-menawar
        Pembeli->>App: Ajukan tawaran (berlaku 24 jam)
        Penjual->>App: Terima / tolak
    end
    Pembeli->>App: Checkout (COD / ambil / kirim)
    App->>App: Order menunggu_bayar, listing dipesan
    App->>MT: Buat Snap token (harga + komisi 3%)
    Pembeli->>MT: Bayar (QRIS / VA / e-wallet)
    MT-->>App: Webhook settlement
    App->>App: Order dibayar
    Penjual->>App: Tandai diserahkan
    Pembeli->>App: Tandai diterima
    App->>App: Order selesai, listing terjual
    Pembeli->>App: Beri ulasan
```

### Status `orders`

```mermaid
stateDiagram-v2
    [*] --> menunggu_bayar: checkout
    menunggu_bayar --> dibayar: webhook berhasil
    menunggu_bayar --> dibatalkan: batal / 24 jam tidak dibayar / pembayaran gagal
    dibayar --> diserahkan: penjual serahkan
    diserahkan --> selesai: pembeli terima / otomatis 3 hari
    selesai --> [*]
    dibatalkan --> [*]
```

Aturan:
- Pembatalan otomatis dan penyelesaian otomatis dijalankan `php artisan orders:process-auto` (terjadwal tiap jam).
- Webhook Midtrans diverifikasi dengan `signature_key` (SHA-512). Notifikasi yang sama tidak diproses dua kali.
- Kalau ada masalah, pembeli/penjual bisa membuat laporan, lalu admin memutuskan cairkan ke penjual atau refund pembeli (alur 6).

## 4. Onboarding mitra pengepul

```mermaid
flowchart LR
    A[Admin tambah mitra + akun] --> B[status: menunggu]
    B --> C[Mitra login, atur layanan, area, harga, jam]
    C --> D{Admin verifikasi}
    D -->|terverifikasi| E[Muncul di pencarian pengguna]
    D -->|ditolak + alasan| F[Mitra lihat alasan]
    F --> D
```

- Mitra hanya terlihat oleh pengguna jika **terverifikasi** dan **kecamatan pengguna** ada di `mitra_area`.
- Jenis sampah tanpa harga dianggap tidak diterima. Hari tanpa jam dianggap libur.
- Jika mitra dihapus admin, akunnya kembali menjadi pengguna biasa.

## 5. Setor sampah daur ulang

```mermaid
sequenceDiagram
    actor Penyetor
    actor Mitra
    participant App as ReLoop
    participant MT as Midtrans

    Penyetor->>App: Pilih pengepul, jenis sampah, perkiraan berat
    App->>App: Kunci harga_per_kg, hitung total_estimasi
    Penyetor->>App: Pilih Jemput / Antar Sendiri, kirim order
    App-->>Mitra: Notifikasi order masuk (status menunggu)
    alt Ditolak
        Mitra->>App: Tolak + alasan (status ditolak)
    else Diterima
        Mitra->>App: Terima (status diterima)
        opt Jemput
            Mitra->>App: Atur jadwal jemput
        end
        Mitra->>App: Timbang: berat aktual + metode bayar
        App->>App: total_aktual = berat_aktual × harga_per_kg (status ditimbang)
        alt Tunai
            Mitra->>App: Catat sudah dibayar tunai
        else Transfer
            Mitra->>MT: Bayar lewat Snap
            MT-->>App: Webhook settlement (order_id berawalan ST-)
        end
        App-->>Penyetor: Notifikasi pembayaran tercatat
        Penyetor->>App: Uang Sudah Diterima
        App->>App: status selesai
    end
```

### Status `order_setor`

```mermaid
stateDiagram-v2
    [*] --> menunggu: penyetor buat order
    menunggu --> dibatalkan: penyetor batal
    menunggu --> ditolak: mitra tolak
    menunggu --> diterima: mitra terima
    diterima --> ditimbang: mitra input berat aktual
    ditimbang --> ditimbang: ubah timbang (selama belum dibayar)
    ditimbang --> selesai: pembayaran berhasil + penyetor konfirmasi
    selesai --> [*]
    dibatalkan --> [*]
    ditolak --> [*]
```

Aturan:
- `harga_per_kg` dikunci saat order dibuat. Perubahan harga mitra setelahnya tidak memengaruhi order ini.
- Nilai bayar = `berat_aktual × harga_per_kg`. Setelah pembayaran berhasil, berat tidak bisa diubah lagi.
- Pembayaran setoran memakai endpoint webhook Midtrans yang **sama** dengan jual beli. Order setor dikenali dari awalan `ST-`.
- Perubahan status dan pembayaran dijalankan dalam transaksi database dengan `lockForUpdate`.
- Di localhost webhook tidak sampai, jadi status Midtrans diperiksa ulang setiap halaman detail order dibuka.

## 6. Laporan dan moderasi

```mermaid
flowchart LR
    A[Pengguna laporkan barang / akun / pesanan] --> B[report: pending]
    B --> C{Admin tinjau}
    C -->|nonaktifkan barang| D[resolved]
    C -->|nonaktifkan akun| D
    C -->|sengketa: cairkan ke penjual / refund pembeli| D
    C -->|abaikan| E[rejected]
    D --> F[Pelapor dapat notifikasi]
    E --> F
```

## 7. Streak harian

1. Aktivitas yang dihitung (bisa diatur admin): **barang dipasang**, **pesanan selesai**, **setoran selesai**.
2. Setiap aktivitas dicatat sekali di `streak_events` (unik per jenis + sumber).
3. Satu hari dengan minimal satu aktivitas tercatat di `streak_days`.
4. Level naik setiap `days_per_level` hari (default 15).
5. `streak:reset` berjalan tiap pukul 00.00 WIB untuk memutus streak yang terlewat.

## 8. Notifikasi

Notifikasi dikirim dari satu layanan, `NotificationService`, untuk kejadian berikut:

| Area | Kejadian |
|---|---|
| Jual beli | tawaran masuk / direspons, pesanan dibuat, pembayaran berhasil / gagal / kedaluwarsa, diserahkan, selesai, dibatalkan |
| Setor | order masuk, dibatalkan, diterima, ditolak, jadwal diatur, ditimbang, pembayaran tercatat, selesai |
| Lainnya | hasil verifikasi mitra, hasil laporan |
