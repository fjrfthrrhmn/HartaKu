# Implementation Plan

**Task:** `Ekspor Catatan Halaman Data ke PDF (tanpa library eksternal)`
**Status:** `DRAFT`
**Created:** `2026-12-21`
**Updated:** `2026-12-21`

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca (`docs/ARCHITECTURE.md`, `docs/FUNCTIONAL_REQUIRMENT.md`, `docs/TEMPLATE.PLAN.md`, plan domain existing).
- [x] Arsitektur dan konvensi proyek diperiksa (PHP procedural, PDO, `src/app/**/index.php` UI, `src/modules/**/index.php` layer, helper `src/shared/`).
- [x] Codebase dan reusable patterns diperiksa.
- [x] Data contracts diperiksa (`database/schema.sql` untuk transaksi, kategori, anggaran, target tabungan, setoran).

**Findings:**
- Relevant files:
  - `src/shared/auth_guard.php` (`requireAuth`), `src/shared/view.php` (`e`), `src/shared/url.php` (`appUrl`), `src/shared/layout.php`.
  - Halaman data: `src/app/dashboard/index.php` (Dasbor, bulan berjalan), `src/app/dashboard/categories/index.php` (filter `type`), `src/app/dashboard/transactions/index.php` (filter `type`, `category_id`, `date_from`, `date_to`, `q`), `src/app/dashboard/budgets/index.php` (filter `month`, `year`), `src/app/dashboard/goals/index.php` (daftar target + ringkasan), `src/app/dashboard/analytics/index.php` (filter `month`, `year` via `handleAnalyticsPage`).
  - `src/app/dashboard/profile/index.php` dikecualikan (tidak ada ekspor).
- Current behavior: belum ada mekanisme unduh PDF; semua halaman hanya HTML.
- Dependencies: tidak ada library PDF/Composer. PHP core saja (`fopen('php://output')`/string stream, `iconv` atau fallback transliterasi bila ekstensi tidak tersedia).
- Limitations: tidak ada font TTF di repo; PDF harus memakai font core Type 1 (Helvetica, Helvetica-Bold) agar tidak perlu embed font.

## 2. Task Understanding

- **Problem:** Dosen meminta fitur ekspor catatan ke PDF; proyek melarang dependency/Composer sehingga dibutuhkan penulis PDF murni PHP.
- **Expected Outcome:** Setiap halaman data punya tombol "Ekspor PDF" yang mengunduh PDF berisi data halaman tersebut sesuai filter/periode aktif. Dasbor memakai bulan berjalan. Transaksi mengekspor seluruh baris yang cocok filter (bukan hanya halaman pagination saat ini). Ringkasan/total pada PDF konsisten dengan data yang diekspor.
- **Behavior Changes:** User login dapat klik tombol ekspor di 6 halaman data; server mengembalikan `Content-Type: application/pdf` + `Content-Disposition: attachment`; halaman HTML tidak berubah selain tambahan tombol.
- **Out of Scope:** Halaman Profil, ekspor CSV/Excel, template PDF kompleks/logo gambar, library PDF, perubahan skema DB, perubahan query/filter yang sudah ada selain yang diperlukan.

## 3. Technical Approach

- **Selected Approach:** Helper PDF murni PHP di `src/shared/pdf.php` yang menghasilkan dokumen PDF 1.4 minimal (halaman A4, font core Helvetica/Helvetica-Bold, teks rata kiri, tabel teks sederhana dengan lebar kolom tetap, header laporan, pemotongan baris panjang, multi-halaman otomatis, nomor halaman). Tiap `index.php` mendeteksi `$_GET['export'] === 'pdf'` **setelah** `requireAuth()` dan data dimuat, lalu memanggil `sendPdfDownload($filename, $lines)` dan `exit` sebelum output HTML apa pun.
- **Architecture:**
  - CREATE `src/shared/pdf.php`: fungsi render PDF murni (escape string PDF, encode teks UTF-8 ke Windows-1252/ASCII aman, bangun object stream, xref table, trailer) dan pengiriman header unduhan.
  - MODIFY 6 file `index.php`: require helper PDF, deteksi `?export=pdf`, susun baris laporan dari data yang sudah di-load, kirim unduhan, tambah tombol ekspor di header dengan parameter filter/periode aktif.
