# Brief Proyek HartaKu

| Field | Keterangan |
| --- | --- |
| Nama produk | HartaKu |
| Jenis produk | Financial Management System modern |
| Konteks | Final Project mata kuliah Data Technology |
| Status dokumen | Draft 0.1 — menunggu Functional Requirements |
| Pemilik dokumen | Tim proyek HartaKu |
| Terakhir diperbarui | 17 Desember 2026 |

> **Cara membaca dokumen ini.** BRIEF adalah ringkasan bersama tentang alasan proyek dibuat, apa yang ingin dicapai, dan batas pengerjaannya. Bagian yang ditandai *indikatif* belum final dan akan diselaraskan setelah dokumen Functional Requirements (FR) diterima.

## 1. Ringkasan Eksekutif

HartaKu adalah aplikasi web *financial management system* yang dirancang untuk membantu pengguna mencatat dan memahami kondisi keuangannya melalui data yang rapi dan mudah dibaca. 

## 2. Latar Belakang dan Masalah

### 2.1 Konteks

Mengelola keuangan tidak berhenti pada kegiatan mencatat. Pengguna perlu mengetahui ke mana uangnya pergi, bagaimana pola pengeluarannya, dan apakah posisi keuangannya sesuai rencana. Tanpa catatan yang tertib, pertanyaan sederhana seperti "bulan ini lebih banyak masuk atau keluar?" dan "kategori apa yang paling banyak menghabiskan anggaran?" sulit dijawab dengan yakin.

Dari sisi Data Technology, keuangan adalah kumpulan data transaksi yang memiliki struktur jelas: nominal, kategori, tanggal, dan keterangan. Jika disimpan dan diolah dengan benar, data tersebut dapat menghasilkan ringkasan yang berguna untuk pengambilan keputusan.

### 2.2 Masalah yang Disasar

Masalah berikut merupakan asumsi produk awal, bukan hasil riset pasar formal:

- **Catatan tersebar.** Pencatatan dapat dilakukan di buku, spreadsheet, atau aplikasi berbeda sehingga sulit digabungkan.
- **Sulit melihat gambaran besar.** Rekap manual membutuhkan waktu dan mudah terlewat, terutama saat data sudah banyak.
- **Rawan selisih.** Kesalahan rumus, duplikasi, atau format angka yang tidak konsisten dapat membuat total tidak dapat dipercaya.
- **Keamanan dan privasi.** Data keuangan bersifat sensitif sehingga akses, penyimpanan, dan penampilannya perlu ditangani dengan hati-hati.

### 2.3 Arah Penyelesaian

HartaKu akan menyediakan satu tempat terstruktur untuk menyimpan data keuangan, lalu mengolahnya menjadi informasi yang mudah dipahami. Basis data MySQL dipakai untuk menjaga hubungan antar-data, sedangkan PDO dipakai agar akses data aman dan konsisten. Rincian alur dan fitur akan mengikuti FR final.

## 3. Tujuan dan Metrik Sukses

### 3.1 Tujuan Produk

1. Menyediakan satu tempat yang rapi untuk mencatat data keuangan pengguna.
2. Menyajikan ringkasan data yang akurat dan mudah dipahami.
3. Menjaga keamanan dan privasi data keuangan sedapat mungkin sesuai lingkup mata kuliah.
4. Menghasilkan antarmuka web berbahasa Indonesia yang sederhana dan nyaman digunakan.

### 3.2 Tujuan Pembelajaran

- Merancang basis data relasional yang sesuai dengan kebutuhan nyata.
- Menerapkan query SQL, termasuk agregasi untuk laporan, secara benar.
- Mengakses MySQL melalui PDO dengan prepared statement.
- Menerapkan validasi input, penanganan error, dan keamanan dasar aplikasi web.
- Menyusun dokumentasi, skenario pengujian, dan demonstrasi proyek secara sistematis.

### 3.3 Metrik Sukses

Target berikut adalah target awal yang dapat disesuaikan setelah FR tersedia.

| Area | Metrik | Target | Cara Ukur |
| --- | --- | --- | --- |
| Cakupan fitur | FR berprioritas *Must-have* selesai dan lolos skenario uji | 100% | Checklist FR dan demo |
| Kebenaran data | Selisih antara perhitungan manual data uji dan hasil sistem | 0 | Bandingkan laporan sistem dengan perhitungan manual/spreadsheet |
| Keamanan dasar | Query yang memakai input pengguna menggunakan prepared statement PDO | 100% | Review kode |
| Kesiapan proyek | Waktu dari menyalin proyek hingga aplikasi berjalan | ≤ 15 menit | Uji ulang langkah README |
| Stabilitas demo | Bug kritis pada alur utama saat demo | 0 | Uji fungsional sebelum demo |
| Kegunaan | Penguji menyelesaikan tugas utama tanpa bantuan | ≥ 80% dari 3–5 penguji | Uji kegunaan ringan |

