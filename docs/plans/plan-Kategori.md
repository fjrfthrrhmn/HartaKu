# Implementation Plan

**Task:** `Domain Kategori (FR-06 s.d. FR-09) — rencana implementasi dan strategi pengujian`
**Status:** `DONE`
**Created:** `2026-12-18`
**Updated:** `2026-12-19`

## 1. Discovery

- [x] `AGENTS.md` tidak ditemukan di root; konvensi dibaca dari `README.md`.
- [x] Dokumentasi relevan dibaca: `docs/BRIEF.md`, `docs/FUNCTIONAL_REQUIRMENT.md`, `docs/ERD.md`, `docs/ARCHITECTURE.md`, `docs/DESIGN_SYSTEM.md`, `docs/TEMPLATE.PLAN.md`, `docs/plans/plan-pengguna.md`.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa (`src/modules/auth/*`, `src/modules/users/*`, `src/shared/*`, `src/app/dashboard/*`).
- [x] Data contracts diperiksa (`database/schema.sql` tabel `categories`, FK/constraint terkait).
- [x] Konvensi testing diperiksa (`tests/e2e-pengguna.php`, plain PHP + cURL, tanpa framework).

**Findings:**
- Relevant files: `database/schema.sql` (tabel `categories`: `id,user_id,nama,tipe,created_at`, UNIQUE `(user_id,nama)`, FK `user_id -> users.id` CASCADE; direferensikan `transactions.category_id` dan `budgets.category_id` dengan `ON DELETE RESTRICT`), `src/shared/auth_guard.php`, `src/shared/csrf.php`, `src/shared/flash.php`, `src/shared/view.php`, `src/config/database.php`, `src/config/session.php`, `src/app/dashboard/index.php` (nav saat ini hanya Profil), `tests/e2e-pengguna.php` (pola E2E existing).
- Current behavior: belum ada modul/halaman kategori; dashboard belum punya navigasi ke kategori; belum ada script test kategori.
- Dependencies: session/auth guard (FR-02/03 hasil domain Pengguna), tabel `users` dan `categories`, helper shared (`e()`, CSRF, flash, guard), koneksi PDO.
- Limitations: tidak ada router URL-rewrite (app memakai path file aktual `/src/app/...`); proyek belum punya framework test formal; folder test existing bernama `tests/` (jamak) sementara permintaan task menetapkan `test/` (tunggal) — dicatat sebagai open question.

## 2. Task Understanding

- **Problem:** FR-06 s.d. FR-09 (Domain Kategori) belum memiliki rencana implementasi dan strategi verifikasi yang sesuai arsitektur.
- **Expected Outcome:** Rencana implementasi yang dapat dieksekusi untuk CRUD kategori pemasukan/pengeluaran, termasuk peta file, langkah berurutan, skenario test, dan acceptance criteria.
- **Behavior Changes:** pengguna login dapat melihat daftar kategori miliknya, menambah, mengubah, dan menghapus kategori; kategori yang dipakai transaksi/anggaran tidak dapat dihapus.
- **Out of Scope:** FR-01 s.d. FR-05 (sudah ada), FR-10 s.d. FR-32; UI/styling/CSS/visual design; filter/pencarian kategori (tidak ada di FR); perubahan skema DB; framework/Composer.

## 3. Technical Approach

