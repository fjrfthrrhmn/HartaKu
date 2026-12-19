# Implementation Plan

**Task:** `Integrasi UI Domain Transaksi (FR-10 s.d. FR-15) — Daftar, Pencarian, Filter, Tambah, Ubah, dan Hapus Transaksi`
**Status:** `COMPLETE` (revisi cakupan FR-10 s.d. FR-15 disetujui dan diimplementasikan 2026-12-19; catatan regresi pre-existing ada di Execution Log)
**Created:** `2026-12-19`
**Updated:** `2026-12-19`

> **Mode:** `EXECUTED` - rencana disetujui lalu diimplementasikan pada Phase 1–6. Source code, script test, dan dokumen plan telah diperbarui; CSS/repository/actions/test domain tidak diubah.
>
> **Catatan revisi:** Cakupan diperluas dari semula hanya FR-10 & FR-15 menjadi **seluruh FR domain transaksi (FR-10 s.d. FR-15)** atas permintaan pengguna. Keputusan default yang telah disetujui sebelumnya (tanpa toggle tema manual, sidebar ke seluruh halaman dashboard existing, flash toast + alert, tombol `.btn .b-pri`, tanpa `Ekspor`) tetap dipertahankan. Bagian yang berubah ditandai jelas pada dokumen ini.

## 1. Discovery

- [x] `AGENTS.md` tidak ditemukan di root; konvensi dibaca dari `README.md`, `docs/ARCHITECTURE.md`, `docs/TEMPLATE.PLAN.md`, dan plan existing di `docs/plans/`.
- [x] Dokumentasi relevan dibaca: `docs/BRIEF.md`, `docs/FUNCTIONAL_REQUIRMENT.md` (v1.4.0), `docs/ERD.md` (v1.2.0), `docs/ARCHITECTURE.md`, `docs/DESIGN_SYSTEM.md`, `docs/TEMPLATE.PLAN.md`, `docs/plans/plan-Transaksi.md`, `docs/plans/plan-Dasbor.md`.
- [x] Arsitektur dan konvensi proyek diperiksa: PHP 8.1+ monolith modular tanpa framework/Composer, PDO prepared statement, halaman `src/app/dashboard/**/index.php`, modul `src/modules/**`, helper bersama `src/shared/*`, aset CSS di `src/assets/css/*`.
- [x] Codebase dan reusable patterns diperiksa: `src/app/dashboard/transactions/index.php`, `src/modules/transactions/{transaction_actions,transaction_service,transaction_repository}.php`, `src/shared/{view,url,csrf,flash,auth_guard}.php`, `src/app/(public)/auth/login/index.php` (pola integrasi aset UI), `src/app/dashboard/index.php`, `src/assets/js/auth.js`.
- [x] Referensi UI dan Design System diperiksa: `screen/transactions.html` (prototipe), `screen/DESIGN_SYSTEM.html` (token, komponen, pola accordion, stat card, tabel, empty state, dialog/drawer/sheet, toast, sidebar), `src/assets/css/globals.css`, `src/assets/css/components.css`, `src/assets/js/auth.js`.
- [x] Data contract dan perilaku existing diperiksa: `database/schema.sql` (`transactions`, `categories`), `src/modules/transactions/transaction_repository.php`, `transaction_service.php`, `transaction_actions.php`, dan `tests/e2e-transaksi.php` (47 skenario E2E domain FR-10 s.d. FR-15).

**Findings:**

