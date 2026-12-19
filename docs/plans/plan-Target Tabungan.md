# Implementation Plan

**Task:** `Domain Target Tabungan (FR-23 s.d. FR-28) — rencana implementasi dan strategi pengujian`
**Status:** `DONE`
**Created:** `2026-12-18`
**Updated:** `2026-12-19`

## 1. Discovery

- [x] `AGENTS.md` tidak ditemukan di root; konvensi dibaca dari `README.md`.
- [x] Dokumentasi relevan dibaca: `docs/BRIEF.md`, `docs/FUNCTIONAL_REQUIRMENT.md`, `docs/ERD.md`, `docs/ARCHITECTURE.md`, `docs/DESIGN_SYSTEM.md`, `docs/TEMPLATE.PLAN.md`, `docs/plans/plan-pengguna.md`.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa (`src/modules/auth/*`, `src/modules/users/*`, `src/shared/*`, `src/config/*`, `src/app/dashboard/*`, `tests/e2e-pengguna.php`).
- [x] Data contracts diperiksa (`database/schema.sql`: tabel `goals`, `goal_savings`, `users`).
- [x] Konvensi testing diperiksa (PHP CLI + cURL, tanpa framework; folder existing `tests/`).

**Findings:**
- Relevant files: `database/schema.sql` (`goals`: `id,user_id,nama,target_nominal,tanggal_target,created_at`, FK `user_id->users` CASCADE, CHECK `target_nominal>0`; `goal_savings`: `id,goal_id,jumlah,tanggal,catatan,created_at`, FK `goal_id->goals` CASCADE, CHECK `jumlah>0`, tanpa `user_id`), `src/shared/auth_guard.php`, `src/shared/csrf.php`, `src/shared/flash.php`, `src/shared/view.php`, `src/config/database.php`, `src/config/session.php`, `src/app/dashboard/index.php` (nav belum ada target tabungan), `tests/e2e-pengguna.php` (pola E2E).
- Current behavior: belum ada modul/halaman target tabungan; belum ada fitur setoran/riwayat; belum ada test domain ini.
- Dependencies: session/auth (FR-02/03), tabel `users`, `goals`, `goal_savings`, shared helpers, PDO.
- Limitations: tidak ada router URL-rewrite (path file aktual). Folder test existing `tests/` vs permintaan `test/`. `goal_savings` tidak punya `user_id`, sehingga kepemilikan harus diverifikasi via JOIN `goals`.

## 2. Task Understanding

- **Problem:** FR-23 s.d. FR-28 (Domain Target Tabungan) belum memiliki rencana implementasi dan strategi verifikasi.
- **Expected Outcome:** Rencana implementasi CRUD target tabungan + tambah setoran + riwayat setoran, sesuai arsitektur dan BR.
- **Behavior Changes:** user login dapat melihat daftar target beserta progres, menambah/mengubah/menghapus target, menambah setoran ke target, dan melihat riwayat setoran target.
- **Out of Scope:** FR-01..22, FR-29..32; UI/styling/CSS/JS; penarikan saldo tabungan; penghapusan/edit setoran individual (tidak ada di FR); integrasi setoran ke transaksi/arus kas (dilarang BR-14); perubahan skema DB; framework/Composer.

## 3. Technical Approach

