# Implementation Plan

**Task:** `Domain Dasbor (FR-20 s.d. FR-22) — rencana implementasi dan strategi pengujian`
**Status:** `DRAFT`
**Created:** `2026-12-18`
**Updated:** `2026-12-18`

## 1. Discovery

- [x] `AGENTS.md` tidak ditemukan di root; konvensi dibaca dari `README.md`.
- [x] Dokumentasi relevan dibaca: `docs/BRIEF.md`, `docs/FUNCTIONAL_REQUIRMENT.md`, `docs/ERD.md`, `docs/ARCHITECTURE.md`, `docs/DESIGN_SYSTEM.md`, `docs/TEMPLATE.PLAN.md`, `docs/plans/plan-pengguna.md`.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa (`src/app/dashboard/index.php`, `src/modules/auth/*`, `src/modules/users/*`, `src/shared/*`, `src/config/*`, `tests/e2e-pengguna.php`).
- [x] Data contracts diperiksa (`database/schema.sql`: tabel `transactions`, `categories`, `users`).
- [x] Konvensi testing diperiksa (PHP CLI + cURL, tanpa framework; folder existing `tests/`).

**Findings:**
- Relevant files: `src/app/dashboard/index.php` (shell minimal saat ini: greeting, nav Profil, form logout), `src/shared/auth_guard.php`, `src/shared/csrf.php`, `src/shared/flash.php`, `src/shared/view.php`, `src/config/database.php`, `src/config/session.php`, `database/schema.sql` (`transactions` + `categories.tipe` untuk agregasi pemasukan/pengeluaran), `tests/e2e-pengguna.php` (pola E2E).
- Current behavior: dashboard hanya menampilkan sapaan dan tautan profil/logout; belum ada ringkasan bulan berjalan, rasio sisa pemasukan, atau tren 6 bulan.
- Dependencies: session/auth (FR-02/03), data transaksi dan kategori (FR-10..15, FR-06..09) sebagai sumber agregasi; helper shared; PDO.
- Limitations: domain Kategori/Transaksi belum ada di codebase saat plan ini dibuat (hanya plan). Dasbor bersifat read-only (tidak ada mutasi), tetapi butuh data transaksi untuk hasil bermakna. Folder test existing `tests/` vs permintaan `test/`. Tidak ada router URL-rewrite.

## 2. Task Understanding

- **Problem:** FR-20 s.d. FR-22 (Domain Dasbor) belum memiliki rencana implementasi dan strategi verifikasi.
- **Expected Outcome:** Rencana implementasi ringkasan dasbor bulan berjalan, rasio sisa pemasukan, dan tren arus kas 6 bulan, sesuai arsitektur dan BR.
- **Behavior Changes:** user login melihat ringkasan keuangan bulan berjalan (total pemasukan, pengeluaran, arus kas bersih), persentase sisa pemasukan, dan tabel tren 6 bulan terakhir pada halaman dashboard.
- **Out of Scope:** FR-01..19, FR-23..32; UI/styling/CSS/JS; grafik/chart interaktif (FR-22 menyatakan grafik opsional; rencana memakai tabel semantik); filter periode custom; export; perubahan skema DB; framework/Composer.

## 3. Technical Approach

