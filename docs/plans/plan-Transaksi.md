# Implementation Plan

**Task:** `Domain Transaksi (FR-10 s.d. FR-15) — rencana implementasi dan strategi pengujian`
**Status:** `DONE`
**Created:** `2026-12-18`
**Updated:** `2026-12-19`

## 1. Discovery

- [x] `AGENTS.md` tidak ditemukan di root; konvensi dibaca dari `README.md`.
- [x] Dokumentasi relevan dibaca: `docs/BRIEF.md`, `docs/FUNCTIONAL_REQUIRMENT.md`, `docs/ERD.md`, `docs/ARCHITECTURE.md`, `docs/DESIGN_SYSTEM.md`, `docs/TEMPLATE.PLAN.md`, `docs/plans/plan-pengguna.md`, `docs/plans/plan-Kategori.md`.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa (`src/modules/auth/*`, `src/modules/users/*`, `src/shared/*`, `src/app/dashboard/*`, `tests/e2e-pengguna.php`).
- [x] Data contracts diperiksa (`database/schema.sql`: tabel `transactions`, `categories`).
- [x] Konvensi testing diperiksa (PHP CLI + cURL, tanpa framework; folder existing `tests/`).

**Findings:**
- Relevant files: `database/schema.sql` (`transactions`: `id,user_id,category_id,jumlah,tanggal,catatan,created_at`, FK `user_id->users` CASCADE, FK `category_id->categories` RESTRICT, CHECK `jumlah>0`, index `(user_id,tanggal)`; `categories`: `tipe` enum pemasukan/pengeluaran, UNIQUE `(user_id,nama)`), `src/shared/auth_guard.php`, `src/shared/csrf.php`, `src/shared/flash.php`, `src/shared/view.php`, `src/config/database.php`, `src/config/session.php`, `src/app/dashboard/index.php` (nav belum ada transaksi), `tests/e2e-pengguna.php` (pola E2E).
- Current behavior: belum ada modul/halaman transaksi; belum ada filter/pencarian; belum ada test transaksi.
- Dependencies: auth/session guard (FR-02/03), tabel `users` dan `categories` (transaksi wajib punya kategori milik user), shared helpers, PDO.
- Limitations: kategori (FR-06..FR-09) belum ada di codebase saat plan ini dibuat (hanya plan ada); implementasi transaksi bergantung pada data/kategori yang tersedia. Tidak ada router URL-rewrite. Folder test existing `tests/` vs permintaan `test/`.

## 2. Task Understanding

- **Problem:** FR-10 s.d. FR-15 (Domain Transaksi) belum memiliki rencana implementasi dan strategi verifikasi.
- **Expected Outcome:** Rencana implementasi CRUD transaksi + filter + pencarian yang sesuai arsitektur, dengan peta file, fase, JSDoc standard, dan skenario test.
- **Behavior Changes:** user login dapat melihat, menambah, mengubah, menghapus transaksi; memfilter berdasarkan tipe/kategori/rentang tanggal; mencari berdasarkan kata kunci catatan/nama kategori.
- **Out of Scope:** FR-01..09, FR-16..32; UI/styling/CSS/JS; pagination/sort lanjutan/export/grafik; perubahan skema DB; framework/Composer.

## 3. Technical Approach