- **API helper (rancangan):**
  - `pdfEncodeText(string $text): string` — normalisasi UTF-8 (mis. `–`, `—`, `é`) ke Windows-1252 + escape `\`, `(`, `)`, `\r\n` → spasi.
  - `pdfBuildDocument(string $title, array $lines, ?string $subtitle = null): string` — `$lines` array string; baris dengan awalan penanda internal (mis. `["style" => "heading"|"bold"|"normal"|"gap", "text" => "..."]`) atau struktur sederhana; pagination otomatis (± 48 baris/body per halaman A4, margin 40pt), footer `HartaKu — halaman X dari Y`, metadata `/Title`.
  - `sendPdfDownload(string $filename, string $title, array $lines, ?string $subtitle = null): void` — kirim header `Content-Type: application/pdf`, `Content-Disposition: attachment; filename="..."`, `Content-Length`, `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`, echo body. Pemanggil wajib `exit`.
  - `formatRupiahPdf(float $amount): string` dan `formatPeriodLabelPdf(int $month, int $year): string` (opsional di helper) agar label konsisten lintas halaman.
  - Rencana format tabel: satu baris = gabungan kolom berlebar tetap (padding spasi) di font `Courier` atau dua font; lebih sederhana: `Courier` (monospace core) untuk baris tabel agar kolom sejajar tanpa pengukuran lebar glyph, `Helvetica` untuk judul/subjudul. Truncate sel ke lebar kolom.
- **Data Flow:** GET halaman (dengan query filter) → auth + data dimuat → bila `export=pdf`: bangun baris laporan (judul, nama user, periode/filter aktif, waktu cetak, ringkasan, tabel) → `sendPdfDownload()` → exit. Bila tidak: render HTML + tombol `Ekspor PDF` yang membawa query filter/periode yang sama ditambah `export=pdf`.
- **Isi per halaman:**
  - Dasbor (`src/app/dashboard/index.php`): periode bulan berjalan (`$overview['month']`, `$overview['year']`), ringkasan pemasukan/pengeluaran/tabungan, perbandingan bulan lalu, ringkasan anggaran bulan berjalan, daftar target tabungan.
  - Kategori (`categories/index.php`): filter tipe aktif, ringkasan jumlah per tipe, daftar kategori (nama, tipe, jumlah transaksi, jumlah anggaran, total bulan berjalan).
  - Transaksi (`transactions/index.php`): filter aktif (`type`, `category_id`, `date_from`, `date_to`, `q`), ringkasan seluruh hasil filter (jumlah, total pemasukan, total pengeluaran), **semua** transaksi sesuai filter (query tanpa LIMIT/OFFSET — koordinasi dengan plan pagination), kolom ID/tanggal/tipe/kategori/jumlah/catatan.
  - Anggaran (`budgets/index.php`): periode `month`/`year` aktif, daftar anggaran per kategori pengeluaran beserta batas, realisasi, sisa/status.
  - Target Tabungan (`goals/index.php`): ringkasan target, daftar target (nama, target, terkumpul, sisa, progres, status tercapai, tanggal target). Subhalaman riwayat setoran (`goals/savings/index.php`) di luar cakupan plan ini (bukan salah satu 6 halaman yang diminta).
  - Analisis (`analytics/index.php`): periode bulan/tahun terpilih, ringkasan pemasukan/pengeluaran/selisih, komposisi pengeluaran per kategori, peringkat pengeluaran per kategori, 5 pengeluaran terbesar, perbandingan dengan bulan sebelumnya.
- **Header laporan tiap PDF:** judul halaman, nama user (`$_SESSION['user_name']` atau dari DB user), periode/filter aktif (jika ada), waktu cetak (`date('d-m-Y H:i')`).
- **Database / API:** Tidak ada perubahan skema; memakai query/service existing. Transaksi memakai query daftar tanpa batas halaman (nama fungsi menyesuaikan hasil plan pagination).
- **UI / State:** Tombol `<a class="btn b-out">` di header setiap halaman data: `href` berisi `export=pdf` + parameter filter/periode aktif (kategori: `type`; transaksi: `type`, `category_id`, `date_from`, `date_to`, `q`; anggaran & analisis: `month`, `year`). Tidak ada state baru di session.
- **Security:** `requireAuth()` wajib sebelum ekspor; semua data di-scope `user_id` (query existing); PDF text di-escape (`\`, `(`, `)`) dan tidak pernah berisi HTML mentah; nama file dibentuk server-side (bukan dari input user); tidak ada CSRF untuk GET read-only; `filename` di header hanya karakter aman (`[a-z0-9-]`). Filter tetap via `normalize*` existing untuk mencegah nilai aneh / query invalid.

## 4. Scope & Constraints

**In Scope:**
- Penulis PDF minimal pure PHP di `src/shared/pdf.php` (core font Helvetica/Helvetica-Bold, multi-halaman, UTF-8 aman).
- Tombol + endpoint ekspor `?export=pdf` pada 6 halaman data (Dasbor, Kategori, Transaksi, Anggaran, Target Tabungan, Analisis).
- Isi PDF sesuai filter/periode aktif halaman; Dasbor bulan berjalan; Transaksi seluruh hasil filter.
- Tambahan E2E check ekspor PDF.

**Out of Scope:**
- Halaman Profil.
- Ekspor selain PDF; library composer/eksternal; embedding font TTF/gambar/logo.
- Perubahan logika filter, ringkasan, atau tampilan selain tombol ekspor.
- Subhalaman riwayat setoran target.

**Constraints:**
- PHP procedural, tanpa Composer/framework/autoloader/build step.
- Tanpa BOM/whitespace sebelum `<?php`; file PHP murni tanpa `?>`.
- Semua output HTML tetap lewat `e()`; tidak ada SQL di `index.php`.
- Unduhan PDF harus terjadi sebelum output HTML (tidak ada warning/whitespace yang merusak header).

## 5. Implementation Phases

### Phase 1 — Helper PDF Pure PHP

**Objective:** Tersedia helper yang bisa menghasilkan PDF valid dan mengirimkannya sebagai unduhan.

**Files:**
- CREATE: `src/shared/pdf.php`
- MODIFY: tidak ada
- DELETE: tidak ada

**Tasks:**
- [ ] Implementasi `pdfEncodeText()`: konversi UTF-8 ke Windows-1252 (cek `function_exists('iconv')`, fallback ganti karakter non-ASCII dengan `?`/huruf dasar), escape `\`, `(`, `)`.
- [ ] Implementasi `pdfBuildDocument()`: susun objek PDF 1.4 (Catalog, Pages, tiap Page, Font Helvetica & Helvetica-Bold & Courier, Content stream tiap halaman, Info Title), pagination otomatis, wrap/truncate baris, offset byte akurat untuk xref table.
- [ ] Implementasi `sendPdfDownload()`: header PDF + attachment + `Content-Length`; echo string; dokumen untuk pemanggil `exit`.
- [ ] Tambah docblock ringkas pada tiap function.
- [ ] Verifikasi output PDF valid dengan `pdfinfo`/`qpdf --check` atau pembaca PDF (bila tersedia di host) atau minimal `file` mendeteksi PDF dan header `%PDF-1.4` + `%%EOF`.

**Dependencies:** PHP core saja.

**Validation:**
- [ ] `podman exec -w "$PWD" lerd-php85-fpm php -l src/shared/pdf.php`
- [ ] Uji CLI: bangun PDF dengan >1 halaman (baris banyak) dan karakter Indonesia (`Rp`, `–`, `é`), cek `%PDF-1.4`, jumlah halaman, teks terbaca.
- [ ] Cek `grep -rl $'\xEF\xBB\xBF' --include='*.php' .` kosong.

**Completion Criteria:** Helper menghasilkan file PDF valid multi-halaman dan dapat diunduh dengan header benar.

### Phase 2 — Ekspor Halaman Data

**Objective:** Keenam halaman data punya tombol dan endpoint `?export=pdf` yang benar dan konsisten.

**Files:**
- MODIFY: `src/app/dashboard/index.php`, `src/app/dashboard/categories/index.php`, `src/app/dashboard/transactions/index.php`, `src/app/dashboard/budgets/index.php`, `src/app/dashboard/goals/index.php`, `src/app/dashboard/analytics/index.php`
- CREATE / DELETE: tidak ada

**Tasks:**
- [ ] Tiap halaman: `require_once __DIR__ . '/.../shared/pdf.php'`.
- [ ] Tiap halaman: setelah data dimuat dan sebelum `?>`/HTML, cek `($_GET['export'] ?? '') === 'pdf'`; susun baris laporan dari data existing (tanpa query baru selain yang sudah ada); panggil `sendPdfDownload('hartaku-<halaman>-YYYYMMDD.pdf', ...)` lalu `exit`.
- [ ] Transaksi: gunakan daftar transaksi **tanpa pagination** untuk seluruh hasil filter + ringkasan agregat seluruh filter (sesuai plan pagination; bila plan pagination belum diimplementasi, panggil `listTransactions()` yang sudah mengembalikan semua baris).
- [ ] Setiap halaman: tambah tombol `Ekspor PDF` di header dengan href `?export=pdf` + parameter filter/periode aktif (kategori: `type`; transaksi: filter aktif; anggaran & analisis: `month`, `year`).
- [ ] Pastikan `?export=pdf` tidak terganggu handler POST/aksi (hanya diproses pada GET; bila ada POST tetap diproses seperti biasa).
- [ ] Pastikan tidak ada output sebelum header (`startSession` sudah dipanggil, tidak ada echo/whitespace).

**Dependencies:** Phase 1.

**Validation:**
- [ ] `php -l` semua file diubah.
- [ ] Cek manual via curl dengan cookie session: GET `?export=pdf` tiap halaman → status 200, `Content-Type: application/pdf`, body diawali `%PDF-1.4`; tanpa login → redirect login.
- [ ] Cek filter (mis. transaksi `type=pengeluaran&q=...`, anggaran `month&year`) memengaruhi isi PDF.
- [ ] Cek halaman HTML biasa tetap menampilkan tombol ekspor dengan query sesuai filter.

**Completion Criteria:** Enam halaman menghasilkan PDF sesuai data/filter aktif; tombol tersedia di UI.

### Phase 3 — Validasi E2E & Dokumentasi FR

**Objective:** Perilaku ekspor terverifikasi otomatis dan tercatat di FR.

**Files:**
- MODIFY: `tests/e2e-transaksi.php` (atau file E2E baru bila lebih rapi: `tests/e2e-export-pdf.php`), `docs/FUNCTIONAL_REQUIRMENT.md`
- CREATE (opsional): `tests/e2e-export-pdf.php`

**Tasks:**
- [ ] Tambah E2E: login → GET `?export=pdf` di 6 halaman → assert status 200, header `Content-Type: application/pdf`, body mulai `%PDF-`, nama file di `Content-Disposition`.
- [ ] Tambah E2E: tanpa login GET `?export=pdf` → redirect ke login/output bukan PDF.
- [ ] Tambah E2E: filter transaksi mengubah isi PDF (mis. teks kategori/transaksi terfilter muncul, yang tidak cocok tidak muncul).
- [ ] Tambah E2E: tombol ekspor muncul di HTML 6 halaman; Profil tidak punya tombol ekspor.
- [ ] Update `docs/FUNCTIONAL_REQUIRMENT.md`: tambah FR baru (ID berikutnya yang tersedia) "Ekspor Catatan ke PDF" domain Pengguna/Dasbor dan catat 6 halaman data.
- [ ] Jalankan E2E semua domain terdampak (`e2e-transaksi`, `e2e-dasbor`, `e2e-kategori`, `e2e-anggaran`, `e2e-target-tabungan`, `e2e-analisis`, `e2e-pengguna`).

**Dependencies:** Phase 1–2; app + DB berjalan.

**Validation:**
- [ ] `php -l` script test.
- [ ] `php tests/e2e-export-pdf.php http://hartaku.test` (atau skrip terkait) semua PASS.
- [ ] Regression seluruh E2E existing PASS.

