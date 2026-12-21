# Implementation Plan

**Task:** `Pagination Halaman Transaksi Maksimal 10 Baris per Halaman`
**Status:** `DRAFT`
**Created:** `2026-12-21`
**Updated:** `2026-12-21`

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca (`docs/FUNCTIONAL_REQUIRMENT.md` FR-10..FR-15, `docs/ARCHITECTURE.md`, `docs/TEMPLATE.PLAN.md`, `docs/plans/plan-Transaksi.md`).
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] Data contract diperiksa (`transactions`, `categories`).

**Findings:**
- Relevant files:
  - `src/modules/transactions/transaction_repository.php` — `listTransactions(PDO $pdo, int $userId, array $filters): array` (tanpa LIMIT/OFFSET; WHERE dibangun inline dari filter `type`, `category_id`, `date_from`, `date_to`, `q`, JOIN categories, `ORDER BY t.tanggal DESC, t.id DESC`).
  - `src/modules/transactions/transaction_service.php` — `normalizeTransactionFilters()`, `getTransactionsForUser()`, `summarizeTransactions(array $transactions)` (menghitung count/total dari baris yang diberikan; saat ini menghitung dari semua baris), `getCategoriesForUser()`, mutasi.
  - `src/modules/transactions/transaction_actions.php` — `handleTransactionActions()` membaca filter GET dan menangani POST; redirect mutasi saat ini ke URL bersih.
  - `src/app/dashboard/transactions/index.php` — kartu ringkasan `#transaction-summary-count`, `#transaction-summary-income`, `#transaction-summary-expense`; tabel `#transactions-list`; form filter GET `#transaction-filter`; baris tabel mencetak `$index` lokal dan `$transaction['id']` di `data-transaction-id`.
  - `tests/e2e-transaksi.php` — helper `req`, `csrf`, `ok`, `registerAndLogin`, `createCategory`, `findTransactionByNote`, `cleanup`.
- Current behavior: semua transaksi sesuai filter ditampilkan dalam satu tabel; ringkasan dihitung dari seluruh baris; tidak ada navigasi halaman.
- Dependencies: `transaction_repository.php`, `transaction_service.php`, `transaction_actions.php`, halaman transaksi; plan Export PDF mengambil daftar transaksi untuk ekspor (harus tetap semua baris).
- Limitations: pagination butuh total count + ringkasan agregat terpisah, dan WHERE filter harus dipakai bersama oleh query list dan query agregat agar konsisten.

## 2. Task Understanding

- **Problem:** Dosen meminta daftar transaksi dipaginasi maksimal 10 baris per halaman agar halaman tetap terbaca.
- **Expected Outcome:** Halaman transaksi menampilkan maksimal 10 transaksi per halaman; navigasi sebelumnya/berikutnya + nomor halaman; filter (`type`, `category_id`, `date_from`, `date_to`, `q`) dipertahankan di tautan pagination; kartu ringkasan menampilkan jumlah seluruh hasil filter ("Transaksi Ditampilkan" = total hasil filter, "Total Pemasukan"/"Total Pengeluaran" = total seluruh hasil filter), plus teks "Menampilkan 1–10 dari N"; halaman di luar rentang/invalid ditangani aman (clamp ke halaman valid).
- **Behavior Changes:** Query list memakai LIMIT 10 OFFSET; ringkasan memakai query agregat COUNT/SUM dengan WHERE filter yang sama; UI tabel + navigasi pagination; ekspor PDF memakai daftar tanpa batas halaman.
- **Out of Scope:** Pagination halaman lain (kategori, anggaran, target, analisis), perubahan ukuran halaman selain 10, sorting baru, perubahan filter, perubahan redirect mutasi (tetap ke URL bersih) kecuali bila tidak praktis, perubahan skema.

## 3. Technical Approach

