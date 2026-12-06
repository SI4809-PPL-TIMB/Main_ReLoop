# ERD — ReLoop

Struktur database ReLoop berdasarkan migration yang sudah ada di `database/migrations` (per Sprint 2, 6 Des 2026).
Tabel bawaan Laravel (`cache`, `jobs`, `sessions`, `password_reset_tokens`, `failed_jobs`) tidak dimasukkan.

ReLoop punya dua jalur transaksi yang terpisah:

- **Jual beli barang bekas** antar pengguna: `listings` → `conversations` / `offers` → `orders` → `payments` → `reviews`
- **Setor sampah daur ulang** ke mitra pengepul: `mitra_pengepul` → `order_setor` → `setor_payments`

## Diagram

```mermaid
erDiagram
    wilayah_provinsi ||--o{ wilayah_kabupaten : memiliki
    wilayah_kabupaten ||--o{ wilayah_kecamatan : memiliki
    wilayah_kecamatan ||--o{ wilayah_kelurahan : memiliki

    users ||--|| profiles : punya
    wilayah_kelurahan |o--o{ profiles : lokasi

    users ||--o{ listings : menjual
    categories ||--o{ listings : mengelompokkan
    wilayah_kelurahan |o--o{ listings : lokasi
    listings ||--o{ listing_photos : punya

    listings ||--o{ conversations : dibahas
    users ||--o{ conversations : "pembeli / penjual"
    conversations ||--o{ messages : berisi
    conversations ||--o{ offers : berisi

    listings ||--o{ orders : dipesan
    users ||--o{ orders : "pembeli / penjual"
    orders ||--|| payments : dibayar
    orders ||--o{ reviews : diulas

    users ||--o| mitra_pengepul : "akun pengepul"
    wilayah_kelurahan |o--o{ mitra_pengepul : lokasi
    mitra_pengepul ||--o{ mitra_area : melayani
    wilayah_kecamatan ||--o{ mitra_area : dilayani
    mitra_pengepul ||--o{ mitra_harga : menetapkan
    categories ||--o{ mitra_harga : "harga per kg"
    mitra_pengepul ||--o{ mitra_jam : buka

    users ||--o{ order_setor : menyetor
    mitra_pengepul ||--o{ order_setor : menerima
    categories ||--o{ order_setor : jenis
    order_setor ||--o| setor_payments : dibayar

    users ||--o{ reports : melapor
    users ||--o{ streak_events : mencatat
    users ||--o{ streak_days : aktif
```

## Daftar tabel

### Wilayah (data BPS)

Diimpor dengan `php artisan wilayah:impor`. Setiap tingkat punya `kode` BPS yang unik.

| Tabel | Kolom penting | Relasi |
|---|---|---|
| `wilayah_provinsi` | `id`, `nama`, `kode` (unique) | — |
| `wilayah_kabupaten` | `id`, `provinsi_id`, `nama`, `kode` | → `wilayah_provinsi` (cascade) |
| `wilayah_kecamatan` | `id`, `kabupaten_id`, `nama`, `kode` | → `wilayah_kabupaten` (cascade) |
| `wilayah_kelurahan` | `id`, `kecamatan_id`, `nama`, `kode` | → `wilayah_kecamatan` (cascade) |

### Akun

**`users`**
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint PK | |
| `name` | varchar | |
| `email` | varchar null, unique | |
| `phone` | varchar null, unique | |
| `email_verified_at` | datetime null | terisi setelah OTP benar |
| `password` | varchar | bcrypt |
| `role` | varchar, default `pengguna` | `pengguna` · `pengepul` · `admin` (tidak bisa diisi lewat form) |
| `is_active` | boolean, default `true` | dipakai admin untuk menonaktifkan akun (11.1) |

**`profiles`** (1:1 dengan `users`)
| Kolom | Tipe | Keterangan |
|---|---|---|
| `user_id` | FK unique | → `users` (cascade) |
| `kelurahan_id` | FK null | → `wilayah_kelurahan` (set null) |
| `latitude`, `longitude`, `patokan` | null | lokasi dari GPS / patokan rumah |
| `avatar`, `bio` | null | |
| `avg_rating`, `total_sold` | numeric / int | ringkasan reputasi penjual |
| `streak_count`, `streak_last_at`, `level`, `total_points` | | gamifikasi streak |

### Jual beli barang bekas

**`categories`**: `name`, `slug` (unique), `icon`, `sort_order`, `type` (`bekas` / `daur_ulang`).
Kategori `bekas` dipakai untuk listing. Kategori `daur_ulang` (Plastik, Kertas, Logam, Kaca, Elektronik bekas) dipakai untuk harga pengepul dan order setor.

**`listings`**
| Kolom | Keterangan |
|---|---|
| `user_id` → `users` | penjual (cascade) |
| `category_id` → `categories` | |
| `kelurahan_id` → `wilayah_kelurahan` | null, set null |
| `title`, `description`, `price`, `is_negotiable` | |
| `condition`, `condition_note`, `material`, `size`, `usage_duration`, `quantity` | detail barang |
| `status` | `aktif` · `dipesan` · `terjual` · `draft` · `dihapus` |
| `view_count`, `published_at` | |

**`listing_photos`**: `listing_id` → `listings` (cascade), `path`, `sort_order`. Maksimal 5 foto per listing.

**`conversations`**: `listing_id`, `buyer_id`, `seller_id`. Unique (`listing_id`, `buyer_id`): satu pembeli punya satu ruang chat per barang.

**`messages`**: `conversation_id`, `sender_id`, `body`, `read_at`.

