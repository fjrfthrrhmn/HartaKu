# ERD — Hartaku

> **Nama File:** `03_ERD.md`  
> **Tujuan:** Mendefinisikan struktur database Hartaku (tabel, kolom, tipe data, key, dan relasi) berdasarkan Functional Requirement.  
> **DBMS:** MariaDB  
> **Status:** DRAFT  
> **Versi:** 1.2.0

## Diagram Relasi

```mermaid
erDiagram
    users ||--o{ categories : memiliki
    users ||--o{ transactions : mencatat
    users ||--o{ budgets : menetapkan
    users ||--o{ goals : menargetkan
    categories ||--o{ transactions : dipakai_oleh
    categories ||--o{ budgets : dianggarkan_pada
    goals ||--o{ goal_savings : menerima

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
    goals {
        int id PK
        int user_id FK
        varchar nama
        decimal target_nominal
        date tanggal_target
        timestamp created_at
    }
    goal_savings {
        int id PK
        int goal_id FK
        decimal jumlah
        date tanggal
        varchar catatan
        timestamp created_at
    }
```

## Relasi Antar Tabel

| Tabel Induk | Tabel Anak   | Kardinalitas | Keterangan                                             |
| ----------- | ------------ | ------------ | ------------------------------------------------------ |
| users       | categories   | 1 : N        | Satu pengguna memiliki banyak kategori.                |
| users       | transactions | 1 : N        | Satu pengguna memiliki banyak transaksi.               |
| users       | budgets      | 1 : N        | Satu pengguna memiliki banyak anggaran.                |
| users       | goals        | 1 : N        | Satu pengguna memiliki banyak target tabungan.         |
| categories  | transactions | 1 : N        | Satu kategori dipakai oleh banyak transaksi.           |
| categories  | budgets      | 1 : N        | Satu kategori dapat memiliki anggaran di banyak bulan. |
| goals       | goal_savings | 1 : N        | Satu target tabungan memiliki banyak setoran.          |

## Tabel `users`

> **FR terkait:** FR-01 sampai FR-05 (registrasi, login, logout, kelola profil, ubah password).

| Kolom      | Tipe Data                   | Key    | Null | Keterangan                                                                            |
| ---------- | --------------------------- | ------ | ---- | ------------------------------------------------------------------------------------- |
| id         | INT UNSIGNED AUTO_INCREMENT | PK     | NO   | ID unik pengguna.                                                                     |
| nama       | VARCHAR(100)                | -      | NO   | Nama pengguna.                                                                        |
| email      | VARCHAR(100)                | UNIQUE | NO   | Email untuk login, harus unik.                                                        |
| password   | VARCHAR(255)                | -      | NO   | Password dalam bentuk hash (password_hash PHP).                                       |
| created_at | TIMESTAMP                   | -      | NO   | Waktu akun dibuat. Default CURRENT_TIMESTAMP.                                         |
| updated_at | TIMESTAMP                   | -      | NO   | Waktu profil terakhir diubah. Default CURRENT_TIMESTAMP, ON UPDATE CURRENT_TIMESTAMP. |

## Tabel `categories`

> **FR terkait:** FR-06 sampai FR-09 (kelola kategori).

| Kolom      | Tipe Data                       | Key                    | Null | Keterangan                                        |
| ---------- | ------------------------------- | ---------------------- | ---- | ------------------------------------------------- |
| id         | INT UNSIGNED AUTO_INCREMENT     | PK                     | NO   | ID unik kategori.                                 |
| user_id    | INT UNSIGNED                    | FK → users.id          | NO   | Pemilik kategori. ON DELETE CASCADE.              |
| nama       | VARCHAR(50)                     | UNIQUE (user_id, nama) | NO   | Nama kategori, unik per pengguna.                 |
| tipe       | ENUM('pemasukan','pengeluaran') | -                      | NO   | Jenis kategori.                                   |
| created_at | TIMESTAMP                       | -                      | NO   | Waktu kategori dibuat. Default CURRENT_TIMESTAMP. |

## Tabel `transactions`

> **FR terkait:** FR-10 sampai FR-15 (kelola, filter, dan cari transaksi), FR-20 sampai FR-22 (dasbor), serta FR-29 sampai FR-32 (analisis pengeluaran).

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

> **FR terkait:** FR-16 sampai FR-19 (kelola anggaran beserta realisasi dan penanda melebihi anggaran).

