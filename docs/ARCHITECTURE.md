# Architecture — HartaKu

> **Dokumen:** Arsitektur Sistem
> **Status:** Aktif
> **Basis:** Functional Requirement v1.4.0 dan ERD v1.2.0
> **Tujuan:** Menjelaskan struktur teknis, batas layer, routing, dan konvensi implementasi HartaKu dengan cara yang mudah dipahami mahasiswa awam.

---

## 1. Konteks Sistem

HartaKu adalah aplikasi web **monolith modular**. Artinya: semua bagian aplikasi (tampilan, aturan bisnis, dan akses database) masih berada dalam satu proyek PHP yang sama, tetapi dibagi menjadi folder-folder kecil menurut domain/fitur. Tidak ada backend terpisah dan tidak ada API eksternal. Aset tampilan dari CDN (Tailwind CSS dan Reicon) diizinkan.

```text
Pengguna (Browser)
        |
        v
Halaman PHP (src/app/**/index.php)
        |
        v
Aksi & Aturan Bisnis (src/modules/.../actions.php + service.php)
        |
        v
Query Database (src/modules/.../repository.php, lewat PDO)
        |
        v
Basis Data (MariaDB / MySQL — hartaku)
```

---

## 2. Stack

| Komponen | Teknologi | Keterangan |
| --- | --- | --- |
| Bahasa | PHP 8.1+ | Tanpa framework backend dan tanpa Composer |
| Database | MariaDB / MySQL 8 (`utf8mb4`) | Database bernama `hartaku`, lewat Laragon |
| Akses data | PDO | Wajib prepared statement untuk semua input pengguna |
| Tampilan | HTML semantik + Tailwind CSS v4 (browser CDN) | Kelas utilitas dikompilasi di browser; token mengikuti `docs/DESIGN_SYSTEM.md` |
| Gaya | `src/assets/css/globals.css` + `components.css` + Tailwind CDN | Token dan tema system di `globals.css`; komponen reusable di `components.css`; utilitas dari CDN |
| Ikon | Reicon (CDN) | Elemen `<re-icon>` pada toggle kata sandi dan notifikasi; wajib `aria-label` |
| Autentikasi | Session PHP + `password_hash()` / `password_verify()` | Password tidak pernah disimpan sebagai teks asli (BR-11) |
| Konfigurasi | `src/config/database.php` | Fungsi `getConnection()` yang mengembalikan objek PDO |
| Skema & data awal | `database/schema.sql` | Berisi 6 tabel + data dummy akun demo |
| Akun demo | `demo@hartaku.id` / `HartakuDemo2026!` | Hanya untuk pengujian, bukan data nyata |
| Lingkungan | Laragon (`http://hartaku.test`) atau `php -S localhost:8000` | Menjalankan proyek secara lokal |
| Dokumen | `docs/` | BRIEF, FR, ERD, DESIGN_SYSTEM, dan ARCHITECTURE |

> Semua nama function, variabel, tabel, dan kolom memakai bahasa Inggris. Teks antarmuka, pesan, dokumentasi, dan komentar memakai bahasa Indonesia.

---

## 3. Layer

```text
src/app/**/index.php                 Halaman: menampilkan UI, menerima form
        |
        v
src/modules/*/actions.php            Aksi: cek session, baca input, validasi
        |
        v
src/modules/*/service.php            Aturan bisnis: BR-01 sampai BR-16
        |
        v
src/modules/*/repository.php         Query PDO (prepared statement)
        |
        v
src/config/database.php              getConnection(): PDO
        |
        v
MariaDB (hartaku)
```

### Aturan layer