- **Selected Approach:** Tambahkan helper pembangun WHERE filter di repository (`buildTransactionFiltersWhere(array $filters): array{where:string, params:array}`) dipakai oleh `listTransactions()` dan fungsi agregat baru `summarizeTransactionsForUser()`/`countTransactions()` sehingga filter list & total selalu identik. `listTransactions()` menerima parameter opsional `?int $limit = null, int $offset = 0` (default null = semua baris, menjaga pemanggil lain/ekspor). Service menyediakan `normalizeTransactionPage()` dan `getTransactionPagination()` (page size = 10): hitung total, total halaman, clamp page (min 1, max total_pages; bila total 0 → page 1, total_pages 0 atau 1), hitung offset, panggil list dengan limit/offset, dan panggil agregat untuk ringkasan seluruh filter.
- **Architecture:**
  - Repository: `buildTransactionWhere` + `listTransactions(..., ?int $limit = null, int $offset = 0)` + `summarizeTransactions(PDO, int, array $filters): array{count:int,total_income:float,total_expense:float}` (query `COUNT(*)`, `SUM(CASE WHEN c.tipe='pemasukan' ...)`).
  - Service: `const TRANSACTION_PAGE_SIZE = 10` (atau fungsi `getTransactionPageSize()`); `normalizeTransactionPage($raw): int`; `getTransactionsForUser(PDO, int, array $filters, int $page = 1): array{items: array, summary: array{count:int,total_income:float,total_expense:float}, pagination: array{page:int, per_page:int, total:int, total_pages:int, offset:int}}` — pertimbangkan mempertahankan `getTransactionsForUser` shape lama bila dipakai test/ekspor: sediakan fungsi baru `getTransactionPageForUser()` dan biarkan `getTransactionsForUser()` tetap mengembalikan daftar penuh (dipakai ekspor), atau ubah pemanggil. Pilih fungsi baru agar ekspor tetap memakai semua baris.
  - Hapus/pertahankan `summarizeTransactions(array $transactions)`: cek pemakai; bila tidak ada yang perlu, hapus dan ganti dengan agregat (minimal perubahan: pertahankan bila masih dipakai test yang ada, atau sesuaikan pemanggil).
  - Actions: `handleTransactionActions()` tetap mengembalikan `filters`; `page` dibaca dari `$_GET` di halaman melalui `normalizeTransactionPage` (tidak perlu state baru di action). Redirect mutasi tetap URL bersih (sesuai plan-Transaksi).
  - UI `src/app/dashboard/transactions/index.php`:
    - Ambil `$page = normalizeTransactionPage($_GET['page'] ?? '1')` lalu `$result = getTransactionPageForUser($pdo, $userId, $filters, $page)`.
    - Tabel merender `$result['items']`; nomor urut `$index = $result['pagination']['offset'] + 1`.
    - Kartu ringkasan memakai `$result['summary']` (seluruh hasil filter).
    - Tambah teks "Menampilkan X–Y dari N" (X = offset+1 bila ada data, Y = offset + count; bila kosong "Menampilkan 0 dari 0").
    - Navigasi `<nav aria-label="Navigasi halaman transaksi">`: prev (nonaktif/absen di halaman 1), nomor halaman (bila total halaman besar, tampilkan jendela di sekitar halaman aktif + first/last), next. URL dibentuk dengan `http_build_query` dari filter aktif + `page`, dibungkus `appUrl('src/app/dashboard/transactions/index.php')`; filter kosong tidak dimasukkan; `aria-current="page"` pada halaman aktif.
    - Tombol ekspor PDF (bila ada) memakai filter tanpa `page`.
    - Form hapus/edit per baris tetap seperti existing (edit id, delete transaction_id).
- **Data Flow:** GET `?filters...&page=N` → `handleTransactionActions` (state filters) → `normalizeTransactionPage` → `getTransactionPageForUser`: normalisasi/clamp page, repository `listTransactions(limit 10, offset)` + `summarizeTransactions(filters)` → halaman render kartu, info "Menampilkan X–Y dari N", tabel, navigasi.
- **Database / API:** Tidak ada perubahan skema. Query baru: `SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN c.tipe='pemasukan' THEN t.jumlah ELSE 0 END),0) AS total_income, COALESCE(SUM(CASE WHEN c.tipe='pengeluaran' THEN t.jumlah ELSE 0 END),0) AS total_expense FROM transactions t JOIN categories c ... WHERE <filter>`. List query tambah `LIMIT :limit OFFSET :offset` (bind integer PDO::PARAM_INT; MariaDB native prepared statement mendukung LIMIT/OFFSET placeholder).
- **UI / State:** State page di query string `page`; filter tetap di query string; tidak ada state session baru.
- **Security:** Semua query prepared statement dan scoped `user_id`; filter tetap dinormalisasi service; `page` hanya integer positif tervalidasi; semua output lewat `e()`; tidak ada SQL di halaman; LIMIT/OFFSET di-bind sebagai int (atau di-cast ke int hasil normalisasi).

## 4. Scope & Constraints

