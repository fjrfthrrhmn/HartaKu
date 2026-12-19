# Implementation Plan

**Task:** `Domain Anggaran (FR-16 s.d. FR-19) — rencana implementasi dan strategi pengujian`
**Status:** `DONE`
**Created:** `2026-12-18`
**Updated:** `2026-12-19`

## 1. Discovery

- [x] `AGENTS.md` tidak ditemukan di root; konvensi dibaca dari `README.md`.
- [x] Dokumentasi relevan dibaca: `docs/BRIEF.md`, `docs/FUNCTIONAL_REQUIRMENT.md`, `docs/ERD.md`, `docs/ARCHITECTURE.md`, `docs/DESIGN_SYSTEM.md`, `docs/TEMPLATE.PLAN.md`, `docs/plans/plan-pengguna.md`, `docs/plans/plan-Kategori.md`, `docs/plans/plan-Transaksi.md`.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa (`src/modules/auth/*`, `src/modules/users/*`, `src/shared/*`, `src/config/*`, `src/app/dashboard/*`, `tests/e2e-pengguna.php`).
- [x] Data contracts diperiksa (`database/schema.sql`: tabel `budgets`, `categories`, `transactions`).
- [x] Konvensi testing diperiksa (PHP CLI + cURL, tanpa framework; folder existing `tests/`).

**Findings:**
- Relevant files: `database/schema.sql` (`budgets`: `id,user_id,category_id,bulan,tahun,batas,created_at`, UNIQUE `(user_id,category_id,bulan,tahun)`, FK `category_id->categories` RESTRICT, CHECK `bulan BETWEEN 1 AND 12`, CHECK `batas>0`; `categories.tipe` enum; `transactions` untuk realisasi), `src/shared/auth_guard.php`, `src/shared/csrf.php`, `src/shared/flash.php`, `src/shared/view.php`, `src/config/database.php`, `src/config/session.php`, `src/app/dashboard/index.php` (nav belum ada anggaran), `tests/e2e-pengguna.php` (pola E2E).
- Current behavior: belum ada modul/halaman anggaran; belum ada perhitungan realisasi/sisa/penanda; belum ada test anggaran.
- Dependencies: auth/session (FR-02/03), data kategori pengeluaran milik user (FR-06..09), data transaksi pengeluaran untuk realisasi (FR-10..15/BR-10), shared helpers, PDO.
- Limitations: modul kategori/transaksi belum ada di codebase saat plan ini dibuat (hanya plan). Realisasi anggaran bergantung pada transaksi dan tipe kategori. Folder test existing `tests/` vs permintaan `test/`. Tidak ada router URL-rewrite.

## 2. Task Understanding

- **Problem:** FR-16 s.d. FR-19 (Domain Anggaran) belum memiliki rencana implementasi dan strategi verifikasi.
- **Expected Outcome:** Rencana implementasi CRUD anggaran per kategori per bulan/tahun dengan realisasi/sisa/penanda melebihi anggaran, sesuai arsitektur dan BR.
- **Behavior Changes:** user login dapat melihat daftar anggaran bulan terpilih (default bulan berjalan) beserta realisasi, sisa, dan penanda over-budget; dapat menambah/mengubah/menghapus anggaran.
- **Out of Scope:** FR-01..15, FR-20..32; UI/styling/CSS/JS; notifikasi/pengingatan anggaran; copy anggaran antar bulan; perubahan skema DB; framework/Composer.

## 3. Technical Approach

