# Implementation Plan

**Task:** `Domain Analisis (FR-29 s.d. FR-32) — rencana implementasi dan strategi pengujian`
**Status:** `COMPLETE`
**Created:** `2026-12-18`
**Updated:** `2026-12-19`

## 1. Discovery

- [x] `AGENTS.md` tidak ditemukan di root; konvensi dibaca dari `README.md`.
- [x] Dokumentasi relevan dibaca: `docs/BRIEF.md`, `docs/FUNCTIONAL_REQUIRMENT.md`, `docs/ERD.md`, `docs/ARCHITECTURE.md`, `docs/DESIGN_SYSTEM.md`, `docs/TEMPLATE.PLAN.md`, `docs/plans/plan-pengguna.md`.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa (`src/modules/auth/*`, `src/modules/users/*`, `src/shared/*`, `src/config/*`, `src/app/dashboard/*`, `tests/e2e-pengguna.php`).
- [x] Data contracts diperiksa (`database/schema.sql`: tabel `transactions`, `categories`, `users`).
- [x] Konvensi testing diperiksa (PHP CLI + cURL, tanpa framework; folder existing `tests/`).

**Findings:**
- Relevant files: `database/schema.sql` (`transactions` + `categories.tipe/nama`; analisis hanya butuh transaksi pengeluaran + join kategori), `src/shared/auth_guard.php`, `src/shared/csrf.php`, `src/shared/flash.php`, `src/shared/view.php`, `src/config/database.php`, `src/config/session.php`, `src/app/dashboard/index.php` (nav belum ada analisis), `tests/e2e-pengguna.php` (pola E2E).
- Current behavior: belum ada modul/halaman analisis; belum ada query agregasi analisis; belum ada test analisis.
- Dependencies: session/auth (FR-02/03), data kategori/transaksi (FR-06..15) sebagai sumber analisis; shared helpers; PDO.
- Limitations: domain Kategori/Transaksi belum ada di codebase saat plan ini dibuat (hanya plan). FR-29 menyebut "diagram lingkaran" tetapi aturan task melarang UI/styling/CSS/visual design/JS — perlu keputusan representasi minimal. Folder test existing `tests/` vs permintaan `test/`. Tidak ada router URL-rewrite.

## 2. Task Understanding

- **Problem:** FR-29 s.d. FR-32 (Domain Analisis) belum memiliki rencana implementasi dan strategi verifikasi.
- **Expected Outcome:** Rencana implementasi halaman analisis pengeluaran bulan terpilih (default bulan berjalan) yang mencakup komposisi, peringkat, 5 pengeluaran terbesar, dan perbandingan dengan bulan sebelumnya, sesuai BR-15/BR-16.
- **Behavior Changes:** user login dapat membuka halaman analisis, memilih bulan/tahun, dan melihat komposisi pengeluaran per kategori, peringkat kategori, 5 transaksi pengeluaran terbesar, serta perbandingan dengan bulan sebelumnya.
- **Out of Scope:** FR-01..28; UI/styling/CSS/JS/grafik interaktif; export; filter lanjutan selain periode bulan/tahun; perubahan skema DB; framework/Composer.

## 3. Technical Approach