- **Relevant files:**
  - `screen/transactions.html` — prototipe halaman transaksi: header judul + tombol `Tambah transaksi`, kartu filter/pencarian + tombol `Atur ulang`, 3 kartu ringkasan (jumlah transaksi ditampilkan, total pemasukan, total pengeluaran), tabel dengan badge tipe dan aksi baris ikon (`pen`, `trash`), empty state, **dialog drawer tambah/ubah** (`#dr`, judul `Tambah transaksi`/`Ubah transaksi`, field Kategori/Jumlah/Tanggal/Catatan, tombol `Batal`/`Simpan transaksi`), **dialog konfirmasi hapus** (`#dd`, tombol `Batal`/`Hapus`), toast, sidebar, dan tema gelap. Catatan prototipe: posisi kartu filter berada **di atas** kartu ringkasan, filter lanjutan langsung terlihat (bukan accordion), dan seluruh data diproses di sisi klien (array `TX` dummy).
  - `screen/DESIGN_SYSTEM.html` — sumber utama komponen dan token: `.card`, `.btn`/`.b-pri`/`.b-out`/`.b-gho`/`.b-des`/`.ico`, `.inp`, `.fl`, `.hint`, `.bdg`/`.bd-ok`/`.bd-er`/`.bd-in`, `.nav`, `.tab`, `.alert`, `.toast-stack`/`.toast`, `dialog` (termasuk pola drawer/sheet), pola tabel data (`thead` `bg-muted/60`, `divide-y`, `min-w`), pola stat card, pola accordion native `<details>/<summary>`, empty state, dan pola layout sidebar/mobile header.
  - `src/assets/css/globals.css` — token warna/radius/font light & dark (via `.dark` dan `@media (prefers-color-scheme: dark)`), `@custom-variant dark`, `@theme inline` mapping Tailwind v4, base style `body`, scrollbar, selection.
  - `src/assets/css/components.css` — kelas komponen siap pakai: `.btn`, `.btn-primary`/`.b-pri`, `.btn-secondary`/`.b-sec`, `.btn-outline`/`.b-out`, `.btn-ghost`/`.b-gho`, `.btn-destructive`/`.b-des`, `.btn-link`, `.ico`, `.inp`, `.inp-icon`, `.fl`, `.hint`, `.link`, `.card`, `.bdg` + varian `.bd-ok`/`.bd-wa`/`.bd-er`/`.bd-in`/`.bd-vi`/`.bd-mu`, `.menu`, `.tab`, `.nav`, `.alert`, `.toast-stack`/`.toast`, `dialog` (lebar `min(92vw, 26rem)`, border, radius, `::backdrop` blur).
  - `src/app/dashboard/transactions/index.php` — halaman transaksi saat ini masih HTML polos tanpa stylesheet/aset UI; sudah memuat seluruh alur FR-10 s.d. FR-15: filter GET (`type`, `category_id`, `date_from`, `date_to`, `q`), form tambah/ubah POST inline dengan CSRF, tabel semantik `#transactions-list` (kolom Tanggal, Tipe, Kategori, Jumlah, Catatan, Aksi; atribut `data-transaction-id` dan `data-field`), empty state `#transactions-empty` dengan teks `Belum ada transaksi.`, aksi `Ubah`/`Hapus`, flash message, dan pesan error.
  - `src/modules/transactions/transaction_actions.php` — mengembalikan state `errors`, `old`, `editing`, `filters`; memproses create/update/delete via POST + CSRF lalu redirect ke halaman transaksi dengan flash; mode edit via `?edit=id`; pada edit tidak ditemukan redirect + flash error; pada POST update invalid mengisi `editing` dan `old`; pada CSRF invalid mengembalikan error tanpa mengisi `editing`.
  - `src/modules/transactions/transaction_service.php` — `normalizeTransactionFilters()`, `getTransactionsForUser()`, `getCategoriesForUser()`, `validateTransactionInput()`, create/update/delete; pesan validasi existing antara lain `Kategori wajib dipilih.`, `Jumlah harus lebih besar dari 0.`, `Jumlah maksimal 2 angka desimal.`, `Tanggal wajib diisi.`, `Tanggal tidak valid.`, `Catatan maksimal 255 karakter.`, `Kategori tidak ditemukan.`, `Transaksi tidak ditemukan.`, `Permintaan tidak valid. Silakan coba lagi.`.
  - `src/modules/transactions/transaction_repository.php` — query PDO prepared: daftar transaksi milik user (JOIN `categories`, urut `tanggal DESC, id DESC`), filter tipe/kategori/rentang tanggal/kata kunci (escape LIKE untuk `%`, `_`, `\`), scoped `user_id`.
  - `tests/e2e-transaksi.php` — baseline regresi 47 skenario (FR-10 s.d. FR-15) dengan PHP CLI + cURL. Assertion UI yang harus dipertahankan:
    - **FR-10/FR-15:** `Belum ada transaksi.`, `Rp 5.000.000,00`, `Rp 15.000,50`, `pemasukan`, `2026-12-01`, nama kategori & catatan tampil, isolasi user (body user A tidak memuat data user B).
    - **FR-11:** pesan sukses `Transaksi berhasil ditambahkan.`; seluruh pesan validasi negatif; pesan CSRF `Permintaan tidak valid`; field form `category_id`, `jumlah`, `tanggal`, `catatan`, `action`, `csrf_token`.
    - **FR-12:** `GET ?edit=<id>` harus memuat teks `Ubah Transaksi`, `value="Gaji Desember E2E"`, `value="5000000"`, `2026-12-01`, dan string persis `name="transaction_id" value="<id>"`; pesan `Transaksi berhasil diperbarui.`, `Jumlah harus lebih besar dari 0.`, `Transaksi tidak ditemukan.`.
    - **FR-13:** pesan `Transaksi berhasil dihapus.`, `Transaksi tidak ditemukan.`, `Permintaan tidak valid`; transaksi terhapus hilang dari body.
    - **FR-14:** pesan `Tipe transaksi tidak valid.`, `Tanggal mulai tidak valid.`, `Tanggal mulai harus sebelum atau sama dengan tanggal akhir.`; hasil filter tipe/kategori/tanggal/kombinasi/no-result.
    - **FR-15:** pesan `Kata kunci maksimal 100 karakter.`; hasil pencarian catatan/nama kategori; `%` literal; `q` kosong.
    - **Umum:** format hidden input `name="csrf_token" value="..."` (regex test mengambil token pertama di halaman).
  - `src/app/(public)/auth/login/index.php` — satu-satunya halaman yang sudah memakai gaya HartaKu: memuat `globals.css`, Tailwind CSS v4 browser CDN (`https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4`), Reicon CDN (`https://unpkg.com/reicon/cdn/reicon.js`), Google Fonts `Geist`/`JetBrains Mono`/`Lora`, memakai kelas `.fl`, `.inp`, `.btn .btn-primary .btn-block`, `.toast-stack`/`.toast`, `.link`, serta helper `e()` dan `appUrl()`.
- **Current behavior:** halaman transaksi berfungsi penuh secara fungsional (daftar, filter, pencarian, tambah, ubah, hapus) tetapi tampil sebagai HTML polos tanpa token/komponen Design System; form tambah/ubah berupa section inline (bukan dialog), hapus langsung via tombol POST tanpa dialog konfirmasi, belum ada ringkasan hasil, belum ada layout aplikasi, dan belum ada pemisahan visual antara pencarian utama (FR-15) dan filter lanjutan (FR-14).
- **Dependencies:** `auth_guard` (FR-02/03), sesi & CSRF, flash, `view.php` (`e()`), `url.php` (`appUrl()`), tabel `transactions` dan `categories`, data transaksi/kategori hasil query existing; tidak ada dependensi JavaScript framework.
- **Limitations / constraints discovered:**
  - Prototipe menghitung ringkasan, memfilter, dan memvalidasi di klien; halaman nyata memakai render server (GET/POST + reload). Integrasi UI **tidak** boleh mengubah mekanisme backend menjadi filter/pencarian JavaScript sisi klien; validasi server tetap sumber kebenaran.
  - Prototipe memakai token tambahan yang belum ada di `globals.css` (`--bw`, `--canvas`, `--cx-*`) dan kelas `dialog.drawer`; rencana ini mengutamakan token existing dan komponen `dialog` existing di `components.css`, tanpa menambah token chart yang tidak relevan dan tanpa mengubah `components.css`.
  - `globals.css` saat ini mendefinisikan dark mode lewat `.dark` **dan** `@media (prefers-color-scheme: dark)`. Tombol ganti tema manual berpotensi konflik pada mode sistem gelap; keputusan default yang telah disetujui: tidak ada toggle tema manual.
  - Prototipe memiliki tombol `Ekspor` yang tidak memiliki FR/backend pendukung → dikecualikan.
  - Dialog tambah/ubah dan konfirmasi hapus membutuhkan JavaScript untuk pengalaman modal; rencana menyediakan fallback server-rendered (`?create=1`, `?edit=id`, `<dialog open>`) agar form tetap dapat diakses tanpa JS dan tetap lolos test cURL.
  - Beberapa assertion E2E existing bergantung pada teks/ID/atribut spesifik; integrasi UI harus mempertahankannya (lihat 3.6 dan Risks & Validation).

## 2. Task Understanding

- **Problem:** Seluruh fungsionalitas domain transaksi (FR-10 s.d. FR-15) sudah berjalan di backend dan halaman HTML polos, tetapi belum terintegrasi dengan Design System HartaKu (`screen/DESIGN_SYSTEM.html`), belum mengikuti referensi prototipe (`screen/transactions.html`) secara selaras, dan belum memiliki ringkasan hasil, hirarki visual pencarian vs filter lanjutan, dialog tambah/ubah/hapus, serta umpan balik visual yang konsisten.
- **Expected Outcome:** Halaman `src/app/dashboard/transactions/index.php` tampil konsisten dengan Design System HartaKu (light/dark via token existing, tipografi Geist/JetBrains Mono, komponen `.card`, `.btn`, `.inp`, `.fl`, `.bdg`, `.alert`, `.nav`, `dialog`, tabel data, empty state) dan mencakup **seluruh FR domain transaksi (FR-10 s.d. FR-15)**: daftar transaksi, pencarian, filter (accordion di bawah overview), tambah transaksi (dialog), ubah transaksi (dialog prefill), dan hapus transaksi (dialog konfirmasi), dengan susunan sesuai arahan Dev: **kartu ringkasan (overview) di atas, kartu filter di bawahnya, dan filter lanjutan berada dalam accordion "Semua filter"**; seluruh perilaku backend dan 47 skenario E2E existing tetap lulus.
- **Target FR:**
  - **FR-10** Melihat Daftar Transaksi — kartu ringkasan, tabel detail, badge tipe, empty state, navigasi.
  - **FR-11** Menambah Transaksi — dialog form tambah dengan kategori, jumlah, tanggal, catatan; validasi server & error; flash sukses.
  - **FR-12** Mengubah Transaksi — aksi `Ubah`, dialog prefill data tersimpan, simpan perubahan, batal, validasi & flash sukses.
  - **FR-13** Menghapus Transaksi — aksi `Hapus`, dialog konfirmasi, batal, konfirmasi kirim POST + flash sukses, penanganan error/BR-01.
  - **FR-14** Memfilter Transaksi — kartu filter dengan accordion `Semua filter` berisi Tipe, Kategori, Tanggal mulai, Tanggal akhir; tombol `Filter`; `Atur Ulang`; error validasi; status accordion mengikuti filter aktif.
  - **FR-15** Mencari Transaksi — input `#q` langsung terlihat di kartu filter; pencarian catatan/nama kategori; kombinasi dengan filter; pesan panjang maksimal; reset.
- **Behavior Changes (user-facing):**
  - Pengguna melihat 3 kartu ringkasan dari daftar transaksi yang sedang ditampilkan: jumlah transaksi, total pemasukan, total pengeluaran.
  - Pengguna melihat input pencarian kata kunci (FR-15) langsung di kartu filter; filter tipe/kategori/rentang tanggal (FR-14) tersedia di dalam accordion `<details>` berlabel `Semua filter` yang otomatis terbuka bila ada filter lanjutan aktif.
  - Tabel transaksi tampil dengan badge tipe (Pemasukan/Pengeluaran), jumlah rata kanan berfont monospace dan warna semantik, tanggal, catatan kosong menjadi `-`, serta aksi `Ubah` dan `Hapus` bergaya tombol/ikon yang tetap berfungsi.
  - Tombol `Tambah Transaksi` di header dan empty state membuka dialog form tambah; aksi `Ubah` membuka dialog form prefill; aksi `Hapus` membuka dialog konfirmasi sebelum form POST dikirim. Tanpa JS, tautan/`dialog open` server-rendered tetap menyediakan akses ke form.
  - Daftar kosong menampilkan empty state visual dengan teks tetap `Belum ada transaksi.` beserta saran mengubah filter atau mencatat transaksi pertama dan tombol `Tambah Transaksi`.
  - Flash sukses/error tampil sebagai `.toast` konsisten dengan Design System; error validasi filter/form tampil sebagai `.alert` tanpa mengubah teks pesan.
- **Behavior Changes (non-user-facing):** penambahan fungsi agregasi presentasi `summarizeTransactions()` di service (additive, tanpa query baru) dan aset JS halaman `src/assets/js/transactions.js` untuk toggle sidebar mobile serta buka/tutup dialog (tanpa logika data/filter); tidak ada perubahan skema database, endpoint, kontrak query, atau file backend lain.
- **Out of Scope:**
  - Implementasi ulang logika backend/repository/service transaksi (sudah selesai di `docs/plans/plan-Transaksi.md`); validasi dan query existing tidak diubah.
  - Perubahan skema database, penambahan pagination, sorting kolom, grafik, atau fitur `Ekspor`.
  - Redesign halaman domain lain (dasbor, kategori, anggaran, target tabungan, analisis, profil) atau membuat layout global bersama untuk seluruh dashboard.
  - Penambahan token chart (`--cx-*`), `--canvas`, `--bw` ke `globals.css`; perubahan `components.css` atau `globals.css` (kecuali disetujui pada open question).
  - Toggle tema manual (`data-theme` + `localStorage`) — mengikuti keputusan default yang telah disetujui.
  - Pembuatan file source/test aktual pada tahap plan ini.

## 3. Technical Approach

- **Selected Approach:** Integrasi UI **server-rendered** pada satu halaman (`src/app/dashboard/transactions/index.php`) memakai token & komponen existing (`globals.css`, `components.css`) ditambah utility Tailwind CSS v4 browser CDN dan ikon Reicon, mengikuti pola pemuatan aset halaman login. Susunan halaman mengikuti arahan Dev (overview cards → filter card dengan accordion `Semua filter` → tabel/empty state) dengan aksi CRUD memakai komponen native `<dialog>` yang sudah ditata di `components.css` (pola prototipe untuk tambah/ubah/hapus). Pencarian dan filter tetap memakai `<form method="get">` existing; tambah/ubah/hapus tetap memakai `<form method="post">` + CSRF + redirect existing. JavaScript halaman (`transactions.js`) hanya mengelola interaksi UI (sidebar mobile, buka/tutup dialog, konfirmasi hapus) tanpa memproses data transaksi. Ringkasan dihitung di PHP dari `$transactions` (hasil query terfilter yang sedang ditampilkan) melalui fungsi service baru yang murni.
- **Architecture:**
  - **View/Page (MODIFY):** `src/app/dashboard/transactions/index.php` — struktur HTML semantik + kelas UI + pemuatan aset + agregasi presentasi via service + markup dialog tambah/ubah & konfirmasi hapus. Tetap memanggil `handleTransactionActions()`, `getCategoriesForUser()`, `getTransactionsForUser()` tanpa mengubah urutan/guard/CSRF.
  - **Domain Service (MODIFY, additive):** `src/modules/transactions/transaction_service.php` — tambah `summarizeTransactions(array $transactions): array` (menghitung `count`, `total_income`, `total_expense` dari `category_type` dan `jumlah`).
  - **Client Script (CREATE):** `src/assets/js/transactions.js` — interaksi shell & dialog: toggle sidebar mobile (`data-open`), buka/tutup dialog transaksi (`[data-open-dialog]`, `[data-close-dialog]`, auto-open via `data-auto-open`), dialog konfirmasi hapus (menyimpan referensi form baris dan memanggil `form.submit()` saat dikonfirmasi). Semua fungsi ber-JSDoc; tanpa logika filter/data dan tanpa `innerHTML` dari data pengguna.
  - **Assets (REUSE):** `src/assets/css/globals.css`, `src/assets/css/components.css`, `src/assets/js/auth.js` (`initToasts`), CDN Tailwind/Reicon/Google Fonts, helper `e()`, `appUrl()`, `csrfToken()`.
  - **Backend Existing (REUSE, tidak diubah):** `transaction_actions.php`, `transaction_repository.php`, `shared/*`.
  - **Test (CREATE, fase terpisah):** `tests/e2e-ui-transaksi.php` — skenario E2E UI untuk FR-10 s.d. FR-15; `tests/e2e-transaksi.php` tidak diubah dan dijalankan sebagai regresi.
- **Data Flow (FR-10 daftar):** `GET /src/app/dashboard/transactions/index.php[?filter]` → `requireAuth()` + `startSession()` → `handleTransactionActions($pdo, $userId)` menormalkan `$_GET` menjadi `$state['errors']`, `$state['filters']` → `getCategoriesForUser()` + `getTransactionsForUser($pdo, $userId, $filters)` (query existing, urut terbaru) → `summarizeTransactions($transactions)` menghasilkan ringkasan tampilan → halaman merender kartu ringkasan, kartu filter, badges/errors, tabel/empty state, serta dialog form. Tidak ada request tambahan dan tidak ada perubahan query.
- **Data Flow (FR-15 pencarian & FR-14 filter):** Pengguna mengisi `#q` dan/atau kontrol filter lanjutan di dalam `<details>` → menekan `Enter`/tombol `Filter` → browser mengirim `GET` dengan parameter existing (`q`, `type`, `category_id`, `date_from`, `date_to`) → server menormalkan/memvalidasi (pesan error existing) → `listTransactions()` menerapkan filter/pencarian aman existing → halaman merender hasil, ringkasan mengikuti hasil, nilai kontrol dipertahankan, dan `<details>` otomatis `open` bila filter lanjutan aktif. `Atur Ulang` mengarah ke URL dasar halaman tanpa query.
- **Data Flow (FR-11 tambah):** Tombol `Tambah Transaksi` (anchor `href="?create=1"` + `data-open-dialog="transaction-dialog"`; JS mencegah navigasi dan membuka dialog) → tanpa JS halaman dimuat dengan `?create=1` dan dialog server-rendered `open` → form `method="post" action=""` berisi `csrf_token`, `action=create`, `category_id`, `jumlah`, `tanggal`, `catatan` → `handleTransactionActions()` memvalidasi via service → sukses: `setFlash('success', 'Transaksi berhasil ditambahkan.')` + redirect ke halaman transaksi → flash toast + daftar/ringkasan diperbarui. Gagal: halaman dirender ulang dengan `$state['errors']` dan `$old`, dialog server-rendered `open` (auto-open) menampilkan error di dalam dialog dan nilai lama dipertahankan.
- **Data Flow (FR-12 ubah):** Aksi baris `Ubah` = tautan `?edit=<id>` (existing) → `handleTransactionActions()` memuat transaksi milik user ke `$editing`/`$old` (atau redirect + flash `Transaksi tidak ditemukan.` bila bukan milik user/tidak ada) → halaman merender dialog `open` berjudul `Ubah Transaksi` dengan `action=update`, `transaction_id`, nilai prefill → submit POST → sukses: flash `Transaksi berhasil diperbarui.` + redirect; gagal: error + old dipertahankan (dialog tetap terbuka). `Batal` = tautan kembali ke URL dasar halaman.
- **Data Flow (FR-13 hapus):** Tombol `Hapus` di baris berada di dalam `<form method="post" action="">` existing (hidden `csrf_token`, `action=delete`, `transaction_id`) → dengan JS, submit dicegah dan dialog konfirmasi dibuka; tombol konfirmasi `Hapus` memanggil `form.submit()` → POST ke `handleTransactionActions()` → sukses: flash `Transaksi berhasil dihapus.` + redirect; gagal (CSRF/BR-01/tidak ditemukan): pesan error existing tampil di alert tanpa error SQL. Tanpa JS, submit form langsung berjalan seperti perilaku existing.
- **Database / API:** Tidak ada perubahan skema, tabel, indeks, atau query. Semua data berasal dari `listTransactions()` existing. `summarizeTransactions()` hanya mengolah array hasil query di memori; total dihitung sebagai jumlah `jumlah` untuk `category_type === 'pemasukan'` dan `category_type === 'pengeluaran'`, `count` = jumlah elemen array. Karena daftar belum berpaginasi, ringkasan identik dengan keseluruhan hasil filter; bila pagination ditambahkan kelak, agregasi harus dipindah ke query SQL (dicatat sebagai asumsi).
- **UI / State:**
  - **Tanpa state JS untuk data:** tabel, badge, ringkasan, empty state, nilai form, judul dialog, dan status buka dialog dirender server dari `$transactions`, `$filters`, `$categories`, `$state['errors']`, `$old`, `$editing`, `$error`, `$success`, serta derivasi UI berikut (dihitung di halaman, bukan di backend):
    - `$hasAdvancedFilters = $filters['type'] !== '' || $filters['category_id'] > 0 || $filters['date_from'] !== '' || $filters['date_to'] !== '';` → atribut `open` pada `<details id="transaction-advanced-filter">`.
    - `$isCreateRequest = isset($_GET['create']) && $_GET['create'] === '1';`
    - `$isTransactionPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array((string) ($_POST['action'] ?? ''), ['create', 'update'], true);`
    - `$openTransactionDialog = $editing !== null || $isCreateRequest || $isTransactionPost;` → dialog tambah/ubah dirender dengan `open` + `data-auto-open="true"`; JS meng-upgrade menjadi modal (`close()` lalu `showModal()`) saat halaman dimuat.
    - Catatan: `$state['errors']` dari GET filter invalid tidak boleh membuka dialog transaksi; derivasi di atas memastikan hanya `edit`, `create=1`, atau POST create/update yang membukanya.
  - **Accordion `Semua filter`:** `<details id="transaction-advanced-filter" <?= $hasAdvancedFilters ? 'open' : '' ?>>` dengan `<summary>Semua filter</summary>`; pola native Design System sehingga tetap dapat diakses tanpa JS dan status buka/tertutup tidak memengaruhi nilai form.
  - **Form GET tunggal:** pencarian `q` dan seluruh kontrol filter berada dalam satu `<form id="transaction-filter" method="get" action="">`; tombol submit `Filter` dan tautan `Atur Ulang` mengirim/mengosongkan semua parameter sekaligus.
  - **Empty state:** satu blok `#transactions-empty` mempertahankan teks `Belum ada transaksi.`; isi tambahan (ikon, saran, tombol tambah) bersifat pelengkap dan tidak menghapus teks assertion.
  - **Dialog tambah/ubah (`<dialog id="transaction-dialog">`):** satu dialog dipakai untuk create & edit sesuai state server; memuat judul `Tambah Transaksi`/`Ubah Transaksi`, deskripsi singkat, area error validasi, form POST existing (field & hidden input sama), tombol submit `Tambah Transaksi`/`Simpan Perubahan` dan tautan `Batal`. Memakai gaya `dialog` existing dari `components.css`; tanpa mengubah CSS.
  - **Dialog konfirmasi hapus (`<dialog id="delete-dialog">`):** satu dialog shared; judul `Hapus Transaksi?`, deskripsi target transaksi (diisi JS via `textContent` dari atribut `data-transaction-label` yang sudah di-escape server), tombol `Batal` (`btn b-out`) dan `Hapus` (`btn b-des`). Form POST hapus tetap per baris di DOM untuk fallback tanpa JS dan kebutuhan test.
  - **Aksi baris:** `Ubah` tetap tautan `?edit=<id>`; `Hapus` tetap form POST dengan CSRF/action/transaction_id; keduanya mempertahankan teks `Ubah`/`Hapus` di DOM (terlihat atau `sr-only`) + ikon.
  - **Flash & error:** `$error`/`$success` dirender sebagai `.toast-stack`/`.toast` (auto-dismiss via `auth.js`); `$state['errors']` dirender sebagai `.alert` di area konten dan/atau di dalam dialog transaksi (bila error form) dengan teks verbatim.
  - **Form fields:** atribut existing dipertahankan (`category_id` required, `jumlah` type number required min=0 step=0.01, `tanggal` type date required, `catatan` type text maxlength=255, hidden `csrf_token`/`action`/`transaction_id`); opsi kategori dapat dikelompokkan dengan `<optgroup label="Pemasukan">`/`<optgroup label="Pengeluaran">` (nilai & urutan data dari `$categories` tetap) — bila tidak diperlukan, tetap daftar datar existing; gunakan `e()` untuk semua output.
- **Security:** tidak ada perubahan model keamanan. `requireAuth()` tetap di awal; seluruh output dinamis tetap melalui `e()`; form mutasi tetap POST + `csrf_token`; pencarian/filter tetap GET tanpa mutasi; tidak ada query baru; tidak ada data pengguna lain yang dirender (BR-01 tetap di repository); JS hanya toggle atribut UI dan menggunakan `textContent` (bukan `innerHTML`) untuk label transaksi pada dialog hapus; `?create=1` hanya membuka dialog kosong tanpa mengubah data; link eksternal CDN memakai skema HTTPS yang sama dengan halaman login; dialog tidak memuat data transaksi pengguna lain.
- **JSDoc & Copywriting Conventions:**
  - Semua fungsi baru di PHP (`summarizeTransactions`) wajib memiliki docblock `/** ... */` dengan ringkasan tujuan, `@param` per parameter, `@return` tipe/struktur, dan `@throws` hanya bila relevan (tidak ada exception baru yang dilempar).
  - Semua fungsi baru di `src/assets/js/transactions.js` wajib memiliki JSDoc `@param {HTMLElement} ...`/tipe spesifik, `@returns {void}`, dan `@throws` bila relevan (tidak ada).
  - Copywriting UI dalam **bahasa Indonesia formal** dan konsisten dengan teks existing/prototipe yang sudah baku (`Transaksi`, `Kelola transaksi pemasukan dan pengeluaran.`, `Semua filter`, `Kata kunci`, `Filter`, `Atur Ulang`, `Tambah Transaksi`, `Ubah Transaksi`, `Simpan Perubahan`, `Batal`, `Hapus`, `Hapus Transaksi?`, `Ubah`, `Hapus`, `Belum ada transaksi.`, `Opsional`, `Simpan Perubahan`); identifier kode, nama field, nama fungsi, nama kelas, dan atribut data dalam **bahasa Inggris**.
  - Tidak ada hardcoded warna/spacing bila token/kelas komponen tersedia: gunakan `var(--...)` / kelas `.card`, `.btn`, `.inp`, `.bdg`, `.alert`, `.nav`, `dialog`, dan utility Tailwind berbasis token (`bg-card`, `text-muted-foreground`, `border-border`, `bg-muted/60`, `text-emerald-500`, `text-rose-500` untuk semantik pemasukan/pengeluaran sesuai prototipe dan varian `.bd-ok`/`.bd-er`).
  - Pisahkan tanggung jawab: agregasi presentasi di service (`summarizeTransactions`), rendering di halaman, interaksi non-data di `transactions.js`, data/query/mutasi di repository/actions/service existing.

### 3.1 Peta Keterkaitan FR ↔ Prototipe ↔ Design System ↔ UI HartaKu

| FR | Kebutuhan (Functional Requirement) | Elemen di `screen/transactions.html` | Komponen/Token di `screen/DESIGN_SYSTEM.html` | Rencana UI di `src/app/dashboard/transactions/index.php` | Data / Perilaku Existing yang Dipakai |
|---|---|---|---|---|---|
| **FR-10** | Pengguna dapat melihat daftar transaksi pemasukan dan pengeluaran beserta detailnya. | Header `Transaksi` + subjudul; 3 kartu ringkasan (`sN`, `sI`, `sE`); tabel `#tb` dengan kolom Tanggal, Tipe (badge), Kategori, Catatan, Jumlah, Aksi; empty state `#em`; sidebar & navigasi. | `.card`; stat card grid `grid gap-3 sm:grid-cols-3`; data table (`overflow-x-auto rounded-xl bg-card ln`, `thead bg-muted/60`, `divide-y`); `.bdg .bd-ok` (Pemasukan) & `.bdg .bd-er` (Pengeluaran); `.btn .b-gho .ico` untuk aksi ikon; empty state (`empty-wallet`, `Belum ada transaksi`); font mono `tabular-nums`; `.nav`, sidebar. | Kartu ringkasan (jumlah ditampilkan, total pemasukan, total pengeluaran) di atas; tabel semantik `#transactions-list` di dalam wrapper `.card` + `overflow-x-auto`; badge tipe; jumlah format Rupiah existing; tanggal `<time>`; catatan `-` bila kosong; aksi `Ubah`/`Hapus` bergaya tombol; `#transactions-empty` dengan teks `Belum ada transaksi.` + ikon, saran, tombol `Tambah Transaksi`; nav aplikasi dengan item aktif `Transaksi`. | `$transactions` dari `getTransactionsForUser()`; `$formatRupiah`; `$categories`; `category_type`, `category_name`, `jumlah`, `tanggal`, `catatan`, `id`; flash/error existing. Ringkasan dari `summarizeTransactions()`. |
| **FR-11** | Pengguna dapat mencatat transaksi pemasukan atau pengeluaran baru dengan kategori, jumlah, tanggal, dan catatan. | Tombol header `Tambah transaksi` (`openTx()`); dialog drawer `#dr` dengan judul `Tambah transaksi`, field Kategori/Jumlah/Tanggal/Catatan, hint `Harus lebih besar dari 0.`, tombol `Batal`/`Simpan transaksi`; toast `Transaksi berhasil ditambahkan.`; validasi klien. | `dialog` (`components.css`), `.fl`, `.inp`, `.hint`, `.btn .b-pri`, `.btn .b-gho`, `.alert`/`.toast`, form grid 2 kolom (`grid gap-4 sm:grid-cols-2`), `.card`/border. | Tombol `Tambah Transaksi` di header & empty state (anchor `?create=1` + `data-open-dialog="transaction-dialog"`); `<dialog id="transaction-dialog">` berisi form POST existing `action=create` (`csrf_token`, `category_id`, `jumlah`, `tanggal`, `catatan`), error validasi di dalam dialog, tombol `Tambah Transaksi` (`btn b-pri`) dan `Batal`; dialog server-rendered `open` saat `?create=1` atau POST create gagal/validasi. | `handleTransactionActions()` action `create`; `validateTransactionInput()` + `createTransactionForUser()`; `$categories`; `$old`; `$state['errors']`; flash `Transaksi berhasil ditambahkan.`; CSRF existing. |
| **FR-12** | Pengguna dapat mengubah data transaksi yang tersimpan. | Aksi baris `data-edit` ikon `pen` membuka `#dr` dengan judul `Ubah transaksi` + data prefill; tombol `Simpan transaksi`; toast `Transaksi berhasil diperbarui.`. | Sama seperti dialog FR-11; `.btn .b-gho .ico` + `pen`; `.fl`, `.inp`, `.alert`. | Aksi baris `Ubah` = tautan `?edit=<id>` (mempertahankan teks `Ubah`); saat `$editing !== null` dialog `open` berjudul `Ubah Transaksi`, form POST `action=update` + hidden `transaction_id` + nilai prefill `$old`; tombol `Simpan Perubahan` & `Batal` (tautan ke URL dasar); error validasi di dalam dialog. | `handleTransactionActions()` mode `?edit=id` dan action `update`; `$editing`, `$old`, `$state['errors']`; `updateTransactionForUser()`; flash `Transaksi berhasil diperbarui.`; pesan `Transaksi tidak ditemukan.`; CSRF existing; assertion test `name="transaction_id" value="<id>"`. |
| **FR-13** | Pengguna dapat menghapus transaksi yang tidak diperlukan. | Aksi baris `data-del` ikon `trash` membuka dialog `#dd` (`Hapus transaksi?`, deskripsi target, tombol `Batal`/`Hapus` berkelas `b-des`); toast `Transaksi berhasil dihapus.`. | `dialog`; `.btn .b-des`, `.btn .b-out`, `.btn .b-gho .ico`; ikon `trash`; `.toast`; `.alert`. | Aksi baris `Hapus` berada di dalam form POST existing (`csrf_token`, `action=delete`, `transaction_id`) + atribut `data-delete-trigger`/`data-transaction-label`; `<dialog id="delete-dialog">` shared berjudul `Hapus Transaksi?` dengan tombol `Batal` dan `Hapus` (`btn b-des`); JS mencegah submit langsung lalu konfirmasi memanggil `form.submit()`; tanpa JS form tetap submit langsung. | `handleTransactionActions()` action `delete`; `deleteTransactionForUser()`; flash `Transaksi berhasil dihapus.`; error `Permintaan tidak valid...` dan `Transaksi tidak ditemukan.`; BR-01 existing (scoped `user_id`). |
| **FR-14** | Pengguna dapat memfilter daftar transaksi berdasarkan tipe, kategori, dan rentang tanggal. | Kontrol `#ft` (Tipe), `#fc` (Kategori), `#df` (Dari tanggal), `#dt` (Sampai tanggal) di kartu filter; tombol `Atur ulang`; hasil/ringkasan berubah. | `.inp`, `.fl`, `.hint`; `.btn .b-out`; grid kartu filter; accordion native `<details>/<summary>` (bagian "Accordion" `DESIGN_SYSTEM.html`). | Kartu filter **di bawah** kartu ringkasan; `<details id="transaction-advanced-filter" <?= $hasAdvancedFilters ? 'open' : '' ?>>` + `<summary>Semua filter</summary>` berisi `#type` (`name="type"`, opsi Semua tipe/Pemasukan/Pengeluaran), `#filter_category_id` (`name="category_id"`, opsi Semua kategori + `$categories`), `#date_from` (`name="date_from"`), `#date_to` (`name="date_to"`); nilai/selected dipertahankan; tombol `Filter`; tautan `Atur Ulang`; error di `.alert`. | `normalizeTransactionFilters($_GET)`; `$filters['type']`, `category_id`, `date_from`, `date_to`; `listTransactions()` WHERE dinamis existing; pesan validasi existing (`Tipe transaksi tidak valid.`, `Tanggal mulai tidak valid.`, `Tanggal akhir tidak valid.`, `Tanggal mulai harus sebelum atau sama dengan tanggal akhir.`); `$categories`; hasil kosong memakai empty state. |
| **FR-15** | Pengguna dapat mencari transaksi berdasarkan kata kunci pada catatan atau nama kategori. | Input `#q` (`type="search"`, `maxlength="100"`, ikon `search`, placeholder "Catatan atau nama kategori") di kartu filter; tombol `Atur ulang`; ringkasan dan tabel ikut berubah sesuai hasil. | `.inp`, `.fl`, `.hint`; pola input ikon (`relative` + `re-icon` absolut kiri, `pl-9`); `.btn .b-out`; grid kartu filter (`card grid gap-3 ...`). | Input `#q` (`name="q"`, `type="search"`, `maxlength="100"`, `value="<?= e($filters['q']) ?>"`) di bagian atas kartu filter (selalu terlihat, di luar accordion) dengan label `Kata kunci`, ikon `search`, placeholder `Cari catatan atau nama kategori`; tombol submit `Filter`; tautan `Atur Ulang`; error pencarian tetap tampil di area alert; ringkasan/tabel/empty state mengikuti hasil `q`. | `$filters['q']` dari `normalizeTransactionFilters($_GET)`; `listTransactions()` LIKE aman pada `t.catatan` dan `c.nama` (FR-15 existing); error `Kata kunci maksimal 100 karakter.`; nilai input dipertahankan setelah submit. |

### 3.2 Komponen Design System yang Digunakan Ulang

| Komponen | Sumber | Penggunaan di Halaman Transaksi | Catatan Reuse |
|---|---|---|---|
| `.card` | `components.css`, `DESIGN_SYSTEM.html` | Kartu ringkasan (3), kartu filter, wrapper tabel/empty state, kartu identitas sidebar, area konten dialog. | Tanpa modifikasi CSS. Padding diatur utility (`p-4`/`p-5`) bila perlu. |
| `.btn`, `.b-pri`, `.b-out`, `.b-gho`, `.b-des`, `.ico`, `.btn-block`, `.btn-primary`, `.btn-secondary`, `.btn-outline`, `.btn-ghost`, `.btn-destructive` | `components.css` | Tombol submit/filter/cari (`b-pri`), tombol reset/batal (`b-out`/`b-gho`), aksi ikon baris (`b-gho ico`), tombol simpan form (`b-pri`), tombol konfirmasi hapus (`b-des`), `Tambah Transaksi` header/empty state (`b-pri`). | Varian `.btn-*` dan `.b-*` sama-sama tersedia; keputusan default yang disetujui: `.btn .b-pri` (selaras prototipe). |
| `.inp`, `.inp-icon`, `.fl`, `.hint` | `components.css` | Input pencarian `#q`, select `type`/`category_id`, input tanggal filter & form, field jumlah/catatan, teks bantuan di bawah field. | Label memakai `<label for="...">` dengan kelas `fl`; error field memakai `aria-invalid`/`aria-describedby` bila relevan. |
| `.bdg`, `.bd-ok`, `.bd-er`, `.bd-in`, `.bd-mu` | `components.css` | Badge tipe transaksi: `Pemasukan` (`bdg bd-ok`), `Pengeluaran` (`bdg bd-er`); badge status filter aktif / jumlah hasil bila diperlukan. | Sudah mendukung light/dark via `light-dark()`; tidak ada warna hardcoded baru. |
| `.alert` | `components.css` | Menampilkan daftar `$state['errors']` (validasi filter, validasi form transaksi, CSRF, BR-01) di area konten dan/atau di dalam dialog transaksi. | Tidak mengubah pesan; tetap memakai `role="alert"` agar assertion teks & aksesibilitas terpenuhi. |
| `.toast-stack`, `.toast`, `.toast-error`, `.toast-success`, `.toast-icon` | `components.css` + `src/assets/js/auth.js` (`initToasts`) | Flash `$error`/`$success` di kanan bawah (pola halaman login) untuk pesan seperti `Transaksi berhasil ditambahkan.`, `Transaksi berhasil diperbarui.`, `Transaksi berhasil dihapus.`, `Transaksi tidak ditemukan.`. | Reuse `initToasts()` tanpa duplikasi; toast dirender server di HTML sehingga assertion cURL tetap melihat teksnya. |
| `.nav`, `.nav a[aria-current="true"]` | `components.css` | Navigasi sidebar/utama (`Dasbor`, `Transaksi`, `Kategori`, `Anggaran`, `Target Tabungan`, `Analisis`, `Profil`) dengan `aria-current="page"` pada `Transaksi`. | Hanya tautan ke rute yang sudah ada di `src/app/dashboard/`; tidak membuat halaman baru. |
| Pola accordion native | `screen/DESIGN_SYSTEM.html` (bagian "Accordion, tooltip, empty state") | `<details>`/`<summary>` untuk `Semua filter`; `<summary class="cursor-pointer font-medium">`. | Native HTML, tanpa CSS/JS tambahan; atribut `open` dirender server bila filter lanjutan aktif. |
| Pola data table | `screen/DESIGN_SYSTEM.html` (bagian "Data table") | `div.overflow-x-auto.rounded-xl.bg-card` + `<table class="w-full min-w-[44rem] text-sm">`, `thead class="bg-muted/60 text-left text-xs text-muted-foreground"`, `tbody class="divide-y"`, baris `hover:bg-accent/60`. | Tidak memakai fitur sortable/selectable/checkbox karena di luar FR-10 s.d. FR-15; tidak ada JS sorting. |
| Pola stat card | `screen/DESIGN_SYSTEM.html` (bagian "Stat cards") | Grid `grid gap-3 sm:grid-cols-3`; label `text-sm text-muted-foreground`; nilai `font-mono text-xl tabular-nums`; warna semantik `text-emerald-500` / `text-rose-500`. | Angka memakai format Rupiah existing untuk total; jumlah transaksi bilangan bulat. |
| Pola empty state | `screen/DESIGN_SYSTEM.html` (bagian "Accordion, tooltip, empty state") + `screen/transactions.html` | Blok `#transactions-empty`: ikon `empty-wallet` dalam lingkaran `bg-muted`/`bg-background`, judul `Belum ada transaksi.`, saran `Ubah filter atau catat transaksi pertama Anda.`, tombol anchor `Tambah Transaksi` (membuka dialog tambah). | Teks persis `Belum ada transaksi.` (dengan titik) wajib dipertahankan untuk E2E existing. |
| `dialog` (native) | `components.css` (`dialog`, `dialog::backdrop`), `DESIGN_SYSTEM.html` (Overlays: Dialog/Modal form/Alert dialog/Drawer/Sheet) | Dua dialog: `#transaction-dialog` untuk tambah/ubah (FR-11/FR-12) dan `#delete-dialog` untuk konfirmasi hapus (FR-13); latar `::backdrop` blur existing; heading, deskripsi, aksi kanan (`flex justify-end gap-2`). | Memakai gaya `dialog` existing (`width: min(92vw, 26rem)`, `padding: 1.5rem`, radius, shadow, backdrop) tanpa mengubah `components.css`. Varian `dialog.drawer` prototipe **tidak** ditambahkan; dialog tetap terpusat dan responsif. |
| Ikon Reicon | `https://unpkg.com/reicon/cdn/reicon.js` (pola login) | `search`, `filter`, `plus`, `pen`, `trash`, `wallet`, `receipt-text`, `home`, `layers`, `target`, `chart-pie`, `user`, `menu`, `empty-wallet`, `alert-circle`, `check-circle`, `info-circle`, `close`, `arrow-right-up`. | Semua ikon dekoratif memakai `aria-hidden="true"`; tombol ikon wajib `aria-label`. |

### 3.3 Token dan Variabel CSS

Sumber kebenaran: `src/assets/css/globals.css` (nilai light/dark) dan `docs/DESIGN_SYSTEM.md`. Tidak ada token baru yang dibuat pada rencana ini.

| Kategori | Token / Variabel | Pemakaian UI |
|---|---|---|
| Warna dasar | `--background`, `--foreground`, `--card`, `--card-foreground`, `--popover`, `--popover-foreground` | Latar halaman (`bg-background`/`var(--background)`), teks utama, permukaan kartu/tabel/sidebar/dialog, dropdown/select. |
| Warna aksi & semantik | `--primary`, `--primary-foreground`, `--secondary`, `--secondary-foreground`, `--destructive`, `--destructive-foreground`, `--ring` | Tombol utama (`b-pri`), tombol sekunder/outline, aksi hapus (`b-des`), focus ring (`outline`/`ring`). |
| Warna netral | `--muted`, `--muted-foreground`, `--accent`, `--accent-foreground`, `--border`, `--input` | Header tabel (`bg-muted/60`), teks sekunder, hover baris, border kartu/tabel, border input & dialog. |
| Sidebar | `--sidebar`, `--sidebar-foreground`, `--sidebar-primary`, `--sidebar-accent`, `--sidebar-border`, `--sidebar-ring` | Shell sidebar desktop/mobile dan status aktif navigasi (`aria-current="page"`). |
| Tipografi | `--font-sans` (Geist), `--font-mono` (JetBrains Mono), `--font-serif` (Lora) | Teks UI `font-sans` (default body); angka jumlah, total ringkasan, dan tanggal opsional `font-mono tabular-nums`; `font-serif` tidak dipakai di halaman ini. |
| Radius | `--radius` | Kartu, tombol, input, accordion container, dialog; variasi Tailwind `rounded-xl`/`rounded-lg`. |
| Light/Dark | `@custom-variant dark (&:is(.dark *))`, blok `@media (prefers-color-scheme: dark)`, kelas `.dark` | Semua kelas `dark:` (mis. `dark:bg-sky-500/15`) dan `light-dark()` di `components.css` mengikuti tema sistem aktif. |
| Warna semantik khusus nominal | `text-emerald-500` (pemasukan), `text-rose-500` (pengeluaran) mengikuti prototipe dan varian `.bd-ok`/`.bd-er` | Hanya untuk penanda tipe/nominal; bukan pengganti token utama. Karena default telah disetujui, gunakan variasi warna semantik tersebut dengan varian `dark:` bila kontras perlu. |

**Token prototipe yang tidak diadopsi:** `--bw`, `--canvas`, `--cx-1..--cx-8`, `--cx-grid`, `--cx-track`, serta blok `@theme inline` duplikat di dalam `screen/transactions.html`. Alasan: sudah tersedia border/background/token chart di `globals.css`; tidak relevan dengan FR-10 s.d. FR-15; menghindari duplikasi sumber token.

### 3.4 Alur Interaksi UI

1. **Muat halaman (FR-10):** pengguna login membuka menu `Transaksi` → server memuat transaksi milik user (opsional sesuai query string) → halaman menampilkan header `Transaksi` + subjudul, tombol `Tambah Transaksi`, tiga kartu ringkasan (jumlah transaksi ditampilkan, total pemasukan, total pengeluaran), kartu filter di bawah ringkasan, lalu tabel atau empty state. Dialog tambah/ubah hanya `open` bila state server memintanya (edit/create gagal); dialog hapus selalu tertutup hingga dipicu.
2. **Pencarian kata kunci (FR-15):** pengguna mengetik di `#q` → menekan `Enter` atau tombol `Filter` → browser mengirim `GET ?q=...` (bersama nilai filter lanjutan yang sedang terisi) → server memvalidasi/menormalkan `q` → daftar, ringkasan, dan empty state diperbarui; input mempertahankan nilai `q`. Bila `q` > 100 karakter, error `Kata kunci maksimal 100 karakter.` tampil dan `q` dipotong 100 karakter sesuai perilaku service existing.
3. **Membuka filter lanjutan (FR-14):** pengguna menekan `<summary>Semua filter</summary>` → `<details>` terbuka/tertutup secara native tanpa reload dan tanpa JS. Bila URL memuat salah satu dari `type`, `category_id`, `date_from`, `date_to`, server merender `open` sehingga filter aktif terlihat. Di dalamnya tersedia `Tipe`, `Kategori`, `Tanggal mulai`, `Tanggal akhir`.
4. **Menerapkan filter/pencarian:** `Filter` mengirim satu form GET; tabel/ringkasan/empty state dirender ulang server. `Atur Ulang` mengarah ke `src/app/dashboard/transactions/index.php` tanpa query sehingga semua filter dan pencarian kembali kosong. Error filter invalid tampil di area alert dan tidak membuka dialog transaksi.
5. **Hasil kosong (FR-10/FR-14/FR-15 edge):** jika `$transactions === []`, tabel tidak dirender dan `#transactions-empty` tampil dengan `Belum ada transaksi.`; ringkasan menampilkan `0`, `Rp 0,00`, `Rp 0,00`; tombol `Tambah Transaksi` di empty state dapat membuka dialog tambah.
6. **Tambah transaksi (FR-11):** pengguna menekan `Tambah Transaksi` (header/empty state) → JS membuka `<dialog id="transaction-dialog">` berisi form kosong (judul `Tambah Transaksi`, tombol `Tambah Transaksi`); tanpa JS tautan `?create=1` memuat halaman dengan dialog `open` → pengguna mengisi Kategori, Jumlah, Tanggal, Catatan → submit POST `action=create` → validasi server: sukses redirect + toast `Transaksi berhasil ditambahkan.` + tabel/ringkasan bertambah; gagal halaman dirender ulang dengan dialog terbuka, pesan error di dalam dialog, dan nilai lama dipertahankan (termasuk kategori/tanggal/jumlah/catatan).
7. **Ubah transaksi (FR-12):** pengguna menekan `Ubah` di baris → navigasi ke `?edit=<id>` → server memuat transaksi milik user → halaman merender dialog `open` berjudul `Ubah Transaksi`, form terisi (`value="..."`), hidden `transaction_id`, tombol `Simpan Perubahan`; JS meng-upgrade dialog open menjadi modal (`showModal()`); pengguna mengubah data → submit POST `action=update` → sukses redirect + toast `Transaksi berhasil diperbarui.`; gagal error + nilai lama dipertahankan; `Batal` kembali ke halaman dasar tanpa perubahan; transaksi milik user lain/tidak ada → redirect + toast `Transaksi tidak ditemukan.`.
8. **Hapus transaksi (FR-13):** pengguna menekan `Hapus` di baris → dengan JS, submit form POST baris dicegah dan `<dialog id="delete-dialog">` dibuka dengan deskripsi target (catatan/kategori/nominal dari atribut `data-transaction-label`, diisi via `textContent`); `Batal`/Escape/klik backdrop menutup dialog tanpa mengirim; `Hapus` mengirim form POST baris (`csrf_token`, `action=delete`, `transaction_id`) → sukses redirect + toast `Transaksi berhasil dihapus.` + baris dan ringkasan diperbarui; gagal menampilkan error existing di alert. Tanpa JS, tombol `Hapus` (type submit) langsung mengirim form POST existing.
9. **Navigasi & shell:** item `Transaksi` memiliki `aria-current="page"`; pada layar kecil tombol menu membuka/menutup sidebar (`data-open="true|false"`, `aria-expanded`), klik di luar sidebar atau tombol `Escape` menutupnya; fokus tetap dapat dijangkau keyboard.

### 3.5 Keputusan Desain berdasarkan Arahan Dev, Prototipe, dan Keputusan Default

| Aspek | Prototipe `screen/transactions.html` | Keputusan Rencana | Alasan |
|---|---|---|---|
| Urutan kartu | Kartu filter di atas kartu ringkasan | **Kartu ringkasan (overview) di atas, kartu filter di bawahnya** | Arahan Dev: "Filter dibawah components Cards overview". |
| Filter lanjutan (FR-14) | Semua kontrol filter langsung terlihat dalam kartu | Pencarian `#q` terlihat langsung; `Tipe`, `Kategori`, `Tanggal mulai`, `Tanggal akhir` berada dalam accordion `<details>` dengan `<summary>Semua filter</summary>`, otomatis terbuka bila filter lanjutan aktif | Arahan Dev: "components filter memiliki button Accordion untuk membuka Semua filter"; mengurangi kepadatan kartu filter; tetap accessible tanpa JS. |
| Sumber data | Array dummy `TX` + filter/ringkasan/CRUD JS | Data & mutasi server-side existing; ringkasan dihitung PHP dari hasil terfilter; JS hanya interaksi UI | Menjaga perilaku backend, keamanan, dan konsistensi dengan test existing. |
| Tombol `Ekspor` | Ada di header | **Tidak diimplementasikan** | Tidak ada FR/backend pendukung; di luar cakupan. |
| Dialog tambah/ubah (FR-11/FR-12) | `<dialog id="dr" class="drawer">` dengan validasi & simpan JS | **Diadopsi sebagai `<dialog id="transaction-dialog">`** memakai gaya `dialog` existing `components.css` (terpusat, responsif), form POST server-side existing; judul & tombol mempertahankan teks existing (`Tambah Transaksi`/`Ubah Transaksi`/`Simpan Perubahan`/`Batal`/`Tambah Transaksi`) | Menyelaraskan UI dengan prototipe/Design System tanpa mengubah alur backend, CSRF, validasi server, dan selector test. Varian drawer mobile tidak ditambahkan agar `components.css` tidak diubah. |
| Dialog konfirmasi hapus (FR-13) | `<dialog id="dd">` dengan deskripsi target + `Batal`/`Hapus` | **Diadopsi sebagai `<dialog id="delete-dialog">`**; form POST per baris tetap di DOM; JS mencegah submit lalu membuka dialog; konfirmasi memanggil `form.submit()`; tanpa JS submit langsung | Memberi konfirmasi visual sesuai prototipe sambil mempertahankan keamanan CSRF, fallback tanpa JS, dan test cURL. |
| Format nominal | `Rp 1.234` tanpa desimal, prefix `+`/`−` | Tetap `Rp 1.234.567,89` dari `$formatRupiah` existing; warna semantik dan badge tipe ditambahkan | Test existing memeriksa format desimal (`Rp 15.000,50`, `Rp 5.000.000,00`). |
| Nilai form jumlah | Prototipe menampilkan angka tanpa format pada input | Tetap `e($old['jumlah'])` apa adanya (mis. `5000000`) | Test existing memeriksa `value="5000000"` pada mode edit. |
| Urutan kolom tabel | Tanggal, Tipe, Kategori, Catatan, Jumlah, Aksi | **Dipertahankan urutan existing:** Tanggal, Tipe, Kategori, Jumlah, Catatan, Aksi | Minimal change; tidak ada kebutuhan FR untuk mengubah urutan; `data-field` dan isi sel tetap. |
| Label tipe | `Pemasukan`/`Pengeluaran` (kapital) | Badge `Pemasukan`/`Pengeluaran` + atribut `data-type="pemasukan|pengeluaran"` | Menjaga assertion `str_contains(..., 'pemasukan')` tetap aman. |
| Label aksi baris | Ikon saja dengan `aria-label` | Tombol/tautan `Ubah` dan `Hapus` bergaya ikon + teks (atau teks `sr-only` di dalam elemen) sehingga teks `Ubah`/`Hapus` tetap ada di DOM | Aksesibilitas dan potensi assertion teks existing; tetap ringkas secara visual. |
| Tanggal di tabel | Format `17 Des 2026` | Pertahankan teks `Y-m-d` existing di dalam `<time datetime="...">` (mis. `2026-12-01`), ditambah styling `text-muted-foreground whitespace-nowrap` | Test existing memeriksa kemunculan string `2026-12-01` pada body. |
| Flash message | Toast auto-hilang via JS | Flash `$error`/`$success` memakai `.toast-stack`/`.toast` + `auth.js` (`initToasts`) seperti login; error validasi `$state['errors']` memakai `.alert` di area konten dan di dalam dialog transaksi saat error form | Reuse `initToasts()` tanpa duplikasi; teks tetap ada di HTML respons sehingga test lulus; default yang telah disetujui. |
| Tema gelap | Tombol `data-theme` manual + `localStorage` | Tidak menambah tombol tema manual; dark mode mengikuti `prefers-color-scheme` existing di `globals.css` | Menghindari konflik `.dark` vs `@media (prefers-color-scheme: dark)`; default yang telah disetujui. |
| Sidebar | Sidebar fixed + header mobile + toggle | Sidebar responsif dengan tombol toggle mobile di `transactions.js`; hanya tautan ke halaman dashboard existing | Mengikuti pola Design System tanpa membuat halaman baru; default yang telah disetujui. |
| Tombol batal form | `data-close="dr"` (JS) | Tautan `Batal` ke URL dasar halaman (`appUrl('src/app/dashboard/transactions/index.php')`) | Bekerja dengan dan tanpa JS; mempertahankan tautan `Batal` existing pada mode edit; tidak mengubah data. |
| Fallback tanpa JS untuk tambah | Tidak relevan (prototipe full JS) | Tombol `Tambah Transaksi` berupa anchor `?create=1` + `data-open-dialog`; server merender dialog `open` bila `?create=1` atau POST form gagal | Menjaga fungsi inti tetap dapat diakses tanpa JS dan tetap ramah test cURL. |

### 3.6 Kontrak Markup yang Wajib Dipertahankan

| Elemen / Atribut | Nilai Wajib | Alasan |
|---|---|---|
| Form filter | `<form method="get" action="" id="transaction-filter">` | Selector existing dan perilaku GET. |
| Field filter | `select#type[name=type]`, `select#filter_category_id[name=category_id]`, `input#date_from[name=date_from]`, `input#date_to[name=date_to]`, `input#q[name=q][type=search][maxlength=100]` | Nama parameter dibaca `normalizeTransactionFilters($_GET)`; ID dipakai label/aksesibilitas dan test. |
| Tombol/link filter | `button[type=submit]` berteks `Filter`, tautan `Atur Ulang` | Teks UI existing. |
| Tombol tambah | Teks `Tambah Transaksi` (header & submit dialog) / minimal memuat teks tersebut; anchor `href="?create=1"` + `data-open-dialog="transaction-dialog"`; tanpa JS tetap dapat membuka dialog | FR-11; fallback server-rendered. |
| Dialog tambah/ubah | `<dialog id="transaction-dialog" ...>`; saat state buka: atribut `open` + `data-auto-open="true"`; judul teks `Tambah Transaksi`/`Ubah Transaksi`; form `method="post" action=""` | FR-11/FR-12; auto-open modal; test membaca markup server. |
| Form transaksi | `input[name=csrf_token][value=...]`, `input[name=action]`, `input[name=transaction_id]`, `select#category_id[name=category_id]`, `input#jumlah[name=jumlah]`, `input#tanggal[name=tanggal]`, `input#catatan[name=catatan]` | Pola CSRF regex test (`name="csrf_token" value="([^"]+)"`) dan alur POST existing. |
| Format hidden input kritis | `name="transaction_id" value="<id>"` dan `name="csrf_token" value="<token>"` dengan urutan atribut persis seperti existing | Assertion test FR-12: `str_contains(..., 'name="transaction_id" value="' . $incomeId . '"')`; regex `csrf()`. |
| Tombol form | Teks submit `Tambah Transaksi` / `Simpan Perubahan`; tautan/tombol `Batal`; judul `Ubah Transaksi`/`Tambah Transaksi` | Assertion E2E existing untuk mode edit/create. |
| Nilai prefill edit | `value="<catatan>"`, `value="<jumlah>"`, tanggal `<tanggal>` pada field form (tanpa format ulang jumlah) | Assertion test: `value="Gaji Desember E2E"`, `value="5000000"`, `2026-12-01`. |
| Aksi baris `Ubah` | Tautan `?edit=<id>` (memuat teks `Ubah`) | Alur FR-12 existing. |
| Aksi baris `Hapus` | Form POST per baris dengan hidden `csrf_token`, `action=delete`, `transaction_id`; tombol submit memuat teks `Hapus`; atribut `data-delete-trigger`/`data-transaction-label` | Alur FR-13 existing; fallback tanpa JS; test mencari token/teks. |
| Dialog hapus | `<dialog id="delete-dialog">`; judul `Hapus Transaksi?`; tombol `Batal` dan `Hapus` (`btn b-des`); tidak berada dalam form POST | FR-13; konfirmasi dikendalikan JS dengan memanggil `form.submit()` milik baris terkait. |
| Tabel | `<table id="transactions-list">` dengan `<caption>`, `<thead>`, `<tbody>`, `tr[data-transaction-id]`, `td[data-field="tanggal|tipe|kategori|jumlah|catatan"]` | Struktur semantik & potensi assertion existing. |
| Empty state | `#transactions-empty` memuat teks persis `Belum ada transaksi.` | Assertion E2E existing. |
| Pesan flash/error | Seluruh teks existing dipertahankan verbatim | Assertion E2E domain. |
| URL edit/create | `?edit=<id>` untuk edit; `?create=1` untuk fallback tambah; `?` + parameter filter existing untuk GET filter/pencarian | Tidak mengubah parameter backend existing; `create` diabaikan `normalizeTransactionFilters()`. |

## 4. Scope & Constraints

**In Scope:**
- Integrasi UI halaman `src/app/dashboard/transactions/index.php` untuk **seluruh FR domain transaksi: FR-10 s.d. FR-15** menggunakan Design System HartaKu:
  - FR-10 daftar transaksi: ringkasan, tabel, badge, empty state, navigasi.
  - FR-11 tambah transaksi: tombol pemicu, dialog form tambah, error validasi, flash sukses.
  - FR-12 ubah transaksi: aksi `Ubah`, dialog prefill, simpan perubahan, batal, error, flash sukses.
  - FR-13 hapus transaksi: aksi `Hapus`, dialog konfirmasi, batal, konfirmasi POST, error, flash sukses.
  - FR-14 filter transaksi: kartu filter dengan accordion `Semua filter` (Tipe, Kategori, Tanggal mulai, Tanggal akhir), tombol `Filter`, `Atur Ulang`, error validasi.
  - FR-15 pencarian transaksi: input `#q` langsung terlihat di kartu filter, pencarian catatan/nama kategori, kombinasi dengan filter, pesan panjang maksimal.
- Pemuatan aset UI (stylesheet, Tailwind CSS v4 browser CDN, Reicon CDN, Google Fonts) mengikuti pola halaman login.
- Shell halaman (header judul + aksi `Tambah Transaksi`, navigasi sidebar/responsif yang menandai `Transaksi` aktif, tanpa membuat halaman baru).
- Kartu ringkasan di atas kartu filter: jumlah transaksi ditampilkan, total pemasukan, total pengeluaran (dihitung dari daftar terfilter via `summarizeTransactions()` additive di service).
- Tabel bergaya Design System (wrapper card, header muted, hover, badge tipe, nominal rata kanan monospace, aksi `Ubah`/`Hapus` bergaya tombol) dengan markup semantik & ID/atribut existing dipertahankan.
- Empty state visual dengan teks `Belum ada transaksi.` dan tombol `Tambah Transaksi`.
- Dua dialog native: `#transaction-dialog` (tambah/ubah) dan `#delete-dialog` (konfirmasi hapus) memakai gaya `dialog` existing, dengan fallback server-rendered untuk tambah/edit dan fallback submit langsung untuk hapus.
- Flash sukses/error sebagai toast (`.toast-stack`/`.toast` + `auth.js`) dan error validasi sebagai `.alert`; seluruh teks existing dipertahankan.
- Aset JS halaman `src/assets/js/transactions.js` untuk toggle sidebar mobile, buka/tutup dialog, dan konfirmasi hapus (ber-JSDoc, tanpa logika data).
- Rencana pengujian UI di `tests/e2e-ui-transaksi.php` (dibuat pada fase implementasi, bukan pada mode plan ini) untuk FR-10 s.d. FR-15 dan regresi `tests/e2e-transaksi.php`.

**Out of Scope:**
- Perubahan pada `src/modules/transactions/transaction_repository.php`, `transaction_actions.php`, validasi, query, atau skema database.
- Perubahan perilaku/aturan bisnis create/update/delete (FR-11..FR-13) di backend; hanya presentasi & interaksi UI yang diintegrasikan; validasi server tetap sumber kebenaran.
- Redesign halaman lain, layout global seluruh dashboard, atau perubahan `src/assets/css/globals.css`/`components.css` tanpa persetujuan open question.
- Fitur `Ekspor`, pagination, sorting kolom, grafik, tema toggle manual, data dummy prototipe, atau varian drawer/sheet prototipe yang membutuhkan CSS baru.
- Pembuatan kode/source/test aktual pada tahap plan (`PLAN_ONLY`).

**Constraints:**
- Wajib mengikuti aturan `docs/TEMPLATE.PLAN.md`: plan-first, read-first, no code in plan mode, explicit scope, file precision, phased execution, minimal changes, approval required sebelum eksekusi, stop on deviation, keep updated.
- Copywriting UI dalam bahasa Indonesia formal; identifier kode dalam bahasa Inggris.
- JSDoc wajib untuk fungsi baru (`@param`, `@returns`/`@return`, `@throws` bila relevan).
- Reuse token/komponen existing; tidak ada warna/spacing hardcoded bila token/kelas tersedia; tidak duplikasi komponen/logika (`e()`, `appUrl()`, `csrfToken()`, `initToasts()`).
- HTML semantik (`main`, `header`, `nav`, `aside`, `section`, `form`, `label`, `table`, `thead`, `tbody`, `th`, `td`, `details`, `summary`, `dialog`, `time`), aksesibilitas keyboard dan ARIA secukupnya (`aria-current`, `aria-label`, `aria-labelledby`, `role="alert"/"status"`, `aria-expanded`, `aria-hidden` untuk ikon dekoratif).
- Pemisahan tanggung jawab: query/mutasi di repository & actions (tidak diubah), aturan/agregasi di service, rendering di halaman, interaksi non-data di `transactions.js`.
- Seluruh 47 skenario `tests/e2e-transaksi.php` harus tetap lulus tanpa modifikasi test tersebut.
- Tidak ada framework JS/CSS build tambahan; Tailwind v4 browser CDN dan Reicon CDN sesuai pola login.

## 5. Implementation Phases

> Catatan: seluruh fase di bawah adalah rencana eksekusi setelah plan `APPROVED` (revisi cakupan FR-10 s.d. FR-15 telah disetujui 2026-12-19). Tidak ada task yang dikerjakan pada mode `PLAN_ONLY`.

### Phase 1 — Fondasi Aset, Agregasi Ringkasan, Kerangka Halaman, dan Script Dasar

**Objective:** Halaman transaksi memuat aset UI HartaKu dengan benar, memiliki fungsi agregasi ringkasan yang teruji secara logika, kerangka halaman (head, header, sidebar/navigasi, area konten) siap diisi komponen, dan script dasar sidebar mobile tersedia.

**Files:**
- CREATE: `src/assets/js/transactions.js`
- MODIFY: `src/modules/transactions/transaction_service.php`, `src/app/dashboard/transactions/index.php`
- REUSE: `src/assets/css/globals.css`, `src/assets/css/components.css`, `src/assets/js/auth.js`, `src/shared/view.php`, `src/shared/url.php`
- DELETE: tidak ada.

**Tasks:**
- [ ] Tambah `summarizeTransactions(array $transactions): array` di `transaction_service.php` (additive, tanpa mengubah fungsi existing) dengan JSDoc lengkap (`@param`, `@return` struktur `array{count:int, total_income:float, total_expense:float}`, tanpa `@throws` karena tidak melempar exception). Hitung `count`, jumlah `jumlah` untuk `category_type === 'pemasukan'`, dan untuk `category_type === 'pengeluaran'`; tipe lain diabaikan (defensif).
- [ ] Buat `src/assets/js/transactions.js` dengan `initSidebarToggle()` ber-JSDoc (`@param {HTMLButtonElement} button`, `@param {HTMLElement} sidebar`, `@returns {void}`), listener klik di luar/Escape, dan sinkronisasi `aria-expanded`; tidak ada manipulasi data transaksi.
- [ ] Perbarui `<head>` halaman: `title` tetap `Transaksi - HartaKu`, tambah `<link rel="icon" ... public/logo.png>`, `<meta name="color-scheme" content="light dark">`, stylesheet `globals.css` (path relatif `../../../assets/css/globals.css`), Tailwind browser CDN, Reicon CDN `defer`, Google Fonts Geist/JetBrains Mono/Lora, `auth.js` dan `transactions.js` `defer`. Tidak ada script toggle tema manual.
- [ ] Susun kerangka semantik: `<body class="min-h-screen bg-background text-foreground">`, header mobile (brand HartaKu + tombol menu `aria-controls`/`aria-expanded`), `<aside id="app-sidebar">` dengan brand, `<nav class="nav" aria-label="Navigasi utama">` berisi tautan ke halaman existing (`Dasbor`, `Transaksi` dengan `aria-current="page"`, `Kategori`, `Anggaran`, `Target Tabungan`, `Analisis`, `Profil`) menggunakan `appUrl()`, dan kartu identitas pengguna dari `$_SESSION['user_name']`/email bila tersedia (fallback `Pengguna`/`-`, tanpa query tambahan). Tombol keluar tidak dibuat bila tidak ada alur logout yang relevan di halaman ini (verifikasi rute logout existing sebelum implementasi).
- [ ] `<main>` dengan kontainer `mx-auto max-w-6xl` dan padding responsif; pertahankan seluruh logika PHP di bagian atas (guard, `handleTransactionActions`, query, flash) dan jangan menghapus elemen/ID penting.
- [ ] Hitung `$summary = summarizeTransactions($transactions);` setelah `$transactions` tersedia; pastikan `$formatRupiah` tetap identik.
- [ ] Siapkan variabel derivasi UI di bagian PHP halaman (lihat 3.4 poin UI/State): `$hasAdvancedFilters`, `$isCreateRequest`, `$isTransactionPost`, `$openTransactionDialog` (dipakai pada Phase 2 & 4; boleh ditambahkan pada fase ini agar struktur siap).

**Dependencies:** plan disetujui ulang (status `APPROVED`); aset existing `globals.css`, `components.css`, `auth.js`; helper `appUrl()`, `e()`; cek keberadaan halaman dashboard existing untuk tautan nav.

**Validation:**
- [ ] `php -l src/modules/transactions/transaction_service.php` dan `php -l src/app/dashboard/transactions/index.php` lulus.
- [ ] Muat halaman saat login: status 200, tidak ada error PHP/warning, aset CSS/JS/font/ikon termuat, halaman tetap memuat `#transaction-filter`, `#transactions-list`/`#transactions-empty`, dan form POST existing.
- [ ] Uji logika `summarizeTransactions()` dengan data campuran (pemasukan, pengeluaran, desimal, kosong) — hasil `count`, `total_income`, `total_expense` benar (dapat diverifikasi via CLI sementara atau assertion test pada Phase 6; tidak menambah file test permanen di luar rencana).
- [ ] `php tests/e2e-transaksi.php` tetap lulus seluruh skenario setelah perubahan kerangka.

**Completion Criteria:** Halaman tampil dengan gaya dasar HartaKu (font Geist, background/token, layout header+sidebar+main), `summarizeTransactions()` tersedia dan terverifikasi, variabel derivasi UI siap, serta tidak ada regresi E2E domain.

### Phase 2 — Kartu Ringkasan, Filter FR-14, Pencarian FR-15, dan Accordion "Semua Filter"

**Objective:** Susunan sesuai arahan Dev terpasang: kartu ringkasan di atas, kartu filter di bawahnya dengan pencarian FR-15 langsung terlihat dan filter lanjutan FR-14 dalam accordion `Semua filter`; seluruh nama field, ID, nilai terpilih, dan perilaku GET existing dipertahankan.

**Files:**
- CREATE: tidak ada.
- MODIFY: `src/app/dashboard/transactions/index.php`
- REUSE: `components.css` (`.card`, `.inp`, `.fl`, `.hint`, `.btn`, `.b-pri`, `.b-out`), ikon Reicon, token Tailwind, `$summary`, `$filters`, `$categories`.

**Tasks:**
- [ ] Render 3 kartu ringkasan (grid `grid gap-3 sm:grid-cols-3` di bawah header halaman) memakai `.card p-4`: `Transaksi ditampilkan` → `$summary['count']` (font mono, `tabular-nums`); `Total pemasukan` → `$formatRupiah($summary['total_income'])` dengan `text-emerald-500`; `Total pengeluaran` → `$formatRupiah($summary['total_expense'])` dengan `text-rose-500`. Beri `id` stabil untuk test UI: `transaction-summary-count`, `transaction-summary-income`, `transaction-summary-expense` dan `aria-labelledby`/heading yang sesuai.
- [ ] Render kartu filter (`section` dengan `aria-labelledby="transaction-filter-heading"`, heading tetap `Filter dan Pencarian`) **di bawah** kartu ringkasan; di dalamnya form existing `id="transaction-filter" method="get" action=""`.
- [ ] Bagian atas kartu filter (selalu terlihat): field pencarian `#q` (`label.fl` `Kata kunci`, wrapper `relative`, ikon `search` `aria-hidden="true"` di kiri, `input.inp.pl-9` dengan `type="search" name="q" maxlength="100"`, `value="<?= e($filters['q']) ?>"`, placeholder `Cari catatan atau nama kategori`); hint singkat `Cari berdasarkan catatan atau nama kategori.`; tombol submit `Filter` (`btn b-pri`) dan tautan `Atur Ulang` (`btn b-out`/`.link`) ke URL dasar halaman.
- [ ] Accordion filter lanjutan (FR-14): `<details id="transaction-advanced-filter" class="rounded-xl border border-border p-3"<?= $hasAdvancedFilters ? ' open' : '' ?>>` dengan `<summary class="cursor-pointer text-sm font-medium">Semua filter</summary>`; di dalamnya grid responsif (`grid gap-3 sm:grid-cols-2 lg:grid-cols-4`) berisi kontrol existing:
  - `#type` (`name="type"`, label `Tipe`, opsi `Semua tipe`/`Pemasukan`/`Pengeluaran`, `selected` dari `$filters['type']`);
  - `#filter_category_id` (`name="category_id"`, label `Kategori`, opsi `Semua kategori` + `$categories`, `selected` dari `$filters['category_id'] === $category['id']`);
  - `#date_from` (`name="date_from"`, label `Tanggal mulai`, `value="<?= e($filters['date_from']) ?>"`);
  - `#date_to` (`name="date_to"`, label `Tanggal akhir`, `value="<?= e($filters['date_to']) ?>"`);
  - semuanya dengan kelas `.inp` dan label `.fl`.
- [ ] Pastikan tombol `Filter` menjadi satu-satunya submit utama form (diletakkan di bagian atas kartu filter agar FR-15 selalu satu klik); tidak ada tombol submit duplikat berlabel sama; `Atur Ulang` tetap tautan GET ke halaman dasar.
- [ ] Error validasi filter/pencarian dari `$state['errors']` ditampilkan pada area alert (Phase 5 menata komponen final) dan **tidak** membuka dialog transaksi.
- [ ] Pastikan semua output melalui `e()` dan markup existing `name`/`id` tidak berubah.

**Dependencies:** Phase 1 selesai (`summarizeTransactions`, kerangka halaman, variabel derivasi UI).

**Validation:**
- [ ] `php -l src/app/dashboard/transactions/index.php` lulus.
- [ ] Inspeksi HTML: kartu ringkasan muncul sebelum kartu filter di DOM; `<details>` memiliki `<summary>Semua filter</summary>`; tanpa filter lanjutan tidak ada atribut `open`; dengan `?type=pengeluaran` atau `?category_id=...` atau tanggal, atribut `open` muncul; dengan hanya `?q=...` atribut `open` **tidak** muncul.
- [ ] Cek GET `?q=Gaji` → hanya transaksi cocok tampil, nilai input `q` terisi `Gaji`, ringkasan sesuai hasil; `?q=` kosong → semua tampil; `?q=` > 100 karakter → error existing `Kata kunci maksimal 100 karakter.` dan `q` dipotong 100 karakter.
- [ ] Cek FR-14: `?type=pemasukan`, `?type=pengeluaran`, `?category_id=<id>`, `?date_from=...&date_to=...`, kombinasi `type+category_id+date_from+date_to`, dan filter invalid (`type=invalid`, `date_from=2026-02-30`, rentang terbalik) menampilkan hasil/pesan existing tanpa `SQLSTATE`.
- [ ] Cek `?type=pemasukan&q=...` kombinasi filter + pencarian tetap bekerja dalam satu submit.
- [ ] `php tests/e2e-transaksi.php` lulus (terutama skenario FR-14/FR-15).

**Completion Criteria:** Urutan overview → filter → accordion terpasang, pencarian FR-15 dan filter FR-14 berfungsi dengan UI baru, accordion native dapat dibuka/tutup tanpa JS, dan semua skenario filter/pencarian existing lulus.

### Phase 3 — Tabel Transaksi, Badge Tipe, Empty State, Navigasi, dan Pemicu Aksi Baris

**Objective:** Daftar transaksi (FR-10) tampil sebagai tabel bergaya Design System dengan informasi detail yang jelas, badge tipe, nominal terformat, empty state visual, serta tombol/tautan pemicu aksi `Ubah`/`Hapus` yang siap dihubungkan ke dialog (FR-11/FR-12/FR-13).

**Files:**
- CREATE: tidak ada.
- MODIFY: `src/app/dashboard/transactions/index.php`
- REUSE: `components.css` (`.card`, `.bdg`, `.bd-ok`, `.bd-er`, `.btn`, `.b-gho`, `.ico`), ikon Reicon, `$transactions`, `$formatRupiah`, `e()`.

**Tasks:**
- [ ] Bungkus daftar dalam `<section aria-labelledby="transactions-heading">` dengan heading `Daftar Transaksi` dan wrapper `div.overflow-x-auto.rounded-xl.border.border-border.bg-card` (atau `.card p-0 overflow-hidden`).
- [ ] Pertahankan `<table id="transactions-list">` semantik dengan `<caption>`, kolom existing (`Tanggal`, `Tipe`, `Kategori`, `Jumlah`, `Catatan`, `Aksi`), `tr[data-transaction-id]`, dan `td[data-field]`; terapkan kelas tabel Design System: `table.w-full.min-w-[44rem].text-sm`, `thead.bg-muted/60.text-left.text-xs.text-muted-foreground`, `th` padding, `tbody.divide-y`, baris `hover:bg-accent/60`.
- [ ] Sel tanggal: pertahankan `<time datetime="...">` dengan teks tanggal format `Y-m-d` existing (mis. `2026-12-01`) agar assertion E2E `str_contains(..., '2026-12-01')` pasti terpenuhi; tambahkan styling `text-muted-foreground whitespace-nowrap`.
- [ ] Sel tipe: badge `span.bdg.bd-ok` teks `Pemasukan` untuk `category_type === 'pemasukan'`, `span.bdg.bd-er` teks `Pengeluaran` untuk `pengeluaran`, dengan `data-type="<?= e($transaction['category_type']) ?>"` pada sel/badge agar nilai lowercase tetap ada.
- [ ] Sel kategori: teks `$transaction['category_name']`; sel jumlah: `$formatRupiah($transaction['jumlah'])` dengan `font-mono tabular-nums text-right` dan warna `text-emerald-500`/`text-rose-500` sesuai tipe; sel catatan: `$transaction['catatan'] ?? '-'` dengan `text-muted-foreground`; jaga `e()` pada semua nilai.
- [ ] Sel aksi: pertahankan tautan `Ubah` (`?edit=<id>`) dengan kelas `btn b-gho ico`/tombol ikon + teks `Ubah` (boleh `sr-only`) dan ikon `pen`; pertahankan form POST `Hapus` per baris (hidden `csrf_token`, `action=delete`, `transaction_id`) dengan tombol submit `btn b-des` atau `btn b-gho ico` berteks `Hapus` + ikon `trash`, atribut `data-delete-trigger`, `data-transaction-label="<?= e(trim(($transaction['catatan'] ?? '') !== '' ? $transaction['catatan'] : $transaction['category_name']) . ' (' . $formatRupiah($transaction['jumlah']) . ')') ?>"`, dan `aria-label="Hapus transaksi"`. Pastikan format hidden input kritis tetap persis (`name="csrf_token" value="..."`, `name="action" value="delete"`, `name="transaction_id" value="..."`).
- [ ] Empty state: bila `$transactions === []`, jangan render tabel; render `div#transactions-empty` bergaya Design System (ikon `empty-wallet`, judul `Belum ada transaksi.`, saran `Ubah filter atau catat transaksi pertama Anda.`, tombol anchor `Tambah Transaksi` ke `?create=1` dengan `data-open-dialog="transaction-dialog"`) dengan `role="status"`/`aria-live="polite"` bila sesuai; teks persis dengan titik dipertahankan.
- [ ] Header halaman: judul `Transaksi` (`text-2xl font-semibold tracking-tight`), subjudul `Kelola transaksi pemasukan dan pengeluaran.` (`text-sm text-muted-foreground`), tombol/anchor `Tambah Transaksi` (`btn b-pri` + ikon `plus`) dengan `href="?create=1"` dan `data-open-dialog="transaction-dialog"`. (Dialog-nya sendiri dibuat pada Phase 4; pada fase ini tombol sudah tersedia dan fallback `?create=1` belum menampilkan dialog.)

**Dependencies:** Phase 1 dan Phase 2 selesai.

**Validation:**
- [ ] `php -l src/app/dashboard/transactions/index.php` lulus.
- [ ] Inspeksi HTML: `#transactions-list` tetap `<table>`, kolom dan `data-field` lengkap; badge `Pemasukan`/`Pengeluaran` muncul sesuai tipe; nominal `Rp 5.000.000,00`/`Rp 15.000,50` tetap ada; `#transactions-empty` memuat `Belum ada transaksi.` dan tabel tidak dirender saat kosong; teks `Ubah` dan `Hapus` ada di DOM.
- [ ] Uji responsif visual (light & dark via preferensi sistem) pada lebar mobile/tablet/desktop; tabel dapat di-scroll horizontal tanpa merusak layout; teks tidak terpotong.
- [ ] `Ubah` mengarah ke `?edit=<id>`; form `Hapus` mengirim POST existing saat di-submit langsung (tanpa JS) dan menghapus dengan flash.
- [ ] `php tests/e2e-transaksi.php` lulus seluruh skenario (khususnya assertion FR-10, FR-11, FR-12, FR-13).

**Completion Criteria:** Tabel/empty state tampil konsisten dengan Design System, seluruh informasi detail transaksi terlihat jelas, pemicu aksi baris & tombol tambah siap, dan assertion E2E FR-10/FR-12/FR-13 lulus.

### Phase 4 — Dialog Tambah (FR-11) dan Ubah (FR-12)

**Objective:** Form tambah dan ubah transaksi existing dipindahkan ke dialog native `#transaction-dialog` bergaya Design System/prototipe, tetap memakai POST + CSRF + validasi server existing, mendukung auto-open saat `?edit=id`, `?create=1`, atau POST create/update (termasuk error validasi), serta tetap memenuhi seluruh assertion E2E.

**Files:**
- CREATE: tidak ada.
- MODIFY: `src/app/dashboard/transactions/index.php`, `src/assets/js/transactions.js`
- REUSE: `components.css` (`dialog`, `.fl`, `.inp`, `.hint`, `.btn`, `.b-pri`, `.b-gho`, `.alert`), ikon Reicon, `$editing`, `$old`, `$state['errors']`, `$categories`, `csrfToken()`, `e()`, `appUrl()`.

**Tasks:**
- [ ] Ganti section form inline existing menjadi `<dialog id="transaction-dialog" aria-labelledby="transaction-dialog-title" <?= $openTransactionDialog ? 'open data-auto-open="true"' : '' ?>>` (tanpa atribut `open` saat tertutup). Pertahankan semua field, `id`, `name`, `for`, `required`, `min`, `step`, `maxlength`, hidden input, dan urutan atribut kritis:
  - `<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">`
  - `<input type="hidden" name="action" value="<?= $editing !== null ? 'update' : 'create' ?>">`
  - Bila `$editing !== null`: `<input type="hidden" name="transaction_id" value="<?= e((string) $editing['id']) ?>">` (string persis, tanpa atribut tambahan di antara `name` dan `value`).
  - `select#category_id name="category_id" required` dengan opsi `Pilih kategori` + opsi dari `$categories` (nilai `id`, label `nama (tipe)`, `selected` dari `$old['category_id']`); opsional `<optgroup>` per tipe tanpa mengubah nilai/label.
  - `input#jumlah name="jumlah" type="number" min="0" step="0.01" required value="<?= e($old['jumlah']) ?>"` + hint `Harus lebih besar dari 0.` (kelas `.hint`).
  - `input#tanggal name="tanggal" type="date" required value="<?= e($old['tanggal']) ?>"`.
  - `input#catatan name="catatan" type="text" maxlength="255" value="<?= e($old['catatan']) ?>"` + placeholder `Opsional` (kelas `.inp`).
- [ ] Judul dialog `h2#transaction-dialog-title`: `<?= $editing !== null ? 'Ubah Transaksi' : 'Tambah Transaksi' ?>` (teks persis mempertahankan `Ubah Transaksi`/`Tambah Transaksi`); deskripsi singkat `Catat pemasukan atau pengeluaran.` (atau `Perbarui data transaksi yang tersimpan.` saat edit).
- [ ] Area error di dalam dialog: bila `$state['errors'] !== []` dan (`$_SERVER['REQUEST_METHOD'] === 'POST'` dengan action create/update, atau `$editing !== null` dengan error), render `.alert` `role="alert"` berisi seluruh pesan error di bagian atas form dialog (selain area alert global yang tetap dirender untuk semua error — boleh memakai daftar yang sama; pastikan tidak ada duplikasi id dan teks tetap ada).
- [ ] Tombol aksi dialog: submit `btn b-pri` berteks `<?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Transaksi' ?>`; tautan `Batal` (`btn b-gho`) ke `<?= e(appUrl('src/app/dashboard/transactions/index.php')) ?>`.
- [ ] Hapus section form inline lama (tidak ada duplikasi form/field) dan pastikan tidak ada form POST kedua untuk create/update di halaman; form create/update hanya di dalam dialog.
- [ ] Tambahkan fungsi `initTransactionDialog()` di `transactions.js` (JSDoc lengkap: `@param {HTMLDialogElement} dialog`, `@returns {void}`; helper tambahan bila perlu masing-masing ber-JSDoc) yang:
  - membuka dialog saat elemen `[data-open-dialog="transaction-dialog"]` diklik (`event.preventDefault()`, `dialog.showModal()`), dengan guard `typeof dialog.showModal === "function"` dan fallback membiarkan navigasi `?create=1`;
  - menutup dialog saat `[data-close-dialog]` diklik (bila ada), klik backdrop (`event.target === dialog`), atau `close` event;
  - saat DOM siap, untuk dialog dengan `data-auto-open="true"`: bila `dialog.open` maka `dialog.close()` lalu `dialog.showModal()` (upgrade dari `open` non-modal menjadi modal); bila `showModal` tidak tersedia biarkan `open` tetap tampil;
  - mengembalikan fokus ke pemicu saat dialog ditutup (native behavior + simpan `document.activeElement`).
- [ ] Pastikan form ditutup ke halaman dasar setelah sukses via redirect backend existing (tidak ada perubahan actions); setelah error validasi server, `$openTransactionDialog` bernilai true karena POST action create/update sehingga dialog tetap terbuka dan fokus dapat diarahkan ke alert oleh JS (opsional: fokus ke `.alert` pertama di dalam dialog).

**Dependencies:** Phase 1–3 selesai (kerangka, tombol pemicu, variabel derivasi UI, `transactions.js` dasar).

**Validation:**
- [ ] `php -l src/app/dashboard/transactions/index.php` lulus; tidak ada error console JS.
- [ ] Mode tambah: klik `Tambah Transaksi` → dialog modal terbuka berjudul `Tambah Transaksi`, form kosong, tombol `Tambah Transaksi`/`Batal`; submit valid → redirect + toast `Transaksi berhasil ditambahkan.`, baris baru & ringkasan bertambah; submit invalid (jumlah `0`, kategori kosong, tanggal kosong, catatan 256 karakter) → halaman dirender ulang, dialog tetap terbuka dengan error existing dan nilai lama dipertahankan.
- [ ] Fallback tanpa JS: buka `?create=1` → dialog `open` tampil dengan form; submit berfungsi.
- [ ] Mode edit (`GET ?edit=<id>`): body memuat `Ubah Transaksi`, `value="Gaji Desember E2E"`, `value="5000000"`, `2026-12-01`, string persis `name="transaction_id" value="<id>"`; dialog `open` + JS meng-upgrade menjadi modal; submit update valid → toast `Transaksi berhasil diperbarui.` + data baru tampil; update invalid → error + data tidak berubah + dialog terbuka; `Batal` kembali ke halaman dasar.
- [ ] CSRF invalid create/update → pesan `Permintaan tidak valid` tampil dan data tidak tersimpan; edit milik user lain → redirect + `Transaksi tidak ditemukan.` (perilaku existing).
- [ ] `php tests/e2e-transaksi.php` lulus seluruh 47 skenario (terutama FR-11 & FR-12).

**Completion Criteria:** FR-11 & FR-12 terintegrasi dalam dialog bergaya Design System, seluruh jalur sukses/gagal/fallback berfungsi, dan assertion E2E terkait lulus.

### Phase 5 — Dialog Konfirmasi Hapus (FR-13), Flash/Error, dan Polish Aksesibilitas/Responsif

**Objective:** Aksi hapus transaksi memakai dialog konfirmasi native bergaya Design System/prototipe dengan fallback submit langsung; flash/error tampil konsisten; halaman responsif dan aksesibel.

**Files:**
- CREATE: tidak ada.
- MODIFY: `src/app/dashboard/transactions/index.php`, `src/assets/js/transactions.js`
- REUSE: `components.css` (`dialog`, `.alert`, `.toast-stack`, `.toast`, `.btn`, `.b-des`, `.b-out`, `.b-gho`, `.link`), `src/assets/js/auth.js` (`initToasts`), `e()`, `csrfToken()`.

**Tasks:**
- [ ] Render `<dialog id="delete-dialog" aria-labelledby="delete-dialog-title" aria-describedby="delete-dialog-description">` satu kali di akhir halaman (di luar form POST mana pun) berisi ikon `trash` dalam lingkaran semantik bahaya, `h2#delete-dialog-title` berteks `Hapus Transaksi?`, `p#delete-dialog-description` berisi teks dasar `Transaksi yang dipilih akan dihapus dan tidak dapat dikembalikan.` + elemen target `p`/`strong` yang diisi JS dengan `data-transaction-label` dari baris terpilih; tombol `Batal` (`type="button"`, `btn b-out`, `data-close-dialog="delete-dialog"`) dan tombol konfirmasi `Hapus` (`type="button"`, `btn b-des`, `data-confirm-delete`).
- [ ] Pastikan tombol `Hapus` di setiap baris tetap berada di dalam `<form method="post" action="">` dengan hidden input existing (`csrf_token`, `action=delete`, `transaction_id`) dan atribut `data-delete-trigger` + `data-transaction-label`; jika JS tidak tersedia/tidak didukung, tombol submit langsung mengirim form seperti perilaku existing.
- [ ] Tambahkan fungsi `initDeleteDialog()` di `transactions.js` (JSDoc lengkap: `@param {HTMLDialogElement} dialog`, `@returns {void}`) yang:
  - mendelegasikan submit form ber-atribut `data-delete-trigger`/form terkait: cegah submit default hanya bila dialog dapat dibuka (`showModal` tersedia); simpan referensi form yang tertunda; isi label target via `textContent` (bukan `innerHTML`); buka dialog;
  - tombol `data-confirm-delete` memanggil `HTMLFormElement.prototype.submit.call(pendingForm)` (native submit, melewati event submit sehingga tidak memicu dialog lagi) lalu menutup dialog; pastikan referensi di-reset setelah dipakai;
  - `Batal`, tombol close, klik backdrop (`event.target === dialog`), dan `Escape` menutup dialog tanpa mengirim form dan mereset referensi;
  - mencegah double-submit (nonaktifkan tombol konfirmasi sementara setelah diklik); tidak melakukan request fetch/AJAX.
- [ ] Flash & error: render `$error` dan `$success` dari `getFlash()` sebagai `.toast-stack` (fixed kanan bawah, `aria-live="polite"`, `aria-atomic="true"`) dengan `.toast toast-error` (`role="alert"`, ikon `alert-circle`) / `.toast toast-success` (`role="status"`, ikon `check-circle`) seperti halaman login; auto-dismiss dari `auth.js` (`initToasts`) tanpa menambah timer duplikat. Pastikan toast berada di DOM respons sehingga teks seperti `Transaksi berhasil ditambahkan.`/`diperbarui.`/`dihapus.`/`Transaksi tidak ditemukan.` tetap ditemukan test.
- [ ] Render `$state['errors']` (error filter, validasi transaksi, CSRF, BR-01) sebagai `.alert` `role="alert"` berisi ikon `alert-circle` + daftar pesan, ditempatkan setelah header halaman (dan salinan di dalam dialog transaksi untuk error form pada Phase 4); jangan mengubah teks pesan.
- [ ] Audit aksesibilitas: urutan heading benar (`h1` → `h2` di kartu/section; heading dialog `h2`), label terhubung `for`/`id`, tombol ikon memiliki `aria-label`, `aria-current="page"` pada nav `Transaksi`, `aria-expanded` tombol menu mobile disinkronkan di `transactions.js`, dialog memiliki `aria-labelledby`/`aria-describedby`, fokus masuk ke dialog saat dibuka & kembali ke pemicu saat ditutup, `Escape` menutup dialog/sidebar, kontras teks memadai pada light/dark, focus-visible terlihat, target sentuh memadai, `prefers-reduced-motion` tidak terpengaruh (animasi hanya toast existing).
- [ ] Polish responsif: sidebar desktop tetap, mobile off-canvas dengan overlay/klik luar/Escape; kartu ringkasan stack 1 kolom di mobile; grid filter & form menyesuaikan; dialog `width: min(92vw, 26rem)` dari `components.css` tetap muat di layar kecil; tombol header wrap dengan baik.

**Dependencies:** Phase 1–4 selesai.

**Validation:**
- [ ] `php -l src/app/dashboard/transactions/index.php` lulus; tidak ada error console browser.
- [ ] Klik `Hapus` di baris → dialog `Hapus Transaksi?` terbuka dengan deskripsi target yang sesuai (catatan/kategori + nominal), tombol `Batal` menutup tanpa request, `Hapus` mengirim POST dan menampilkan toast `Transaksi berhasil dihapus.`, baris hilang, ringkasan berkurang.
- [ ] Tanpa JS / submit langsung: form POST baris tetap menghapus transaksi dengan perilaku existing.
- [ ] CSRF invalid/token salah, hapus milik user lain, dan ID tidak ada → pesan existing (`Permintaan tidak valid...`, `Transaksi tidak ditemukan.`) tampil di alert, tanpa `SQLSTATE`, data tetap.
- [ ] Teks `Transaksi berhasil ditambahkan.`, `Transaksi berhasil diperbarui.`, `Transaksi berhasil dihapus.`, `Transaksi tidak ditemukan.` masih ditemukan di respons HTML setelah redirect.
- [ ] Uji keyboard-only: Tab mencapai search → accordion → filter → tabel aksi → pemicu dialog; `Enter`/`Space` membuka/menutup accordion dan dialog; fokus terjebak wajar di modal native; `Escape` menutup dialog/sidebar; focus ring terlihat.
- [ ] Uji dark/light via preferensi sistem dan lebar mobile/tablet/desktop.
- [ ] `php tests/e2e-transaksi.php` lulus seluruh 47 skenario.

**Completion Criteria:** FR-13 terintegrasi dengan dialog konfirmasi + fallback, flash/error konsisten dengan Design System, aksesibilitas dasar terpenuhi, responsif di mobile/desktop, dan seluruh perilaku existing tidak berubah.

### Phase 6 — Pengujian UI Terarah dan Regresi

**Objective:** Menyediakan script E2E UI baru yang memverifikasi kontrak markup/komponen dan interaksi server-side FR-10 s.d. FR-15 tanpa mengubah test domain existing, lalu menjalankan seluruh regresi.

**Files:**
- CREATE: `tests/e2e-ui-transaksi.php`
- MODIFY: `tests/e2e-transaksi.php` (tidak diubah — hanya dijalankan sebagai regresi)
- REUSE: pola helper PHP CLI + cURL dari `tests/e2e-transaksi.php` (request, CSRF, cookie, registrasi/login, setup kategori/transaksi via PDO), `src/config/database.php`.

**Tasks:**
- [ ] Buat `tests/e2e-ui-transaksi.php` mengikuti konvensi `tests/e2e-transaksi.php` (argumen base URL default `http://localhost:8000`, output `[PASS]`/`[FAIL]`, exit code gagal) dengan skenario pada bagian 7.5 (A–F).
- [ ] Pastikan test UI memeriksa: keberadaan kelas/komponen (`card`, `inp`, `bdg`, `details`/`summary`, `dialog`, `alert`, `toast`), urutan DOM kartu ringkasan sebelum kartu filter, atribut `open` accordion saat filter lanjutan aktif, nilai/ID/nama field filter, teks `Belum ada transaksi.`, format nominal/tanggal, badge tipe, dialog tambah/ubah (judul, action, field, state `open` pada `?edit=id`/`?create=1`/POST gagal), dialog konfirmasi hapus (judul, tombol, form POST baris dengan CSRF), ringkasan sesuai hasil filter/pencarian, dan scope data user (BR-01).
- [ ] Skenario UI tidak mengeksekusi JavaScript (cURL tidak menjalankan JS); verifikasi perilaku interaktif dialog/sidebar/accordion dilakukan lewat checklist manual 7.4 dan pemeriksaan markup/atribut yang menjadi kontrak JS. Bila diperlukan, dokumentasikan verifikasi browser manual di Execution Log.
- [ ] Jalankan `php tests/e2e-transaksi.php` dan `php tests/e2e-ui-transaksi.php` terhadap server lokal; catat hasil di Execution Log.
- [ ] Perbarui dokumen plan (Execution Log, Final Report) setelah implementasi dan validasi selesai.

**Dependencies:** Phase 1–5 selesai; server PHP lokal dan database MariaDB aktif; data seed/kategori test tersedia.

**Validation:**
- [ ] `php -l tests/e2e-ui-transaksi.php` lulus.
- [ ] `php tests/e2e-ui-transaksi.php` seluruh skenario `[PASS]`.
- [ ] `php tests/e2e-transaksi.php` tetap seluruh skenario `[PASS]` (tidak ada perubahan pada file test domain).
- [ ] Verifikasi manual visual light/dark dan mobile/desktop (checklist 7.4).

**Completion Criteria:** Test UI baru lulus, seluruh regresi domain lulus, tidak ada file di luar daftar File Map yang berubah, dan plan diperbarui ke status `COMPLETE`.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/transactions/transaction_service.php` | MODIFY (additive) | Menambah `summarizeTransactions(array $transactions): array` ber-JSDoc untuk ringkasan tampilan (count, total pemasukan, total pengeluaran) tanpa mengubah fungsi/query existing. | 1 |
| `src/assets/js/transactions.js` | CREATE | Interaksi shell & dialog: toggle sidebar mobile (`data-open`, `aria-expanded`, klik luar, Escape); buka/tutup dialog transaksi (`[data-open-dialog]`, `[data-close-dialog]`, auto-open via `data-auto-open`); dialog konfirmasi hapus (simpan form baris, isi label via `textContent`, panggil `form.submit()`); tanpa logika data/filter. Ber-JSDoc. | 1, 4, 5 |
| `src/app/dashboard/transactions/index.php` | MODIFY | Integrasi UI utama FR-10 s.d. FR-15: aset, kerangka/sidebar, kartu ringkasan di atas kartu filter, accordion `Semua filter` (FR-14), pencarian `#q` (FR-15), tabel/badge/empty state (FR-10), dialog tambah/ubah (FR-11/FR-12), dialog konfirmasi hapus (FR-13), flash/error, penataan aksesibilitas/responsif; mempertahankan logika, field, ID, atribut, dan teks test-critical. | 1–5 |
| `tests/e2e-ui-transaksi.php` | CREATE | Skenario E2E UI terarah untuk FR-10 s.d. FR-15 (dibuat pada fase implementasi, tidak pada mode plan). | 6 |
| `src/assets/css/globals.css` | REUSE | Token warna/radius/font light/dark, `@theme inline`, base style. Tidak diubah. | — |
| `src/assets/css/components.css` | REUSE | Kelas komponen `.card`, `.btn`/`.b-*`, `.inp`, `.fl`, `.hint`, `.bdg`/`.bd-*`, `.nav`, `.alert`, `.toast-stack`/`.toast`, `dialog`/`dialog::backdrop`. Tidak diubah. | — |
| `src/assets/js/auth.js` | REUSE | `initToasts()` untuk auto-dismiss toast flash; aman dimuat di halaman non-auth karena loop password toggle tidak menemukan elemen. Tidak diubah. | 5 |
| `src/shared/view.php` | REUSE | `e()` escaping output. Tidak diubah. | — |
| `src/shared/url.php` | REUSE | `appUrl()` untuk tautan navigasi/aset berbasis base path. Tidak diubah. | — |
| `src/shared/csrf.php`, `src/shared/flash.php`, `src/shared/auth_guard.php` | REUSE | CSRF, flash, guard auth existing. Tidak diubah. | — |
| `src/modules/transactions/transaction_actions.php` | REUSE | State filter/error/editing/old dan aksi POST existing (create/update/delete, redirect, flash). Tidak diubah. | — |
| `src/modules/transactions/transaction_repository.php` | REUSE | Query daftar/filter/pencarian existing. Tidak diubah. | — |
| `tests/e2e-transaksi.php` | REUSE (regression) | Baseline 47 skenario domain; dijalankan tanpa modifikasi. | 6 |
| `screen/transactions.html`, `screen/DESIGN_SYSTEM.html` | REUSE (referensi) | Referensi visual/prototipe dan sumber komponen/token; tidak disalin mentah. | — |
| `docs/plans/plan-Integrasi-UI-Transaksi.md` | CREATE (dokumen ini) | Implementation Plan integrasi UI domain transaksi FR-10 s.d. FR-15. | — |

**File yang dilarang berubah pada implementasi tanpa persetujuan baru:** `src/assets/css/globals.css`, `src/assets/css/components.css`, `src/modules/transactions/transaction_repository.php`, `src/modules/transactions/transaction_actions.php`, `tests/e2e-transaksi.php`, seluruh halaman dashboard domain lain, `database/schema.sql`.

## 7. Risks & Validation

### 7.1 Risks & Edge Cases

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Assertion E2E existing gagal karena perubahan markup/teks | Regresi FR-10 s.d. FR-15 dan test domain merah | Pertahankan kontrak markup di 3.6; jalankan `php tests/e2e-transaksi.php` di setiap fase; jangan ubah teks pesan/format nominal/ID/nama field; badge tipe menyertakan `data-type` lowercase; pertahankan atribut `name`/`value` persis. |
| `str_contains(..., 'pemasukan')` tidak menemukan teks setelah tipe diubah menjadi badge `Pemasukan` | Test FR-10 gagal | Sertakan `data-type="pemasukan"`/`pengeluaran` dan nilai `<option value="pemasukan">` yang sudah ada di form filter; verifikasi eksplisit di Phase 3. |
| Tanggal ditampilkan dalam format lain sehingga string `2026-12-01` hilang dari teks | Test FR-10 gagal | Pertahankan teks tanggal `Y-m-d` existing di dalam `<time datetime="...">`; styling hanya kelas warna/nowrap. |
| Format hidden input berubah (spasi/urutan atribut) | Test FR-12 gagal pada `name="transaction_id" value="<id>"`; regex CSRF gagal | Tulis atribut persis seperti existing (`name="transaction_id" value="..."`, `name="csrf_token" value="..."`); verifikasi via test. |
| Nilai prefill `jumlah` diformat ulang (mis. `5.000.000,00`) | Test FR-12 `value="5000000"` gagal dan update bisa salah parsing | Tetap `e($old['jumlah'])` mentah dari state existing; jangan format angka di atribut `value`. |
| Field form tambah/ubah hanya muncul di dalam dialog dan terlewat test cURL | Test FR-11/FR-12 gagal | Dialog dirender di HTML server (bukan dibuat JS); test membaca markup respons; jangan memindahkan field ke template JS. |
| Dialog `open` + `showModal()` memicu InvalidStateError | Dialog gagal terbuka/error console | Di JS: bila `dialog.open` maka panggil `close()` dulu sebelum `showModal()`; guard ketersediaan `showModal`; fallback biarkan `open` non-modal. |
| Error validasi POST tidak membuka dialog sehingga pesan tidak terlihat | UX buruk; seolah submit tidak terjadi | Derivasi `$openTransactionDialog` mencakup POST `action=create|update` (termasuk CSRF invalid); dialog dirender `open` + `data-auto-open="true"`; error ditampilkan di dalam dialog. |
| GET filter invalid (`$state['errors']` terisi) salah membuka dialog transaksi | Dialog muncul tanpa alasan | Derivasi hanya membuka dialog untuk `$editing !== null`, `?create=1`, atau POST action create/update; bukan sekadar `$state['errors'] !== []`. |
| Dialog hapus berada di dalam form POST atau tombol konfirmasi bertipe submit | Submit ganda / tidak sengaja menghapus | `#delete-dialog` dirender di luar semua form; tombol `Batal`/`Hapus` di dialog `type="button"`; konfirmasi memanggil `form.submit()` milik form baris yang tersimpan; cegah double-click. |
| JS gagal memuat / dinonaktifkan | Dialog tidak bisa dibuka via tombol | Fallback: `Tambah Transaksi` anchor `?create=1` (server merender dialog `open`); `Ubah` tautan `?edit=id` (server merender dialog `open`); `Hapus` tombol submit di form POST baris tetap mengirim langsung. Catat keterbatasan ini pada Final Report. |
| Label transaksi pada dialog hapus mengandung karakter HTML | XSS | Data atribut `data-transaction-label` di-escape server dengan `e()`; JS mengisi via `textContent`, bukan `innerHTML`. |
| Error `Transaksi tidak ditemukan.` pada hapus/edit menampilkan dialog yang salah | Bingung/mengira data ada | Error non-form (delete/BR-01) ditampilkan di alert halaman; tidak membuka dialog transaksi; edit tidak ditemukan di-redirect existing oleh actions. |
| Flash toast hilang sebelum assertion test membaca HTML | Test flash gagal | Toast dirender server di HTML awal; auto-dismiss baru berjalan 2,6 detik di klien (tidak memengaruhi respons HTML cURL). |
| `auth.js` dimuat di halaman transaksi memicu perilaku tak terduga | Error JS / bentrok | `auth.js` hanya query `[data-password-toggle]` (tidak ada di halaman transaksi) dan menjalankan `initToasts()`; verifikasi console bersih di Phase 4–5. |
| Pencarian FR-15 terasa "hilang" di dalam accordion | Pengalaman pengguna buruk untuk FR target | Input `#q` dan tombol `Filter` selalu terlihat di luar `<details>`; hanya filter lanjutan FR-14 yang dilipat. |
| Accordion tertutup padahal filter lanjutan aktif (mis. setelah reload/hasil filter) | Pengguna tidak melihat filter yang menyebabkan hasil terbatas | Render atribut `open` dari `$hasAdvancedFilters`; pastikan hanya `q` tidak membuka accordion. |
| `summarizeTransactions()` dihitung dari daftar terpaginasi di masa depan | Ringkasan salah (hanya halaman berjalan) | Saat ini belum ada pagination; dokumentasikan asumsi dan pindahkan agregasi ke SQL bila pagination ditambahkan. |
| Tema gelap tidak konsisten karena `globals.css` memakai `@media (prefers-color-scheme: dark)` sekaligus `.dark` | Toggle manual tidak berfungsi sesuai harapan | Rencana tidak menambahkan toggle manual (default disetujui); andalkan preferensi sistem. |
| Path aset relatif salah (`../../../assets/...` vs `../../../../assets/...`) | CSS/JS 404, halaman tanpa gaya | Hitung path dari `src/app/dashboard/transactions/index.php` (tiga level ke `src/`): `../../../assets/css/globals.css`, `../../../assets/js/...`, logo `../../../../public/logo.png`; verifikasi Network tab/HTTP 200 di Phase 1. |
| `dialog` existing lebarnya 26rem dan konten form padat di layar kecil | Konten terpotong | Gunakan layout form 1 kolom di dalam dialog, padding existing `1.5rem`; uji lebar 375px; jangan menambah CSS baru tanpa persetujuan. |
| Kontras warna `text-emerald-500`/`text-rose-500` di light mode kurang | Aksesibilitas visual | Utamakan badge `.bd-ok`/`.bd-er` yang sudah `light-dark()`; gunakan varian `dark:`/kelas lebih gelap bila perlu; uji kontras di checklist. |
| Sidebar mobile menutupi konten atau tidak dapat ditutup keyboard | Aksesibilitas & usability | `transactions.js`: sinkronkan `aria-expanded`, tutup saat klik di luar/Escape; uji keyboard-only. |
| Tautan nav ke halaman domain lain mengarah ke rute yang berubah | Tautan rusak | Gunakan `appUrl('src/app/dashboard/<domain>/')` sesuai pola dashboard existing; verifikasi setiap tautan minimal mengembalikan status 200/redirect login yang wajar. |
| `$_SESSION['user_name']`/email tidak tersedia | Data sidebar kosong/error | Gunakan fallback `Pengguna` dan `-`; tidak memanggil query tambahan. |
| XSS via catatan/kategori/kata kunci/data atribut yang dirender ulang | Celah keamanan | Semua output tetap memakai `e()` (termasuk atribut `data-transaction-label` dan `value` input `q`); tidak ada `innerHTML` dengan data pengguna di `transactions.js`. |
| Karakter khusus `%`, `_`, `\`, kutip pada `q` | Pencarian salah/error SQL | Perilaku existing di repository/escape LIKE tidak diubah; tambah skenario test UI untuk memastikan render aman dan hasil tetap benar. |
| `?create=1` terbawa ke query filter/pencarian atau URL lain | URL membuka dialog tak terduga | `?create=1` hanya dipakai tombol tambah; form filter `action=""` dari halaman tanpa `?create=1`; setelah sukses redirect ke URL dasar existing; `create` diabaikan `normalizeTransactionFilters()`. |

### 7.2 Required Checks (Wajib Dijalankan Saat Implementasi)

- [ ] **Syntax PHP (pengganti typecheck):** `php -l src/app/dashboard/transactions/index.php`; `php -l src/modules/transactions/transaction_service.php`; `php -l tests/e2e-transaksi.php`; `php -l tests/e2e-ui-transaksi.php` (setelah dibuat).
- [ ] **Lint/konsistensi:** tidak ada hardcoded color/spacing baru di luar token/kelas Design System; tidak ada fungsi duplikat (`e`, `appUrl`, `csrfToken`, `initToasts`); JSDoc lengkap pada fungsi baru PHP & JS; copywriting Indonesia formal; tidak ada perubahan pada file terlarang.
- [ ] **Tests:** `php tests/e2e-transaksi.php` (47 skenario existing, semua PASS) dan `php tests/e2e-ui-transaksi.php` (skenario UI baru FR-10 s.d. FR-15, semua PASS) terhadap server lokal (default `http://localhost:8000`).
- [ ] **Build:** tidak ada langkah build (Tailwind v4 browser CDN); pastikan tidak ada artefak build yang perlu dihasilkan dan tidak ada aset CDN baru selain yang sudah dipakai login.
- [ ] **Runtime / UI behavior:** verifikasi manual light & dark (preferensi sistem), lebar mobile (±375px), tablet, desktop; accordion buka/tutup; search/filter/reset; dialog tambah/ubah/hapus (buka, submit, batal, Escape, backdrop); empty state; mode edit; flash/error; sidebar mobile.
- [ ] **Security / authorization:** akses tanpa login diarahkan ke login; CSRF tetap tervalidasi untuk create/update/delete; user A tidak melihat/mengubah/menghapus data user B (BR-01); output ter-escape termasuk atribut data; tidak ada kebocoran data di atribut/JS.

### 7.3 Acceptance Criteria

**FR-10 — Melihat Daftar Transaksi:**
- [ ] Halaman menampilkan judul `Transaksi`, subjudul `Kelola transaksi pemasukan dan pengeluaran.`, tombol `Tambah Transaksi`, dan navigasi dengan `Transaksi` aktif (`aria-current="page"`).
- [ ] Tiga kartu ringkasan tampil **di atas** kartu filter: `Transaksi ditampilkan`, `Total pemasukan`, `Total pengeluaran`; nilainya sesuai jumlah/tipe/nominal transaksi hasil filter yang sedang ditampilkan (kosong → `0`, `Rp 0,00`, `Rp 0,00`).
- [ ] Tabel `#transactions-list` semantik menampilkan transaksi terbaru lebih dulu dengan kolom Tanggal, Tipe, Kategori, Jumlah, Catatan, Aksi; badge `Pemasukan`/`Pengeluaran` sesuai `category_type`; nominal memakai format Rupiah existing (`Rp 1.234.567,89`); catatan kosong tampil `-`; tanggal tetap memuat teks `Y-m-d`.
- [ ] Aksi `Ubah` dan `Hapus` tersedia dan berfungsi sesuai alur FR-12/FR-13; tidak ada transaksi milik user lain yang tampil.
- [ ] Saat tidak ada transaksi (atau hasil filter/pencarian kosong), `#transactions-empty` tampil dengan teks persis `Belum ada transaksi.` beserta ikon, saran, dan tombol `Tambah Transaksi`; tabel tidak dirender.
- [ ] Halaman memakai token & komponen Design System (warna via `globals.css`, font Geist/JetBrains Mono, `.card`, `.bdg`, `.btn`, tabel bergaya DS), tampil baik di light/dark dan responsif.

**FR-11 — Menambah Transaksi:**
- [ ] Tombol `Tambah Transaksi` di header dan empty state membuka `<dialog id="transaction-dialog">` berjudul `Tambah Transaksi`; tanpa JS tautan `?create=1` menampilkan dialog `open` dengan form yang dapat disubmit.
- [ ] Form tambah memuat `select#category_id` (opsi kategori milik user + `Pilih kategori`), `input#jumlah` (`type="number" min="0" step="0.01" required`), `input#tanggal` (`type="date" required`), `input#catatan` (`maxlength="255"`), hidden `csrf_token` dan `action=create`, tombol submit `Tambah Transaksi` dan tautan `Batal`.
- [ ] Submit valid (pemasukan/pengeluaran, desimal 2 angka, catatan kosong/terisi) → redirect + toast `Transaksi berhasil ditambahkan.`, transaksi baru tampil di tabel dan ringkasan bertambah; data tersimpan di database.
- [ ] Submit invalid (jumlah 0/negatif/3 desimal, tanggal invalid/kosong, kategori kosong/milik user lain/tidak ada, catatan > 255, CSRF invalid) → pesan validasi existing tampil di dalam dialog/alert, dialog tetap terbuka dengan nilai lama, data tidak tersimpan.
- [ ] Kategori yang ditampilkan hanya milik user (BR-01); `Batal` menutup/meninggalkan form tanpa menyimpan.

**FR-12 — Mengubah Transaksi:**
- [ ] Aksi `Ubah` di baris mengarah ke `?edit=<id>`; halaman merender dialog `open` berjudul `Ubah Transaksi` dengan data prefill (`category_id` terpilih, `value="<jumlah>"` tanpa format ulang, tanggal, catatan) dan hidden `transaction_id` sesuai format test; JS meng-upgrade dialog menjadi modal.
- [ ] Tombol submit berteks `Simpan Perubahan`, tautan `Batal` ke halaman dasar; submit update valid → redirect + toast `Transaksi berhasil diperbarui.`, data & tabel/ringkasan diperbarui di database.
- [ ] Update invalid → pesan validasi existing, data lama tidak berubah, dialog tetap terbuka dengan nilai lama; edit transaksi milik user lain/tidak ada → redirect + `Transaksi tidak ditemukan.` dan data tidak berubah.
- [ ] CSRF invalid ditolak dengan `Permintaan tidak valid...` tanpa mengubah data.

**FR-13 — Menghapus Transaksi:**
- [ ] Setiap baris memiliki aksi `Hapus` di dalam form POST (`csrf_token`, `action=delete`, `transaction_id`) dengan atribut pemicu dialog; tombol/teks `Hapus` ada di DOM.
- [ ] Dengan JS, klik `Hapus` membuka `<dialog id="delete-dialog">` berjudul `Hapus Transaksi?` dengan deskripsi target (catatan/kategori + nominal) yang diisi aman via `textContent`; `Batal`/Escape/backdrop menutup tanpa mengirim; tombol konfirmasi `Hapus` (`btn b-des`) mengirim form baris.
- [ ] Tanpa JS, tombol `Hapus` (submit) tetap mengirim POST langsung dan menghapus transaksi.
- [ ] Hapus valid → redirect + toast `Transaksi berhasil dihapus.`, transaksi hilang dari tabel, ringkasan berkurang; CSRF invalid → `Permintaan tidak valid...`; transaksi milik user lain/ID tidak ada → `Transaksi tidak ditemukan.`; data user lain tidak terhapus (BR-01), tanpa `SQLSTATE`.

**FR-14 — Memfilter Transaksi:**
- [ ] Kartu filter berada **di bawah** kartu ringkasan; filter lanjutan berada di dalam `<details id="transaction-advanced-filter">` dengan `<summary>` berteks `Semua filter`; tanpa filter lanjutan tidak `open`; otomatis `open` bila `type`, `category_id`, `date_from`, atau `date_to` aktif (hanya `q` tidak membuka).
- [ ] Kontrol existing dipertahankan: `#type` (`name="type"`, opsi Semua tipe/Pemasukan/Pengeluaran), `#filter_category_id` (`name="category_id"`, `Semua kategori` + kategori user), `#date_from` (`name="date_from"`), `#date_to` (`name="date_to"`), dengan label `.fl`, kontrol `.inp`, nilai/selected dipertahankan dari `$filters`.
- [ ] Filter tipe, kategori, rentang tanggal inklusif (`date_from` saja, `date_to` saja, keduanya), dan kombinasi menampilkan hasil benar (server-side existing), ringkasan mengikuti hasil, dan `Atur Ulang` mengembalikan semua tanpa filter.
- [ ] Filter invalid (tipe invalid, tanggal invalid, rentang terbalik) menampilkan pesan existing di `.alert` tanpa `SQLSTATE` dan tidak membuka dialog transaksi; hasil tanpa kecocokan menampilkan `#transactions-empty` `Belum ada transaksi.`.

**FR-15 — Mencari Transaksi:**
- [ ] Input `#q` (`name="q"`, `type="search"`, `maxlength="100"`) terlihat langsung di kartu filter (di bawah kartu ringkasan) dengan label `Kata kunci`, ikon `search`, placeholder `Cari catatan atau nama kategori`, dan nilai awal dari `$filters['q']`.
- [ ] Menekan `Enter` atau tombol `Filter` mengirim GET `?q=...`; hasil hanya transaksi yang catatan **atau** nama kategorinya cocok (server-side existing); ringkasan dan empty state mengikuti hasil.
- [ ] Nilai `q` dipertahankan pada input setelah submit; pencarian dapat dikombinasikan dengan filter lanjutan dalam satu submit.
- [ ] Kata kunci > 100 karakter menampilkan error `Kata kunci maksimal 100 karakter.`; kata kunci kosong mengembalikan seluruh daftar; karakter `%`/`_`/`\` diperlakukan literal sesuai perilaku existing.
- [ ] Tautan `Atur Ulang` mengembalikan halaman ke kondisi tanpa filter/pencarian.

**Kualitas Umum:**
- [ ] Accordion `<details>` berfungsi tanpa JS; dialog tambah/ubah/hapus berfungsi dengan JS dan memiliki fallback tanpa JS sesuai rencana.
- [ ] Flash sukses/error dan error validasi tampil dengan komponen Design System tanpa mengubah teks; seluruh 47 skenario `tests/e2e-transaksi.php` lulus.
- [ ] Tidak ada file di luar File Map yang berubah (terutama `globals.css`, `components.css`, repository, actions, test domain, halaman domain lain).

### 7.4 Verification Checklist (Manual + Otomatis)

**Otomatis:**

- [ ] `php -l src/app/dashboard/transactions/index.php` → `No syntax errors detected`.
- [ ] `php -l src/modules/transactions/transaction_service.php` → `No syntax errors detected`.
- [ ] `php tests/e2e-transaksi.php` → seluruh skenario `[PASS]`, exit code `0`.
- [ ] `php -l tests/e2e-ui-transaksi.php` → `No syntax errors detected` (setelah test dibuat pada Phase 6).
- [ ] `php tests/e2e-ui-transaksi.php` → seluruh skenario `[PASS]`, exit code `0`.
- [ ] `git status --short` / `git diff --stat` → hanya file pada File Map yang berubah; tidak ada perubahan tak sengaja pada CSS/repository/actions/test domain.

**Manual (browser):**

- [ ] Login sebagai user dengan transaksi pemasukan dan pengeluaran → halaman transaksi tampil bergaya HartaKu; tidak ada error console; aset CSS/JS/font/ikon termuat (HTTP 200).
- [ ] Urutan visual: header → kartu ringkasan → kartu filter (search terlihat) → accordion `Semua filter` → tabel/empty state.
- [ ] Klik `<summary>Semua filter</summary>` → kontrol Tipe/Kategori/Tanggal muncul/tersembunyi tanpa reload; fokus & ikon terlihat.
- [ ] Isi kata kunci di `#q`, tekan Enter → URL memuat `?q=...`, hasil dan ringkasan berubah, nilai input tetap; tombol `Filter` → perilaku sama.
- [ ] Pilih filter lanjutan (mis. `Tipe = Pengeluaran`), submit → URL memuat `type=pengeluaran`, accordion otomatis terbuka, hasil benar; klik `Atur Ulang` → semua kembali.
- [ ] Kosongkan transaksi/filter tanpa hasil → empty state `Belum ada transaksi.` tampil rapi; ringkasan `0`/`Rp 0,00`.
- [ ] Tabel: badge Pemasukan hijau, Pengeluaran merah, nominal rata kanan monospace, hover baris, scroll horizontal di mobile.
- [ ] Klik `Tambah Transaksi` (header & empty state) → dialog modal `Tambah Transaksi` terbuka; submit valid → toast `Transaksi berhasil ditambahkan.`; submit invalid → error tampil di dialog, nilai lama tetap.
- [ ] Klik `Ubah` → dialog `Ubah Transaksi` terbuka dengan data prefill; ubah valid → toast `Transaksi berhasil diperbarui.`; `Batal` menutup/meninggalkan form tanpa perubahan.
- [ ] Klik `Hapus` → dialog `Hapus Transaksi?` terbuka dengan deskripsi target; `Batal`/Escape/klik backdrop menutup tanpa request; `Hapus` → toast `Transaksi berhasil dihapus.`, baris hilang, ringkasan berkurang. Uji juga submit langsung dengan JS dinonaktifkan.
- [ ] Ganti preferensi sistem ke dark/light → seluruh halaman (kartu, tabel, badge, input, accordion, sidebar, dialog, alert, toast) mengikuti token tanpa elemen "bocor" warna.
- [ ] Mobile ±375px: tombol menu membuka sidebar, klik overlay/klik luar/Escape menutup, `aria-expanded` berubah, konten tidak tertutup permanen; dialog form muat di layar.
- [ ] Keyboard-only: Tab mencapai search → accordion → filter → tabel aksi → tombol tambah; `Enter`/`Space` mengoperasikan `<summary>`, tombol, dan dialog; fokus masuk ke dialog saat dibuka dan kembali ke pemicu saat ditutup; focus ring terlihat.
- [ ] Akses tanpa sesi → redirect ke login; user lain tidak melihat/mengubah/menghapus transaksi user ini; kirim POST create/update/delete tanpa/dengan CSRF salah → pesan error existing tanpa error SQL.

### 7.5 Skenario Pengujian dan Expected Output

> Seluruh skenario direncanakan untuk `tests/e2e-ui-transaksi.php` (PHP CLI + cURL) dan/atau verifikasi manual. Skenario domain existing tetap diuji di `tests/e2e-transaksi.php` tanpa perubahan. Cakupan: **FR-10 s.d. FR-15** (positif/negatif/edge masing-masing) ditambah regresi domain. Karena cURL tidak mengeksekusi JavaScript, perilaku interaktif murni JS (modal `showModal`, toggle sidebar, konfirmasi hapus) diverifikasi lewat checklist manual 7.4 dan pemeriksaan markup/atribut kontrak JS.

**A. FR-10 — Melihat Daftar Transaksi**

| # | Jenis | Skenario | Langkah / Input | Expected Output |
|---|---|---|---|---|
| A1 | Positif | Daftar transaksi pemasukan & pengeluaran tampil bergaya DS | Login user dengan ≥1 pemasukan dan ≥1 pengeluaran; `GET` halaman transaksi | Status 200; `#transactions-list` bertipe `<table>` dengan `data-transaction-id`; kolom Tanggal/Tipe/Kategori/Jumlah/Catatan/Aksi; badge `Pemasukan` (`bdg bd-ok`, `data-type="pemasukan"`) dan `Pengeluaran` (`bdg bd-er`, `data-type="pengeluaran"`); nominal `Rp ...` terformat; catatan `-` untuk catatan kosong. |
| A2 | Positif | Kartu ringkasan di atas kartu filter dan nilainya benar | Data: pemasukan `5.000.000`, pengeluaran `15.000,50` + `75.000`; `GET` tanpa filter | DOM memuat 3 kartu ringkasan (`transaction-summary-count`, `transaction-summary-income`, `transaction-summary-expense`) **sebelum** form `#transaction-filter`; nilai `3`, `Rp 5.000.000,00`, `Rp 90.000,50`; total pemasukan berkelas semantik emerald, pengeluaran rose. |
| A3 | Positif | Kategori & catatan detail tampil dan ter-escape | Transaksi dengan kategori `MakanTransaksiE2E`, catatan `Belanja <script>alert(1)</script> E2E` | Nama kategori & catatan tampil; `<script>` ter-escape menjadi `&lt;script&gt;`, tidak ada elemen `<script>` mentah dari data; tidak ada `SQLSTATE`/warning PHP. |
| A4 | Positif | Urutan terbaru lebih dulu | Transaksi tanggal `2026-12-01`, `2026-12-03`, `2026-12-02` | Baris dalam `tbody` terurut `2026-12-03`, `2026-12-02`, `2026-12-01` (sesuai `ORDER BY tanggal DESC, id DESC` existing). |
| A5 | Negatif | User tidak login | `GET` halaman transaksi tanpa cookie sesi | Redirect ke halaman login (atau status yang sesuai guard existing), bukan halaman daftar transaksi. |
| A6 | Negatif | Isolasi data user (BR-01) | User B punya transaksi `Transaksi Milik B E2E`; login user A lalu `GET` halaman | Body tidak memuat `Transaksi Milik B E2E` maupun kategori milik B; ringkasan hanya menghitung transaksi A. |
| A7 | Negatif | Nominal/tanggal tidak berubah format akibat styling | Data pengeluaran desimal `15000.50` tanggal `2026-12-01` | Body memuat `Rp 15.000,50` dan `2026-12-01`; tidak ada pembulatan/format lokal lain yang menghilangkan string tersebut. |
| A8 | Edge | Daftar kosong (user baru) | User tanpa transaksi; `GET` halaman | Tidak ada `#transactions-list`; ada `#transactions-empty` dengan teks `Belum ada transaksi.` + tombol `Tambah Transaksi`; ringkasan `0`, `Rp 0,00`, `Rp 0,00`; tidak ada error PHP. |
| A9 | Edge | Hasil filter/pencarian kosong | `GET ?q=TidakAdaSamaSekali` | Sama seperti A8: `#transactions-empty` + `Belum ada transaksi.`, ringkasan nol; data lain tidak tampil. |
| A10 | Edge | Markup komponen utama & kontrak dialog ada | `GET` halaman tanpa filter lanjutan | Ada `<details id="transaction-advanced-filter">` dengan `<summary>` berteks `Semua filter` tanpa atribut `open`; form `#transaction-filter` setelah kartu ringkasan; ada `<dialog id="transaction-dialog">` tertutup (tanpa `open`) dan `<dialog id="delete-dialog">`; kelas `.card`/`.inp`/`.btn` termuat. |
| A11 | Edge | Data banyak/responsif markup | ≥20 transaksi (opsional seed test) | Semua baris dirender (belum ada pagination); wrapper `overflow-x-auto` ada; `min-w` pada tabel ada; tidak ada error/timeout. |

**B. FR-11 — Menambah Transaksi**

| # | Jenis | Skenario | Langkah / Input | Expected Output |
|---|---|---|---|---|
| B1 | Positif | Dialog tambah tersedia dengan field lengkap | `GET` halaman; periksa markup `#transaction-dialog`; `GET ?create=1` | Dialog berisi form POST dengan `name="csrf_token" value="..."`, `action=create`, `select#category_id[name=category_id][required]`, `input#jumlah[name=jumlah][type=number][min=0][step=0.01][required]`, `input#tanggal[name=tanggal][type=date][required]`, `input#catatan[name=catatan][maxlength=255]`, tombol submit berteks `Tambah Transaksi`, tautan `Batal`; judul `Tambah Transaksi`; tanpa `?create=1` dialog tidak `open`; dengan `?create=1` dialog memiliki atribut `open` + `data-auto-open="true"`. |
| B2 | Positif | Tambah pemasukan valid | POST `action=create`, `category_id=<pemasukan>`, `jumlah=5000000`, `tanggal=2026-12-01`, `catatan=Gaji Desember E2E` + CSRF valid | Redirect + body memuat `Transaksi berhasil ditambahkan.`, `Gaji Desember E2E`, `Rp 5.000.000,00`, `pemasukan`, `2026-12-01`; transaksi tersimpan di DB; dialog tidak `open` pada halaman hasil. |
| B3 | Positif | Tambah pengeluaran desimal & tanpa catatan | POST `category_id=<pengeluaran>`, `jumlah=15000.50`, tanggal valid, catatan terisi; lalu `jumlah=75000`, catatan kosong | Kedua POST memuat `Transaksi berhasil ditambahkan.`; nominal `Rp 15.000,50` tampil; catatan kosong tampil `-`; tersimpan di DB. |
| B4 | Negatif | Validasi field & kategori | POST `action=create` dengan: jumlah `0`, jumlah `-1000`, jumlah `10.005`, tanggal `2026-02-30`, tanggal kosong, kategori kosong, kategori milik user lain, kategori tidak ada, catatan 256 karakter | Masing-masing memuat pesan existing (`Jumlah harus lebih besar dari 0.`, `Jumlah maksimal 2 angka desimal.`, `Tanggal tidak valid.`, `Tanggal wajib diisi.`, `Kategori wajib dipilih.`, `Kategori tidak ditemukan.`, `Catatan maksimal 255 karakter.`); data tidak tersimpan; dialog `#transaction-dialog` berstatus `open` + `data-auto-open="true"`; nilai lama (old) tetap pada field. |
| B5 | Negatif | CSRF invalid saat tambah | POST `action=create` dengan `csrf_token=invalid` | Body memuat `Permintaan tidak valid`; transaksi tidak tersimpan; dialog tetap `open` untuk koreksi. |
| B6 | Edge | Opsi kategori hanya milik user | User A dan B masing-masing punya kategori; `GET ?create=1` sebagai user A | `select#category_id` hanya memuat kategori user A (body tidak memuat nama kategori user B); opsi default `Pilih kategori` ada. |
| B7 | Edge | Batal / akses tanpa JS | Periksa tautan `Batal` pada dialog; akses `?create=1` lalu POST langsung | Tautan `Batal` mengarah ke URL dasar halaman transaksi; form pada `?create=1` dapat diisi & disubmit tanpa bergantung JS (respons server memproses create). |

**C. FR-12 — Mengubah Transaksi**

| # | Jenis | Skenario | Langkah / Input | Expected Output |
|---|---|---|---|---|
| C1 | Positif | Mode edit prefill & dialog terbuka | `GET ?edit=<incomeId>` | Body memuat `Ubah Transaksi`, `value="Gaji Desember E2E"`, `value="5000000"`, `2026-12-01`, string persis `name="transaction_id" value="<incomeId>"`; `#transaction-dialog` memiliki atribut `open` + `data-auto-open="true"`; tombol `Simpan Perubahan` dan `Batal` ada; opsi kategori tersimpan `selected`. |
| C2 | Positif | Update valid | POST `action=update`, `transaction_id=<id>`, kategori pengeluaran, `jumlah=6000000`, `tanggal=2026-12-05`, `catatan=Gaji Diubah E2E` + CSRF valid | Body memuat `Transaksi berhasil diperbarui.` dan `Rp 6.000.000,00`; DB menyimpan kategori/tanggal/catatan baru; baris tabel menampilkan data baru; ringkasan menyesuaikan. |
| C3 | Negatif | Update invalid mempertahankan data | POST `action=update`, `transaction_id=<id>`, `jumlah=0`, data lain valid | Body memuat `Jumlah harus lebih besar dari 0.`; dialog `open`; nilai lama pada form dipertahankan; DB tidak berubah. |
| C4 | Negatif | Update transaksi milik user lain (BR-01) | User B POST `action=update` dengan `transaction_id` milik A + CSRF B | Body memuat `Transaksi tidak ditemukan.`; transaksi A tidak berubah; tidak ada transaksi baru atas nama B. |
| C5 | Negatif | Edit transaksi milik user lain / tidak ada | User B `GET ?edit=<id milik A>` | Redirect ke halaman transaksi + body memuat `Transaksi tidak ditemukan.`; data transaksi A tidak muncul di body. |
| C6 | Edge | CSRF invalid & tombol Batal | POST `action=update` dengan `csrf_token=invalid`; periksa tautan `Batal` pada mode edit | Error `Permintaan tidak valid` tampil, data tidak berubah; tautan `Batal` mengarah ke URL dasar halaman tanpa query `edit`. |

**D. FR-13 — Menghapus Transaksi**

| # | Jenis | Skenario | Langkah / Input | Expected Output |
|---|---|---|---|---|
| D1 | Positif | Markup aksi hapus & dialog konfirmasi | `GET` halaman dengan transaksi; periksa baris tabel & `#delete-dialog` | Setiap baris memiliki form POST dengan `name="csrf_token" value="..."`, `name="action" value="delete"`, `name="transaction_id" value="<id>"`, tombol submit memuat teks `Hapus` (dan ikon `trash`), atribut `data-delete-trigger`/`data-transaction-label`; ada `<dialog id="delete-dialog">` di luar form dengan judul `Hapus Transaksi?`, tombol `Batal` dan `Hapus` (`btn b-des`), deskripsi `Transaksi yang dipilih akan dihapus dan tidak dapat dikembalikan.`. |
| D2 | Positif | Hapus transaksi milik sendiri | POST `action=delete`, `transaction_id=<expenseId>` + CSRF valid | Body memuat `Transaksi berhasil dihapus.`; catatan transaksi tidak lagi muncul di body; baris hilang dari DB; ringkasan berkurang. |
| D3 | Negatif | CSRF invalid saat hapus | POST `action=delete`, `transaction_id=<id>`, `csrf_token=invalid` | Body memuat `Permintaan tidak valid`; transaksi tetap ada di DB; tidak ada `SQLSTATE`. |
| D4 | Negatif | Hapus transaksi milik user lain (BR-01) | User B POST `action=delete`, `transaction_id` milik A + CSRF B | Body memuat `Transaksi tidak ditemukan.`; transaksi A tetap ada di DB. |
| D5 | Negatif | Hapus ID tidak ada | POST `action=delete`, `transaction_id=999999999` + CSRF valid | Body memuat `Transaksi tidak ditemukan.` tanpa `SQLSTATE` mentah. |
| D6 | Edge | Label target ter-escape & fallback tanpa JS | Transaksi dengan catatan `Belanja <b>tebal</b>`; periksa atribut `data-transaction-label`; submit form POST langsung | Atribut `data-transaction-label` ter-escape (`&lt;b&gt;`), tidak membentuk elemen HTML mentah; submit form langsung (tanpa JS) tetap menghapus transaksi dan memunculkan flash. |

**E. FR-14 — Memfilter Transaksi**

| # | Jenis | Skenario | Langkah / Input | Expected Output |
|---|---|---|---|---|
| E1 | Positif | Markup filter & accordion | `GET` halaman tanpa filter lanjutan | Kartu filter berada setelah kartu ringkasan; ada `<details id="transaction-advanced-filter">` tanpa `open` dan `<summary>` `Semua filter`; di dalamnya ada `select#type[name=type]` (`Semua tipe`/`Pemasukan`/`Pengeluaran`), `select#filter_category_id[name=category_id]` (`Semua kategori` + kategori user), `input#date_from[name=date_from]`, `input#date_to[name=date_to]`, masing-masing berlabel `.fl` dan berkelas `.inp`; tombol submit `Filter` dan tautan `Atur Ulang` ada. |
| E2 | Positif | Filter tipe pemasukan & pengeluaran | `GET ?type=pemasukan` lalu `GET ?type=pengeluaran` | `pemasukan`: hanya catatan pemasukan tampil, pengeluaran tidak; `selected` pada opsi sesuai; accordion `open`. `pengeluaran`: kebalikannya; `selected` sesuai; accordion `open`. |
| E3 | Positif | Filter kategori | `GET ?category_id=<catExpenseA>` | Hanya transaksi kategori tersebut tampil; opsi kategori terpilih (`selected`); transaksi kategori lain tidak tampil; accordion `open`. |
| E4 | Positif | Filter rentang tanggal inklusif & satu sisi | `GET ?date_from=2026-12-01&date_to=2026-12-01`; `GET ?date_from=2026-12-02`; `GET ?date_to=2026-12-02` | Transaksi pada tanggal batas ikut tampil; hanya transaksi dalam rentang yang tampil; nilai input tanggal dipertahankan; accordion `open`. |
| E5 | Positif | Kombinasi filter + pencarian | `GET ?type=pengeluaran&category_id=<catExpenseA>&date_from=2026-12-02&date_to=2026-12-02&q=Makan` | Hanya transaksi yang memenuhi seluruh kriteria tampil; semua kontrol mencerminkan nilai filter; `q` terisi; accordion `open`; ringkasan sesuai hasil. |
| E6 | Negatif | Filter invalid | `GET ?type=invalid`; `GET ?date_from=2026-02-30`; `GET ?date_to=2026-13-01`; `GET ?date_from=2026-12-10&date_to=2026-12-01`; `GET ?category_id=abc` | Pesan existing tampil (`Tipe transaksi tidak valid.`, `Tanggal mulai tidak valid.`, `Tanggal akhir tidak valid.`, `Tanggal mulai harus sebelum atau sama dengan tanggal akhir.`, `Kategori filter tidak valid.`), tanpa `SQLSTATE`; filter invalid dikosongkan; dialog transaksi tidak `open`. |
| E7 | Edge | Filter tanpa hasil | `GET ?type=pemasukan&q=tidakada12345` | `#transactions-empty` + `Belum ada transaksi.`; tidak ada baris data; ringkasan `0`/`Rp 0,00`/`Rp 0,00`; accordion `open` karena `type` aktif. |
| E8 | Edge | Reset filter & status accordion dengan hanya `q` | Setelah filter aktif, akses URL dasar (tautan `Atur Ulang`); lalu `GET ?q=Gaji` | URL dasar: semua transaksi tampil, kontrol kembali nilai default, `<details>` tanpa `open`. `?q=Gaji`: hanya hasil cari tampil, `<details>` tanpa `open` (pencarian bukan filter lanjutan). |
| E9 | Edge | Isolasi kategori filter (BR-01) | `GET ?category_id=<kategori milik user B>` sebagai user A | Tidak ada transaksi milik B yang tampil (filter scoped user A; hasil kosong/empty state), tanpa error SQL. |

**F. FR-15 — Mencari Transaksi**

| # | Jenis | Skenario | Langkah / Input | Expected Output |
|---|---|---|---|---|
| F1 | Positif | Cari berdasarkan catatan | `GET ?q=Belanja` (transaksi pengeluaran catatan `Belanja Desember E2E`) | Body memuat `Belanja Desember E2E`, tidak memuat `Gaji Desember E2E`; input `#q` memiliki atribut `value="Belanja"`; ringkasan hanya menghitung hasil (count `1`, total pengeluaran sesuai). |
| F2 | Positif | Cari berdasarkan nama kategori | `GET ?q=MakanTransaksiE2E` | Transaksi dengan kategori tersebut tampil; transaksi kategori lain tidak tampil; ringkasan mengikuti hasil. |
| F3 | Positif | Elemen pencarian sesuai Design System | `GET` halaman | Ada `<label ... for="q">` berteks `Kata kunci`; ada `<input id="q" name="q" type="search" maxlength="100" ... class="inp ...">` dengan ikon `search` dekat input dan tombol submit `Filter`; placeholder `Cari catatan atau nama kategori`; input berada di luar `<details>` (selalu terlihat). |
| F4 | Positif | Pencarian case-insensitive (perilaku existing) | `GET ?q=gaji` vs `?q=GAJI` untuk catatan `Gaji Desember E2E` | Keduanya menampilkan transaksi yang sama (sesuai collation/query existing). |
| F5 | Negatif | Kata kunci > 100 karakter | `GET ?q=` + 101 karakter `a` | Body memuat `Kata kunci maksimal 100 karakter.`; tidak ada `SQLSTATE`; input `q` berisi 100 karakter pertama (hasil normalisasi service); halaman tetap 200. |
| F6 | Negatif | Kata kunci tidak ditemukan | `GET ?q=TidakAdaSamaSekali` | `#transactions-empty` + `Belum ada transaksi.`; tidak ada baris data; ringkasan nol. |
| F7 | Negatif | Karakter wildcard `%` dicari literal | Transaksi catatan `Gaji Desember E2E`; `GET ?q=%25` | Tidak menampilkan semua transaksi secara liar; hasil sesuai perilaku escape LIKE existing (bila tidak ada catatan memuat `%` literal → empty state). |
| F8 | Negatif | Kata kunci hanya spasi | `GET ?q=%20%20%20` | Setelah trim `q` kosong → semua transaksi tampil; input `q` kosong; tidak ada error. |
| F9 | Edge | Kata kunci dengan karakter khusus HTML/SQL | `GET ?q=<script>alert(1)</script>` atau `%27` | Tidak ada elemen `<script>` mentah/error SQL; input `value` ter-escape; halaman 200 dan menampilkan empty state atau hasil yang aman. |
| F10 | Edge | Kata kunci tepat 100 karakter | `GET ?q=` + 100 karakter | Tidak ada error panjang; pencarian dijalankan; input berisi 100 karakter tersebut; halaman 200. |
| F11 | Edge | `q` kosong / tanpa parameter | `GET` halaman atau `?q=` | Semua transaksi user tampil; tidak ada error; nilai `q` kosong. |

**G. Regresi Domain & Integrasi Lintas-FR**

| # | Jenis | Skenario | Langkah / Input | Expected Output |
|---|---|---|---|---|
| G1 | Regresi | Seluruh perilaku domain existing | Jalankan `php tests/e2e-transaksi.php` | 47 skenario `[PASS]`, exit code `0`; tidak ada perubahan pada file test domain. |
| G2 | Integrasi | Ringkasan mengikuti filter/pencarian | Bandingkan ringkasan pada `GET` tanpa filter, `?type=pengeluaran`, `?q=Gaji`, `?q=tidakada12345` | Nilai ringkasan (`count`, total pemasukan, total pengeluaran) berubah sesuai himpunan transaksi yang ditampilkan; hasil kosong → `0`/`Rp 0,00`/`Rp 0,00`. |
| G3 | Integrasi | Alur tambah → edit → hapus lewat server | POST create valid → `GET ?edit=<id>` → POST update valid → POST delete valid | Setiap langkah memunculkan flash masing-masing dan tabel/ringkasan konsisten; dialog tidak `open` pada halaman hasil redirect. |
| G4 | Integrasi | Keamanan output & sesi | Akses tanpa login; POST tanpa CSRF; data catatan berisi HTML | Guard mengarahkan ke login; POST tanpa CSRF ditolak (`Permintaan tidak valid`); HTML ter-escape di tabel, atribut data, dan input; tidak ada `SQLSTATE`. |

**H. Rencana Direktori & Cara Menjalankan Test**

- **Direktori:** `tests/` (konvensi existing proyek; tidak membuat folder baru `test/`). File baru: `tests/e2e-ui-transaksi.php`. File existing yang dijalankan untuk regresi: `tests/e2e-transaksi.php` (tidak dimodifikasi).
- **Teknologi:** PHP CLI + ekstensi cURL, tanpa PHPUnit/Composer, mengikuti helper `req()`, `csrf()`, `freshToken()`, `ok()`, registrasi/login, cookie jar, dan koneksi PDO `src/config/database.php` seperti `tests/e2e-transaksi.php`.
- **Persiapan:** server lokal berjalan (mis. `php -S localhost:8000 -t public` sesuai README), database MariaDB berisi skema `database/schema.sql`, test membuat user unik per run dan membersihkan data sesuai pola existing.
- **Perintah (setelah Phase 6):**
  - `php tests/e2e-transaksi.php` — regresi domain (47 skenario).
  - `php tests/e2e-transaksi.php http://localhost:8000` — regresi dengan base URL eksplisit.
  - `php tests/e2e-ui-transaksi.php` — pengujian UI FR-10 s.d. FR-15.
- **Kriteria lulus:** tidak ada baris `[FAIL]`, exit code `0`, dan tidak ada `SQLSTATE`/warning PHP pada output/body.

## 8. Definition of Done

- [x] Semua fase yang disetujui (Phase 1–6) selesai dan divalidasi secara otomatis (`php -l`, E2E UI, regresi domain).
- [x] Implementasi mengikuti cakupan yang disetujui: seluruh FR domain transaksi (FR-10 s.d. FR-15) terintegrasi UI sesuai Design System dan arahan Dev; tidak ada fitur di luar scope.
- [ ] Validasi relevan lulus: `php -l` lulus, `php tests/e2e-ui-transaksi.php` 69/69 `[PASS]`, `php tests/e2e-transaksi.php` 43/47 `[PASS]` (4 kegagalan pre-existing pada assertion URL `.php` di area auth/dashboard yang tidak diubah); verifikasi manual browser checklist 7.4 belum dilakukan di lingkungan CLI.
- [x] Tidak ada perubahan tidak sah: `globals.css`, `components.css`, repository, actions, test domain, dan halaman domain lain tidak berubah.
- [x] Arsitektur existing dipertahankan: server-rendered GET/POST, CSRF, session guard, `e()`, `appUrl()`, PDO prepared statement, tanpa framework/Composer.
- [x] Kontrak markup & teks test-critical (3.6) utuh; tidak ada regresi fungsional pada domain transaksi.
- [x] Copywriting Indonesia formal, identifier Inggris, JSDoc lengkap pada fungsi baru PHP & JS, tanpa warna/spacing hardcoded bila token tersedia.
- [x] Dialog tambah/ubah/hapus berfungsi dengan JS (kontrak markup/atribut terverifikasi) dan memiliki fallback tanpa JS sesuai rencana; accordion filter berfungsi native.
- [x] Dokumen plan diperbarui (Execution Log, Final Report, status akhir) dan open question yang disetujui tercatat sebagai deviasi/keputusan.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 — Fondasi Aset, Agregasi Ringkasan, Kerangka Halaman, dan Script Dasar | DONE | `summarizeTransactions()` ditambahkan di `transaction_service.php`; `transactions.js` dibuat (`initSidebarToggle`, `initTransactionDialog`, `initDeleteDialog`); head/aset, sidebar+overlay, header, main, derivasi UI di `index.php` | `php -l` lulus; `node --check src/assets/js/transactions.js` lulus; uji CLI `summarizeTransactions()` campuran/desimal/kosong benar; halaman 200 tanpa warning |
| 2 — Kartu Ringkasan, Filter FR-14, Pencarian FR-15, Accordion `Semua Filter` | DONE | 3 kartu ringkasan `#transaction-summary-count/income/expense` sebelum kartu filter; `#transaction-filter` dengan `#q` selalu terlihat, tombol `Filter`/`Atur Ulang`; `<details id="transaction-advanced-filter">` + `Semua filter` auto-open via `$hasAdvancedFilters` | E2E UI E1–E9, F1–F11, A2, A8/A9 lulus; markup accordion sesuai |
| 3 — Tabel FR-10, Badge, Empty State, Navigasi, Pemicu Aksi Baris | DONE | Tabel bergaya DS dengan `data-transaction-id`/`data-field`, badge `.bdg .bd-ok/.bd-er` + `data-type`, nominal Rupiah/tanggal existing, catatan `-`, tautan `Ubah`, form POST `Hapus` + `data-delete-trigger`/`data-transaction-label`, empty state `#transactions-empty`, tombol `Tambah Transaksi` `?create=1`, nav aktif `Transaksi` | E2E UI A1–A10, B1, D1, D6 lulus |
| 4 — Dialog Tambah (FR-11) dan Ubah (FR-12) | DONE | `<dialog id="transaction-dialog">` berisi form POST create/update, field/ID existing, CSRF, hidden `action`/`transaction_id`, error `.alert` di dialog, judul/tombol dinamis, `Batal`; auto-open via `?create=1`/`?edit=id`/POST create/update + upgrade modal JS | E2E UI B1–B6, C1–C6 lulus |
| 5 — Dialog Konfirmasi Hapus (FR-13), Flash/Error, Aksesibilitas/Responsif | DONE | `<dialog id="delete-dialog">` shared dengan `Hapus Transaksi?`, target `textContent`, tombol `Batal`/`Hapus`, JS konfirmasi `form.submit()` + reset/double-submit guard; toast-stack flash + error alert; fokus kembali ke pemicu; overlay sidebar mobile | E2E UI D1–D6, toast/alert lulus; cek aksesibilitas markup (heading, label, aria) selesai |
| 6 — Pengujian UI & Regresi | DONE | `tests/e2e-ui-transaksi.php` dibuat (69 assertion); `tests/e2e-transaksi.php` tidak diubah | `php -l tests/e2e-ui-transaksi.php` lulus; `php tests/e2e-ui-transaksi.php` 69/69 `[PASS]`; `php tests/e2e-transaksi.php` 43/47 `[PASS]` (4 `[FAIL]` pre-existing: assertion URL `/auth/login/index.php`, `/dashboard/index.php`, `/src/app/dashboard/transactions/index.php` vs `appUrl()` yang menghasilkan path direktori tanpa `index.php`; sudah dikonfirmasi gagal pada baseline sebelum perubahan) |

**Deviations:**
- Tombol keluar sidebar tetap dibuat karena rute logout existing (`src/app/(public)/auth/logout/index.php`, POST + CSRF) telah diverifikasi tersedia.
- Overlay sidebar mobile ditambahkan sebagai elemen `data-sidebar-overlay` dengan utility Tailwind (tanpa mengubah CSS) dan ditoggle dari `initSidebarToggle()`.
- Error form transaksi di dalam dialog hanya dirender saat POST create/update atau mode edit (`$hasTransactionFormErrors`); alert global tetap dirender untuk semua `$state['errors']`.
- Tautan nav memakai `appUrl('src/app/dashboard/<domain>/index.php')` untuk seluruh halaman dashboard existing.
- Verifikasi browser manual (interaksi JS, dark/light, mobile 375px, keyboard-only) tidak dapat dijalankan di lingkungan CLI ini; perilaku JS diverifikasi lewat syntax check dan kontrak markup/atribut pada test cURL.

## 10. Final Report

- **Summary:** Integrasi UI domain transaksi FR-10 s.d. FR-15 selesai: halaman transaksi memakai Design System HartaKu (sidebar/nav, kartu ringkasan di atas kartu filter, pencarian selalu terlihat, accordion `Semua filter`, tabel/badge/empty state, dialog native tambah/ubah/hapus, toast/alert) dengan mempertahankan seluruh alur server-rendered GET/POST, CSRF, dan kontrak markup test existing.
- **Files Changed:** MODIFY `src/modules/transactions/transaction_service.php`; MODIFY `src/app/dashboard/transactions/index.php`; CREATE `src/assets/js/transactions.js`; CREATE `tests/e2e-ui-transaksi.php`; MODIFY `docs/plans/plan-Integrasi-UI-Transaksi.md`.
- **Validation:** `php -l` pada ketiga file PHP lulus; `node --check src/assets/js/transactions.js` lulus; `php tests/e2e-ui-transaksi.php` 69/69 `[PASS]`; `php tests/e2e-transaksi.php` 43/47 `[PASS]` dengan 4 `[FAIL]` pre-existing yang tidak terkait perubahan (assertion URL `.php` pada guard/login/dashboard existing); `git status` hanya menampilkan file pada File Map + plan.
- **Limitations:** Dialog modal dan sidebar mobile membutuhkan JavaScript; tanpa JS tersedia fallback `?create=1`, `?edit=id`, `<dialog open>`, dan submit form POST hapus langsung. 4 skenario regresi domain gagal karena mismatch URL `index.php` pada kode auth/dashboard existing yang berada di luar izin perubahan plan ini. Verifikasi visual/manual browser belum dilakukan di CLI.
- **Remaining Work:** Verifikasi manual browser checklist 7.4 (light/dark, mobile, keyboard-only) dan (bila diinginkan, di luar scope plan ini) rekonsiliasi assertion URL `.php` pada `tests/e2e-transaksi.php` atau helper redirect existing.
- **Commit:** belum dibuat (menunggu instruksi pengguna); saran pesan: `feat(transactions): integrate transaction domain UI`

---

## 11. Asumsi, Dependensi & Pertanyaan Terbuka

### 11.1 Asumsi

1. Proyek yang dirujuk adalah **HartaKu** (bukan "StudentConnect"); seluruh keputusan mengikuti codebase dan dokumentasi HartaKu.
2. Backend FR-10 s.d. FR-15 (repository, service, actions, skema) sudah selesai dan tidak perlu diubah; pekerjaan ini murni integrasi UI/presentasi, termasuk memindahkan form existing ke dialog tanpa mengubah kontrak POST/CSRF/redirect.
3. Daftar transaksi belum berpaginasi sehingga ringkasan dari `$transactions` (hasil filter) mewakili seluruh data terfilter; bila pagination ditambahkan, agregasi harus dipindah ke SQL.
4. Dark mode mengikuti preferensi sistem (`prefers-color-scheme`) melalui `globals.css` yang sudah ada; tidak ada tombol tema manual pada rencana ini (default disetujui).
5. Seluruh rute dashboard (`src/app/dashboard/{categories,budgets,goals,analytics,profile}/`) tersedia dan dapat ditautkan dari navigasi; nama/URL final diverifikasi saat Phase 1 sebelum menambahkan tautan.
6. Email pengguna untuk kartu identitas sidebar dapat diambil dari sesi bila tersedia; bila tidak, gunakan fallback tanpa query tambahan.
7. Tailwind CSS v4 browser CDN, Reicon CDN, dan Google Fonts boleh dipakai di halaman dashboard sebagaimana halaman login (membutuhkan koneksi internet saat runtime; tidak ada build step).
8. Path aset relatif dari `src/app/dashboard/transactions/index.php`: CSS/JS `../../../assets/...`, logo `../../../../public/logo.png`.
9. Teks UI existing/test-critical dipertahankan verbatim; penyesuaian copywriting hanya pada elemen baru (mis. placeholder pencarian, deskripsi dialog hapus, saran empty state).
10. Test baru ditempatkan di `tests/e2e-ui-transaksi.php` mengikuti konvensi folder `tests/` dan pola PHP CLI + cURL; test existing tidak dimodifikasi; cURL tidak mengeksekusi JS sehingga perilaku interaktif JS diverifikasi manual di browser.
11. Dialog tambah/ubah/hapus membutuhkan JavaScript untuk pengalaman modal; fallback server-rendered (`?create=1`, `?edit=id`, `<dialog open>`, form POST hapus langsung) disediakan agar fungsi inti tetap dapat diakses tanpa JS dan tetap lolos test cURL.
12. Parameter query `?create=1` hanya untuk membuka dialog tambah (fallback) dan diabaikan oleh `normalizeTransactionFilters()`; tidak mengubah data/query backend.

### 11.2 Dependensi

- **Internal:** `docs/FUNCTIONAL_REQUIRMENT.md` (FR-10 s.d. FR-15, BR-01, BR-07), `docs/DESIGN_SYSTEM.md`, `src/assets/css/globals.css`, `src/assets/css/components.css`, `src/assets/js/auth.js`, `src/shared/{view,url,csrf,flash,auth_guard}.php`, `src/modules/transactions/{transaction_actions,transaction_service,transaction_repository}.php`, `src/app/(public)/auth/login/index.php` (pola aset), `src/app/dashboard/index.php` (pola tautan nav), `tests/e2e-transaksi.php` (regresi), `database/schema.sql`.
- **Eksternal (runtime browser):** Tailwind CSS v4 browser CDN (`https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4`), Reicon CDN (`https://unpkg.com/reicon/cdn/reicon.js`), Google Fonts (`Geist`, `JetBrains Mono`, `Lora`).
- **Lingkungan pengujian:** PHP 8.1+ CLI dengan ekstensi cURL dan PDO MySQL, server lokal (`php -S`), MariaDB/MySQL dengan skema `database/schema.sql`.
- **Referensi desain:** `screen/DESIGN_SYSTEM.html` (fondasi utama), `screen/transactions.html` (referensi prototipe), arahan Dev tentang posisi filter di bawah kartu overview dan tombol accordion `Semua filter`.

### 11.3 Pertanyaan Terbuka / Keputusan yang Perlu Dikonfirmasi untuk Revisi

> **Keputusan persetujuan revisi (2026-12-19):** Pengguna menyetujui revisi cakupan FR-10 s.d. FR-15 beserta seluruh keputusan default: adopsi `<dialog>` native untuk tambah/ubah & konfirmasi hapus (tanpa varian drawer CSS baru), tombol `.btn .b-pri`, warna semantik `text-emerald-500`/`text-rose-500`, flash toast + alert, sidebar ke seluruh halaman dashboard existing, tanpa toggle tema manual, dan tanpa `Ekspor`. Butir 1–7 dipertahankan sebagai catatan keputusan; status plan `APPROVED` dan implementasi dimulai setelah tugas implementasi diberikan.

1. **Dialog tambah/ubah & konfirmasi hapus:** Rencana merevisi keputusan sebelumnya dengan mengadopsi `<dialog>` native untuk tambah/ubah (FR-11/FR-12) dan konfirmasi hapus (FR-13) sesuai prototipe, tetap memakai POST + CSRF + fallback tanpa JS. Apakah disetujui?
2. **Varian drawer mobile prototipe:** Rencana memakai gaya `dialog` existing `components.css` (terpusat, lebar `min(92vw, 26rem)`) dan **tidak** menambah varian `dialog.drawer`/sheet agar `components.css` tidak berubah. Apakah disetujui, atau ingin varian drawer yang membutuhkan penyesuaian CSS?
3. **Konvensi kelas tombol:** Keputusan default sebelumnya `.btn .b-pri` (selaras prototipe) tetap dipakai; mohon konfirmasi bila ingin mengikuti konvensi login (`.btn .btn-primary`).
4. **Warna semantik nominal:** Rencana memakai `text-emerald-500`/`text-rose-500` untuk pemasukan/pengeluaran (sesuai prototipe) dengan varian `dark:` bila perlu. Apakah disetujui?
5. **Komponen flash message:** Keputusan default sebelumnya: flash `$error`/`$success` memakai `.toast-stack`/`.toast` + `auth.js` (seperti login), error validasi memakai `.alert` (di area konten dan di dalam dialog). Tetap dipertahankan?
6. **Cakupan navigasi sidebar:** Keputusan default sebelumnya: tautan ke seluruh halaman dashboard existing (`Dasbor`, `Transaksi`, `Kategori`, `Anggaran`, `Target Tabungan`, `Analisis`, `Profil`) dengan `Transaksi` aktif. Tetap dipertahankan?
7. **Status plan:** Plan berstatus `APPROVED` (revisi cakupan disetujui 2026-12-19); implementasi dimulai setelah tugas implementasi diberikan sesuai aturan `docs/TEMPLATE.PLAN.md`.

## 12. Ringkasan Kepatuhan terhadap Permintaan

| Permintaan | Lokasi di Dokumen | Status |
|---|---|---|
| Tujuan & ruang lingkup implementasi | Section 2, Section 4 | Terpenuhi |
| Target FR: seluruh domain transaksi (FR-10 s.d. FR-15) | Header, 2, 3.1, 7.3, 7.5 | Terpenuhi (revisi cakupan) |
| Pemetaan FR ↔ prototipe ↔ Design System ↔ UI | 3.1 | Terpenuhi untuk 6 FR |
| Komponen Design System yang digunakan ulang | 3.2 | Terpenuhi (termasuk `dialog`, accordion, toast, alert) |
| Token desain & variabel CSS | 3.3 | Terpenuhi |
| Daftar file (CREATE/MODIFY/REUSE) + tanggung jawab | Section 5, Section 6 | Terpenuhi |
| Langkah implementasi bertahap | Section 5 (Phase 1–6) | Terpenuhi |
| Alur interaksi UI (daftar, cari, filter, tambah, ubah, hapus) | 3.4, 3.5 | Terpenuhi |
| Kriteria penerimaan per FR | 7.3 | Terpenuhi (FR-10 s.d. FR-15) |
| Skenario test + expected output (positif/negatif/edge per FR) | 7.5 (A–G) | Terpenuhi untuk 6 FR + regresi |
| Rencana direktori & cara menjalankan test (`tests/`) | 7.5 bagian H, Section 6 | Terpenuhi |
| Checklist verifikasi | 7.2, 7.3, 7.4, Section 8 | Terpenuhi |
| Asumsi, dependensi, pertanyaan terbuka | Section 11 | Terpenuhi |
| Copywriting Indonesia formal, identifier Inggris, JSDoc, tanpa hardcoded token, HTML semantik, pemisahan tanggung jawab | 3.3, 3.5, 3.6, Section 4, Section 5 | Terpenuhi (mengikat implementasi) |
| Mode `PLAN_ONLY` (tanpa modifikasi source/test/CSS/JS) | Header, Section 4 | Terpenuhi — hanya dokumen plan ini yang diubah |
| Mengikuti `docs/TEMPLATE.PLAN.md` | Struktur Section 1–10 + lampiran | Terpenuhi |