- **Selected Approach:** Pola modul standar: `src/app/dashboard/budgets/index.php` -> `src/modules/budgets/budget_actions.php` -> `budget_service.php` -> `budget_repository.php` -> PDO. Semua query scoped `user_id`.
- **Architecture:** Modul baru `src/modules/budgets/`; halaman baru `src/app/dashboard/budgets/index.php`; modifikasi minimal `src/app/dashboard/index.php` untuk link navigasi.
- **Data Flow:** GET daftar -> action baca filter bulan/tahun (default bulan/tahun berjalan) -> repository SELECT budgets JOIN categories LEFT JOIN agregasi transaksi pengeluaran (`SUM`) untuk realisasi pada bulan/tahun yang sama -> service/hitung turunan `sisa = batas - realisasi`, `is_over = realisasi > batas` (BR-10) -> halaman render tabel. POST create/update/delete -> action cek auth+CSRF -> service validasi (kategori milik user & tipe pengeluaran, bulan 1-12, tahun valid, batas > 0, unik per kategori/bulan/tahun) -> repository mutasi -> flash + redirect.
- **Database / API:** Pakai tabel `budgets`, JOIN `categories`, agregasi dari `transactions`. Tidak ada perubahan skema. Query utama: list budgets by user+bulan+tahun dengan realisasi; find budget by id+user; create; update; delete; list kategori pengeluaran milik user untuk dropdown.
- **UI / State:** HTML semantik (`main`,`section`,`form`,`label`,`select`,`input`,`table`,`thead`,`tbody`,`th`,`td`,`p`,`nav`). Filter bulan/tahun via GET. Tambah/ubah via POST; mode edit via `edit=id`. Hapus via POST per baris. Penanda melebihi anggaran ditampilkan sebagai teks status semantik (mis. "Melebihi anggaran") tanpa styling.
- **Security:** `requireAuth()`; CSRF untuk semua POST; prepared statement untuk semua input; `e()` untuk semua output; validasi kepemilikan budget/category terhadap `user_id` (BR-01); validasi kategori bertipe pengeluaran (BR-05); validasi nominal > 0 (BR-07).
- **JSDoc Standard (wajib untuk function baru di `src/modules/budgets/*`):** `/** ... */`; satu kalimat tujuan; `@param` untuk tiap parameter; `@return` untuk nilai balik; `@throws` hanya bila error relevan diteruskan. Tanpa JSDoc yang mengulang nama/kode. Komentar `//` hanya untuk alasan non-obvious (mis. fallback constraint unique/FK).

## 4. Scope & Constraints

**In Scope:**
- FR-16 Melihat daftar anggaran per kategori pada bulan yang dipilih (default bulan berjalan) beserta realisasi, sisa, dan penanda jika melebihi anggaran.
- FR-17 Menambah anggaran untuk kategori pengeluaran pada bulan dan tahun tertentu.
- FR-18 Mengubah anggaran.
- FR-19 Menghapus anggaran.
- Rencana script test E2E anggaran di folder `test/`.

**Out of Scope:**
- FR di luar 16–19.
- UI/styling/CSS/JS, grafik, notifikasi, copy anggaran.
- Perubahan schema DB.
- Pembuatan/eksekusi test script aktual (plan only).

**Constraints:**
- Jangan ubah source code / jangan buat script test.
- Ikuti arsitektur/layer/naming; teks UI/komentar Indonesia, kode/identifier Inggris.
- Tidak ada asumsi fitur di luar FR.
- Reuse shared helper existing; hindari duplikasi.

## 5. Implementation Phases

### Phase 1 — Fondasi Modul Anggaran (Repository + Service)

**Objective:** Menyediakan query dan aturan bisnis anggaran termasuk perhitungan realisasi.

