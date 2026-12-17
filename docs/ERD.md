# ERD — Hartaku

> **Nama File:** `03_ERD.md`  
> **Tujuan:** Mendefinisikan struktur database Hartaku (tabel, kolom, tipe data, key, dan relasi) berdasarkan Functional Requirement.  
> **DBMS:** MariaDB  
> **Status:** DRAFT  
> **Versi:** 1.0.0

## Diagram Relasi

```mermaid
erDiagram
    users ||--o{ categories : memiliki
    users ||--o{ transactions : mencatat
    users ||--o{ budgets : menetapkan
    categories ||--o{ transactions : dipakai_oleh
    categories ||--o{ budgets : dianggarkan_pada

    users {
        int id PK
        varchar nama
        varchar email UK
        varchar password
        timestamp created_at
        timestamp updated_at
    }
    categories {
        int id PK
        int user_id FK
        varchar nama
        enum tipe
        timestamp created_at
    }
    transactions {
        int id PK
        int user_id FK
        int category_id FK
        decimal jumlah
        date tanggal
        varchar catatan
        timestamp created_at
    }
    budgets {
        int id PK
        int user_id FK
        int category_id FK
        tinyint bulan
        smallint tahun
        decimal batas
        timestamp created_at
    }
```

## Relasi Antar Tabel

| Tabel Induk | Tabel Anak   | Kardinalitas | Keterangan                                             |
| ----------- | ------------ | ------------ | ------------------------------------------------------ |
| users       | categories   | 1 : N        | Satu pengguna memiliki banyak kategori.                |
| users       | transactions | 1 : N        | Satu pengguna memiliki banyak transaksi.               |
| users       | budgets      | 1 : N        | Satu pengguna memiliki banyak anggaran.                |
| categories  | transactions | 1 : N        | Satu kategori dipakai oleh banyak transaksi.           |
| categories  | budgets      | 1 : N        | Satu kategori dapat memiliki anggaran di banyak bulan. |

## Tabel `users`

> **FR terkait:** FR-01 sampai FR-06 (registrasi, login, logout, profil, ubah password).

| Kolom      | Tipe Data                   | Key    | Null | Keterangan                                                                            |
| ---------- | --------------------------- | ------ | ---- | ------------------------------------------------------------------------------------- |
| id         | INT UNSIGNED AUTO_INCREMENT | PK     | NO   | ID unik pengguna.                                                                     |
| nama       | VARCHAR(100)                | -      | NO   | Nama pengguna.                                                                        |
| email      | VARCHAR(100)                | UNIQUE | NO   | Email untuk login, harus unik.                                                        |
| password   | VARCHAR(255)                | -      | NO   | Password dalam bentuk hash (password_hash PHP).                                       |
| created_at | TIMESTAMP                   | -      | NO   | Waktu akun dibuat. Default CURRENT_TIMESTAMP.                                         |
| updated_at | TIMESTAMP                   | -      | NO   | Waktu profil terakhir diubah. Default CURRENT_TIMESTAMP, ON UPDATE CURRENT_TIMESTAMP. |

## Tabel `categories`

> **FR terkait:** FR-07 sampai FR-11 (kelola dan cari kategori).

| Kolom      | Tipe Data                       | Key                    | Null | Keterangan                                        |
| ---------- | ------------------------------- | ---------------------- | ---- | ------------------------------------------------- |
| id         | INT UNSIGNED AUTO_INCREMENT     | PK                     | NO   | ID unik kategori.                                 |
| user_id    | INT UNSIGNED                    | FK → users.id          | NO   | Pemilik kategori. ON DELETE CASCADE.              |
| nama       | VARCHAR(50)                     | UNIQUE (user_id, nama) | NO   | Nama kategori, unik per pengguna.                 |
| tipe       | ENUM('pemasukan','pengeluaran') | -                      | NO   | Jenis kategori.                                   |
| created_at | TIMESTAMP                       | -                      | NO   | Waktu kategori dibuat. Default CURRENT_TIMESTAMP. |