*Bug kritis* berarti masalah yang membuat alur utama gagal, data hilang atau salah, atau aplikasi berhenti bekerja. Target kegunaan bersifat indikatif dan dapat disesuaikan dengan kondisi kelas.

## 4. Ruang Lingkup

> **Catatan:** rincian di bawah ini masih indikatif. Prioritas dan daftar fitur final ditetapkan setelah FR diterima.

### 4.1 In-Scope (Indikatif)

- Pengelolaan data keuangan sesuai FR, termasuk data master yang dibutuhkan (misalnya kategori atau akun).
- Ringkasan dan laporan keuangan, seperti total, tren, atau filter periode, sesuai FR.
- Autentikasi dan pembatasan akses jika FR mensyaratkan akun pengguna.
- Antarmuka web berbahasa Indonesia yang responsif dan mudah digunakan.
- Basis data MySQL dengan skema, relasi, dan data dummy untuk pengujian.
- Dokumentasi proyek: BRIEF, README, ERD, dan catatan pengujian.

### 4.2 Out-of-Scope (Awal)

- Aplikasi mobile native.
- Integrasi langsung dengan bank, e-wallet, *payment gateway*, atau layanan *open banking*.
- Sinkronisasi otomatis transaksi dari rekening pengguna.
- Nasihat investasi, rekomendasi pinjaman, atau fitur kecerdasan buatan.
- Akuntansi formal, audit pajak, atau pengelolaan banyak perusahaan.
- Infrastruktur produksi skala besar seperti *high availability* dan pemantauan terdistribusi.
- Fitur apa pun yang tidak tercantum dalam FR final.

Daftar *out-of-scope* dapat berubah hanya jika FR secara eksplisit memasukkan kebutuhan tersebut dan disepakati bersama dosen pengampu.

## 5. Pengguna, Stakeholder, dan Audiens

| Pihak | Peran | Kebutuhan Utama |
| --- | --- | --- |
| Pengguna akhir | Pihak yang mengelola data keuangannya melalui HartaKu | Pencatatan cepat, ringkasan akurat, data aman |
| Tim proyek | Mahasiswa yang merancang, membangun, dan menguji aplikasi | Scope jelas, pembagian tugas, konvensi kode |
| Dosen pengampu | Pemberi tugas dan evaluator | Kesesuaian dengan FR, penerapan kompetensi Data Technology |
| Audiens demo | Teman kelas, penguji, atau penonton presentasi | Alur yang mudah dipahami dan hasil yang terlihat jelas |
| Pemilik data | Pengguna yang data keuangannya disimpan | Kendali dan privasi atas data pribadinya |

### 5.1 Profil Pengguna Awal (Hipotesis)

Pengguna utama diasumsikan sebagai individu yang ingin mencatat pemasukan dan pengeluaran secara lebih terstruktur, nyaman memakai aplikasi web, dan peduli terhadap privasi data keuangannya. Jumlah, usia, tingkat literasi keuangan, dan kebutuhan spesifik pengguna belum ditetapkan dan perlu dikonfirmasi melalui FR.

## 6. Kebutuhan Fungsional (Menunggu)

Dokumen FR belum tersedia. Bagian ini akan menjadi acuan utama untuk fitur, prioritas, alur pengguna, dan kriteria penerimaan.

| ID | Kebutuhan Fungsional | Prioritas | Kriteria Terima | Status |
| --- | --- | --- | --- | --- |
| — | Belum tersedia | — | — | Menunggu FR |

Setelah FR diterima, bagian ini diperbarui dan ruang lingkup, metrik, serta rancangan database diselaraskan kembali.

## 7. Kebutuhan Non-Fungsional dan Batasan Teknis

| Aspek | Ketentuan |
| --- | --- |
| Platform | Aplikasi web; dijalankan secara lokal dengan Laragon; didukung browser modern |
| Teknologi | PHP 8.1+, MySQL 8, PDO; tanpa framework backend dan tanpa Composer; Tailwind CSS v4 CDN dan Reicon CDN untuk tampilan; `globals.css` untuk token/tema dan `components.css` untuk komponen UI |
| Keamanan | Prepared statement untuk semua input pengguna, validasi input, escape output HTML, `password_hash()` untuk password, serta perlindungan session/CSRF pada fitur yang membutuhkannya |
| Privasi | Demo memakai data dummy; tidak memakai data keuangan nyata; kumpulkan data pribadi seminimal mungkin |
| Integritas data | Gunakan foreign key, validasi angka dan tanggal, serta transaksi database untuk perubahan yang melibatkan beberapa tabel |
| Kegunaan dan aksesibilitas | Bahasa Indonesia, pesan error yang jelas, label form, kontras warna memadai, dapat dioperasikan dengan keyboard, responsif di layar kecil |
| Performa | Halaman merespons wajar untuk volume data lokal; tambahkan indeks dan optimasi query saat diperlukan |
| Pemeliharaan | Kode dan nama function berbahasa Inggris, dokumentasi dan komentar berbahasa Indonesia, struktur sederhana, hindari duplikasi logika query |
| Konfigurasi | Kredensial lokal disimpan di `config/database.local.php` dan tidak ikut Git |