**Files:**
- CREATE: `src/modules/budgets/budget_repository.php`, `src/modules/budgets/budget_service.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Repository: `listBudgetsByPeriod(PDO $pdo, int $userId, int $month, int $year): array` (JOIN categories; LEFT JOIN/subquery agregasi SUM transaksi pengeluaran untuk kategori+user+bulan+tahun; kembalikan batas, realisasi, sisa, is_over).
- [ ] Repository: `findBudgetById(PDO $pdo, int $id, int $userId): ?array`.
- [ ] Repository: `findBudgetByCategoryPeriod(PDO $pdo, int $userId, int $categoryId, int $month, int $year, ?int $excludeId = null): ?array`.
- [ ] Repository: `listExpenseCategoriesByUser(PDO $pdo, int $userId): array` (hanya `tipe='pengeluaran'`).
- [ ] Repository: `findExpenseCategoryForUser(PDO $pdo, int $categoryId, int $userId): ?array`.
- [ ] Repository: `createBudget(PDO $pdo, int $userId, int $categoryId, int $month, int $year, string $limit): int`.
- [ ] Repository: `updateBudget(PDO $pdo, int $id, int $userId, int $categoryId, int $month, int $year, string $limit): bool`.
- [ ] Repository: `deleteBudget(PDO $pdo, int $id, int $userId): bool`.
- [ ] Service: normalisasi/validasi input (`category_id` milik user & pengeluaran, `bulan` 1-12, `tahun` rentang wajar mis. 2000-2100, `batas` numeric > 0).
- [ ] Service: normalisasi filter periode (default bulan/tahun berjalan saat kosong/invalid).
- [ ] Service: `createBudgetForUser()` cek BR-05/BR-06/BR-07; tangkap PDOException unique `23000`.
- [ ] Service: `updateBudgetForUser()` cek kepemilikan + BR-05/BR-06/BR-07; tangkap unique.
- [ ] Service: `deleteBudgetForUser()` cek kepemilikan.
- [ ] Service/helper kalkulasi: `is_over = realisasi > batas`, `sisa = batas - realisasi` (nilai sisa bisa negatif; tampilkan apa adanya sesuai data, penanda over tetap ada).
- [ ] Tambahkan JSDoc pada setiap function.

**Dependencies:** Tabel `budgets`, `categories`, `transactions`; shared config DB.

**Validation:**
- [ ] `php -l` file modul baru.
- [ ] Review query: semua bind parameter, semua scoped `user_id`.

**Completion Criteria:** Layer service/repository siap untuk FR-16..FR-19 tanpa SQL di halaman.

### Phase 2 — Action Handler Anggaran

**Objective:** Menangani filter periode, mutasi POST, dan state form.

**Files:**
- CREATE: `src/modules/budgets/budget_actions.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] `handleBudgetActions(): array` mengembalikan state (`errors`, `old`, `editing`, `filters`).
- [ ] Wajib `requireAuth()` + `startSession()`.
- [ ] Ambil filter GET `month` dan `year`; normalisasi default bulan/tahun berjalan.
- [ ] Tangani POST `action=create|update|delete`; verifikasi CSRF; ambil `currentUserId()`.
- [ ] Create/update: validasi via service, set flash/old input, redirect ke halaman anggaran dengan periode terpilih.
- [ ] Delete: validasi id, panggil service, flash sukses/gagal, redirect.
- [ ] Tangani GET `edit=id`: load budget milik user untuk prefill; jika tidak ada, flash error dan reset mode edit.
- [ ] Tidak ada HTML/output di action.

**Dependencies:** Phase 1.

**Validation:**
- [ ] `php -l`.
- [ ] Simulasi manual CSRF invalid ditolak; user tanpa session ditolak.

**Completion Criteria:** Semua mutasi anggaran lewat action; periode default berjalan.

### Phase 3 — Halaman Anggaran (FR-16 s.d. FR-19)

**Objective:** Menyediakan halaman daftar anggaran periode + form CRUD.

**Files:**
- CREATE: `src/app/dashboard/budgets/index.php`.
- MODIFY: `src/app/dashboard/index.php` (tambah link navigasi Anggaran).
- DELETE: tidak ada.

**Tasks:**
- [ ] Halaman: `requireAuth()`, panggil action handler, load kategori pengeluaran dan daftar anggaran periode.
- [ ] Tampilkan form filter GET bulan/tahun.
- [ ] Tampilkan tabel semantik daftar anggaran (kategori, batas, realisasi, sisa, status/melebihi anggaran).
- [ ] Tampilkan form tambah anggaran (kategori pengeluaran select, bulan, tahun, batas, CSRF).
- [ ] Tampilkan form ubah saat mode edit (prefill).
- [ ] Tampilkan form hapus per baris (POST+CSRF+id).
- [ ] Tampilkan flash success/error; escape semua output dengan `e()`.
- [ ] Tambah link "Anggaran" di `src/app/dashboard/index.php`.

**Dependencies:** Phase 1–2.

**Validation:**
- [ ] `php -l`.
- [ ] Uji manual daftar/tambah/ubah/hapus/filter periode.

**Completion Criteria:** FR-16..FR-19 dapat dijalankan end-to-end dari browser.

### Phase 4 — Rencana Script Test (folder `test/`)

**Objective:** Menetapkan script test otomatis untuk FR-16..FR-19.