## Tabel `transactions`

> **FR terkait:** FR-12 sampai FR-17 (kelola, filter, dan cari transaksi), serta FR-22 sampai FR-25 (dasbor).

| Kolom       | Tipe Data                   | Key                      | Null | Keterangan                                                                            |
| ----------- | --------------------------- | ------------------------ | ---- | ------------------------------------------------------------------------------------- |
| id          | INT UNSIGNED AUTO_INCREMENT | PK                       | NO   | ID unik transaksi.                                                                    |
| user_id     | INT UNSIGNED                | FK → users.id            | NO   | Pemilik transaksi. ON DELETE CASCADE.                                                 |
| category_id | INT UNSIGNED                | FK → categories.id       | NO   | Kategori transaksi. ON DELETE RESTRICT agar kategori yang dipakai tidak bisa dihapus. |
| jumlah      | DECIMAL(15,2)               | -                        | NO   | Nominal transaksi, harus lebih besar dari 0.                                          |
| tanggal     | DATE                        | INDEX (user_id, tanggal) | NO   | Tanggal terjadinya transaksi.                                                         |
| catatan     | VARCHAR(255)                | -                        | YES  | Catatan atau keterangan transaksi.                                                    |
| created_at  | TIMESTAMP                   | -                        | NO   | Waktu data dicatat. Default CURRENT_TIMESTAMP.                                        |

## Tabel `budgets`

> **FR terkait:** FR-18 sampai FR-21 (kelola anggaran), serta FR-23 (perbandingan anggaran vs realisasi).

| Kolom       | Tipe Data                   | Key                                         | Null | Keterangan                                                 |
| ----------- | --------------------------- | ------------------------------------------- | ---- | ---------------------------------------------------------- |
| id          | INT UNSIGNED AUTO_INCREMENT | PK                                          | NO   | ID unik anggaran.                                          |
| user_id     | INT UNSIGNED                | FK → users.id                               | NO   | Pemilik anggaran. ON DELETE CASCADE.                       |
| category_id | INT UNSIGNED                | FK → categories.id                          | NO   | Kategori pengeluaran yang dianggarkan. ON DELETE RESTRICT. |
| bulan       | TINYINT UNSIGNED            | UNIQUE (user_id, category_id, bulan, tahun) | NO   | Bulan anggaran, nilai 1 sampai 12.                         |
| tahun       | SMALLINT UNSIGNED           | (bagian dari UNIQUE di atas)                | NO   | Tahun anggaran, misalnya 2026.                             |
| batas       | DECIMAL(15,2)               | -                                           | NO   | Batas anggaran, harus lebih besar dari 0.                  |
| created_at  | TIMESTAMP                   | -                                           | NO   | Waktu anggaran dibuat. Default CURRENT_TIMESTAMP.          |

## Catatan Perancangan

- Tipe pemasukan atau pengeluaran pada transaksi tidak disimpan di tabel `transactions`, melainkan diambil dari `categories.tipe` melalui JOIN. Ini menghindari data ganda dan data yang tidak konsisten.
- Realisasi anggaran tidak disimpan sebagai kolom. Nilainya dihitung dari `SUM(transactions.jumlah)` untuk kategori dan bulan terkait (lihat BR-10 pada Functional Requirement).
- Aturan bahwa tipe kategori pada anggaran harus `pengeluaran` (BR-05) divalidasi di sisi aplikasi (PHP), karena MariaDB tidak mendukung CHECK lintas tabel.
- Constraint `CHECK (jumlah > 0)`, `CHECK (batas > 0)`, dan `CHECK (bulan BETWEEN 1 AND 12)` dapat ditambahkan pada tabel terkait.
- Urutan pembuatan tabel: `users`, `categories`, kemudian `transactions` dan `budgets`.