Mata uang awal diasumsikan Rupiah (IDR) dan akan dikonfirmasi melalui FR.

## 8. Asumsi dan Risiko

### 8.1 Asumsi

- FR akan diterima sebelum pengembangan fitur inti dimulai.
- Proyek dijalankan sebagai aplikasi web lokal terlebih dahulu.
- MySQL 8 tersedia melalui Laragon.
- Tim memiliki akses ke lingkungan pengembangan yang sama atau setara.

### 8.2 Risiko dan Mitigasi

| Risiko | Dampak | Mitigasi |
| --- | --- | --- |
| FR terlambat atau berubah | Scope dan skema database ikut berubah | Tetapkan baseline FR, prioritaskan *Must-have*, catat setiap perubahan |
| *Scope creep* | Fitur inti tidak selesai | Gunakan prioritas MoSCoW dan tolak fitur di luar kesepakatan |
| Rancangan database berubah | Pengerjaan fitur harus diulang | Review ERD sebelum coding fitur, gunakan seed data untuk pengujian |
| Kesalahan perhitungan | Kepercayaan pengguna dan nilai proyek menurun | Uji dengan data yang hasilnya dihitung manual, periksa query agregasi |
| Kebocoran data atau kredensial | Masalah privasi dan keamanan | Prepared statement, escape output, data dummy, konfigurasi lokal di-ignore |
| Waktu pengerjaan terbatas | Milestone mundur | Kerjakan bertahap dalam increment kecil, pantau progres rutin |
| Perbedaan lingkungan komputer | Setup gagal di komputer lain | Dokumentasikan langkah di README, sediakan `schema.sql` dan konfigurasi contoh |

## 9. Deliverables dan Milestone

### 9.1 Deliverables

- `docs/BRIEF.md` — garis besar proyek.
- Dokumen Functional Requirements dan ERD — setelah tersedia.
- Kode sumber aplikasi.
- `database/schema.sql` dan data dummy untuk pengujian.
- Skenario pengujian dan catatan UAT.
- Laporan akhir dan bahan demo.

### 9.2 Milestone

| Tahap | Status |
| --- | --- |
| Fondasi proyek dan BRIEF | Selesai — 17 Desember 2026 |
| Baseline FR dan ruang lingkup | Menunggu FR |
| ERD dan skema database | Belum mulai |
| Fitur inti (*Must-have*) | Belum mulai |
| Pengujian dan UAT | Belum mulai |
| Laporan akhir dan demo | Belum mulai |

Tanggal target setiap tahap akan diisi setelah FR dan jadwal mata kuliah tersedia.

## 10. Pertanyaan Terbuka

- Apa saja FR final dan bagaimana prioritasnya?
- Apakah aplikasi untuk satu pengguna atau banyak pengguna dengan autentikasi dan peran?
- Jenis data keuangan apa saja yang dicatat dan bagaimana relasinya?
- Apakah dibutuhkan filter periode, ekspor data, atau format laporan tertentu?
- Apakah aplikasi hanya berjalan lokal atau akan di-hosting?
- Apa kriteria penilaian khusus dari dosen pengampu?
- Apa yang dimaksud "modern" dalam konteks proyek ini (misalnya tampilan, teknologi, atau pengalaman pengguna)?

## 11. Glosarium

| Istilah | Arti Singkat |
| --- | --- |
| FR (*Functional Requirements*) | Daftar kebutuhan fungsi yang harus disediakan aplikasi |
| ERD (*Entity Relationship Diagram*) | Diagram hubungan antar-entitas dalam rancangan database |
| PDO (*PHP Data Objects*) | Ekstensi PHP untuk mengakses database secara konsisten, termasuk MySQL |
| Prepared statement | Query SQL dengan tempat terpisah untuk nilai input sehingga aman dari SQL injection |
| Seed data | Data awal/dummy yang dimasukkan ke database untuk pengembangan atau pengujian |
| UAT (*User Acceptance Testing*) | Pengujian untuk memastikan aplikasi memenuhi kebutuhan pengguna |
| MoSCoW | Metode prioritas: *Must-have, Should-have, Could-have, Won't-have* |

## 12. Referensi dan Riwayat Dokumen

### Referensi

- `docs/DESIGN_SYSTEM.md` — acuan warna, tipografi, dan radius tampilan.
- `README.md` — cara menjalankan proyek dan konvensi kode.
- `config/database.example.php` — contoh konfigurasi database.
- Dokumen Functional Requirements — belum tersedia.

### Riwayat

| Versi | Tanggal | Perubahan | Status |
| --- | --- | --- | --- |
| 0.1 | 17 Desember 2026 | Dokumen awal: latar belakang, tujuan, ruang lingkup indikatif, stakeholder, risiko, dan milestone | Draft |