- `index.php` hanya menyiapkan tampilan dan menerima request. **Dilarang** berisi query SQL.
- Semua perubahan data (tambah/ubah/hapus) lewat `actions.php`. Halaman tidak memanggil repository langsung untuk mutasi.
- Pengecekan session dilakukan di `actions.php`, bukan hanya dengan menyembunyikan tombol di tampilan.
- Aturan bisnis yang dipakai lebih dari satu aksi diletakannya di `service.php`, supaya tidak ditulis berulang.
- Query database per domain berada di `repository.php` modul terkait.
- Bacaan sederhana boleh dipanggil dari halaman, tetapi tetap melalui repository modul tersebut.
- Setiap nilai dari pengguna wajib melewati prepared statement, dan setiap nilai yang ditampilkan ke HTML wajib melewati `htmlspecialchars()`.
- Semua query dibatasi oleh `user_id` session (BR-01): pengguna hanya melihat dan mengelola datanya sendiri.

### Penempatan aturan bisnis

| Aturan | Dijalankan di | Contoh penerapan |
| --- | --- | --- |
| BR-01 (data milik sendiri) | `service.php` + `repository.php` | Setiap query menyertakan `WHERE user_id = :user_id` |
| BR-02 (email unik) | Repository + constraint DB | `UNIQUE KEY uq_users_email` dicek lagi saat ubah profil |
| BR-03 (password lama benar) | `service.php` | `password_verify()` sebelum `password_hash()` baru |
| BR-04 (kategori terpakai) | Constraint DB + `service.php` | `ON DELETE RESTRICT` pada `transactions` dan `budgets` |
| BR-05 (anggaran hanya pengeluaran) | `service.php` | Cek `categories.tipe === 'pengeluaran'` |
| BR-06 (satu anggaran per bulan) | Repository + constraint DB | `UNIQUE (user_id, category_id, bulan, tahun)` |
| BR-07 (nominal lebih dari 0) | `service.php` + constraint DB | Validasi input lalu `CHECK (jumlah > 0)` |
| BR-08 sampai BR-10, BR-12, BR-15, BR-16 | `service.php` + query agregat | Dihitung dengan `SUM`, `COUNT`, `GROUP BY`, tidak disimpan sebagai kolom |
| BR-11 (password hash) | `service.php` | `password_hash()` saat registrasi |
| BR-13 (target tercapai) | `service.php` | `terkumpul >= target_nominal` |
| BR-14 (setoran terpisah) | `repository.php` | `goal_savings` tidak pernah digabung ke `transactions` |

---

## 4. Struktur Proyek

### 4.1 Struktur Folder

```text
HartaKu/
├── database/                       # schema.sql: 6 tabel + data dummy
├── docs/                           # Dokumen proyek (BRIEF, FR, ERD, DESIGN_SYSTEM, ARCHITECTURE)
├── public/                         # Aset publik seperti logo
├── screen/                         # Mockup/contoh tampilan design system
├── src/
│   ├── app/                        # Halaman dan routing (setiap folder punya index.php)
│   │   ├── (public)/               # Halaman yang tidak perlu login
│   │   │   └── auth/               # Login, registrasi
│   │   └── dashboard/              # Halaman setelah login (butuh session)
│   ├── modules/                    # Logika bisnis per domain
│   │   ├── auth/                   # Login, registrasi, logout, session (FR-01 s.d. FR-03)
│   │   ├── users/                  # Profil dan ubah password (FR-04, FR-05)
│   │   ├── categories/             # Kategori pemasukan/pengeluaran (FR-06 s.d. FR-09)
│   │   ├── transactions/           # Transaksi, filter, dan pencarian (FR-10 s.d. FR-15)
│   │   ├── budgets/                # Anggaran dan realisasi (FR-16 s.d. FR-19)
│   │   ├── goals/                  # Target tabungan dan setoran (FR-23 s.d. FR-28)
│   │   ├── dashboard/              # Ringkasan keuangan (FR-20 s.d. FR-22)
│   │   └── analytics/              # Analisis pengeluaran (FR-29 s.d. FR-32)
│   ├── shared/                     # Kode bersama lintas modul (layout, helper tampilan)
│   ├── config/                     # Koneksi database dan bootstrap session
│   └── assets/                     # css/globals.css (token+tema+style sematic), css/components.css (style design components), js/auth.js (server side)
├── index.php                       # Halaman awal / splash
└── README.md                       # Cara menjalankan dan konvensi kode
```