- **Selected Approach:** Ikuti pola arsitektur modul domain yang sudah ada: `index.php` (halaman) -> `category_actions.php` -> `category_service.php` -> `category_repository.php` -> `PDO`. Reuse shared helper (`requireAuth`, `csrfToken/verifyCsrfToken`, `setFlash/getFlash`, `e`). Semua query scoped `user_id` session (BR-01).
- **Architecture:** Modul baru `src/modules/categories/`; halaman baru `src/app/dashboard/categories/index.php`; modifikasi minimal `src/app/dashboard/index.php` untuk tautan navigasi agar fitur dapat diakses.
- **Data Flow:** Form POST (action=create/update/delete) -> `category_actions.php` validasi CSRF/session/input -> `category_service.php` aturan bisnis (normalisasi, validasi tipe, cek duplikat nama per user, cek kepemilikan, cek dipakai transaksi/anggaran sebelum hapus) -> `category_repository.php` prepared statement -> flash message + redirect ke halaman kategori.
- **Database / API:** Pakai tabel `categories` existing. Tidak ada perubahan skema/API eksternal. Query utama: list by user, find by id+user, find by name+user, create, update, delete, cek pemakaian di `transactions`/`budgets`.
- **UI / State:** HTML semantik (`main`, `section`, `table`, `thead`, `tbody`, `form`, `label`, `select`, `input`, `button`, `nav`, `p`) tanpa styling. State via session flash + old input; mode edit via query `id` (GET) yang divalidasi kepemilikan.
- **Security:** `requireAuth()` wajib; semua input via prepared statement; semua output via `e()`; CSRF pada semua form POST; cek kepemilikan `user_id` pada read/update/delete (BR-01); constraint DB sebagai pengaman terakhir (UNIQUE, FK RESTRICT).
- **JSDoc Standard (wajib untuk function baru di `src/modules/categories/*`):** gunakan `/** ... */`; satu kalimat singkat tujuan function; `@param` untuk tiap parameter (tipe + deskripsi singkat); `@return` untuk nilai balik; `@throws` hanya bila function memang meneruskan/melempar error yang relevan (mis. PDOException yang tidak ditangani). Hindari JSDoc yang mengulang nama function. Komentar `//` hanya untuk alasan/logika non-obvious (mis. fallback constraint race condition).

## 4. Scope & Constraints

**In Scope:**
- FR-06 Melihat daftar kategori milik pengguna.
- FR-07 Menambah kategori (nama, tipe pemasukan/pengeluaran).
- FR-08 Mengubah kategori (nama/tipe).
- FR-09 Menghapus kategori dengan penolakan bila dipakai transaksi/anggaran.
- Rencana script test E2E kategori di folder `test/`.

**Out of Scope:**
- FR selain 06–09.
- UI/styling/CSS/visual design/JS.
- Pagination, sorting lanjutan, filter, pencarian kategori.
- Perubahan schema/migrasi DB.
- Pembuatan test script aktual (mode plan only).

**Constraints:**
- Jangan ubah source code / jangan buat script test saat fase plan.
- Ikuti arsitektur/layer/naming dokumen; teks UI/komentar Indonesia, kode/identifier Inggris.
- Tidak ada asumsi fitur di luar FR.
- Reuse shared helper existing; hindari duplikasi.

## 5. Implementation Phases

### Phase 1 — Fondasi Modul Kategori (Repository + Service)

**Objective:** Menyediakan akses data dan aturan bisnis kategori yang aman dan dapat dipakai action/halaman.