- **Selected Approach:** Pola modul standar: `src/app/dashboard/transactions/index.php` (tampil + form GET filter) -> `src/modules/transactions/transaction_actions.php` (POST mutasi) -> `transaction_service.php` (validasi/aturan) -> `transaction_repository.php` (PDO prepared statement). Semua query scoped `user_id`.
- **Architecture:** Modul baru `src/modules/transactions/`; halaman baru `src/app/dashboard/transactions/index.php`; modifikasi minimal `src/app/dashboard/index.php` untuk link navigasi.
- **Data Flow:** GET list/filter/search -> action baca query params tervalidasi -> service normalisasi filter -> repository SELECT JOIN categories (ambil `categories.tipe`, `categories.nama`) -> halaman render tabel. POST create/update/delete -> action cek auth+CSRF -> service validasi (jumlah>0, tanggal valid, catatan <=255, category milik user) -> repository mutasi -> flash + redirect (pertahankan filter aktif bila praktis/minimal).
- **Database / API:** Pakai tabel `transactions` + JOIN `categories`. Tidak ada perubahan skema. Query utama: list transaksi by user + filter opsional; find by id+user; create; update; delete; list categories milik user untuk dropdown form/filter.
- **UI / State:** HTML semantik (`main`,`section`,`form`,`label`,`input`,`select`,`table`,`thead`,`tbody`,`th`,`td`,`p`,`nav`). Filter/pencarian via form GET. Tambah/ubah via form POST; mode edit via `edit=id` (GET). Hapus via form POST per baris.
- **Security:** `requireAuth()`; CSRF untuk semua POST; prepared statement untuk semua input (termasuk keyword LIKE); `e()` untuk semua output; validasi kepemilikan `category_id` dan `transaction_id` terhadap `user_id` session (BR-01); validasi jumlah > 0 (BR-07).
- **JSDoc Standard (wajib untuk function baru di `src/modules/transactions/*`):** `/** ... */`; satu kalimat tujuan; `@param` untuk tiap parameter; `@return` untuk nilai balik; `@throws` hanya bila error relevan diteruskan. Tanpa JSDoc yang mengulang nama/kode. Komentar `//` hanya untuk alasan non-obvious (mis. escape LIKE, fallback FK/constraint).

## 4. Scope & Constraints

**In Scope:**
- FR-10 Melihat daftar transaksi pemasukan/pengeluaran beserta detail.
- FR-11 Menambah transaksi (kategori, jumlah, tanggal, catatan).
- FR-12 Mengubah transaksi.
- FR-13 Menghapus transaksi.
- FR-14 Filter transaksi berdasarkan tipe, kategori, rentang tanggal.
- FR-15 Cari transaksi berdasarkan kata kunci pada catatan atau nama kategori.
- Rencana script test E2E transaksi di folder `test/`.

**Out of Scope:**
- FR di luar 10–15.
- UI/styling/CSS/JS, pagination, sort kompleks, export, grafik.
- Perubahan schema DB.
- Pembuatan/eksekusi test script aktual (plan only).

**Constraints:**
- Jangan ubah source code / jangan buat script test.
- Ikuti arsitektur/layer/naming; teks UI/komentar Indonesia, kode/identifier Inggris.
- Tidak ada asumsi fitur di luar FR.
- Reuse shared helper existing; hindari duplikasi.

## 5. Implementation Phases

### Phase 1 — Fondasi Modul Transaksi (Repository + Service)

**Objective:** Menyediakan query dan aturan bisnis transaksi yang aman, termasuk filter/pencarian.

**Files:**
- CREATE: `src/modules/transactions/transaction_repository.php`, `src/modules/transactions/transaction_service.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Repository: `listTransactions(PDO $pdo, int $userId, array $filters): array` (JOIN `categories`, SELECT detail termasuk `category_name`, `category_type`; filter opsional tipe/kategori/tanggal dari-sampai/keyword; ORDER BY tanggal DESC, id DESC).
- [ ] Repository: `findTransactionById(PDO $pdo, int $id, int $userId): ?array`.
- [ ] Repository: `createTransaction(PDO $pdo, int $userId, int $categoryId, string $amount, string $date, ?string $note): int`.
- [ ] Repository: `updateTransaction(PDO $pdo, int $id, int $userId, int $categoryId, string $amount, string $date, ?string $note): bool`.
- [ ] Repository: `deleteTransaction(PDO $pdo, int $id, int $userId): bool`.
- [ ] Repository: `listCategoriesForUser(PDO $pdo, int $userId): array` untuk dropdown/filter.
- [ ] Repository: `findCategoryForUser(PDO $pdo, int $categoryId, int $userId): ?array` untuk validasi kepemilikan kategori.
- [ ] Service: normalisasi/validasi input (`category_id` wajib & milik user, `jumlah` numeric > 0, `tanggal` format YYYY-MM-DD valid, `catatan` opsional trim max 255).
- [ ] Service: normalisasi filter (`type` in pemasukan/pengeluaran/''; `category_id` int/''; `date_from/date_to` valid/''; `q` trim max 100) dan aturan rentang tanggal (from <= to bila keduanya ada).
- [ ] Service: fungsi create/update/delete untuk user yang memanggil repository dengan input tervalidasi; tangkap PDOException constraint (`23000`/FK) untuk pesan ramah.
- [ ] Tambahkan JSDoc pada setiap function.

**Dependencies:** Tabel `transactions`, `categories`, `users`; shared config DB.

**Validation:**
- [ ] `php -l` file modul baru.
- [ ] Review query: semua bind parameter, semua scoped `user_id`.

**Completion Criteria:** Layer service/repository siap untuk FR-10..FR-15 tanpa SQL di halaman.

### Phase 2 — Action Handler Transaksi

**Objective:** Menangani POST mutasi dan state form/filter untuk halaman transaksi.

**Files:**
- CREATE: `src/modules/transactions/transaction_actions.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] `handleTransactionActions(): array` mengembalikan state (`errors`, `old`, `editing`, `filters`).
- [ ] Wajib `requireAuth()` + `startSession()`.
- [ ] Ambil filter GET (`type`, `category_id`, `date_from`, `date_to`, `q`) dan normalisasi via service.
- [ ] Tangani POST `action=create|update|delete`; verifikasi CSRF; ambil `currentUserId()`.
- [ ] Create/update: validasi via service, set flash/old input, redirect ke halaman transaksi (mempertahankan filter jika sudah dipilih; minimal redirect bersih).
- [ ] Delete: validasi id, panggil service, flash sukses/gagal, redirect.
- [ ] Tangani GET `edit=id`: load transaksi milik user untuk prefill; jika tidak ada, flash error dan reset mode edit.
- [ ] Tidak ada HTML/output di action.