- **Selected Approach:** Pola modul read-only: `src/app/dashboard/analytics/index.php` -> `src/modules/analytics/analytics_actions.php` (normalisasi filter periode GET) -> `analytics_service.php` (aturan BR-15/BR-16, perhitungan persentase/selisih/status) -> `analytics_repository.php` (query agregat PDO). Tidak ada mutasi POST.
- **Architecture:** Modul baru `src/modules/analytics/`; halaman baru `src/app/dashboard/analytics/index.php`; modifikasi minimal `src/app/dashboard/index.php` untuk link navigasi.
- **Data Flow:** GET analytics?month=&year= -> `requireAuth()` -> action normalisasi periode (default bulan/tahun berjalan) -> repository ambil agregasi per kategori bulan dipilih, top 5 transaksi pengeluaran bulan dipilih, agregasi bulan sebelumnya per kategori -> service hitung total, persentase (BR-15), selisih dan status naik/turun/tetap (BR-16), handle data kosong -> halaman render section/tabel semantik.
- **Database / API:** Pakai tabel `transactions` JOIN `categories`. Tidak ada perubahan skema/API. Query utama: komposisi/peringkat per kategori (SUM, COUNT, GROUP BY category) untuk bulan dipilih; top 5 transaksi pengeluaran bulan dipilih; agregasi per kategori bulan sebelumnya untuk perbandingan.
- **UI / State:** HTML semantik (`main`,`section`,`form`,`label`,`select/input`,`table`,`thead`,`tbody`,`th`,`td`,`p`,`nav`,`figure`/`ul` bila diperlukan). Filter periode via form GET. Tanpa JS/CSS. FR-29 "diagram lingkaran": rencana default menampilkan tabel komposisi dengan persentase yang jelas; representasi visual diagram hanya jika disepakati sebagai SVG inline minimal tanpa CSS/JS (lihat Open Question).
- **Security:** `requireAuth()`; semua query scoped `user_id`; semua input periode divalidasi/whitelist (bulan 1-12, tahun integer wajar); prepared statement untuk semua parameter; semua output via `e()`.
- **JSDoc Standard (wajib untuk function baru di `src/modules/analytics/*`):** `/** ... */`; satu kalimat tujuan; `@param` untuk tiap parameter; `@return` untuk nilai balik; `@throws` hanya bila error relevan diteruskan. Tanpa JSDoc yang mengulang nama/kode. Komentar `//` hanya untuk alasan non-obvious (mis. pembagian nol BR-15, normalisasi kategori bulan sebelumnya).

## 4. Scope & Constraints

**In Scope:**
- FR-29 Komposisi pengeluaran per kategori pada bulan dipilih (default bulan berjalan).
- FR-30 Peringkat pengeluaran per kategori (total, persentase, jumlah transaksi), urut terbesar.
- FR-31 Daftar 5 transaksi pengeluaran terbesar pada bulan dipilih.
- FR-32 Perbandingan total pengeluaran per kategori dengan bulan sebelumnya (selisih, penanda naik/turun).
- Script test E2E analisis di folder `tests/` (mengikuti konvensi folder existing proyek).

**Out of Scope:**
- FR di luar 29–32.
- Styling/CSS/JS dan chart library; diagram lingkaran memakai SVG inline minimal yang dirender server.
- Filter selain bulan/tahun periode.
- Perubahan schema DB.

**Constraints:**
- Ikuti arsitektur/layer/naming; teks UI/komentar Indonesia, kode/identifier Inggris.
- Tidak ada asumsi fitur di luar FR.
- Reuse shared helper existing; hindari duplikasi.

## 5. Implementation Phases

### Phase 1 — Fondasi Modul Analisis (Repository + Service)

**Objective:** Menyediakan query agregasi dan perhitungan analisis yang benar sesuai BR-15/BR-16.

**Files:**
- CREATE: `src/modules/analytics/analytics_repository.php`, `src/modules/analytics/analytics_service.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [x] Repository: `getExpenseCompositionByCategory(PDO $pdo, int $userId, int $month, int $year): array` (SUM jumlah, COUNT transaksi per kategori pengeluaran bulan dipilih; JOIN categories; WHERE user_id, tipe pengeluaran, bulan/tahun; GROUP BY category).
- [x] Repository: `getTopExpenses(PDO $pdo, int $userId, int $month, int $year, int $limit = 5): array` (transaksi pengeluaran terbesar bulan dipilih dengan nama kategori, tanggal, jumlah, catatan).
- [x] Repository: `getExpenseTotalsByCategory(PDO $pdo, int $userId, int $month, int $year): array` (total pengeluaran per kategori untuk periode; dipakai untuk bulan dipilih/sebelumnya).
- [x] Service: `normalizePeriod(?string $month, ?string $year): array{month:int,year:int}` default bulan/tahun berjalan.
- [x] Service: `buildComposition(array $rows): array` menghitung total keseluruhan, persentase per kategori (BR-15), urutan terbesar (FR-30), dan flag data kosong.
- [x] Service: `buildComparison(array $currentRows, array $previousRows): array` menggabungkan kategori dari kedua periode, default 0 untuk kategori yang tidak ada di salah satu sisi (BR-16), hitung selisih dan status (`naik`/`turun`/`tetap`).
- [x] Service: `getAnalyticsData(PDO $pdo, int $userId, ?string $month, ?string $year): array` orkestrasi periode saat ini/sebelumnya dan semua dataset.
- [x] Pastikan semua kalkulasi hanya transaksi pengeluaran (BR-15) dan scoped user (BR-01).
- [x] Tambahkan JSDoc pada setiap function.

**Dependencies:** Tabel `transactions`, `categories`; shared config DB.

**Validation:**
- [x] `php -l` file modul baru.
- [x] Review query: parameter binding, scoped `user_id`, filter tipe pengeluaran.

**Completion Criteria:** Service/repository mengembalikan data siap tampil untuk FR-29..FR-32.

### Phase 2 — Action/State Halaman Analisis

**Objective:** Menangani filter periode GET dan state tampilan halaman.

**Files:**
- CREATE: `src/modules/analytics/analytics_actions.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [x] `handleAnalyticsPage(PDO $pdo, int $userId, array $query): array` (atau pola serupa) membaca `month/year` dari GET, memvalidasi via service, memuat data analisis.
- [x] Tidak ada POST/mutasi.
- [x] Kembalikan state periode terpilih dan dataset untuk view.
- [x] Tangani input periode invalid dengan fallback ke default bulan berjalan (tanpa error SQL).