- **Selected Approach:** Pola modul read-only: `src/app/dashboard/index.php` (halaman) memanggil `src/modules/dashboard/dashboard_service.php` -> `dashboard_repository.php` -> PDO. Tidak ada action mutasi/POST khusus dasbor (selain logout yang sudah ada di modul auth).
- **Architecture:** Modul baru `src/modules/dashboard/`; modifikasi `src/app/dashboard/index.php` untuk menampilkan data ringkasan/tren. Tidak ada route baru (route `/dashboard` sudah ada).
- **Data Flow:** GET dashboard -> `requireAuth()` -> service minta ringkasan bulan berjalan dan tren 6 bulan ke repository (berdasarkan `user_id` session dan tanggal server) -> repository menjalankan query agregat JOIN `transactions`+`categories` -> service menghitung turunan (arus kas bersih BR-08, rasio BR-09, normalisasi 6 bulan) -> halaman render section/tabel semantik.
- **Database / API:** Pakai tabel `transactions` dan `categories` (JOIN `categories.tipe`). Tidak ada perubahan skema/API. Query utama: agregasi bulan berjalan (SUM pemasukan/pengeluaran); agregasi per bulan untuk 6 bulan terakhir.
- **UI / State:** HTML semantik (`main`, `header/section`, `h1/h2`, `p`, `dl`/`table`, `thead`, `tbody`, `nav`). Tidak ada form mutasi baru. Grafik tidak diwajibkan; tren ditampilkan sebagai tabel per bulan.
- **Security:** `requireAuth()`; semua query scoped `user_id`; semua output via `e()`; tidak ada input user yang masuk ke query (periode dihitung dari tanggal server), sehingga risiko injection minimal; tetap gunakan prepared statement untuk parameter `user_id`/periode.
- **JSDoc Standard (wajib untuk function baru di `src/modules/dashboard/*`):** `/** ... */`; satu kalimat tujuan; `@param` untuk tiap parameter; `@return` untuk nilai balik; `@throws` hanya bila error relevan diteruskan. Tanpa JSDoc yang mengulang nama/kode. Komentar `//` hanya untuk alasan non-obvious (mis. pembagian nol BR-09, normalisasi bulan kosong).

## 4. Scope & Constraints

**In Scope:**
- FR-20 Ringkasan bulan berjalan: total pemasukan, total pengeluaran, arus kas bersih.
- FR-21 Rasio sisa pemasukan bulan berjalan (%), dengan aturan pembagian nol.
- FR-22 Tren arus kas 6 bulan terakhir dalam tabel per bulan (pemasukan, pengeluaran, arus kas bersih).
- Rencana script test E2E dasbor di folder `test/`.

**Out of Scope:**
- FR di luar 20–22.
- Grafik/chart interaktif, UI/styling/CSS/JS.
- Filter periode custom, perbandingan periode lain, export.
- Perubahan schema DB.
- Pembuatan/eksekusi test script aktual (plan only).

**Constraints:**
- Jangan ubah source code / jangan buat script test.
- Ikuti arsitektur/layer/naming; teks UI/komentar Indonesia, kode/identifier Inggris.
- Tidak ada asumsi fitur di luar FR.
- Reuse shared helper existing; hindari duplikasi.

## 5. Implementation Phases

### Phase 1 — Fondasi Modul Dasbor (Repository + Service)

**Objective:** Menyediakan query agregasi dan perhitungan ringkasan/rasio/tren yang benar.