- **Selected Approach:** Pola modul standar: halaman -> action -> service -> repository -> PDO. Domain ini dipecah menjadi dua area halaman sesuai arsitektur: daftar/kelola target (`/dashboard/goals`) dan riwayat/setoran target (`/dashboard/goals/savings`).
- **Architecture:** Modul baru `src/modules/goals/`; halaman baru `src/app/dashboard/goals/index.php` dan `src/app/dashboard/goals/savings/index.php`; modifikasi minimal `src/app/dashboard/index.php` untuk link navigasi.
- **Data Flow:** GET goals -> action/service ambil daftar goal user dengan agregasi `SUM(goal_savings.jumlah)` untuk terkumpul/sisa/progres (BR-12/BR-13) -> render tabel. POST create/update/delete goal -> action cek auth+CSRF -> service validasi (nama wajib, target_nominal>0, tanggal_target opsional valid) -> repository mutasi scoped `user_id` -> flash+redirect. GET savings?goal_id=... -> action validasi kepemilikan goal -> repository ambil goal+riwayat setoran+total -> render. POST add saving -> action cek auth+CSRF -> service validasi goal milik user, jumlah>0, tanggal valid, catatan opsional -> repository insert `goal_savings` -> flash+redirect.
- **Database / API:** Pakai tabel `goals` dan `goal_savings`. Tidak ada perubahan skema/API. Query utama: list goals + agregasi terkumpul; find goal by id+user; create/update/delete goal; list savings by goal (dengan verifikasi kepemilikan goal); create saving.
- **UI / State:** HTML semantik (`main`,`section`,`form`,`label`,`input`,`table`,`thead`,`tbody`,`th`,`td`,`p`,`nav`,`a`). Mode edit goal via `edit=id`. Halaman savings menerima `goal_id` via GET. Tanpa JS/CSS.
- **Security:** `requireAuth()`; CSRF untuk semua POST; prepared statement untuk semua input; `e()` untuk semua output; semua query goal scoped `user_id` (BR-01). Untuk `goal_savings`, verifikasi kepemilikan lewat `goals.user_id` sebelum baca/tambah (BR-01, karena `goal_savings` tidak punya `user_id`).
- **JSDoc Standard (wajib untuk function baru di `src/modules/goals/*`):** `/** ... */`; satu kalimat tujuan; `@param` untuk tiap parameter; `@return` untuk nilai balik; `@throws` hanya bila error relevan diteruskan. Tanpa JSDoc yang mengulang nama/kode. Komentar `//` hanya untuk alasan non-obvious (mis. verifikasi kepemilikan via JOIN goal).

## 4. Scope & Constraints

**In Scope:**
- FR-23 Melihat daftar target tabungan beserta jumlah terkumpul, sisa, dan persentase progres.
- FR-24 Menambah target tabungan (nama, nominal target, tanggal target opsional).
- FR-25 Mengubah target tabungan.
- FR-26 Menghapus target tabungan beserta seluruh riwayat setoran.
- FR-27 Menambah setoran tabungan ke sebuah target (jumlah, tanggal, catatan).
- FR-28 Melihat riwayat tabungan target beserta total terkumpul.
- Rencana script test E2E target tabungan di folder `test/`.

**Out of Scope:**
- FR di luar 23–28.
- UI/styling/CSS/JS, grafik progres.
- Edit/hapus setoran individual.
- Penarikan/pemindahan saldo tabungan.
- Integrasi setoran ke transaksi/arus kas/dasbor/anggaran (dilarang BR-14).
- Perubahan schema DB.
- Pembuatan/eksekusi test script aktual (plan only).

**Constraints:**
- Jangan ubah source code / jangan buat script test.
- Ikuti arsitektur/layer/naming; teks UI/komentar Indonesia, kode/identifier Inggris.
- Tidak ada asumsi fitur di luar FR.
- Reuse shared helper existing; hindari duplikasi.

## 5. Implementation Phases

### Phase 1 — Fondasi Modul Goals (Repository + Service)

**Objective:** Menyediakan query dan aturan bisnis target tabungan serta setoran.