> Isi tiap modul mengikuti pola yang sama: `actions.php`, `service.php`, dan `repository.php`. Modul yang hanya menampilkan data boleh tanpa `actions.php`.

### 4.2 Struktur Route

Struktur folder `src/app/` menentukan alamat halaman. Aturannya sederhana: **nama folder = alamat URL, `index.php` = isi halamannya**.

```text
src/app/
├── (public)/
│   └── auth/
│       ├── login/index.php                 # /login
│       ├── register/index.php              # /register
├── dashboard/
│   ├── index.php                           # /dashboard
│   ├── categories/index.php                # /dashboard/categories
│   ├── transactions/index.php              # /dashboard/transactions
│   ├── budgets/index.php                   # /dashboard/budgets
│   ├── goals/index.php                     # /dashboard/goals
│   ├── goals/savings/index.php             # /dashboard/goals/savings
│   ├── analytics/index.php                 # /dashboard/analytics
│   └── profile/index.php                   # /dashboard/profile
└── 404.php                                 # halaman tidak ditemukan
```

> Folder `(public)` hanya penanda: halaman di dalamnya boleh dibuka tanpa login. Semua halaman di `dashboard/` wajib login; jika belum login, pengguna diarahkan ke `/login`.

---

## 5. Route Map

| No. | Nama Halaman | FR | Tujuan | Route |
| --- | --- | --- | --- | --- |
| 1 | Halaman Awal | — | Branding awal, lalu arahkan ke login atau dashboard sesuai session. | `/` |
| 2 | Registrasi | FR-01 | Membuat akun baru dengan nama, email unik, dan password. | `/register` |
| 3 | Login | FR-02 | Masuk dengan email dan password yang sudah terdaftar. | `/login` |
| 4 | Logout | FR-03 | Mengakhiri session dan kembali ke halaman login. | `/logout` |
| 5 | Dasbor | FR-20–FR-22 | Ringkasan bulan berjalan, rasio sisa pemasukan, dan tren arus kas 6 bulan. | `/dashboard` |
| 6 | Kategori | FR-06–FR-09 | Melihat, menambah, mengubah, dan menghapus kategori. | `/dashboard/categories` |
| 7 | Transaksi | FR-10–FR-15 | Kelola transaksi, filter tipe/kategori/tanggal, dan cari catatan. | `/dashboard/transactions` |
| 8 | Anggaran | FR-16–FR-19 | Menetapkan batas anggaran per kategori per bulan beserta realisasi. | `/dashboard/budgets` |
| 9 | Target Tabungan | FR-23–FR-26 | Melihat dan mengelola target tabungan beserta progresnya. | `/dashboard/goals` |
| 10 | Riwayat Tabungan | FR-27, FR-28 | Menambah setoran dan melihat riwayat setoran sebuah target. | `/dashboard/goals/savings` |
| 11 | Analisis | FR-29–FR-32 | Komposisi, peringkat, transaksi terbesar, dan perbandingan pengeluaran. | `/dashboard/analytics` |
| 12 | Profil | FR-04, FR-05 | Melihat/ubah nama dan email, serta mengganti password. | `/dashboard/profile` |
| 13 | Tidak Ditemukan | — | Menampilkan informasi saat halaman tidak ada. | `404` |

> Form tambah/ubah dan detail data ditampilkan dengan modal/dialog pada halaman yang bersangkutan, bukan halaman route terpisah.
> Seluruh halaman di atas memakai satu aktor (`Pengguna`). Tidak ada peran admin/dosen, jadi pembatasan akses hanya berupa session login dan pemeriksaan kepemilikan data (BR-01).

---