**`offers`** (tawar-menawar)
| Kolom | Keterangan |
|---|---|
| `conversation_id`, `offerer_id` | |
| `amount` | harga tawaran |
| `status` | `menunggu` · `diterima` · `ditolak` · `kedaluwarsa` · `dibatalkan` |
| `expires_at` | 24 jam setelah dibuat |

**`orders`**
| Kolom | Keterangan |
|---|---|
| `order_number` | unique |
| `listing_id`, `buyer_id`, `seller_id` | |
| `agreed_price` | harga final (dari harga listing atau tawaran yang diterima) |
| `delivery_method` | `cod` · `ambil` · `kirim` |
| `delivery_address` | null |
| `status` | `menunggu_bayar` · `dibayar` · `diserahkan` · `selesai` · `dibatalkan` |
| `seller_confirmed_at`, `buyer_confirmed_at` | |
| `auto_complete_at` | 3 hari setelah diserahkan |
| `cancelled_at`, `cancel_reason` | |

**`payments`** (1:1 dengan `orders`)
| Kolom | Keterangan |
|---|---|
| `order_id` | unique, cascade |
| `midtrans_id` | unique, null |
| `method` | `qris` · `va` · `ewallet` |
| `va_number`, `bank` | |
| `amount`, `platform_fee` | komisi platform 3% |
| `snap_token`, `snap_redirect_url` | Midtrans Snap |
| `status` | `menunggu` · `berhasil` · `gagal` · `kedaluwarsa` |
| `paid_at`, `expired_at` | |

**`reviews`**: `order_id`, `reviewer_id`, `reviewee_id`, `listing_id` (null), `rating`, `body`. Unique (`order_id`, `reviewer_id`): satu ulasan per orang per pesanan.

### Mitra pengepul dan setor sampah

**`mitra_pengepul`** (1:1 dengan `users` ber-role `pengepul`)
| Kolom | Keterangan |
|---|---|
| `user_id` | unique, cascade |
| `nama_usaha`, `telepon`, `alamat` | |
| `kelurahan_id` | lokasi lapak, null |
| `layanan_jemput`, `layanan_antar` | boolean |
| `status` | `menunggu` · `terverifikasi` · `ditolak` |
| `catatan_verifikasi` | alasan penolakan |
| `diverifikasi_pada`, `diverifikasi_oleh` → `users` | admin yang memverifikasi |

**`mitra_area`**: `mitra_id`, `kecamatan_id`. Unique (`mitra_id`, `kecamatan_id`). Menentukan pengguna di kecamatan mana yang bisa melihat mitra.

**`mitra_harga`**: `mitra_id`, `category_id`, `harga_per_kg`. Unique (`mitra_id`, `category_id`). Jenis sampah tanpa harga berarti tidak diterima.

**`mitra_jam`**: `mitra_id`, `hari` (1–7), `buka`, `tutup`. Unique (`mitra_id`, `hari`). Hari tanpa baris berarti libur.

**`order_setor`**
| Kolom | Keterangan |
|---|---|
| `order_number` | unique, berawalan `ST-` |
| `user_id` → `users` | penyetor |
| `mitra_id` → `mitra_pengepul` | |
| `category_id` → `categories` | jenis sampah |
| `perkiraan_berat`, `harga_per_kg`, `total_estimasi` | harga per kg dikunci saat order dibuat |
| `metode` | `jemput` · `antar` |
| `alamat_jemput`, `patokan`, `catatan` | |
| `status` | `menunggu` · `diterima` · `ditimbang` · `selesai` · `dibatalkan` · `ditolak` |
| `jadwal_jemput_tanggal`, `jadwal_jemput_mulai`, `jadwal_jemput_selesai`, `catatan_jemput` | untuk metode jemput |
| `berat_aktual`, `total_aktual`, `metode_bayar` (`tunai` / `transfer`), `catatan_timbang`, `weighed_at` | hasil timbang |
| `confirmed_at`, `completed_at`, `cancelled_at`, `cancel_reason` | |

**`setor_payments`** (1:1 dengan `order_setor`)
| Kolom | Keterangan |
|---|---|
| `order_setor_id` | unique, cascade |
| `midtrans_order_id` | unique, null untuk tunai |
| `midtrans_id`, `snap_token`, `snap_redirect_url` | |
| `method` | `tunai` · `qris` · `va` · `ewallet` |
| `amount` | sama dengan `order_setor.total_aktual` |
| `status` | `menunggu` · `berhasil` · `gagal` · `kedaluwarsa` |
| `paid_at` | |

### Moderasi, notifikasi, gamifikasi

**`reports`**
| Kolom | Keterangan |
|---|---|
| `reporter_id` → `users` | |
| `reportable_type`, `reportable_id` | polimorfik: `listing` · `user` · `order` |
| `reason`, `description` | |
| `status` | `pending` · `resolved` · `rejected` |
| `action_taken` | `deactivate_listing` · `deactivate_user` · `payout_seller` · `refund_buyer` · `dismissed` |
| `admin_notes`, `resolved_by` → `users`, `resolved_at` | |

**`notifications`**: tabel notifikasi bawaan Laravel (`id` UUID, `type`, `notifiable_type`, `notifiable_id`, `data` JSON, `read_at`).

**Streak**
| Tabel | Isi |
|---|---|
| `streak_rules` | aktivitas yang dihitung (`listing_published`, `order_completed`, `deposit_completed`), `days_per_level` (default 15), `updated_by` → admin |
| `streak_events` | aktivitas sumber per user. Unique (`user_id`, `kind`, `source_id`) agar aktivitas yang sama tidak terhitung dua kali |
| `streak_days` | hari aktif per user. Unique (`user_id`, `activity_date`) |
| `streak_activities` | tabel streak versi awal (Sprint 1) |