**In Scope:**
- Pagination transaksi 10 baris/halaman (repository, service, halaman).
- Ringkasan seluruh hasil filter via query agregat.
- Info "Menampilkan X–Y dari N" dan navigasi halaman yang mempertahankan filter.
- Tambahan skenario E2E di `tests/e2e-transaksi.php`.
- Pembaruan FR/BR terkait (bila perlu) di `docs/FUNCTIONAL_REQUIRMENT.md`.

**Out of Scope:**
- Pagination halaman domain lain.
- Export PDF (plan terpisah; hanya pastikan tidak rusak).
- Perubahan filter, sorting, redirect mutasi ke filter aktif, skema DB, dependency.

**Constraints:**
- PHP procedural, PDO prepared statement; tanpa Composer/framework.
- Nama file/function/variabel/tabel/kolom Inggris; pesan/komentar/dokumentasi Indonesia.
- Tanpa BOM/whitespace sebelum `<?php`; file PHP murni tanpa `?>`; docblock pada function baru.
- Reuse pola existing; perubahan minimal.

## 5. Implementation Phases

### Phase 1 — Repository & Service Pagination

**Objective:** Query list terpaginasi dan ringkasan agregat seluruh filter tersedia dan konsisten.

**Files:**
- MODIFY: `src/modules/transactions/transaction_repository.php`, `src/modules/transactions/transaction_service.php`
- CREATE / DELETE: tidak ada

**Tasks:**
- [ ] Repository: ekstrak pembangun WHERE filter (`buildTransactionWhere(array $filters): array{where:string, params:array}`) dari `listTransactions()`; semua filter existing dipertahankan persis (termasuk escape LIKE `%`/`_`).
- [ ] Repository: `listTransactions(PDO $pdo, int $userId, array $filters, ?int $limit = null, int $offset = 0): array`; bila `$limit !== null` tambahkan `LIMIT :limit OFFSET :offset` dengan bind int; urutan tetap `ORDER BY t.tanggal DESC, t.id DESC`.
- [ ] Repository: `summarizeTransactionsForUser(PDO $pdo, int $userId, array $filters): array{count:int, total_income:float, total_expense:float}` memakai WHERE yang sama dan JOIN categories; hasil count int, total float.
- [ ] Service: fungsi `getTransactionPageSize(): int` (10) atau konstanta; `normalizeTransactionPage(mixed $raw): int` (integer ≥ 1, default 1; `'0'`, negatif, non-numerik → 1).
- [ ] Service: `getTransactionPageForUser(PDO $pdo, int $userId, array $filters, int $rawPage): array{items:array, summary:array, pagination:array{page:int, per_page:int, total:int, total_pages:int, offset:int}}` — ambil agregat dulu (total), hitung total_pages = total > 0 ? ceil(total/10) : 1, clamp page ke [1, total_pages], offset = (page-1)*10, ambil item; pastikan page di halaman di luar rentang di-clamp (mis. page=999 → halaman terakhir) dan dikembalikan di `pagination['page']` agar UI & link konsisten.
- [ ] Keputusan `summarizeTransactions(array)`: cek pemakai; bila hanya halaman transaksi, hapus; bila dipakai test/ekspor, biarkan sementara (catat di Execution Log).
- [ ] Tambah docblock pada semua function baru/diubah.

**Dependencies:** tidak ada.

**Validation:**
- [ ] `podman exec -w "$PWD" lerd-php85-fpm php -l src/modules/transactions/transaction_repository.php` dan `php -l src/modules/transactions/transaction_service.php`.
- [ ] Uji cepat CLI/SQL: user dengan >10 transaksi → page 1 = 10 item, page 2 = sisanya; total & total_income/expense sama dengan tanpa pagination; filter kombinasi tetap konsisten.

**Completion Criteria:** Repository/service mengembalikan item per halaman + total + ringkasan seluruh filter dengan benar.

### Phase 2 — UI Transaksi & Navigasi Halaman

**Objective:** Halaman transaksi menampilkan maksimal 10 baris per halaman, ringkasan seluruh hasil filter, info rentang, dan kontrol pagination yang mempertahankan filter.

**Files:**
- MODIFY: `src/app/dashboard/transactions/index.php` (bila perlu `src/modules/transactions/transaction_actions.php` hanya untuk meneruskan param page bila dibutuhkan)
- CREATE / DELETE: tidak ada