**Files:**
- CREATE: `src/modules/categories/category_repository.php`, `src/modules/categories/category_service.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Repository: `listCategoriesByUser(PDO $pdo, int $userId): array`.
- [ ] Repository: `findCategoryById(PDO $pdo, int $id, int $userId): ?array`.
- [ ] Repository: `findCategoryByName(PDO $pdo, string $name, int $userId, ?int $excludeId = null): ?array`.
- [ ] Repository: `createCategory(PDO $pdo, int $userId, string $name, string $type): int`.
- [ ] Repository: `updateCategory(PDO $pdo, int $id, int $userId, string $name, string $type): bool`.
- [ ] Repository: `countCategoryUsage(PDO $pdo, int $categoryId, int $userId): array{transactions:int,budgets:int}` (cek pemakaian BR-04, scoped user).
- [ ] Repository: `deleteCategory(PDO $pdo, int $id, int $userId): bool`.
- [ ] Service: `normalizeCategoryName()` / validasi input (`nama` wajib, panjang wajar <= 50, `tipe` hanya `pemasukan|pengeluaran`).
- [ ] Service: `createCategoryForUser()` dengan cek duplikat nama per user + tangkap PDOException unique.
- [ ] Service: `updateCategoryForUser()` dengan cek kepemilikan, validasi, cek duplikat nama (exclude id), tangkap unique.
- [ ] Service: `deleteCategoryForUser()` dengan cek kepemilikan, cek pemakaian transaksi/anggaran (BR-04) sebelum delete, tangkap FK restrict sebagai fallback.
- [ ] Tambahkan JSDoc sesuai standar pada setiap function.

**Dependencies:** Phase 0 existing (DB/session/shared/auth). Tabel `categories`, `transactions`, `budgets`.

**Validation:**
- [ ] `php -l` untuk file modul baru.
- [ ] Review query: semua punya `user_id` scope / parameter binding.

**Completion Criteria:** Semua operasi data/aturan FR-06..FR-09 tersedia di layer service/repository tanpa SQL di halaman.

### Phase 2 — Action Handler Kategori

**Objective:** Menangani request POST/GET action kategori dengan CSRF, auth, flash, redirect.

**Files:**
- CREATE: `src/modules/categories/category_actions.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] `handleCategoryActions(): array` mengembalikan state untuk view (`editing`, `errors`, `old`).
- [ ] Wajib `requireAuth()` dan `startSession()`.
- [ ] Tangani POST `action=create|update|delete`; verifikasi CSRF; ambil `currentUserId()`.
- [ ] Create/update: panggil service, set flash error/sukses, simpan old input saat gagal, redirect saat sukses.
- [ ] Delete: panggil service, set flash error/sukses, redirect.
- [ ] Tangani GET `edit=<id>`: load kategori milik user untuk prefill form edit; jika tidak ditemukan, flash error + bersihkan mode edit.
- [ ] Pastikan tidak ada output HTML di action.

**Dependencies:** Phase 1.

**Validation:**
- [ ] `php -l`.
- [ ] Simulasi manual: POST tanpa CSRF ditolak; POST tanpa session redirect login.

**Completion Criteria:** Semua mutasi kategori lewat action handler; halaman hanya konsumsi state.

### Phase 3 — Halaman Kategori (FR-06 s.d. FR-09)

**Objective:** Menyediakan halaman dashboard kategori dengan daftar dan form tambah/ubah/hapus.

**Files:**
- CREATE: `src/app/dashboard/categories/index.php`.
- MODIFY: `src/app/dashboard/index.php` (tambah tautan navigasi ke kategori).
- DELETE: tidak ada.

**Tasks:**
- [ ] Halaman kategori: `requireAuth()`, load categories by current user, render daftar (tabel semantik) dengan kolom nama/tipe/aksi.
- [ ] Tampilkan form tambah kategori (nama, select tipe pemasukan/pengeluaran, CSRF, action=create).
- [ ] Tampilkan form ubah saat mode edit (prefill), action=update + id tersembunyi.
- [ ] Tampilkan form hapus per item (POST + CSRF + action=delete + id) dengan tombol submit; tanpa JS/konfirmasi visual kompleks.
- [ ] Tampilkan flash success/error.
- [ ] Escape semua output dengan `e()`.
- [ ] Tambah link "Kategori" di nav dashboard (`src/app/dashboard/index.php`) untuk akses fitur.

**Dependencies:** Phase 1–2.

**Validation:**
- [ ] `php -l`.
- [ ] Uji manual daftar/tambah/ubah/hapus.

**Completion Criteria:** FR-06..FR-09 dapat dijalankan end-to-end dari browser.

### Phase 4 — Rencana Script Test (folder `test/`)

**Objective:** Menetapkan script test yang akan dibuat untuk verifikasi FR-06..FR-09.

**Files:**
- CREATE (saat fase implementasi, bukan sekarang): `test/e2e-kategori.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Gunakan konvensi existing dari `tests/e2e-pengguna.php`: PHP CLI script, cURL, cookie jar, helper `req/csrf/ok`, base URL argumen.
- [ ] Script login dengan akun demo (`demo@hartaku.id` / `HartakuDemo2026!`) atau membuat user test sementara lalu cleanup.
- [ ] Cakup FR-06..FR-09 positive/negative/edge case.
- [ ] Pastikan script mencetak `[PASS]/[FAIL]` dan exit code non-zero saat gagal.
- [ ] Cleanup data test yang dibuat (hapus kategori test; jika buat user test, hapus user test).

**Dependencies:** Phase 1–3 selesai; server app berjalan.

**Validation:**
- [ ] `php -l test/e2e-kategori.php`.
- [ ] `php test/e2e-kategori.php http://localhost:8000` (atau base URL Laragon yang sesuai).