**Dependencies:** Phase 1.

**Validation:**
- [ ] `php -l`.
- [ ] Simulasi manual CSRF invalid ditolak; user tanpa session ditolak.

**Completion Criteria:** Semua mutasi transaksi lewat action; filter/search aman dan tervalidasi.

### Phase 3 — Halaman Transaksi (FR-10 s.d. FR-15)

**Objective:** Menyediakan halaman daftar transaksi dengan filter/pencarian dan form CRUD.

**Files:**
- CREATE: `src/app/dashboard/transactions/index.php`.
- MODIFY: `src/app/dashboard/index.php` (tambah link navigasi Transaksi).
- DELETE: tidak ada.

**Tasks:**
- [ ] Halaman: `requireAuth()`, panggil action handler, load categories dan transaksi sesuai filter.
- [ ] Tampilkan form filter GET (tipe, kategori, tanggal dari, tanggal sampai, kata kunci, tombol filter/reset).
- [ ] Tampilkan tabel semantik daftar transaksi (tanggal, tipe, kategori, jumlah, catatan, aksi).
- [ ] Tampilkan form tambah transaksi (kategori select, jumlah, tanggal, catatan, CSRF).
- [ ] Tampilkan form ubah saat mode edit (prefill).
- [ ] Tampilkan form hapus per baris (POST+CSRF+id).
- [ ] Tampilkan flash success/error; escape semua output dengan `e()`.
- [ ] Tambah link "Transaksi" di `src/app/dashboard/index.php`.

**Dependencies:** Phase 1–2.

**Validation:**
- [ ] `php -l`.
- [ ] Uji manual CRUD + filter + search.

**Completion Criteria:** FR-10..FR-15 dapat dijalankan end-to-end dari browser.

### Phase 4 — Rencana Script Test (folder `test/`)

**Objective:** Menetapkan script test otomatis untuk FR-10..FR-15.

**Files:**
- CREATE (saat implementasi, bukan sekarang): `test/e2e-transaksi.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Pakai konvensi `tests/e2e-pengguna.php`: PHP CLI, cURL, cookie jar, helper `req/csrf/ok`, base URL argumen.
- [ ] Setup data uji: login akun demo atau buat user test sementara; pastikan ada kategori uji (buat via flow kategori jika tersedia, atau insert sementara via PDO lalu cleanup) — pilih cara paling sederhana yang tidak mencampur concern UI lain.
- [ ] Uji FR-10..FR-15 positive/negative/edge.
- [ ] Cetak `[PASS]/[FAIL]` dan exit code non-zero saat gagal.
- [ ] Cleanup data transaksi/kategori/user test yang dibuat.

**Dependencies:** Phase 1–3 selesai; server app berjalan.

**Validation:**
- [ ] `php -l test/e2e-transaksi.php`.
- [ ] `php test/e2e-transaksi.php http://localhost:8000` (atau base URL sesuai).