**Files:**
- CREATE: `src/modules/dashboard/dashboard_repository.php`, `src/modules/dashboard/dashboard_service.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Repository: `getMonthlySummary(PDO $pdo, int $userId, int $month, int $year): array` mengembalikan total pemasukan dan pengeluaran bulan berjalan (SUM + CASE berdasarkan `categories.tipe`, scoped user).
- [ ] Repository: `getCashflowTrend(PDO $pdo, int $userId, string $startDate, string $endDate): array` mengembalikan agregasi per bulan (`periode`, pemasukan, pengeluaran) untuk rentang 6 bulan.
- [ ] Service: `getDashboardSummary(PDO $pdo, int $userId, ?DateTimeImmutable $now = null): array` menghitung total pemasukan, pengeluaran, arus kas bersih (BR-08).
- [ ] Service: `calculateRemainingIncomeRatio(float $income, float $expense): float` menerapkan BR-09 (jika pemasukan 0, hasil 0%).
- [ ] Service: `getDashboardTrend(PDO $pdo, int $userId, ?DateTimeImmutable $now = null): array` membangun 6 bulan terakhir berurutan (termasuk bulan tanpa transaksi dengan nilai 0) dan menghitung arus kas bersih per bulan.
- [ ] Pastikan perhitungan hanya berdasarkan transaksi user (BR-01) dan tidak memasukkan `goal_savings` (BR-14, tabel terpisah).
- [ ] Tambahkan JSDoc pada setiap function.

**Dependencies:** Tabel `transactions`, `categories`; shared config DB.

**Validation:**
- [ ] `php -l` file modul baru.
- [ ] Review query: parameter binding, scoped `user_id`.

**Completion Criteria:** Service/repository mengembalikan data siap tampil untuk FR-20..FR-22.

### Phase 2 — Integrasi Halaman Dasbor

**Objective:** Menampilkan ringkasan, rasio, dan tren pada halaman dashboard existing.

**Files:**
- CREATE: tidak ada.
- MODIFY: `src/app/dashboard/index.php`.
- DELETE: tidak ada.

**Tasks:**
- [ ] Pertahankan guard auth, CSRF logout, dan navigasi existing.
- [ ] Muat data dari `dashboard_service` untuk user login saat ini.
- [ ] Render section "Ringkasan Bulan Berjalan" (FR-20): total pemasukan, total pengeluaran, arus kas bersih.
- [ ] Render section "Rasio Sisa Pemasukan" (FR-21): persentase dengan format jelas.
- [ ] Render section "Tren Arus Kas 6 Bulan" (FR-22): tabel semantik per bulan dengan kolom periode, pemasukan, pengeluaran, arus kas bersih.
- [ ] Tampilkan nilai 0/empty state yang jelas bila belum ada transaksi.
- [ ] Escape semua output dengan `e()`.

**Dependencies:** Phase 1.

**Validation:**
- [ ] `php -l`.
- [ ] Uji manual dengan akun demo (ada data seed) dan akun tanpa transaksi.

**Completion Criteria:** FR-20..FR-22 tampil pada `/src/app/dashboard/index.php` tanpa memutus fungsi logout/profil.

### Phase 3 — Rencana Script Test (folder `test/`)

**Objective:** Menetapkan script test otomatis untuk FR-20..FR-22.

**Files:**
- CREATE (saat implementasi, bukan sekarang): `test/e2e-dasbor.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Pakai konvensi `tests/e2e-pengguna.php`: PHP CLI, cURL, cookie jar, helper `req/csrf/ok`, base URL argumen.
- [ ] Setup data uji terkontrol: buat user test sementara + kategori + transaksi pada bulan berjalan dan beberapa bulan sebelumnya via PDO/setup minimal; cleanup setelah test.
- [ ] Uji FR-20..FR-22 positive/negative/edge.
- [ ] Sertakan kasus pemasukan 0 untuk BR-09.
- [ ] Sertakan kasus bulan tanpa transaksi dalam rentang 6 bulan (nilai 0).
- [ ] Cetak `[PASS]/[FAIL]` dan exit code non-zero saat gagal.

**Dependencies:** Phase 1–2 selesai; server app berjalan.

**Validation:**
- [ ] `php -l test/e2e-dasbor.php`.
- [ ] `php test/e2e-dasbor.php http://localhost:8000` (atau base URL sesuai).

**Completion Criteria:** Semua skenario FR-20..FR-22 terverifikasi otomatis.

### Phase 4 — Hardening & Verifikasi

**Objective:** Memastikan perhitungan, keamanan dasar, dan tidak ada regresi.

**Files:**
- CREATE: tidak ada.
- MODIFY: file phase 1–2 jika ditemukan isu saat verifikasi.
- DELETE: tidak ada.

**Tasks:**
- [ ] Jalankan `php -l` untuk semua file PHP baru/diubah domain Dasbor.
- [ ] Jalankan `test/e2e-dasbor.php` dan regression `tests/e2e-pengguna.php`.
- [ ] Cek tidak ada SQL di halaman dashboard.
- [ ] Cek semua output `e()` dan query prepared statement.
- [ ] Verifikasi BR-08/BR-09 dengan data seed/demo.
- [ ] Verifikasi tren menampilkan 6 bulan berurutan.