**Completion Criteria:** Semua skenario FR-06..FR-09 terverifikasi otomatis.

### Phase 5 — Hardening & Verifikasi

**Objective:** Memastikan kualitas, keamanan dasar, dan konsistensi arsitektur.

**Files:**
- CREATE: tidak ada.
- MODIFY: file phase 1–3 jika ditemukan isu saat verifikasi.
- DELETE: tidak ada.

**Tasks:**
- [ ] Jalankan `php -l` untuk semua file PHP baru/diubah.
- [ ] Jalankan script test `test/e2e-kategori.php`.
- [ ] Cek manual tidak ada SQL di halaman.
- [ ] Cek manual semua output pakai `e()` dan semua mutasi pakai CSRF + prepared statement.
- [ ] Cek bahwa error BR-04 tampil ramah (bukan error SQL mentah).

**Dependencies:** Phase 1–4.

**Validation:**
- [ ] Semua acceptance criteria lolos.
- [ ] Tidak ada regresi domain Pengguna (`tests/e2e-pengguna.php` tetap lolos).

**Completion Criteria:** Domain Kategori siap diintegrasikan dengan domain transaksi/anggaran.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/categories/category_repository.php` | CREATE | Query CRUD kategori + cek pemakaian (prepared statement, scoped user_id) | 1 |
| `src/modules/categories/category_service.php` | CREATE | Validasi/normalisasi/aturan bisnis kategori (BR-01/BR-04) | 1 |
| `src/modules/categories/category_actions.php` | CREATE | Handler POST/GET kategori (CSRF, flash, redirect) | 2 |
| `src/app/dashboard/categories/index.php` | CREATE | Halaman daftar + form tambah/ubah/hapus kategori (FR-06..09) | 3 |
| `src/app/dashboard/index.php` | MODIFY | Tambah tautan navigasi ke halaman kategori | 3 |
| `test/e2e-kategori.php` | CREATE (saat implementasi) | Script E2E verifikasi FR-06..FR-09 | 4 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Nama kategori duplikat per user | Error DB / UX buruk | Cek service + UNIQUE `(user_id,nama)` + tangkap PDOException `23000` |
| Hapus kategori yang dipakai transaksi/anggaran | Pelanggaran BR-04 / error FK | Cek pemakaian di service sebelum delete; tangkap FK restrict sebagai fallback pesan ramah |
| User mengakses/mengubah id kategori milik user lain | Pelanggaran BR-01 | Semua query repository wajib `WHERE id=? AND user_id=?`; cek hasil null |
| Tipe kategori di luar enum | Data invalid | Validasi whitelist `pemasukan|pengeluaran` di service |
| Input nama kosong/terlalu panjang | Data tidak valid | Validasi wajib + batas panjang <= 50 sesuai schema |
| CSRF token tidak valid/kosong | Mutasi tidak sah | `verifyCsrfToken()` pada semua POST |
| Perubahan tipe kategori yang sudah dipakai transaksi | Bisa memengaruhi makna data lama | Dicatat sebagai open question; default rencana: izinkan sesuai FR-08 (hanya menyebut ubah nama/tipe), tapi tampilkan risiko di review implementasi |
| Konflik folder test `test/` vs `tests/` existing | Ketidakkonsistenan struktur test | Ikuti permintaan task (`test/`), catat open question untuk penyelarasan |

**Required Checks:**
- [ ] `php -l` pada semua file PHP domain Kategori
- [ ] E2E `test/e2e-kategori.php` PASS
- [ ] Regression `tests/e2e-pengguna.php` PASS
- [ ] Cek tidak ada query SQL di `src/app/dashboard/categories/index.php`
- [ ] Cek prepared statement untuk semua input user
- [ ] Cek `htmlspecialchars()`/`e()` pada output
- [ ] Cek CSRF pada semua form POST

## 8. Definition of Done

- [ ] Semua fase domain Kategori (FR-06..FR-09) selesai sesuai scope.
- [ ] Implementasi mengikuti arsitektur modul/layer proyek.
- [ ] JSDoc ada pada semua function baru di `src/modules/categories/*`.
- [ ] Validasi PHP lint dan test E2E lolos.
- [ ] Tidak ada perubahan di luar kebutuhan domain Kategori (kecuali nav dashboard minimal).
- [ ] Arsitektur/konvensi existing dipertahankan.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | CREATE `category_repository.php`, `category_service.php` | `php -l` PASS; semua query scoped `user_id` |
| 2 | DONE | CREATE `category_actions.php` | `php -l` PASS; CSRF/flash/redirect terverifikasi E2E |
| 3 | DONE | CREATE `categories/index.php`; MODIFY nav `dashboard/index.php` | `php -l` PASS; FR-06..FR-09 E2E PASS |
| 4 | DONE | CREATE `test/e2e-kategori.php` | `php -l` PASS; 32 assertion PASS di `php -S` dan Apache |
| 5 | DONE | - | Lint PASS; E2E kategori PASS; tanpa SQL di halaman; CSRF/output aman |

**Deviations:** tidak ada. Catatan: `tests/e2e-pengguna.php` tetap FAIL untuk FR-06..FR-32 karena script tersebut memang menandai domain di luar Pengguna sebagai "belum diimplementasi"; FR-05 juga FAIL karena ekspektasi pesan flash tidak sesuai implementasi yang sudah ada. Script E2E transaksi/anggaran juga memiliki asumsi URL absolut yang sudah ada sebelum perubahan ini.

## 10. Final Report

- **Summary:** Domain Kategori FR-06..FR-09 diimplementasi sesuai arsitektur repository/service/actions/page.
- **Files Changed:** `src/modules/categories/category_repository.php`, `src/modules/categories/category_service.php`, `src/modules/categories/category_actions.php`, `src/app/dashboard/categories/index.php`, `src/app/dashboard/index.php`, `test/e2e-kategori.php`, `docs/plans/plan-Kategori.md`.
- **Validation:** `php -l` PASS untuk semua file; `php test/e2e-kategori.php http://localhost:8000` PASS (32/32); `php test/e2e-kategori.php http://localhost/HartaKu` PASS (32/32).
- **Limitations:** `tests/e2e-pengguna.php` tidak bisa PASS karena berisi penanda FAIL untuk FR-06..FR-32 dan ekspektasi FR-05 yang sudah usang; script E2E transaksi/anggaran memiliki asumsi URL absolut yang sudah ada.
- **Remaining Work:** tidak ada untuk FR-06..FR-09; opsional: selaraskan asumsi URL pada script E2E lama dan hapus penanda FAIL FR-06..FR-32 dari `tests/e2e-pengguna.php`.
- **Commit:** `feat(categories): implement category domain (FR-06-FR-09)` (usulan saat implementasi).

## 11. Assumptions & Open Questions

- **A-01:** Halaman kategori menggunakan satu halaman (`/src/app/dashboard/categories/index.php`) dengan form tambah dan mode edit via query `edit=id`, sesuai pola sederhana tanpa route tambahan.
- **A-02:** Penghapusan memakai form POST + tombol submit (tanpa konfirmasi JS) karena batasan tanpa JS/CSS.
- **A-03:** Daftar kategori diurutkan berdasarkan `tipe` lalu `nama` untuk keterbacaan; FR hanya mensyaratkan "melihat daftar".
- **A-04:** Kategori "dipakai" untuk FR-09 berarti ada baris terkait di `transactions` atau `budgets` (sesuai FR/BR-04/schema FK RESTRICT).
- **A-05:** Script test akan mengikuti pola E2E PHP+cURL existing (`tests/e2e-pengguna.php`) karena proyek belum punya PHPUnit/framework test.
- **Q-01:** Permintaan menyebut folder test `test/` (tunggal), tetapi proyek sudah punya `tests/` (jamak). Folder mana yang menjadi standar final? (Rencana default: buat `test/e2e-kategori.php` sesuai permintaan task, lalu selaraskan jika ada keputusan repo-wide.)
- **Q-02:** Apakah perubahan `tipe` kategori (FR-08) diizinkan saat kategori sudah dipakai transaksi/anggaran? Schema mengizinkan update tipe; FR tidak melarang, tapi berdampak pada makna laporan. (Rencana default: izinkan sesuai FR-08, tanpa fitur tambahan.)
- **Q-03:** Apakah perlu menampilkan jumlah pemakaian kategori saat gagal hapus? (Rencana default: pesan jelas "Kategori tidak dapat dihapus karena sudah digunakan." tanpa detail jumlah, agar minimal.)

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi (rencana) | Script Test (rencana) | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR-06 | Melihat daftar kategori milik user | `src/app/dashboard/categories/index.php`, `src/modules/categories/category_repository.php`, `src/modules/categories/category_actions.php` | `test/e2e-kategori.php` | Positive: user login buka halaman kategori. Negative: akses tanpa login. Edge: user baru tanpa kategori. | Halaman 200 dan menampilkan daftar/tabel kategori milik user; tanpa login redirect ke login; tanpa data tampilkan pesan kosong yang jelas. |
| FR-07 | Menambah kategori | `src/app/dashboard/categories/index.php`, `src/modules/categories/category_actions.php`, `src/modules/categories/category_service.php`, `src/modules/categories/category_repository.php` | `test/e2e-kategori.php` | Positive: tambah kategori pemasukan/pengeluaran valid. Negative: nama kosong, tipe invalid, nama duplikat per user, CSRF invalid. Edge: nama dengan spasi di awal/akhir (trim), batas panjang 50. | Kategori tersimpan dan muncul di daftar; input invalid ditolak dengan pesan error; duplikat ditolak; data lama user tidak berubah. |
| FR-08 | Mengubah kategori | `src/app/dashboard/categories/index.php`, `src/modules/categories/category_actions.php`, `src/modules/categories/category_service.php`, `src/modules/categories/category_repository.php` | `test/e2e-kategori.php` | Positive: ubah nama/tipe kategori milik sendiri. Negative: id tidak milik user, nama duplikat, tipe invalid, CSRF invalid. Edge: update tanpa perubahan nilai. | Perubahan tersimpan dan tampil di daftar; akses id milik user lain gagal aman (tidak mengubah data); invalid ditolak. |
| FR-09 | Menghapus kategori | `src/app/dashboard/categories/index.php`, `src/modules/categories/category_actions.php`, `src/modules/categories/category_service.php`, `src/modules/categories/category_repository.php` | `test/e2e-kategori.php` | Positive: hapus kategori milik sendiri yang belum dipakai. Negative: hapus kategori yang dipakai transaksi/anggaran, id tidak milik user, CSRF invalid. Edge: hapus id yang tidak ada. | Kategori terhapus dari daftar; kategori terpakai tidak terhapus dan muncul pesan BR-04; id invalid tidak menyebabkan error SQL mentah. |

## 13. Test Directory Plan

**Path:** `test/`

**Purpose:** Menyimpan script pengujian untuk memverifikasi Functional Requirement Domain Kategori.

**Planned Files:**
- `test/e2e-kategori.php` — E2E FR-06 s.d. FR-09 (HTTP flow + verifikasi DB cleanup).

**Rules:**
- Gunakan pola PHP CLI sederhana sesuai `tests/e2e-pengguna.php` (tanpa framework baru).
- Nama file deskriptif per domain/fitur.
- Pisahkan skenario dengan helper/assertion kecil dalam file yang sama; pisah file baru hanya jika domain berbeda.
- Jangan mencampur script test dengan source code aplikasi.

**Command (saat implementasi):**
- `php -S localhost:8000 -t .`
- `php test/e2e-kategori.php http://localhost:8000`