**Files:**
- CREATE: `src/modules/goals/goal_repository.php`, `src/modules/goals/goal_service.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Repository: `listGoalsByUser(PDO $pdo, int $userId): array` (LEFT JOIN/SUM `goal_savings` untuk `terkumpul`, hitung `sisa` dan `progres_persen` di query atau service; scoped user_id).
- [ ] Repository: `findGoalById(PDO $pdo, int $goalId, int $userId): ?array`.
- [ ] Repository: `createGoal(PDO $pdo, int $userId, string $name, string $targetAmount, ?string $targetDate): int`.
- [ ] Repository: `updateGoal(PDO $pdo, int $goalId, int $userId, string $name, string $targetAmount, ?string $targetDate): bool`.
- [ ] Repository: `deleteGoal(PDO $pdo, int $goalId, int $userId): bool` (CASCADE akan hapus setoran).
- [ ] Repository: `listGoalSavings(PDO $pdo, int $goalId): array` (riwayat setoran urut tanggal terbaru/terlama konsisten).
- [ ] Repository: `getGoalSavingsTotal(PDO $pdo, int $goalId): string|float`.
- [ ] Repository: `createGoalSaving(PDO $pdo, int $goalId, string $amount, string $date, ?string $note): int`.
- [ ] Service: validasi input goal (`nama` wajib max 100, `target_nominal` numeric > 0, `tanggal_target` opsional format Y-m-d valid/null).
- [ ] Service: `createGoalForUser()`, `updateGoalForUser()`, `deleteGoalForUser()` dengan cek kepemilikan.
- [ ] Service: validasi input saving (`jumlah` numeric > 0, `tanggal` wajib Y-m-d valid, `catatan` opsional max 255).
- [ ] Service: `addSavingForUser()` memastikan goal milik user sebelum insert saving (BR-01).
- [ ] Service: normalisasi progres (`min(100, (terkumpul/target)*100)`, target > 0) dan status tercapai (BR-12/BR-13).
- [ ] Tambahkan JSDoc pada setiap function.

**Dependencies:** Tabel `goals`, `goal_savings`, `users`; shared config DB.

**Validation:**
- [ ] `php -l` file modul baru.
- [ ] Review query: semua bind parameter, goal scoped `user_id`.

**Completion Criteria:** Layer service/repository siap untuk FR-23..FR-28.

### Phase 2 — Action Handler Goals & Savings

**Objective:** Menangani mutasi target dan setoran dengan auth/CSRF/validasi.

**Files:**
- CREATE: `src/modules/goals/goal_actions.php`, `src/modules/goals/saving_actions.php` (atau satu file actions jika lebih konsisten; tanggung jawab tetap terpisah).
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] `handleGoalActions(): array` untuk state daftar/form goal (`errors`, `old`, `editing`).
- [ ] `handleSavingActions(int $goalId): array` untuk state form tambah setoran.
- [ ] Wajib `requireAuth()` + `startSession()`.
- [ ] Goal POST `action=create|update|delete`: verifikasi CSRF, ambil `currentUserId()`, panggil service, flash, redirect.
- [ ] Goal GET `edit=id`: load goal milik user untuk prefill; invalid id -> flash error/reset.
- [ ] Saving POST `action=create_saving`: verifikasi CSRF, validasi goal milik user, panggil service, flash, redirect ke halaman savings goal terkait.
- [ ] Tidak ada HTML/output di action.

**Dependencies:** Phase 1.

**Validation:**
- [ ] `php -l`.
- [ ] Simulasi manual CSRF invalid ditolak; goal_id milik user lain ditolak.

**Completion Criteria:** Semua mutasi goal/saving lewat action; kepemilikan tervalidasi.

### Phase 3 — Halaman Goals (FR-23 s.d. FR-26)

**Objective:** Menyediakan halaman daftar target tabungan dan form CRUD.

**Files:**
- CREATE: `src/app/dashboard/goals/index.php`.
- MODIFY: `src/app/dashboard/index.php` (tambah link navigasi Target Tabungan).
- DELETE: tidak ada.

**Tasks:**
- [ ] Halaman: `requireAuth()`, panggil action handler, load daftar goals user.
- [ ] Tampilkan tabel semantik daftar target (nama, target nominal, tanggal target, terkumpul, sisa, progres %, status tercapai, aksi).
- [ ] Tampilkan form tambah target (nama, target_nominal, tanggal_target opsional, CSRF).
- [ ] Tampilkan form ubah saat mode edit (prefill).
- [ ] Tampilkan form hapus per baris (POST+CSRF+id) dengan catatan perilaku hapus riwayat sesuai FR-26.
- [ ] Sediakan link ke halaman riwayat/setoran per target (`/src/app/dashboard/goals/savings/index.php?goal_id=...`).
- [ ] Tampilkan flash success/error; escape semua output dengan `e()`.
- [ ] Tambah link "Target Tabungan" di `src/app/dashboard/index.php`.

**Dependencies:** Phase 1–2.

**Validation:**
- [ ] `php -l`.
- [ ] Uji manual daftar/tambah/ubah/hapus.

**Completion Criteria:** FR-23..FR-26 dapat dijalankan end-to-end.

### Phase 4 — Halaman Savings (FR-27, FR-28)

**Objective:** Menyediakan halaman riwayat setoran dan form menabung ke target.

**Files:**
- CREATE: `src/app/dashboard/goals/savings/index.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Halaman: `requireAuth()`, ambil `goal_id` dari GET, validasi goal milik user.
- [ ] Jika goal tidak valid/tidak milik user: flash error + redirect ke daftar goals.
- [ ] Tampilkan detail target (nama, target nominal, terkumpul, sisa, progres).
- [ ] Tampilkan form tambah setoran (jumlah, tanggal, catatan opsional, CSRF, goal_id).
- [ ] Tampilkan tabel riwayat setoran (tanggal, jumlah, catatan).
- [ ] Tampilkan total terkumpul.
- [ ] Tampilkan flash success/error; escape semua output dengan `e()`.
- [ ] Sediakan link kembali ke daftar target.

