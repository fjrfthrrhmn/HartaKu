# HartaKu

Financial Management System modern untuk Final Project mata kuliah Data Technology.

Status saat ini: **boilerplate siap**, fitur inti menunggu Functional Requirements (FR). Lihat [docs/BRIEF.md](docs/BRIEF.md) untuk gambaran proyek.

## Teknologi

- PHP 8.1+ dengan PDO
- MySQL 8 (`utf8mb4`)
- HTML semantik, Tailwind CSS v4 (browser CDN), dan Reicon (CDN)
- PHP tanpa framework backend dan tanpa Composer

## Struktur Proyek

```text
HartaKu/
├── src/assets/css/globals.css     # Token dan tema dari design system
├── src/assets/css/components.css  # Komponen UI reusable
├── src/assets/js/auth.js          # Toggle kata sandi
├── config/
│   ├── database.example.php       # Contoh konfigurasi database
│   ├── database.local.php         # Konfigurasi lokal (tidak ikut Git)
│   └── database.php               # Fungsi getConnection(): PDO
├── database/schema.sql            # Membuat database; tabel menyusul
├── docs/
│   ├── BRIEF.md                   # Garis besar proyek
│   └── DESIGN_SYSTEM.md           # Acuan visual
├── index.php                      # Halaman awal
├── .gitignore
└── README.md
```

## Menjalankan Proyek

1. Pastikan proyek berada di `C:\laragon\www\HartaKu`.
2. Salin `config/database.example.php` menjadi `config/database.local.php`, lalu sesuaikan `host`, `port`, `name`, `user`, dan `password`.
3. Buat database dengan mengimpor `database/schema.sql` melalui phpMyAdmin, atau lewat MySQL client:
   ```bash
   mysql -u root < database/schema.sql
   ```
4. Jalankan server pengembangan dari root proyek:
   ```bash
   php -S localhost:8000
   ```
   Buka `http://localhost:8000`. Alternatifnya, aktifkan Laragon dan buka `http://hartaku.test`.
5. Cek koneksi database:
   ```bash
   php -r "require 'config/database.php'; getConnection(); echo 'Koneksi database berhasil.' . PHP_EOL;"
   ```

Jika MySQL Laragon belum berjalan, nyalakan terlebih dahulu dari aplikasi Laragon.

## Konvensi Kode

- Nama file, variabel, function, tabel, dan kolom memakai bahasa Inggris.
- Teks antarmuka, pesan untuk pengguna, dokumentasi, dan komentar memakai bahasa Indonesia.
- Beri komentar singkat pada logika yang tidak langsung terlihat (misalnya opsi PDO), bukan pada baris yang sudah jelas.
- Semua query yang memakai input pengguna wajib memakai prepared statement. Jangan menyambung nilai input langsung ke string SQL.
- Escape output HTML dengan `htmlspecialchars($nilai, ENT_QUOTES, 'UTF-8')` sebelum ditampilkan.
- Jangan pernah meng-commit `config/database.local.php`.

## Status Fitur

Functional Requirements belum tersedia. Tabel database, alur pengguna, dan fitur bisnis akan ditambahkan setelah FR dan ERD disepakati.