**Tasks:**
- [ ] Halaman memanggil `getTransactionPageForUser($pdo, $userId, $filters, $_GET['page'] ?? '1')`; pakai `items`, `summary`, `pagination`.
- [ ] Kartu ringkasan memakai `summary` seluruh filter (count, total_income, total_expense); sesuaikan teks deskripsi kartu bila perlu (mis. "seluruh transaksi sesuai filter").
- [ ] Tabel merender item halaman aktif; nomor urut mulai `offset + 1`; `data-transaction-id` tetap id transaksi.
- [ ] Tambah teks status "Menampilkan X–Y dari N" (bila total 0 tampil "Menampilkan 0 dari 0").
- [ ] Tambah `<nav aria-label="Navigasi halaman transaksi">` dengan prev/next dan nomor halaman; link menyertakan filter aktif (`type`, `category_id`, `date_from`, `date_to`, `q`) + `page` memakai `http_build_query`; `aria-current="page"`; tombol nonaktif saat di batas.
- [ ] Pastikan form filter GET tidak membawa `page` lama (halaman kembali ke 1 saat filter diterapkan).
- [ ] Ekspor PDF (bila sudah ada) memakai filter tanpa `page` dan daftar penuh (bukan halaman aktif).
- [ ] Escaping `e()` pada semua output baru.

**Dependencies:** Phase 1.

**Validation:**
- [ ] `php -l src/app/dashboard/transactions/index.php`.
- [ ] Cek manual/curl: buat >10 transaksi → halaman 1 memuat 10 baris, teks "Menampilkan 1–10 dari N", kartu ringkasan = total semua; klik/tambah `?page=2` → sisa baris, teks sesuai; filter + page mempertahankan filter di link; `page=0`, `page=-1`, `page=abc`, `page=999` tidak error.
- [ ] Cek tidak ada SQL di `index.php`, semua output `e()`, CSRF form tetap.

**Completion Criteria:** Pagination tampil dan berfungsi di UI, filter dipertahankan, ringkasan konsisten dengan seluruh hasil filter.

### Phase 3 — E2E & Dokumentasi

**Objective:** Perilaku pagination terverifikasi otomatis dan terdokumentasi.

**Files:**
- MODIFY: `tests/e2e-transaksi.php`, `docs/FUNCTIONAL_REQUIRMENT.md`
- CREATE / DELETE: tidak ada

**Tasks:**
- [ ] Tambah skenario E2E di `tests/e2e-transaksi.php`: user test dengan ≥12 transaksi (via helper/insert test atau flow create) → GET halaman transaksi:
  - page 1 tampil maksimal 10 baris (`data-transaction-id` count = 10), teks "Menampilkan 1–10 dari 12", ringkasan count = 12 dan total nominal = seluruh 12.
  - page 2 tampil 2 baris, teks "Menampilkan 11–12 dari 12".
  - filter (mis. `type=pengeluaran` + `q`) dipertahankan pada link pagination dan jumlah hasil sesuai filter.
  - `page=0`, `page=abc`, `page=999` → 200 tanpa error, clamp ke halaman valid.
- [ ] Update `docs/FUNCTIONAL_REQUIRMENT.md` bila perlu (catatan pagination 10/halaman pada FR-10 atau FR terkait).
- [ ] Jalankan regression semua E2E terdampak (`e2e-transaksi`, `e2e-dasbor`, `e2e-analisis`, `e2e-target-tabungan`, `e2e-pengguna`).

**Dependencies:** Phase 1–2; app + DB berjalan.

**Validation:**
- [ ] `php -l tests/e2e-transaksi.php`.
- [ ] `php tests/e2e-transaksi.php http://hartaku.test` semua PASS.
- [ ] Regression E2E lain PASS.