**Dependencies:** Phase 1–2.

**Validation:**
- [ ] `php -l`.
- [ ] Uji manual tambah setoran dan lihat riwayat.

**Completion Criteria:** FR-27..FR-28 dapat dijalankan end-to-end.

### Phase 5 — Rencana Script Test (folder `test/`)

**Objective:** Menetapkan script test otomatis untuk FR-23..FR-28.

**Files:**
- CREATE (saat implementasi, bukan sekarang): `test/e2e-target-tabungan.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [ ] Pakai konvensi `tests/e2e-pengguna.php`: PHP CLI, cURL, cookie jar, helper `req/csrf/ok`, base URL argumen.
- [ ] Setup user test sementara (register/login) lalu cleanup; gunakan data goal/saving yang dibuat selama test.
- [ ] Uji FR-23..FR-28 positive/negative/edge.
- [ ] Verifikasi BR-12/BR-13 (progres, cap 100%, status tercapai).
- [ ] Verifikasi BR-14 secara tidak langsung dengan memastikan endpoint/flow tidak menyentuh tabel transaksi (cukup cek flow goal_savings; tidak ada perubahan transaksi).
- [ ] Verifikasi hapus goal juga menghapus riwayat (FR-26) via cek DB/HTTP lanjutan.
- [ ] Cetak `[PASS]/[FAIL]` dan exit code non-zero saat gagal.

**Dependencies:** Phase 1–4 selesai; server app berjalan.

**Validation:**
- [ ] `php -l test/e2e-target-tabungan.php`.
- [ ] `php test/e2e-target-tabungan.php http://localhost:8000` (atau base URL sesuai).

**Completion Criteria:** Semua skenario FR-23..FR-28 terverifikasi otomatis.

### Phase 6 — Hardening & Verifikasi

**Objective:** Memastikan keamanan dasar, konsistensi arsitektur, dan tidak ada regresi.

**Files:**
- CREATE: tidak ada.
- MODIFY: file phase 1–4 jika ditemukan isu saat verifikasi.
- DELETE: tidak ada.

**Tasks:**
- [ ] Jalankan `php -l` untuk semua file PHP baru/diubah domain Target Tabungan.
- [ ] Jalankan `test/e2e-target-tabungan.php` dan regression `tests/e2e-pengguna.php`.
- [ ] Cek tidak ada SQL di halaman.
- [ ] Cek semua output `e()` dan semua mutasi CSRF + prepared statement.
- [ ] Cek kepemilikan goal/saving terhadap `user_id` session.
- [ ] Cek pesan error ramah untuk input invalid/ID tidak valid.

**Dependencies:** Phase 1–5.