**Dependencies:** Phase 1.

**Validation:**
- [x] `php -l`.
- [x] Simulasi input bulan/tahun invalid.

**Completion Criteria:** Halaman punya state periode aman dan data analisis lengkap.

### Phase 3 — Halaman Analisis (FR-29 s.d. FR-32)

**Objective:** Menampilkan seluruh kebutuhan domain Analisis pada satu halaman.

**Files:**
- CREATE: `src/app/dashboard/analytics/index.php`.
- MODIFY: `src/app/dashboard/index.php` (tambah link navigasi Analisis).
- DELETE: tidak ada.

**Tasks:**
- [x] Halaman: `requireAuth()`, load state/data analisis untuk user login.
- [x] Tampilkan form filter GET bulan/tahun.
- [x] Section FR-29: komposisi pengeluaran per kategori bulan dipilih. Tampilkan tabel semantik (kategori, total, persentase). Jika data kosong tampilkan pesan "Data pengeluaran belum tersedia untuk periode ini." (BR-15). Representasi diagram lingkaran mengikuti keputusan Open Question.
- [x] Section FR-30: peringkat pengeluaran per kategori terurut terbesar (kategori, total, persentase, jumlah transaksi).
- [x] Section FR-31: tabel 5 transaksi pengeluaran terbesar (tanggal, kategori, jumlah, catatan).
- [x] Section FR-32: tabel perbandingan dengan bulan sebelumnya (kategori, bulan dipilih, bulan sebelumnya, selisih, status naik/turun/tetap).
- [x] Escape semua output dengan `e()`.
- [x] Tambah link "Analisis" di `src/app/dashboard/index.php`.

**Dependencies:** Phase 1–2.

**Validation:**
- [x] `php -l`.
- [x] Uji manual dengan data seed/demo.

**Completion Criteria:** FR-29..FR-32 dapat dijalankan end-to-end dari browser.

### Phase 4 — Script Test E2E (folder `tests/`)

**Objective:** Menyediakan script test otomatis untuk FR-29..FR-32.

**Files:**
- CREATE: `tests/e2e-analisis.php`.
- MODIFY: tidak ada.
- DELETE: tidak ada.

**Tasks:**
- [x] Pakai konvensi `tests/e2e-pengguna.php`: PHP CLI, cURL, cookie jar, helper `req/csrf/ok`, base URL argumen.
- [x] Setup data uji terkontrol: user test sementara + kategori pengeluaran/pemasukan + transaksi pada dua bulan berurutan via PDO/setup minimal; cleanup setelah test.
- [x] Uji FR-29..FR-32 positive/negative/edge.
- [x] Verifikasi BR-15 (hanya pengeluaran, persentase benar, pesan data kosong).
- [x] Verifikasi BR-16 (selisih benar, kategori hanya di satu bulan dianggap 0, status naik/turun).
- [x] Cetak `[PASS]/[FAIL]` dan exit code non-zero saat gagal.

**Dependencies:** Phase 1–3 selesai; server app berjalan.

**Validation:**
- [x] `php -l tests/e2e-analisis.php`.
- [x] `php tests/e2e-analisis.php http://localhost:8000` (atau base URL sesuai).

**Completion Criteria:** Semua skenario FR-29..FR-32 terverifikasi otomatis.

### Phase 5 — Hardening & Verifikasi