**Completion Criteria:** Ekspor PDF lolos E2E dan terdokumentasi.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/shared/pdf.php` | CREATE | Penulis PDF murni PHP + helper kirim unduhan | 1 |
| `src/app/dashboard/index.php` | MODIFY | Ekspor PDF Dasbor (bulan berjalan) + tombol | 2 |
| `src/app/dashboard/categories/index.php` | MODIFY | Ekspor PDF Kategori (filter tipe) + tombol | 2 |
| `src/app/dashboard/transactions/index.php` | MODIFY | Ekspor PDF Transaksi (filter aktif, semua baris) + tombol | 2 |
| `src/app/dashboard/budgets/index.php` | MODIFY | Ekspor PDF Anggaran (month/year) + tombol | 2 |
| `src/app/dashboard/goals/index.php` | MODIFY | Ekspor PDF Target Tabungan + tombol | 2 |
| `src/app/dashboard/analytics/index.php` | MODIFY | Ekspor PDF Analisis (month/year) + tombol | 2 |
| `tests/e2e-export-pdf.php` | CREATE | E2E ekspor PDF 6 halaman + auth + filter | 3 |
| `docs/FUNCTIONAL_REQUIRMENT.md` | MODIFY | Tambah FR ekspor PDF | 3 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Whitespace/BOM sebelum header PDF | Header gagal, file korup | Cek BOM; tidak ada output sebelum `sendPdfDownload`; helper di-require di awal; file PHP murni tanpa `?>` |
| Offset xref salah | PDF tidak bisa dibuka | Hitung panjang byte tiap object secara presisi (`strlen`), uji dengan pembaca PDF |
| Karakter non-ASCII (Rp, tanda baca) rusak di font core | Teks acak | Encode ke Windows-1252 + escape; uji teks Indonesia |
| Baris sangat panjang (catatan) | Teks keluar halaman | Truncate/wrap per lebar kolom berdasarkan jumlah karakter font monospace |
| Halaman tanpa data | PDF kosong/error | Tetap buat PDF dengan pesan "Belum ada data." |
| Filter invalid di URL | Data salah/error | Lewati normalisasi filter existing; nilai invalid sudah ditangani service |
| `?export=pdf` pada request POST | Perilaku form terganggu | Hanya proses ekspor pada `$_SERVER['REQUEST_METHOD'] === 'GET'` dan setelah action handler tidak redirect |
| Akses tanpa login | Kebocoran data | `requireAuth()` dijalankan sebelum ekspor |
| Data user lain | Pelanggaran BR-01 | Semua query existing scoped `user_id` |
| Ekspor transaksi ikut terpotong pagination | PDF tidak lengkap | Ekspor memakai query daftar tanpa LIMIT/OFFSET |

**Required Checks:**
- [ ] `php -l` semua file PHP diubah/dibuat
- [ ] Cek BOM
- [ ] Uji header & isi PDF tiap halaman (curl/manual + E2E)
- [ ] E2E existing PASS
- [ ] Security: auth guard, scope user_id, no SQL in `index.php`, no raw HTML in PDF

## 8. Definition of Done

- [ ] Phase 1–3 selesai sesuai scope.
- [ ] Tombol ekspor ada di 6 halaman data; Profil tidak berubah.
- [ ] PDF valid, multi-halaman, memuat data sesuai filter/periode halaman.
- [ ] Tidak ada dependency/library baru.
- [ ] E2E lolos dan dokumentasi FR diperbarui.
- [ ] Arsitektur dan konvensi proyek dipertahankan.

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
- **Commit:** `feat(export): add PDF export for data pages`

## 11. Assumptions & Open Questions

- **A-01:** PDF memakai font core Type 1 (`Helvetica`, `Helvetica-Bold`, `Courier`) sehingga tidak perlu embed font.
- **A-02:** Ukuran halaman A4 portrait, margin ~40pt; pagination otomatis berdasarkan jumlah baris.
- **A-03:** "Ekspor Catatan" = ekspor data halaman yang sedang ditampilkan (bukan fitur catatan baru).
- **A-04:** Filter/periode dipertahankan pada tombol dan endpoint; Dasbor bulan berjalan; Transaksi seluruh hasil filter (semua halaman).
- **A-05:** Nama file `hartaku-<slug>-<YYYYMMDD>.pdf` dibentuk server-side.
- **A-06:** Subhalaman riwayat setoran (`goals/savings/index.php`) tidak termasuk 6 halaman yang diminta.
- **Q-01:** Apakah PDF perlu kop/logo? Default: teks judul + garis, tanpa gambar (menghindari embed gambar).

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi | Script Test | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR baru (Ekspor PDF) | Unduh catatan halaman data sebagai PDF | `src/shared/pdf.php`, 6 `index.php` | `tests/e2e-export-pdf.php` | Positive: GET `?export=pdf` 6 halaman dengan filter/periode valid. Negative: tanpa login. Edge: data kosong, catatan panjang, karakter non-ASCII. | Status 200, header PDF + attachment; isi sesuai filter/periode; tanpa login redirect; data kosong tetap PDF valid; teks aman. |
| FR-10/14/15 | Ekspor daftar transaksi terfilter | `transactions/index.php` | `tests/e2e-export-pdf.php` | Positive: filter tipe/kategori/tanggal/keyword lalu ekspor. Edge: hasil > 1 halaman. | PDF memuat semua transaksi sesuai filter dan ringkasan konsisten. |