**Files:**
- CREATE (saat implementasi, bukan sekarang): `test/e2e-anggaran.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Pakai konvensi `tests/e2e-pengguna.php`: PHP CLI, cURL, cookie jar, helper `req/csrf/ok`, base URL argumen.
- [ ] Setup data uji: login akun demo atau buat user test sementara; pastikan ada kategori pengeluaran dan kategori pemasukan uji; buat transaksi pengeluaran pada periode uji untuk memverifikasi realisasi.
- [ ] Uji FR-16..FR-19 positive/negative/edge.
- [ ] Cetak `[PASS]/[FAIL]` dan exit code non-zero saat gagal.
- [ ] Cleanup data test yang dibuat (budget/transaksi/kategori/user test sesuai kepemilikan).

**Dependencies:** Phase 1–3 selesai; server app berjalan; data kategori/transaksi tersedia.

**Validation:**
- [ ] `php -l test/e2e-anggaran.php`.
- [ ] `php test/e2e-anggaran.php http://localhost:8000` (atau base URL sesuai).

**Completion Criteria:** Semua skenario FR-16..FR-19 terverifikasi otomatis.

### Phase 5 — Hardening & Verifikasi

**Objective:** Memastikan keamanan dasar, konsistensi arsitektur, dan tidak ada regresi.

**Files:**
- CREATE: tidak ada.
- MODIFY: file phase 1–3 jika ditemukan isu saat verifikasi.
- DELETE: tidak ada.

**Tasks:**
- [ ] Jalankan `php -l` untuk semua file PHP baru/diubah.
- [ ] Jalankan `test/e2e-anggaran.php` dan regression test domain sebelumnya yang tersedia.
- [ ] Cek tidak ada SQL di halaman.
- [ ] Cek semua output `e()` dan semua mutasi CSRF + prepared statement.
- [ ] Cek BR-05 ditolak di service (kategori pemasukan tidak bisa dianggarkan).
- [ ] Cek BR-06 ditolak ramah (duplikat periode/kategori).
- [ ] Cek BR-10: realisasi hanya transaksi pengeluaran kategori+periode yang sama.

**Dependencies:** Phase 1–4.

**Validation:**
- [ ] Semua acceptance criteria lolos.
- [ ] Tidak ada regresi domain Pengguna/Kategori/Transaksi.