**Completion Criteria:** Skenario pagination PASS dan tidak ada regresi.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/transactions/transaction_repository.php` | MODIFY | WHERE builder bersama, LIMIT/OFFSET, query agregat ringkasan | 1 |
| `src/modules/transactions/transaction_service.php` | MODIFY | Normalisasi page + service pagination (size 10) | 1 |
| `src/app/dashboard/transactions/index.php` | MODIFY | Render halaman, ringkasan seluruh filter, info rentang, navigasi | 2 |
| `tests/e2e-transaksi.php` | MODIFY | Skenario E2E pagination | 3 |
| `docs/FUNCTIONAL_REQUIRMENT.md` | MODIFY | Catatan pagination (bila perlu) | 3 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Query agregat & list memakai WHERE berbeda | Ringkasan tidak cocok dengan daftar | Satu WHERE builder dipakai kedua query; test filter kombinasi |
| `LIMIT`/`OFFSET` tidak bisa di-bind | SQL error | Bind `PDO::PARAM_INT` atau cast ke int sebelum interpolasi terkontrol (nilai dari normalisasi internal); uji di MariaDB 11.8 |
| `page` di luar rentang / non-numerik | Error/empty membingungkan | Normalisasi & clamp ke halaman valid; total 0 → page 1, tampil empty state |
| `page` terbawa saat filter baru diterapkan | Hasil filter terlihat kosong | Form filter GET tidak menyertakan input page; link reset tanpa page |
| Hapus transaksi terakhir di halaman terakhir | Halaman jadi kosong padahal ada data sebelumnya | Redirect mutasi ke URL bersih sudah reset page ke 1; atau clamp saat render (sudah ditangani total_pages) |
| Ekspor PDF ikut hanya 10 baris | PDF tidak lengkap | `getTransactionsForUser`/ekspor tetap memanggil `listTransactions` tanpa limit |
| Total halaman sangat banyak | UI link penuh | Tampilkan jendela nomor halaman di sekitar page aktif + first/last + elipsis (sederhana) |
| Filter LIKE wildcard | Hasil salah | Pertahankan escape LIKE existing di WHERE builder |
| Akses transaksi user lain | BR-01 | Semua query tetap `t.user_id = :user_id` |
| Tabel kosong | Count/sum query null | `COALESCE` + total_pages minimal 1, tampil empty state |

**Required Checks:**
- [ ] `php -l` semua file diubah
- [ ] Cek BOM
- [ ] E2E `tests/e2e-transaksi.php` PASS
- [ ] Regression E2E lain PASS
- [ ] Cek tidak ada SQL di `index.php`; semua output `e()`; CSRF form tetap
- [ ] Cek pagination + filter + ringkasan konsisten

## 8. Definition of Done

- [ ] Halaman transaksi maksimal 10 baris per halaman dengan navigasi lengkap.
- [ ] Filter dipertahankan di tautan pagination.
- [ ] Kartu ringkasan dan teks "Menampilkan X–Y dari N" mencerminkan seluruh hasil filter.
- [ ] Page invalid/out-of-range aman.
- [ ] E2E PASS, tidak ada regresi, dokumentasi sinkron.
- [ ] Tidak ada perubahan di luar scope.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | PENDING | - | - |
| 2 | PENDING | - | - |
| 3 | PENDING | - | - |

**Deviations:** -

## 10. Final Report

- **Summary:** -
- **Files Changed:** -
- **Validation:** -
- **Limitations:** -
- **Remaining Work:** -
- **Commit:** `feat(transactions): paginate transaction list to 10 rows per page`

## 11. Assumptions & Open Questions

- **A-01:** Ukuran halaman tetap 10 (maksimal 10); tidak ada pilihan ukuran halaman.
- **A-02:** Ringkasan ("Transaksi Ditampilkan", "Total Pemasukan", "Total Pengeluaran") mencerminkan seluruh hasil filter, bukan hanya halaman aktif; "Transaksi Ditampilkan" menampilkan total hasil filter.
- **A-03:** Teks rentang: "Menampilkan 1–10 dari N"; saat kosong "Menampilkan 0 dari 0".
- **A-04:** Filter dipertahankan di tautan pagination; redirect setelah mutasi tetap ke URL bersih (sesuai `docs/plans/plan-Transaksi.md`).
- **A-05:** Page di luar rentang di-clamp ke halaman terakhir yang valid (bukan empty state).
- **A-06:** Ekspor PDF memakai daftar penuh sesuai filter (tidak terpengaruh pagination).

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi | Script Test | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR-10 | Melihat daftar transaksi (terpaginasi 10/halaman) | `transaction_repository.php`, `transaction_service.php`, `transactions/index.php` | `tests/e2e-transaksi.php` | Positive: 12 transaksi → page 1 10 baris, page 2 2 baris. Edge: 0 transaksi, tepat 10, page invalid/berlebih. Negative: page negatif/teks. | Halaman 1 maksimal 10 baris; navigasi & rentang benar; page invalid aman; empty state normal. |
| FR-14/FR-15 | Filter & pencarian + pagination | file yang sama | `tests/e2e-transaksi.php` | Positive: filter tipe/kategori/tanggal/keyword lalu pindah halaman. Edge: filter tanpa hasil. | Hasil terfilter konsisten tiap halaman, filter terbawa di link, ringkasan sesuai seluruh hasil filter. |