**Validation:**
- [ ] Semua acceptance criteria lolos.
- [ ] Tidak ada regresi domain Pengguna.

**Completion Criteria:** Domain Target Tabungan siap dipakai.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/goals/goal_repository.php` | CREATE | Query CRUD goal + agregasi/riwayat saving (scoped kepemilikan) | 1 |
| `src/modules/goals/goal_service.php` | CREATE | Validasi/normalisasi/aturan BR-01/BR-07/BR-12/BR-13/BR-14 | 1 |
| `src/modules/goals/goal_actions.php` | CREATE | Handler POST/GET CRUD target tabungan | 2 |
| `src/modules/goals/saving_actions.php` | CREATE | Handler POST tambah setoran + validasi goal milik user | 2 |
| `src/app/dashboard/goals/index.php` | CREATE | Halaman daftar target + form tambah/ubah/hapus (FR-23..26) | 3 |
| `src/app/dashboard/index.php` | MODIFY | Tambah tautan navigasi ke Target Tabungan | 3 |
| `src/app/dashboard/goals/savings/index.php` | CREATE | Halaman riwayat + form tambah setoran (FR-27..28) | 4 |
| `test/e2e-target-tabungan.php` | CREATE (saat implementasi) | Script E2E verifikasi FR-23..FR-28 | 5 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| `goal_savings` tanpa `user_id` disalahgunakan | Pelanggaran BR-01 | Sebelum baca/tambah saving, verifikasi `goal_id` milik `currentUserId()` |
| `target_nominal` atau `jumlah` <= 0 | Pelanggaran BR-07 | Validasi service + CHECK DB fallback |
| Tanggal target/setoran invalid | Data buruk/error | Validasi format `Y-m-d` dan `checkdate` |
| Progres > 100% saat terkumpul melebihi target | Tampilan tidak sesuai BR-12 | `min(100, persen)` untuk tampilan progres; tetap tampilkan terkumpul aktual |
| Hapus goal gagal menghapus riwayat | Pelanggaran FR-26 | Andalkan FK `ON DELETE CASCADE` pada `goal_savings.goal_id`; verifikasi di test |
| Setoran memengaruhi transaksi/arus kas | Pelanggaran BR-14 | Repository goal/saving hanya menyentuh `goals`/`goal_savings`, tidak ada query ke `transactions` |
| Akses/edit/delete goal user lain | Pelanggaran BR-01 | Semua query goal by id menyertakan `user_id` |
| `goal_id` tidak ada/invalid di halaman savings | Error/bocor data | Validasi integer + find goal by id+user; redirect aman bila tidak valid |
| Catatan terlalu panjang | Error DB | Validasi max 255 |

**Required Checks:**
- [x] `php -l` pada semua file PHP domain Target Tabungan
- [x] E2E `tests/e2e-target-tabungan.php` PASS
- [x] Regression `tests/e2e-pengguna.php` PASS
- [x] Cek tidak ada query SQL di halaman `goals`/`goals/savings`
- [x] Cek prepared statement untuk semua input user
- [x] Cek `e()` pada semua output
- [x] Cek CSRF pada semua form POST

## 8. Definition of Done

- [x] Semua fase domain Target Tabungan (FR-23..FR-28) selesai sesuai scope.
- [x] Implementasi mengikuti arsitektur modul/layer proyek.
- [x] JSDoc ada pada semua function baru di `src/modules/goals/*`.
- [x] Validasi PHP lint dan test E2E lolos.
- [x] Tidak ada perubahan di luar kebutuhan domain Target Tabungan (kecuali nav dashboard minimal).
- [x] Arsitektur/konvensi existing dipertahankan.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | `src/modules/goals/goal_repository.php`, `src/modules/goals/goal_service.php` (validasi, progres cap 100% BR-12, status tercapai BR-13, kepemilikan via `goals.user_id` BR-01) | `php -l` lolos |
| 2 | DONE | `src/modules/goals/goal_actions.php`, `src/modules/goals/saving_actions.php` (auth, CSRF semua POST, flash, redirect PRG) | `php -l` lolos; CSRF/kepemilikan negatif terverifikasi E2E |
| 3 | DONE | `src/app/dashboard/goals/index.php` (FR-23..FR-26), link Target Tabungan di `src/app/dashboard/index.php` | `php -l` lolos; E2E FR-23..FR-26 PASS |
| 4 | DONE | `src/app/dashboard/goals/savings/index.php` (FR-27, FR-28) | `php -l` lolos; E2E FR-27..FR-28 PASS |
| 5 | DONE | `tests/e2e-target-tabungan.php` (39 assertion: positive/negative/edge FR-23..FR-28, BR-01/BR-12/BR-13/BR-14, cleanup user uji) | `php tests/e2e-target-tabungan.php http://hartaku.test` PASS (exit 0) |
| 6 | DONE | Hardening: tanpa SQL di halaman, prepared statement, `e()`, CSRF, cek BOM | `php -l` semua file baru lolos; regresi `e2e-pengguna`, `e2e-dasbor`, `e2e-analisis` PASS (exit 0) |

**Deviations:** script test ditempatkan di `tests/` (bukan `test/`) mengikuti konvensi existing `tests/e2e-pengguna.php` dan `AGENTS.md`; handler mengikuti pola `profile_actions`/`analytics_actions` existing (PDO + userId eksplisit).

## 10. Final Report

- **Summary:** Domain Target Tabungan FR-23..FR-28 terimplementasi end-to-end (CRUD target, tambah setoran, riwayat, progres/sisa/status, hapus cascade riwayat).
- **Files Changed:** `src/modules/goals/{goal_repository,goal_service,goal_actions,saving_actions}.php`, `src/app/dashboard/goals/index.php`, `src/app/dashboard/goals/savings/index.php`, `src/app/dashboard/index.php` (nav), `tests/e2e-target-tabungan.php`, plan ini.
- **Validation:** `php -l` lolos semua file baru; `php tests/e2e-target-tabungan.php http://hartaku.test` 39 PASS; regresi `tests/e2e-pengguna.php`, `tests/e2e-dasbor.php`, `tests/e2e-analisis.php` PASS; tanpa BOM/SQL di halaman.
- **Limitations:** tidak ada edit/hapus setoran individual dan tidak ada integrasi ke transaksi (sesuai scope/BR-14).
- **Remaining Work:** tidak ada untuk FR-23..FR-28.
- **Commit:** `feat(goals): implement savings goal domain (FR-23-FR-28)` (usulan saat implementasi).

## 11. Assumptions & Open Questions

- **A-01:** Halaman daftar target memakai `/src/app/dashboard/goals/index.php`; riwayat/setoran memakai `/src/app/dashboard/goals/savings/index.php?goal_id=...` sesuai route map arsitektur.
- **A-02:** "Menabung ke Target" (FR-27) dilakukan dari halaman savings target terkait, bukan dari daftar goals, agar konteks target jelas dan endpoint tetap sederhana.
- **A-03:** Tanggal target boleh kosong (sesuai schema nullable); jika diisi harus valid.
- **A-04:** Riwayat setoran ditampilkan urut tanggal terbaru (dan id terbaru) untuk memudahkan verifikasi; FR hanya mensyaratkan "melihat daftar setoran".
- **A-05:** Script test akan mengikuti pola E2E PHP+cURL existing karena proyek belum punya PHPUnit/framework test.
- **Q-01:** Permintaan menyebut folder `test/` (tunggal), proyek existing memakai `tests/`. Standar mana yang dipakai? (Rencana default: `test/e2e-target-tabungan.php` sesuai task.)
- **Q-02:** Apakah form tambah setoran juga perlu tersedia di halaman daftar goals? (Rencana default: tidak, karena route map sudah memisahkan ke `/dashboard/goals/savings`.)
- **Q-03:** Apakah setoran individual boleh diedit/dihapus di masa depan? (Di luar FR saat ini; rencana tidak menyiapkan UI/aksi tersebut.)

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi (rencana) | Script Test (rencana) | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR-23 | Melihat daftar target tabungan + terkumpul/sisa/progres | `src/app/dashboard/goals/index.php`, `src/modules/goals/goal_repository.php`, `src/modules/goals/goal_service.php`, `src/modules/goals/goal_actions.php` | `test/e2e-target-tabungan.php` | Positive: user login dengan target dan setoran melihat nilai benar. Negative: akses tanpa login. Edge: target tanpa setoran (terkumpul 0, progres 0%), target tercapai (progres 100%). | Halaman 200 menampilkan daftar target dengan terkumpul, sisa, progres; tanpa login redirect login; nilai sesuai BR-12/BR-13. |
| FR-24 | Menambah target tabungan | `src/app/dashboard/goals/index.php`, `src/modules/goals/goal_actions.php`, `src/modules/goals/goal_service.php`, `src/modules/goals/goal_repository.php` | `test/e2e-target-tabungan.php` | Positive: tambah target valid dengan/tanpa tanggal target. Negative: nama kosong, target_nominal <= 0, tanggal invalid, CSRF invalid. Edge: target_nominal desimal valid, tanggal kosong. | Target tersimpan dan tampil di daftar; input invalid ditolak dengan pesan error. |
| FR-25 | Mengubah target tabungan | file FR-24 | `test/e2e-target-tabungan.php` | Positive: ubah nama/nominal/tanggal target milik sendiri. Negative: id bukan milik user, input invalid, CSRF invalid. Edge: kosongkan/ubah tanggal target. | Perubahan tersimpan; data user lain tidak berubah; invalid ditolak. |
| FR-26 | Menghapus target tabungan beserta riwayat | file FR-24 | `test/e2e-target-tabungan.php` | Positive: hapus target milik sendiri yang punya riwayat. Negative: id bukan milik user/tidak ada, CSRF invalid. Edge: hapus target tanpa riwayat. | Target hilang dari daftar; riwayat setoran ikut terhapus (tidak bisa diakses); id invalid tidak error SQL mentah. |
| FR-27 | Menabung ke target | `src/app/dashboard/goals/savings/index.php`, `src/modules/goals/saving_actions.php`, `src/modules/goals/goal_service.php`, `src/modules/goals/goal_repository.php` | `test/e2e-target-tabungan.php` | Positive: tambah setoran valid. Negative: goal_id bukan milik user/tidak ada, jumlah <= 0, tanggal invalid, catatan terlalu panjang, CSRF invalid. Edge: catatan kosong. | Setoran tersimpan, total/progres target bertambah; input invalid ditolak; user lain tidak bisa menambah setoran ke goal orang lain. |
| FR-28 | Melihat riwayat tabungan target | `src/app/dashboard/goals/savings/index.php`, `src/modules/goals/goal_repository.php`, `src/modules/goals/goal_actions.php` | `test/e2e-target-tabungan.php` | Positive: buka halaman savings target milik sendiri. Negative: akses tanpa login, goal_id milik user lain/tidak ada. Edge: target belum punya setoran. | Halaman 200 menampilkan detail target, riwayat setoran, dan total terkumpul; akses tidak sah ditolak/redirect aman; tanpa setoran tampil pesan kosong. |

## 13. Test Directory Plan

**Path:** `test/`

**Purpose:** Menyimpan script pengujian untuk memverifikasi Functional Requirement Domain Target Tabungan.

**Planned Files:**
- `test/e2e-target-tabungan.php` — E2E FR-23 s.d. FR-28 (HTTP flow + setup/cleanup data uji + verifikasi progres/riwayat/cascade delete).

**Rules:**
- Gunakan pola PHP CLI sederhana sesuai `tests/e2e-pengguna.php` (tanpa framework baru).
- Nama file deskriptif per domain/fitur.
- Pisahkan skenario dengan helper/assertion kecil dalam file yang sama; pisah file baru hanya jika domain berbeda.
- Jangan mencampur script test dengan source code aplikasi.

**Command (saat implementasi):**
- `php -S localhost:8000 -t .`
- `php test/e2e-target-tabungan.php http://localhost:8000`