**Completion Criteria:** Domain Anggaran siap dipakai dan konsisten dengan domain transaksi/kategori.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/budgets/budget_repository.php` | CREATE | Query CRUD anggaran + agregasi realisasi transaksi (scoped user_id) | 1 |
| `src/modules/budgets/budget_service.php` | CREATE | Validasi/normalisasi/aturan BR-01/BR-05/BR-06/BR-07/BR-10 | 1 |
| `src/modules/budgets/budget_actions.php` | CREATE | Handler filter periode + POST mutasi (CSRF, flash, redirect) | 2 |
| `src/app/dashboard/budgets/index.php` | CREATE | Halaman daftar/filter periode + form tambah/ubah/hapus (FR-16..19) | 3 |
| `src/app/dashboard/index.php` | MODIFY | Tambah tautan navigasi ke halaman anggaran | 3 |
| `test/e2e-anggaran.php` | CREATE (saat implementasi) | Script E2E verifikasi FR-16..FR-19 | 4 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Kategori bukan pengeluaran dipilih | Pelanggaran BR-05 | Validasi tipe kategori di service; dropdown hanya kategori pengeluaran |
| Duplikat anggaran kategori+bulan+tahun | Pelanggaran BR-06 / error DB | Cek service + UNIQUE constraint + tangkap PDOException `23000` |
| Batas <= 0 / non-numeric | Pelanggaran BR-07 | Validasi service + CHECK DB fallback |
| Bulan/tahun invalid | Data/period salah | Whitelist bulan 1-12, validasi tahun integer rentang wajar |
| User akses/edit/delete budget user lain | Pelanggaran BR-01 | Semua query by id menyertakan `user_id` |
| Realisasi salah (ikut pemasukan/periode lain) | Pelanggaran BR-10 | Agregasi hanya `categories.tipe='pengeluaran'` pada bulan/tahun yang dipilih dan user terkait |
| Tidak ada transaksi pada periode | Realisasi null/salah | `COALESCE(SUM(...),0)` |
| Filter periode kosong/invalid | Halaman error/ambigu | Default ke bulan/tahun berjalan |
| Kategori dipakai budget lalu dihapus | Sudah dicegah schema | FK RESTRICT; domain kategori harus menolak hapus (BR-04) |

**Required Checks:**
- [ ] `php -l` pada semua file PHP domain Anggaran
- [ ] E2E `test/e2e-anggaran.php` PASS
- [ ] Regression `tests/e2e-pengguna.php` PASS
- [ ] Cek tidak ada query SQL di `src/app/dashboard/budgets/index.php`
- [ ] Cek prepared statement untuk semua input user
- [ ] Cek `e()` pada semua output
- [ ] Cek CSRF pada semua form POST

## 8. Definition of Done

- [ ] Semua fase domain Anggaran (FR-16..FR-19) selesai sesuai scope.
- [ ] Implementasi mengikuti arsitektur modul/layer proyek.
- [ ] JSDoc ada pada semua function baru di `src/modules/budgets/*`.
- [ ] Validasi PHP lint dan test E2E lolos.
- [ ] Tidak ada perubahan di luar kebutuhan domain Anggaran (kecuali nav dashboard minimal).
- [ ] Arsitektur/konvensi existing dipertahankan.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | `budget_repository.php`, `budget_service.php` (agregasi realisasi, sisa/`is_over`, validasi BR-05/BR-06/BR-07, tangkap PDOException 23000) | `php -l` lolos |
| 2 | DONE | `budget_actions.php` (auth/CSRF/flash/redirect dengan periode terpilih, state filter/edit) | `php -l` lolos; E2E CSRF/auth PASS |
| 3 | DONE | `src/app/dashboard/budgets/index.php` (filter periode, daftar realisasi/sisa/status, form tambah/ubah/hapus); link Anggaran di dasbor | `php -l` lolos; uji manual via E2E PASS |
| 4 | DONE | `tests/e2e-anggaran.php` (44 skenario FR-16 s.d. FR-19) | Exit 0, semua PASS |
| 5 | DONE | Verifikasi SQL/CSRF/`e()`/BOM; regresi pengguna, dasbor, analisis, target tabungan, transaksi | Semua PASS tanpa FAIL |

**Deviations:** Script test ditempatkan di `tests/` mengikuti konvensi proyek di `AGENTS.md` (bukan `test/` pada Q-01). Setup data uji via registrasi user test sementara + insert kategori/transaksi via PDO. Cleanup menghapus anggaran dan transaksi sebelum user karena FK kategori `RESTRICT`.

## 10. Final Report

- **Summary:** Domain Anggaran FR-16 s.d. FR-19 terimplementasi end-to-end (daftar per periode dengan realisasi/sisa/penanda melebihi anggaran, tambah, ubah, hapus).
- **Files Changed:** `src/modules/budgets/budget_repository.php`, `src/modules/budgets/budget_service.php`, `src/modules/budgets/budget_actions.php`, `src/app/dashboard/budgets/index.php`, `src/app/dashboard/index.php`, `tests/e2e-anggaran.php`, `docs/plans/plan-Anggaran.md`.
- **Validation:** `php -l` semua file baru/diubah lolos (container `lerd-php85-fpm`); `tests/e2e-anggaran.php` 44 PASS exit 0 di `http://hartaku.test`; regresi `e2e-pengguna`, `e2e-dasbor`, `e2e-analisis`, `e2e-target-tabungan`, `e2e-transaksi` PASS; tidak ada SQL/BOM di halaman anggaran; cleanup bersih (0 user uji tersisa).
- **Limitations:** Ubah anggaran boleh mengganti kategori/bulan/tahun selama lolos BR-05/BR-06 (default Q-02); sisa negatif ditampilkan apa adanya disertai penanda "Melebihi anggaran" (default Q-03); tidak ada notifikasi/copy anggaran antar bulan (out of scope).
- **Remaining Work:** tidak ada untuk FR-16 s.d. FR-19.
- **Commit:** `feat(budgets): implement budget domain (FR-16-FR-19)` (usulan saat implementasi).

## 11. Assumptions & Open Questions

- **A-01:** Halaman anggaran menggunakan satu halaman (`/src/app/dashboard/budgets/index.php`) dengan filter GET bulan/tahun dan form tambah/edit/hapus POST.
- **A-02:** Default periode FR-16 adalah bulan dan tahun berjalan dari server (`date('n')`, `date('Y')`).
- **A-03:** Sisa ditampilkan sebagai `batas - realisasi` (bisa negatif saat over budget); penanda "Melebihi anggaran" tampil bila `realisasi > batas` (BR-10).
- **A-04:** Kategori pada form anggaran dibatasi ke kategori pengeluaran milik user (BR-05).
- **A-05:** Script test akan mengikuti pola E2E PHP+cURL existing karena proyek belum punya PHPUnit/framework test.
- **Q-01:** Permintaan menyebut folder `test/` (tunggal), proyek existing memakai `tests/`. Standar mana yang dipakai? (Rencana default: `test/e2e-anggaran.php` sesuai task.)
- **Q-02:** Apakah user boleh mengubah kategori/bulan/tahun pada anggaran existing (FR-18 hanya menyebut "mengubah batas anggaran")? (Rencana default: izinkan ubah field yang sama dengan form tambah selama lolos BR-05/BR-06; minimal pasti mendukung ubah batas.)
- **Q-03:** Saat sisa negatif, apakah tetap ditampilkan angka negatif atau 0 dengan label over? (Rencana default: tampilkan nilai sisa aktual dan label "Melebihi anggaran" agar informatif.)

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi (rencana) | Script Test (rencana) | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR-16 | Melihat daftar anggaran + realisasi/sisa/penanda | `src/app/dashboard/budgets/index.php`, `src/modules/budgets/budget_repository.php`, `src/modules/budgets/budget_actions.php`, `src/modules/budgets/budget_service.php` | `test/e2e-anggaran.php` | Positive: buka halaman dengan periode berisi anggaran dan transaksi pengeluaran terkait. Negative: akses tanpa login. Edge: periode tanpa anggaran; anggaran tanpa transaksi (realisasi 0); realisasi > batas. | Halaman 200 menampilkan daftar anggaran periode, realisasi, sisa, dan penanda melebihi anggaran; default periode = bulan berjalan; tanpa login redirect login; realisasi nol/over tampil benar. |
| FR-17 | Menambah anggaran | `src/app/dashboard/budgets/index.php`, `src/modules/budgets/budget_actions.php`, `src/modules/budgets/budget_service.php`, `src/modules/budgets/budget_repository.php` | `test/e2e-anggaran.php` | Positive: tambah anggaran kategori pengeluaran valid. Negative: kategori pemasukan, kategori bukan milik user, batas <= 0, bulan/tahun invalid, duplikat kategori+periode, CSRF invalid. Edge: batas desimal valid. | Anggaran tersimpan dan tampil di periode terkait; input invalid/duplikat ditolak dengan pesan error. |
| FR-18 | Mengubah anggaran | file FR-17 | `test/e2e-anggaran.php` | Positive: ubah batas anggaran milik sendiri. Negative: id bukan milik user, batas invalid, duplikat periode/kategori, CSRF invalid. Edge: ubah ke periode berbeda yang masih valid. | Perubahan tersimpan; data user lain tidak berubah; invalid ditolak. |
| FR-19 | Menghapus anggaran | file FR-17 | `test/e2e-anggaran.php` | Positive: hapus anggaran milik sendiri. Negative: id bukan milik user/tidak ada, CSRF invalid. Edge: hapus lalu pastikan tidak tampil. | Anggaran terhapus dari daftar; id invalid tidak menyebabkan error SQL mentah. |

## 13. Test Directory Plan

**Path:** `test/`

**Purpose:** Menyimpan script pengujian untuk memverifikasi Functional Requirement Domain Anggaran.

**Planned Files:**
- `test/e2e-anggaran.php` — E2E FR-16 s.d. FR-19 (HTTP flow + verifikasi realisasi/over-budget + cleanup data uji).

**Rules:**
- Gunakan pola PHP CLI sederhana sesuai `tests/e2e-pengguna.php` (tanpa framework baru).
- Nama file deskriptif per domain/fitur.
- Pisahkan skenario dengan helper/assertion kecil dalam file yang sama; pisah file baru hanya jika domain berbeda.
- Jangan mencampur script test dengan source code aplikasi.

**Command (saat implementasi):**
- `php -S localhost:8000 -t .`
- `php test/e2e-anggaran.php http://localhost:8000`