**Dependencies:** Phase 1–3.

**Validation:**
- [ ] Semua acceptance criteria lolos.
- [ ] Tidak ada regresi domain Pengguna.

**Completion Criteria:** Domain Dasbor siap dipakai sebagai ringkasan utama.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/dashboard/dashboard_repository.php` | CREATE | Query agregasi ringkasan bulan berjalan dan tren 6 bulan (scoped user_id) | 1 |
| `src/modules/dashboard/dashboard_service.php` | CREATE | Perhitungan BR-08/BR-09 dan normalisasi tren 6 bulan | 1 |
| `src/app/dashboard/index.php` | MODIFY | Tampilkan ringkasan, rasio, dan tabel tren (FR-20..22) | 2 |
| `test/e2e-dasbor.php` | CREATE (saat implementasi) | Script E2E verifikasi FR-20..FR-22 | 3 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Pemasukan bulan berjalan 0 | Division by zero / rasio salah | Terapkan BR-09: return 0% saat pemasukan 0 |
| Tidak ada transaksi sama sekali | Dashboard kosong/error | Tampilkan nilai 0 dan tabel tren 6 bulan dengan nilai 0 |
| Bulan tertentu dalam 6 bulan tidak punya transaksi | Tren bolong | Service menormalisasi 6 bulan berurutan dan isi 0 untuk bulan kosong |
| Perhitungan salah tipe transaksi | Ringkasan keliru | Agregasi berdasarkan `categories.tipe` via JOIN (sesuai ERD) |
| Data user lain ikut terhitung | Pelanggaran BR-01 | Semua query wajib filter `transactions.user_id`/parameter user |
| `goal_savings` ikut memengaruhi arus kas | Pelanggaran BR-14 | Query hanya dari `transactions`; tidak menyentuh `goal_savings` |
| Batas 6 bulan ambigu (kalender vs 180 hari) | Hasil test beda | Definisikan sebagai 6 bulan kalender terakhir termasuk bulan berjalan (asumsi) |
| Timezone server berbeda | Bulan berjalan bergeser | Gunakan tanggal server konsisten (`date('n/Y')` / DateTime server) dan catat asumsi |

**Required Checks:**
- [ ] `php -l` pada semua file PHP domain Dasbor
- [ ] E2E `test/e2e-dasbor.php` PASS
- [ ] Regression `tests/e2e-pengguna.php` PASS
- [ ] Cek tidak ada query SQL di `src/app/dashboard/index.php`
- [ ] Cek prepared statement untuk semua parameter query
- [ ] Cek `e()` pada semua output
- [ ] Cek BR-08, BR-09, BR-14 sesuai hasil

## 8. Definition of Done

- [ ] Semua fase domain Dasbor (FR-20..FR-22) selesai sesuai scope.
- [ ] Implementasi mengikuti arsitektur modul/layer proyek.
- [ ] JSDoc ada pada semua function baru di `src/modules/dashboard/*`.
- [ ] Validasi PHP lint dan test E2E lolos.
- [ ] Tidak ada perubahan di luar kebutuhan domain Dasbor.
- [ ] Arsitektur/konvensi existing dipertahankan.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | PENDING | - | - |
| 2 | PENDING | - | - |
| 3 | PENDING | - | - |
| 4 | PENDING | - | - |

**Deviations:** belum ada.

## 10. Final Report

- **Summary:** belum dieksekusi (plan only).
- **Files Changed:** belum ada.
- **Validation:** belum ada.
- **Limitations:** plan disusun tanpa mengubah source code / tanpa membuat test script.
- **Remaining Work:** implementasi Phase 1–4 setelah plan disetujui.
- **Commit:** `feat(dashboard): implement dashboard domain (FR-20-FR-22)` (usulan saat implementasi).

## 11. Assumptions & Open Questions

- **A-01:** "Bulan berjalan" menggunakan bulan/tahun server saat halaman dibuka.
- **A-02:** "6 bulan terakhir" berarti 6 bulan kalender termasuk bulan berjalan (total 6 baris), berurutan kronologis.
- **A-03:** FR-22 "grafik opsional" dipenuhi dengan tabel semantik per bulan; tidak ada grafik/JS.
- **A-04:** Rasio ditampilkan sebagai persentase dengan 2 desimal (atau format sederhana yang konsisten); nilai dihitung dari BR-09.
- **A-05:** Script test akan mengikuti pola E2E PHP+cURL existing karena proyek belum punya PHPUnit/framework test.
- **Q-01:** Permintaan menyebut folder `test/` (tunggal), proyek existing memakai `tests/`. Standar mana yang dipakai? (Rencana default: `test/e2e-dasbor.php` sesuai task.)
- **Q-02:** Apakah "6 bulan terakhir" termasuk bulan berjalan atau 6 bulan sebelum bulan berjalan? (Rencana default: termasuk bulan berjalan, total 6 bulan.)
- **Q-03:** Apakah label periode tren memakai format `YYYY-MM`, nama bulan Indonesia, atau keduanya? (Rencana default: `YYYY-MM` agar sederhana dan konsisten dengan query; bisa ditambah nama bulan saat implementasi jika disepakati.)

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi (rencana) | Script Test (rencana) | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR-20 | Ringkasan bulan berjalan (pemasukan, pengeluaran, arus kas bersih) | `src/modules/dashboard/dashboard_repository.php`, `src/modules/dashboard/dashboard_service.php`, `src/app/dashboard/index.php` | `test/e2e-dasbor.php` | Positive: user login dengan transaksi bulan berjalan melihat total benar. Negative: akses tanpa login. Edge: tidak ada transaksi bulan berjalan. | Halaman 200 menampilkan total pemasukan, pengeluaran, arus kas bersih sesuai data; tanpa login redirect login; tanpa transaksi tampil 0/0/0. |
| FR-21 | Rasio sisa pemasukan bulan berjalan | `src/modules/dashboard/dashboard_service.php`, `src/app/dashboard/index.php` | `test/e2e-dasbor.php` | Positive: pemasukan dan pengeluaran normal menghasilkan persentase benar. Negative: akses tanpa login. Edge: pemasukan 0 (BR-09), pengeluaran lebih besar dari pemasukan (rasio negatif). | Rasio = (pemasukan-pengeluaran)/pemasukan*100%; saat pemasukan 0 tampil 0%; nilai tampil konsisten. |
| FR-22 | Tren arus kas 6 bulan terakhir (tabel per bulan) | `src/modules/dashboard/dashboard_repository.php`, `src/modules/dashboard/dashboard_service.php`, `src/app/dashboard/index.php` | `test/e2e-dasbor.php` | Positive: data transaksi tersebar di beberapa bulan tampil 6 baris berurutan. Negative: akses tanpa login. Edge: bulan tanpa transaksi bernilai 0; hanya ada data bulan berjalan. | Tabel menampilkan 6 periode berurutan dengan pemasukan, pengeluaran, arus kas bersih; bulan kosong = 0; nilai per bulan benar. |

## 13. Test Directory Plan

**Path:** `test/`

**Purpose:** Menyimpan script pengujian untuk memverifikasi Functional Requirement Domain Dasbor.

**Planned Files:**
- `test/e2e-dasbor.php` — E2E FR-20 s.d. FR-22 (HTTP flow + setup/cleanup data uji + verifikasi nilai ringkasan/rasio/tren).

**Rules:**
- Gunakan pola PHP CLI sederhana sesuai `tests/e2e-pengguna.php` (tanpa framework baru).
- Nama file deskriptif per domain/fitur.
- Pisahkan skenario dengan helper/assertion kecil dalam file yang sama; pisah file baru hanya jika domain berbeda.
- Jangan mencampur script test dengan source code aplikasi.

**Command (saat implementasi):**
- `php -S localhost:8000 -t .`
- `php test/e2e-dasbor.php http://localhost:8000`