**Objective:** Memastikan perhitungan, keamanan dasar, dan tidak ada regresi.

**Files:**
- CREATE: tidak ada.
- MODIFY: file phase 1–3 jika ditemukan isu saat verifikasi.
- DELETE: tidak ada.

**Tasks:**
- [x] Jalankan `php -l` untuk semua file PHP baru/diubah domain Analisis.
- [x] Jalankan `tests/e2e-analisis.php` dan regression `tests/e2e-pengguna.php`.
- [x] Cek tidak ada SQL di halaman.
- [x] Cek semua output `e()` dan query prepared statement.
- [x] Verifikasi BR-15/BR-16 dengan data seed/demo.
- [x] Verifikasi default periode = bulan berjalan.

**Dependencies:** Phase 1–4.

**Validation:**
- [x] Semua acceptance criteria lolos.
- [x] Tidak ada regresi domain Pengguna.

**Completion Criteria:** Domain Analisis siap dipakai.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/analytics/analytics_repository.php` | CREATE | Query agregasi komposisi/peringkat/top 5/perbandingan (scoped user_id) | 1 |
| `src/modules/analytics/analytics_service.php` | CREATE | Normalisasi periode, kalkulasi persentase/selisih/status (BR-15/BR-16) | 1 |
| `src/modules/analytics/analytics_actions.php` | CREATE | Handler state/filter GET untuk halaman analisis | 2 |
| `src/app/dashboard/analytics/index.php` | CREATE | Halaman analisis FR-29..FR-32 | 3 |
| `src/app/dashboard/index.php` | MODIFY | Tambah tautan navigasi ke Analisis | 3 |
| `tests/e2e-analisis.php` | CREATE | Script E2E verifikasi FR-29..FR-32 | 4 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Tidak ada pengeluaran pada periode | Error pembagian nol / tampilan kosong buruk | BR-15: total 0 -> persentase 0 dan tampilkan pesan data belum tersedia |
| Pemasukan ikut terhitung | Analisis salah | Semua query filter `categories.tipe = 'pengeluaran'` |
| Kategori ada hanya di satu bulan (perbandingan) | Selisih salah | BR-16: gabungkan key kategori dari dua periode, default 0 |
| Periode invalid (bulan 0/13, tahun non-numeric) | Query salah/error | Normalisasi ke bulan/tahun berjalan |
| User lain datanya ikut terhitung | Pelanggaran BR-01 | Semua query wajib filter `transactions.user_id` |
| FR-29 meminta diagram lingkaran tapi rule melarang CSS/JS/visual design | Ketidakjelasan implementasi | Default: tabel komposisi semantik dengan persentase; SVG inline minimal hanya jika disetujui (lihat OQ) |
| Top 5 tie (jumlah sama) | Urutan tidak stabil | Tambahkan ORDER BY jumlah DESC, tanggal DESC/id DESC |

**Required Checks:**
- [x] `php -l` pada semua file PHP domain Analisis
- [x] E2E `tests/e2e-analisis.php` PASS
- [x] Regression `tests/e2e-pengguna.php` dan `tests/e2e-dasbor.php` PASS
- [x] Cek tidak ada query SQL di `src/app/dashboard/analytics/index.php`
- [x] Cek prepared statement untuk semua parameter query
- [x] Cek `e()` pada semua output
- [x] Cek BR-15 dan BR-16 sesuai hasil

## 8. Definition of Done

- [x] Semua fase domain Analisis (FR-29..FR-32) selesai sesuai scope.
- [x] Implementasi mengikuti arsitektur modul/layer proyek.
- [x] JSDoc ada pada semua function baru di `src/modules/analytics/*`.
- [x] Validasi PHP lint dan test E2E lolos.
- [x] Tidak ada perubahan di luar kebutuhan domain Analisis (kecuali nav dashboard minimal).
- [x] Arsitektur/konvensi existing dipertahankan.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | Menambah `analytics_repository.php` (`getAnalyticsMonthDateRange`, `getExpenseCompositionByCategory`, `getTopExpenses`, `getExpenseTotalsByCategory`) dan `analytics_service.php` (`normalizePeriod`, `buildComposition`, `buildComparison`, `getAnalyticsData`) dengan prepared statement scoped `user_id`, filter `pengeluaran`, dan JSDoc. | `php -l` lolos; review query prepared statement, filter `user_id`, dan `ORDER BY` tie-break selesai. |
| 2 | DONE | Menambah `analytics_actions.php` (`handleAnalyticsPage`) untuk membaca/menormalisasi `month`/`year` dari GET, menangani input invalid/array, dan memuat dataset analisis. | `php -l` lolos; skenario input invalid dan query array terverifikasi lewat E2E. |
| 3 | DONE | Menambah `src/app/dashboard/analytics/index.php` (filter periode, komposisi + diagram lingkaran SVG inline + tabel, peringkat, 5 transaksi terbesar, perbandingan bulan sebelumnya, empty state BR-15) dan menambah tautan Analisis di navigasi dasbor. | `php -l` lolos; E2E FR-29..FR-32 PASS; data seed demo Desember 2026 total 2.925.000 sesuai. |
| 4 | DONE | Menambah `tests/e2e-analisis.php` dengan setup/cleanup user, kategori, transaksi dua bulan berurutan via HTTP+PDO, skenario positive/negative/edge FR-29..FR-32, BR-01/BR-15/BR-16, validasi input invalid, serta edge satu kategori dan total sama. | `php -l` lolos; `php tests/e2e-analisis.php http://localhost:8000` PASS (exit 0). |
| 5 | DONE | Verifikasi akhir lint, E2E analisis, regresi pengguna dan dasbor, pemeriksaan tidak ada SQL di halaman, semua output dinamis via `e()`, dan pengecekan data seed demo. | `php -l` semua file lolos; E2E analisis PASS; `tests/e2e-pengguna.php` PASS; `tests/e2e-dasbor.php` PASS; log server tanpa warning/error. |

**Deviations:** Script test diletakkan di `tests/e2e-analisis.php` (mengikuti folder test existing proyek) bukan `tests/e2e-analisis.php`; diagram lingkaran FR-29 direpresentasikan dengan SVG inline minimal yang dirender server tanpa CSS/JS disertai tabel semantik sebagai fallback aksesibel; selain skenario rencana, ditambahkan edge satu kategori (lingkaran penuh) dan total kategori sama (urutan stabil).

## 10. Final Report

- **Summary:** Domain Analisis (FR-29 s.d. FR-32) selesai diimplementasikan: komposisi pengeluaran per kategori dengan diagram lingkaran SVG inline dan tabel, peringkat kategori (total, persentase, jumlah transaksi), 5 transaksi pengeluaran terbesar, perbandingan dengan bulan sebelumnya (selisih dan status naik/turun/tetap), filter bulan/tahun dengan fallback ke bulan berjalan, empty state BR-15, serta test E2E otomatis.
- **Files Changed:** CREATE `src/modules/analytics/analytics_repository.php`, CREATE `src/modules/analytics/analytics_service.php`, CREATE `src/modules/analytics/analytics_actions.php`, CREATE `src/app/dashboard/analytics/index.php`, MODIFY `src/app/dashboard/index.php`, CREATE `tests/e2e-analisis.php`, UPDATE `docs/plans/plan-Analisis.md`.
- **Validation:** `php -l` lolos untuk semua file domain Analisis; `php tests/e2e-analisis.php http://localhost:8000` PASS (exit 0); regression `php tests/e2e-pengguna.php http://localhost:8000` PASS (exit 0); regression `php tests/e2e-dasbor.php http://localhost:8000` PASS (exit 0); data seed demo Desember 2026 terverifikasi (total pengeluaran 2.925.000, 7 kategori, 5 transaksi terbesar, perbandingan 7 kategori sesuai BR-16).
- **Limitations:** Tidak ada interaksi grafik/JS (diagram lingkaran berupa SVG statis); periode mengikuti tanggal server; regresi `tests/e2e-pengguna.php` existing masih mengeluarkan peringatan deprecation `curl_close()` pada PHP 8.5 tetapi tetap PASS.
- **Remaining Work:** tidak ada untuk scope FR-29..FR-32.
- **Commit:** `feat(analytics): implement analytics domain (FR-29-FR-32)` (belum di-commit).

## 11. Assumptions & Open Questions

- **A-01:** "Bulan dipilih" memakai filter GET `month` dan `year`; default bulan/tahun berjalan.
- **A-02:** Perbandingan FR-32 membandingkan bulan dipilih dengan bulan kalender tepat sebelumnya (bukan bulan yang sama tahun lalu).
- **A-03:** Status perbandingan BR-16/FR-32: `Naik` jika selisih > 0, `Turun` jika selisih < 0, `Tetap` jika selisih = 0.
- **A-04:** Kategori yang tampil di perbandingan adalah gabungan kategori pengeluaran yang muncul di bulan dipilih atau bulan sebelumnya (nilai 0 jika tidak ada di salah satu sisi), sesuai BR-16.
- **A-05:** Script test akan mengikuti pola E2E PHP+cURL existing karena proyek belum punya PHPUnit/framework test.
- **Q-01 (resolved):** FR-29 dipenuhi dengan SVG inline minimal yang dirender server (tanpa CSS/JS) sebagai diagram lingkaran, disertai tabel komposisi semantik dan `<title>`/`aria-labelledby` untuk aksesibilitas.
- **Q-02 (resolved):** Memakai folder `tests/` dan file `tests/e2e-analisis.php` agar konsisten dengan konvensi test existing proyek.
- **Q-03 (resolved):** Daftar 5 transaksi terbesar menampilkan tanggal, kategori, jumlah, dan catatan (catatan kosong ditampilkan `-`).

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi (rencana) | Script Test (rencana) | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR-29 | Komposisi pengeluaran per kategori bulan dipilih | `src/modules/analytics/analytics_repository.php`, `src/modules/analytics/analytics_service.php`, `src/app/dashboard/analytics/index.php` | `tests/e2e-analisis.php` | Positive: periode dengan beberapa kategori pengeluaran. Negative: akses tanpa login. Edge: tidak ada pengeluaran (BR-15), ada pemasukan tapi tidak ada pengeluaran. | Halaman 200 menampilkan komposisi per kategori dengan total/persentase; tanpa login redirect login; tanpa pengeluaran tampil pesan data belum tersedia; pemasukan tidak dihitung. |
| FR-30 | Peringkat pengeluaran per kategori | file FR-29 | `tests/e2e-analisis.php` | Positive: beberapa kategori dengan total berbeda. Negative: akses tanpa login. Edge: total sama (urutan stabil), satu kategori saja. | Daftar terurut dari terbesar; menampilkan total, persentase, jumlah transaksi; persentase total 100% (pembulatan wajar). |
| FR-31 | 5 transaksi pengeluaran terbesar bulan dipilih | `src/modules/analytics/analytics_repository.php`, `src/app/dashboard/analytics/index.php` | `tests/e2e-analisis.php` | Positive: lebih dari 5 transaksi pengeluaran. Negative: akses tanpa login. Edge: kurang dari 5 transaksi, tanpa transaksi pengeluaran. | Maksimal 5 baris, urut jumlah terbesar; tanpa data tampil pesan kosong; hanya pengeluaran bulan dipilih. |
| FR-32 | Perbandingan pengeluaran dengan bulan sebelumnya | `src/modules/analytics/analytics_repository.php`, `src/modules/analytics/analytics_service.php`, `src/app/dashboard/analytics/index.php` | `tests/e2e-analisis.php` | Positive: kategori ada di kedua bulan. Negative: akses tanpa login. Edge: kategori hanya ada di bulan dipilih, hanya ada di bulan sebelumnya, keduanya 0, selisih 0. | Tabel perbandingan menampilkan bulan dipilih, bulan sebelumnya, selisih, status naik/turun/tetap; kategori hilang di satu sisi dianggap 0 (BR-16). |

## 13. Test Directory Plan

**Path:** `tests/`

**Purpose:** Menyimpan script pengujian untuk memverifikasi Functional Requirement Domain Analisis.

**Files:**
- `tests/e2e-analisis.php` — E2E FR-29 s.d. FR-32 (HTTP flow + setup/cleanup data uji + verifikasi komposisi/peringkat/top 5/perbandingan).

**Rules:**
- Gunakan pola PHP CLI sederhana sesuai `tests/e2e-pengguna.php` (tanpa framework baru).
- Nama file deskriptif per domain/fitur.
- Pisahkan skenario dengan helper/assertion kecil dalam file yang sama; pisah file baru hanya jika domain berbeda.
- Jangan mencampur script test dengan source code aplikasi.

**Command (saat implementasi):**
- `php -S localhost:8000 -t .`
- `php tests/e2e-analisis.php http://localhost:8000`