| Kolom       | Tipe Data                   | Key                                         | Null | Keterangan                                                 |
| ----------- | --------------------------- | ------------------------------------------- | ---- | ---------------------------------------------------------- |
| id          | INT UNSIGNED AUTO_INCREMENT | PK                                          | NO   | ID unik anggaran.                                          |
| user_id     | INT UNSIGNED                | FK → users.id                               | NO   | Pemilik anggaran. ON DELETE CASCADE.                       |
| category_id | INT UNSIGNED                | FK → categories.id                          | NO   | Kategori pengeluaran yang dianggarkan. ON DELETE RESTRICT. |
| bulan       | TINYINT UNSIGNED            | UNIQUE (user_id, category_id, bulan, tahun) | NO   | Bulan anggaran, nilai 1 sampai 12.                         |
| tahun       | SMALLINT UNSIGNED           | (bagian dari UNIQUE di atas)                | NO   | Tahun anggaran, misalnya 2026.                             |
| batas       | DECIMAL(15,2)               | -                                           | NO   | Batas anggaran, harus lebih besar dari 0.                  |
| created_at  | TIMESTAMP                   | -                                           | NO   | Waktu anggaran dibuat. Default CURRENT_TIMESTAMP.          |

## Tabel `goals`

> **FR terkait:** FR-23 sampai FR-26 (kelola target tabungan).

| Kolom          | Tipe Data                   | Key           | Null | Keterangan                                              |
| -------------- | --------------------------- | ------------- | ---- | ------------------------------------------------------- |
| id             | INT UNSIGNED AUTO_INCREMENT | PK            | NO   | ID unik target tabungan.                                |
| user_id        | INT UNSIGNED                | FK → users.id | NO   | Pemilik target. ON DELETE CASCADE.                      |
| nama           | VARCHAR(100)                | -             | NO   | Nama barang atau tujuan yang ditabung, misalnya Laptop. |
| target_nominal | DECIMAL(15,2)               | -             | NO   | Nominal yang ingin dicapai, harus lebih besar dari 0.   |
| tanggal_target | DATE                        | -             | YES  | Tanggal target tercapai (opsional).                     |
| created_at     | TIMESTAMP                   | -             | NO   | Waktu target dibuat. Default CURRENT_TIMESTAMP.         |

## Tabel `goal_savings`

> **FR terkait:** FR-23 (progres target), FR-27 (menabung ke target), dan FR-28 (riwayat tabungan).

| Kolom      | Tipe Data                   | Key           | Null | Keterangan                                                                         |
| ---------- | --------------------------- | ------------- | ---- | ---------------------------------------------------------------------------------- |
| id         | INT UNSIGNED AUTO_INCREMENT | PK            | NO   | ID unik setoran.                                                                   |
| goal_id    | INT UNSIGNED                | FK → goals.id | NO   | Target yang ditabung. ON DELETE CASCADE (setoran ikut terhapus bersama targetnya). |
| jumlah     | DECIMAL(15,2)               | -             | NO   | Nominal setoran, harus lebih besar dari 0.                                         |
| tanggal    | DATE                        | -             | NO   | Tanggal menabung.                                                                  |
| catatan    | VARCHAR(255)                | -             | YES  | Catatan setoran.                                                                   |
| created_at | TIMESTAMP                   | -             | NO   | Waktu data dicatat. Default CURRENT_TIMESTAMP.                                     |

## Catatan Perancangan

- Tipe pemasukan atau pengeluaran pada transaksi tidak disimpan di tabel `transactions`, melainkan diambil dari `categories.tipe` melalui JOIN. Ini menghindari data ganda dan data yang tidak konsisten.
- Realisasi anggaran, progres target tabungan, dan seluruh data analisis pengeluaran tidak disimpan sebagai kolom. Nilainya dihitung dari `SUM`, `COUNT`, dan `GROUP BY` pada tabel `transactions` dan `goal_savings`, sehingga selalu akurat setelah data diubah atau dihapus.
- Fitur analisis pengeluaran (FR-29 sampai FR-32) tidak memerlukan tabel baru. Datanya berasal dari `transactions` yang di-JOIN dengan `categories`.
- Setoran tabungan (`goal_savings`) sengaja dipisah dari `transactions` agar tidak memengaruhi arus kas, rasio sisa pemasukan, dan anggaran (lihat BR-14 pada Functional Requirement).
- Tabel `goal_savings` tidak memiliki `user_id`. Kepemilikan data diperiksa melalui JOIN ke `goals.user_id`.
- Aturan bahwa tipe kategori pada anggaran harus `pengeluaran` (BR-05) divalidasi di sisi aplikasi (PHP), karena MariaDB tidak mendukung CHECK lintas tabel.
- Constraint `CHECK (jumlah > 0)`, `CHECK (batas > 0)`, `CHECK (target_nominal > 0)`, dan `CHECK (bulan BETWEEN 1 AND 12)` dapat ditambahkan pada tabel terkait.
- Urutan pembuatan tabel: `users`, `categories`, `goals`, kemudian `transactions`, `budgets`, dan `goal_savings`.
