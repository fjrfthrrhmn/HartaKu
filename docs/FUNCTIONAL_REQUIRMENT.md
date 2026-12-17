# Functional Requirement — Hartaku

> **Nama File:** `02_FUNCTIONAL_REQUIREMENT.md`  
> **Tujuan:** Mendefinisikan kebutuhan fungsional sistem Hartaku berdasarkan kebutuhan proyek dan aktor yang terlibat, sebagai acuan utama dalam perancangan fitur, database, dan pengembangan sistem.  
> **Status:** DRAFT  
> **Versi:** 1.2.0

## Table Functional Requirement

| ID        | Nama Functional                            | Aktor    | Domain    | Deskripsi Singkat                                                                                                                                        |
| --------- | ------------------------------------------ | -------- | --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **FR-01** | Registrasi Akun                            | Pengguna | Pengguna  | Pengguna dapat membuat akun baru menggunakan nama, email, dan password. Email harus unik.                                                                |
| **FR-02** | Login                                      | Pengguna | Pengguna  | Pengguna dapat masuk ke sistem menggunakan akun yang telah terdaftar.                                                                                    |
| **FR-03** | Logout                                     | Pengguna | Pengguna  | Pengguna dapat keluar dari akun yang sedang digunakan.                                                                                                   |
| **FR-04** | Melihat Profil                             | Pengguna | Pengguna  | Pengguna dapat melihat data profil akunnya (nama dan email).                                                                                             |
| **FR-05** | Mengubah Profil                            | Pengguna | Pengguna  | Pengguna dapat mengubah nama dan email pada profil akunnya.                                                                                              |
| **FR-06** | Mengubah Password                          | Pengguna | Pengguna  | Pengguna dapat mengganti password akunnya dengan memasukkan password lama dan password baru.                                                             |
| **FR-07** | Melihat Daftar Kategori                    | Pengguna | Kategori  | Pengguna dapat melihat daftar kategori pemasukan dan pengeluaran yang dimiliki.                                                                          |
| **FR-08** | Menambah Kategori                          | Pengguna | Kategori  | Pengguna dapat menambahkan kategori baru dengan tipe pemasukan atau pengeluaran.                                                                         |
| **FR-09** | Mengubah Kategori                          | Pengguna | Kategori  | Pengguna dapat mengubah nama atau tipe kategori yang tersimpan.                                                                                          |
| **FR-10** | Menghapus Kategori                         | Pengguna | Kategori  | Pengguna dapat menghapus kategori yang tidak diperlukan. Kategori yang sudah dipakai transaksi atau anggaran tidak dapat dihapus.                        |
| **FR-11** | Mencari Kategori                           | Pengguna | Kategori  | Pengguna dapat mencari kategori berdasarkan nama kategori.                                                                                               |
| **FR-12** | Melihat Daftar Transaksi                   | Pengguna | Transaksi | Pengguna dapat melihat daftar transaksi pemasukan dan pengeluaran beserta detailnya.                                                                     |
| **FR-13** | Menambah Transaksi                         | Pengguna | Transaksi | Pengguna dapat mencatat transaksi pemasukan atau pengeluaran baru dengan kategori, jumlah, tanggal, dan catatan.                                         |
| **FR-14** | Mengubah Transaksi                         | Pengguna | Transaksi | Pengguna dapat mengubah data transaksi yang tersimpan.                                                                                                   |
| **FR-15** | Menghapus Transaksi                        | Pengguna | Transaksi | Pengguna dapat menghapus transaksi yang tidak diperlukan.                                                                                                |
| **FR-16** | Memfilter Transaksi                        | Pengguna | Transaksi | Pengguna dapat memfilter daftar transaksi berdasarkan tipe, kategori, dan rentang tanggal.                                                               |
| **FR-17** | Mencari Transaksi                          | Pengguna | Transaksi | Pengguna dapat mencari transaksi berdasarkan kata kunci pada catatan atau nama kategori.                                                                 |
| **FR-18** | Melihat Daftar Anggaran                    | Pengguna | Anggaran  | Pengguna dapat melihat daftar anggaran per kategori pada bulan yang dipilih (default bulan berjalan) beserta realisasi dan sisanya.                      |
| **FR-19** | Menambah Anggaran                          | Pengguna | Anggaran  | Pengguna dapat menetapkan batas anggaran untuk sebuah kategori pengeluaran pada bulan dan tahun tertentu.                                                |
| **FR-20** | Mengubah Anggaran                          | Pengguna | Anggaran  | Pengguna dapat mengubah batas anggaran yang tersimpan.                                                                                                   |
| **FR-21** | Menghapus Anggaran                         | Pengguna | Anggaran  | Pengguna dapat menghapus anggaran yang tidak diperlukan.                                                                                                 |
| **FR-22** | Melihat Dasbor                             | Pengguna | Dasbor    | Pengguna dapat melihat ringkasan keuangan bulan berjalan berupa total pemasukan, pengeluaran, dan arus kas bersih.                                       |
| **FR-23** | Melihat Perbandingan Anggaran vs Realisasi | Pengguna | Dasbor    | Pengguna dapat melihat perbandingan anggaran dan realisasi pengeluaran per kategori bulan berjalan, termasuk penanda jika melebihi anggaran.             |
| **FR-24** | Melihat Tingkat Tabungan (Savings Rate)    | Pengguna | Dasbor    | Pengguna dapat melihat persentase tingkat tabungan bulan berjalan berdasarkan pemasukan dan pengeluaran.                                                 |
| **FR-25** | Melihat Tren Arus Kas 6 Bulan              | Pengguna | Dasbor    | Pengguna dapat melihat tren pemasukan, pengeluaran, dan arus kas bersih selama 6 bulan terakhir dalam bentuk tabel per bulan (grafik bersifat opsional). |

> Akun dibuat melalui registrasi mandiri oleh pengguna.

## Aturan Bisnis

| ID        | Aturan                                                                                                                                                                |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **BR-01** | Setiap pengguna hanya dapat melihat dan mengelola data miliknya sendiri.                                                                                              |
| **BR-02** | Email pengguna harus unik, termasuk saat email diubah melalui profil.                                                                                                 |
| **BR-03** | Perubahan password mewajibkan pengguna memasukkan password lama dengan benar.                                                                                         |
| **BR-04** | Kategori yang sudah dipakai oleh transaksi atau anggaran tidak dapat dihapus.                                                                                         |
| **BR-05** | Anggaran hanya dapat dibuat untuk kategori bertipe pengeluaran.                                                                                                       |
| **BR-06** | Satu kategori hanya boleh memiliki satu anggaran pada bulan dan tahun yang sama.                                                                                      |
| **BR-07** | Jumlah pada transaksi dan batas anggaran harus lebih besar dari 0.                                                                                                    |
| **BR-08** | Arus kas bersih = total pemasukan − total pengeluaran.                                                                                                                |
| **BR-09** | Tingkat tabungan = (pemasukan − pengeluaran) ÷ pemasukan × 100%. Jika pemasukan bernilai 0, tingkat tabungan ditampilkan sebagai 0%.                                  |
| **BR-10** | Realisasi anggaran = total transaksi pengeluaran pada kategori dan bulan tersebut. Anggaran dinyatakan melebihi batas jika realisasi lebih besar dari batas anggaran. |
| **BR-11** | Password disimpan dalam bentuk hash, bukan teks asli.                                                                                                                 |