**Completion Criteria:** Semua skenario FR-10..FR-15 terverifikasi otomatis.

### Phase 5 — Hardening & Verifikasi

**Objective:** Memastikan keamanan dasar, konsistensi arsitektur, dan tidak ada regresi.

**Files:**
- CREATE: tidak ada.
- MODIFY: file phase 1–3 jika ditemukan isu saat verifikasi.
- DELETE: tidak ada.

**Tasks:**
- [ ] Jalankan `php -l` untuk semua file PHP baru/diubah.
- [ ] Jalankan `test/e2e-transaksi.php` dan regression `tests/e2e-pengguna.php` (serta `test/e2e-kategori.php` bila sudah ada).
- [ ] Cek tidak ada SQL di halaman.
- [ ] Cek semua output `e()` dan semua mutasi CSRF + prepared statement.
- [ ] Cek filter keyword memakai parameter binding (bukan interpolasi SQL).
- [ ] Cek pesan error ramah untuk constraint/FK/validasi.

**Dependencies:** Phase 1–4.

**Validation:**
- [ ] Semua acceptance criteria lolos.
- [ ] Tidak ada regresi domain Pengguna/Kategori.

**Completion Criteria:** Domain Transaksi siap dipakai domain Anggaran/Dasbor/Analisis.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/transactions/transaction_repository.php` | CREATE | Query CRUD + list/filter/search transaksi (JOIN categories, scoped user_id) | 1 |
| `src/modules/transactions/transaction_service.php` | CREATE | Validasi/normalisasi input & filter, aturan BR-01/BR-07 | 1 |
| `src/modules/transactions/transaction_actions.php` | CREATE | Handler POST mutasi + state filter/edit (CSRF, flash, redirect) | 2 |
| `src/app/dashboard/transactions/index.php` | CREATE | Halaman daftar/filter/cari + form tambah/ubah/hapus (FR-10..15) | 3 |
| `src/app/dashboard/index.php` | MODIFY | Tambah tautan navigasi ke halaman transaksi | 3 |
| `test/e2e-transaksi.php` | CREATE (saat implementasi) | Script E2E verifikasi FR-10..FR-15 | 4 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| `category_id` bukan milik user | Pelanggaran BR-01 / data salah | Validasi kategori by `id+user_id` sebelum create/update |
| Jumlah <= 0 / non-numeric | Pelanggaran BR-07 | Validasi service + CHECK DB sebagai fallback |
| Tanggal invalid / rentang terbalik | Hasil filter salah / data buruk | Validasi format `Y-m-d` dan `from<=to` |
| Keyword LIKE mengandung `%`/`_` | Hasil pencarian tidak akurat | Escape wildcard di service/repository atau gunakan parameterisasi yang aman + pola terkontrol |
| SQL injection via filter/search | Keamanan data | Semua nilai lewat prepared statement; whitelist tipe |
| Akses/edit/delete transaksi user lain | Pelanggaran BR-01 | Semua query mutasi/read by id menyertakan `user_id` |
| Kategori dihapus saat form transaksi dipakai | FK error | Tangkap FK exception; tampilkan pesan ramah minta pilih kategori valid |
| Filter kosong vs semua data | UX/hasil ambigu | Definisikan default: tanpa filter = tampilkan semua transaksi user |
| Catatan terlalu panjang | Error DB | Validasi max 255 karakter |

**Required Checks:**
- [ ] `php -l` pada semua file PHP domain Transaksi
- [ ] E2E `test/e2e-transaksi.php` PASS
- [ ] Regression `tests/e2e-pengguna.php` PASS
- [ ] Cek tidak ada query SQL di `src/app/dashboard/transactions/index.php`
- [ ] Cek prepared statement untuk semua input user (termasuk filter/search)
- [ ] Cek `e()` pada semua output
- [ ] Cek CSRF pada semua form POST

## 8. Definition of Done

- [ ] Semua fase domain Transaksi (FR-10..FR-15) selesai sesuai scope.
- [ ] Implementasi mengikuti arsitektur modul/layer proyek.
- [ ] JSDoc ada pada semua function baru di `src/modules/transactions/*`.
- [ ] Validasi PHP lint dan test E2E lolos.
- [ ] Tidak ada perubahan di luar kebutuhan domain Transaksi (kecuali nav dashboard minimal).
- [ ] Arsitektur/konvensi existing dipertahankan.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | `transaction_repository.php`, `transaction_service.php` (validasi input/filter, kepemilikan kategori, tangkap PDOException 23000) | `php -l` lolos |
| 2 | DONE | `transaction_actions.php` (auth/CSRF/flash/redirect, state filter/edit) | `php -l` lolos; E2E CSRF/auth PASS |
| 3 | DONE | `src/app/dashboard/transactions/index.php`; link Transaksi di dasbor | `php -l` lolos; uji manual via E2E PASS |
| 4 | DONE | `tests/e2e-transaksi.php` (47 skenario FR-10 s.d. FR-15) | Exit 0, semua PASS |
| 5 | DONE | Verifikasi SQL/CSRF/`e()`/BOM; regresi pengguna, dasbor, analisis, target tabungan | Semua PASS tanpa FAIL |

**Deviations:** Script test ditempatkan di `tests/` mengikuti konvensi proyek di `AGENTS.md` (bukan `test/` pada Q-01). Cleanup test menghapus transaksi sebelum user karena FK kategori `RESTRICT`.

## 10. Final Report

- **Summary:** Domain Transaksi FR-10 s.d. FR-15 terimplementasi end-to-end (daftar, tambah, ubah, hapus, filter tipe/kategori/rentang tanggal, pencarian catatan/nama kategori).
- **Files Changed:** `src/modules/transactions/transaction_repository.php`, `src/modules/transactions/transaction_service.php`, `src/modules/transactions/transaction_actions.php`, `src/app/dashboard/transactions/index.php`, `src/app/dashboard/index.php`, `tests/e2e-transaksi.php`.
- **Validation:** `php -l` semua file baru/diubah lolos; `tests/e2e-transaksi.php` 47 PASS exit 0; regresi `e2e-pengguna`, `e2e-dasbor`, `e2e-analisis`, `e2e-target-tabungan` PASS; tidak ada SQL/BOM di halaman transaksi.
- **Limitations:** Redirect setelah mutasi ke halaman bersih (filter tidak dipertahankan, sesuai asumsi plan); tidak ada pagination/sort/export.
- **Remaining Work:** tidak ada untuk FR-10 s.d. FR-15.
- **Commit:** `feat(transactions): implement transaction domain (FR-10-FR-15)` (usulan saat implementasi).

## 11. Assumptions & Open Questions

- **A-01:** Halaman transaksi menggunakan satu halaman (`/src/app/dashboard/transactions/index.php`) dengan form filter GET dan form tambah/edit/hapus POST.
- **A-02:** Pencarian keyword (FR-15) memakai `LIKE` pada `transactions.catatan` dan `categories.nama` (case-insensitive sesuai collation utf8mb4), dengan parameter binding.
- **A-03:** Filter tipe (FR-14) didasarkan pada `categories.tipe` (karena tabel transactions tidak menyimpan tipe), sesuai catatan ERD.
- **A-04:** Rentang tanggal bersifat inklusif (`>= date_from` dan `<= date_to`); jika salah satu kosong, filter hanya sisi yang diisi.
- **A-05:** Script test akan mengikuti pola E2E PHP+cURL existing karena proyek belum punya PHPUnit/framework test.
- **A-06:** Untuk setup data test transaksi, script akan membuat user/kategori/transaksi uji sementara via HTTP flow/DB setup minimal lalu cleanup, agar tidak mengotori akun demo.
- **Q-01:** Permintaan menyebut folder `test/` (tunggal), proyek existing memakai `tests/`. Standar mana yang dipakai? (Rencana default: `test/e2e-transaksi.php` sesuai task.)
- **Q-02:** Apakah hasil filter/pencarian harus dipertahankan setelah redirect create/update/delete? (Rencana default: redirect ke halaman transaksi bersih untuk sederhana; bisa dipertahankan via query string jika dibutuhkan.)
- **Q-03:** Apakah jumlah transaksi menerima desimal (mis. 15000.50) atau praktis bilangan bulat Rupiah? Schema `DECIMAL(15,2)` mendukung desimal; rencana default: terima angka > 0 dengan maksimal 2 desimal.

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi (rencana) | Script Test (rencana) | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR-10 | Melihat daftar transaksi | `src/app/dashboard/transactions/index.php`, `src/modules/transactions/transaction_repository.php`, `src/modules/transactions/transaction_actions.php` | `test/e2e-transaksi.php` | Positive: user login buka halaman transaksi berisi data. Negative: akses tanpa login. Edge: belum ada transaksi. | Halaman 200 menampilkan daftar/detail transaksi (tanggal, kategori, tipe, jumlah, catatan); tanpa login redirect ke login; kosong tampil pesan jelas. |
| FR-11 | Menambah transaksi | `src/app/dashboard/transactions/index.php`, `src/modules/transactions/transaction_actions.php`, `src/modules/transactions/transaction_service.php`, `src/modules/transactions/transaction_repository.php` | `test/e2e-transaksi.php` | Positive: tambah pemasukan/pengeluaran valid. Negative: jumlah <=0, tanggal invalid, kategori bukan milik user/kosong, catatan terlalu panjang, CSRF invalid. Edge: catatan kosong (nullable), jumlah desimal valid. | Transaksi tersimpan dan tampil di daftar; input invalid ditolak dengan pesan error; data tidak tersimpan. |
| FR-12 | Mengubah transaksi | file FR-11 | `test/e2e-transaksi.php` | Positive: ubah data transaksi milik sendiri. Negative: id tidak milik user, input invalid, CSRF invalid. Edge: ubah hanya sebagian field. | Perubahan tersimpan; transaksi user lain tidak berubah; invalid ditolak. |
| FR-13 | Menghapus transaksi | file FR-11 | `test/e2e-transaksi.php` | Positive: hapus transaksi milik sendiri. Negative: id tidak milik user/tidak ada, CSRF invalid. Edge: hapus lalu pastikan tidak muncul di daftar. | Transaksi terhapus dari daftar; id invalid tidak menyebabkan error SQL mentah. |
| FR-14 | Filter transaksi | `src/app/dashboard/transactions/index.php`, `src/modules/transactions/transaction_repository.php`, `src/modules/transactions/transaction_service.php` | `test/e2e-transaksi.php` | Positive: filter tipe, kategori, rentang tanggal, kombinasi filter. Negative: tipe invalid, tanggal invalid/rentang terbalik, category_id invalid. Edge: filter tanpa hasil. | Daftar hanya menampilkan transaksi yang cocok; filter invalid tidak menyebabkan error SQL; tanpa hasil tampil pesan kosong. |
| FR-15 | Cari transaksi | `src/app/dashboard/transactions/index.php`, `src/modules/transactions/transaction_repository.php`, `src/modules/transactions/transaction_service.php` | `test/e2e-transaksi.php` | Positive: cari keyword pada catatan, cari keyword pada nama kategori. Negative: keyword kosong (treated as no filter), keyword sangat panjang. Edge: keyword dengan karakter `%`/`_`. | Hasil sesuai keyword catatan/nama kategori; keyword kosong tidak memfilter; karakter wildcard tidak merusak query. |

## 13. Test Directory Plan

**Path:** `test/`

**Purpose:** Menyimpan script pengujian untuk memverifikasi Functional Requirement Domain Transaksi.

**Planned Files:**
- `test/e2e-transaksi.php` — E2E FR-10 s.d. FR-15 (HTTP flow + verifikasi perilaku + cleanup data uji).

**Rules:**
- Gunakan pola PHP CLI sederhana sesuai `tests/e2e-pengguna.php` (tanpa framework baru).
- Nama file deskriptif per domain/fitur.
- Pisahkan skenario dengan helper/assertion kecil dalam file yang sama; pisah file baru hanya jika domain berbeda.
- Jangan mencampur script test dengan source code aplikasi.

**Command (saat implementasi):**
- `php -S localhost:8000 -t .`
- `php test/e2e-transaksi.php http://localhost:8000`
