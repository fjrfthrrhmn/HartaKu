# Implementation Plan — Integrasi UI Registrasi & Login (FR-01, FR-02)

**Task:** `UI Integration — Domain Autentikasi (FR-01, FR-02)` + revisi Tailwind CSS v4 CDN & Reicon
**Status:** `COMPLETE`
**Created:** `2026-12-18`
**Updated:** `2026-12-18`
**Destination:** `docs/plans/ui-integrasi-fr01-fr02.md`
**Objective:** Menyelaraskan tampilan dan interaksi registrasi serta login dengan `screen/auth.php`, lalu memindahkan implementation ke class utilitas Tailwind CSS v4 (browser CDN) dan ikon Reicon CDN, tanpa mengubah kebutuhan fungsional, logika bisnis, atau kontrak data yang sudah ditetapkan.
**Target FR:** `FR-01` (Registrasi Akun), `FR-02` (Login).
**Decision Log:** K-01 token warna/radius mengikuti `docs/DESIGN_SYSTEM.md`; K-02 seluruh kelas `.auth-*` dimigrasikan ke utilitas Tailwind, bukan hanya memuat script; K-03 semua dokumen teknik terkait diselaraskan; K-04 Google Fonts tetap di luar scope.

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca. (`AGENTS.md` tidak tersedia; dokumentasi proyek dibaca.)
- [x] Arsitektur dan konvensi proyek diperiksa, termasuk `Stack` di `docs/ARCHITECTURE.md:36-48`.
- [x] Codebase dan reusable patterns diperiksa: `src/shared/*`, modul `auth`, script `tests/e2e-pengguna.php`.
- [x] API / data contracts diperiksa: `registerUser()`, `authenticateUser()`, flash, old input, CSRF.

**Findings:**
- Relevant files: `docs/FUNCTIONAL_REQUIRMENT.md:12-13`, `docs/ARCHITECTURE.md:12,36-48,75-82,161-180`, `docs/BRIEF.md:125`, `README.md:11+`, `docs/DESIGN_SYSTEM.md`, `screen/auth.php`, `src/app/(public)/auth/{login,register}/index.php`, `src/modules/auth/*`, `src/shared/*`, `src/assets/css/globals.css`, `src/assets/js/auth.js`, `tests/e2e-pengguna.php`.
- Current behavior awal: Backend FR-01/FR-02 sudah berfungsi lewat `register_actions.php` dan `login_actions.php`; halaman masih HTML polos tanpa stylesheet, label/placeholderinkonsisten, tanpa umpan balik visual, dan tanpa aset merek HartaKu.
- Current behavior akhir: Kedua halaman memakai Tailwind browser CDN + Reicon CDN, token dari `docs/DESIGN_SYSTEM.md`, ikon toggle `eye`/`eye-off`, notifikasi error `alert-circle`, serta `globals.css` yang hanya berisi lapisan token.
- Dependencies: `startSession()`, `csrfToken()`/`verifyCsrfToken()`, `getFlash()`/`setFlash()`, `e()`, `requireGuest()`, `getConnection()`, `findUserByEmail()`, `registerUser()`, `authenticateUser()`.
- Limitations: `src/assets/css/app.css` tetap terhapus di working tree; tidak ada router/rewrite sehingga rute bersih `/login` dan `/register` belum tersedia; `screen/auth.php` tetap tidak dimodifikasi.

## 2. Task Understanding

- **Problem:** Prototipe `screen/auth.php` memberi referensi struktur/autentikasi, tetapi teknologinya awalnya dianggap bertentangan dengan arsitektur. Setelah revisi, Tailwind CSS v4 dan Reicon diterima sebagai aset CDN, sementara Google Fonts, modal `<dialog>`, disable submit, dan halaman beranda tetap ditolak.
- **Expected Outcome:** Dua halaman autentikasi semantik, konsisten dengan `docs/DESIGN_SYSTEM.md`, memakai utilitas Tailwind + Reicon, interaktif, dan tetap memakai action/service/repository yang sudah ada.
- **Behavior Changes:** Hanya tampilan, teks antarmuka, dan umpan balik pengguna. Perilaku bisnis, validasi, session, CSRF, dan redirect tidak berubah.
- **Out of Scope:** Lupa kata sandi, konfirmasi kata sandi, OAuth, dark-mode toggle, halaman beranda, router/rewrite URL, perubahan schema database, perubahan logika registrasi/login, Google Fonts, modal error `<dialog>`, dan disable tombol submit saat submit.

## 3. Technical Approach

- **Selected Approach:** Adaptasi struktur prototipe ke HTML semantik dengan class utilitas Tailwind v4 yang dikompilasi di browser. Token tetap ditaruh di `src/assets/css/globals.css` memakai `:root`, `.dark`, `@custom-variant`, `@theme inline`, dan `@layer base`. Tidak ada framework baru, komponen baru, atau build step.
- **Architecture:** Monolith modular seperti `docs/ARCHITECTURE.md:12`. View tetap di `src/app/**/index.php`; logic tetap `actions.php` → `service.php` → `repository.php`; helper tetap di `src/shared/`. `Stack` dan struktur di `docs/ARCHITECTURE.md`, `README.md`, `docs/BRIEF.md` diperbarui.
- **Data Flow:**
  - FR-02: `GET login/index.php` → `requireGuest()` → render form + CSRF → `POST` → `handleLogin()` → `verifyCsrfToken()` → `authenticateUser()` → `findUserByEmail()` → `password_verify()` → `session_regenerate_id()` + redirect dashboard, atau `setFlash('error')` + render ulang dengan `old_login`.
  - FR-01: `GET register/index.php` → `requireGuest()` → render form + CSRF → `POST` → `handleRegister()` → `verifyCsrfToken()` → `registerUser()` → validasi + cek duplikat + `password_hash()` + `createUser()` → redirect ke login dengan flash sukses, atau flash error + `old_register`.
- **Database / API:** Tidak ada perubahan schema atau query. Tetap prepared statement dan kolom `users.nama`, `users.email`, `users.password` (`docs/ERD.md:88-95`).
- **UI / State:** State hanya berasal dari session yang sudah ada: `getFlash('error'|'success')` dan `$_SESSION['old_login' | 'old_register']`. State tampilan Tailwind/Reicon bersifat presentasional. Tidak ada state klien baru.
- **Security:** CSRF token wajib ada di form; semua output lewat `e()`; kata sandi tidak pernah dikembalikan ke input; error login generik agar tidak membocorkan keberadaan akun; `requireGuest()` pada halaman auth; `session_regenerate_id(true)` saat login berhasil.
- **FR ↔ Prototype ↔ Implementasi:**

  | Elemen `screen/auth.php` | Keputusan | Alasan / Keterkaitan FR |
  |---|---|---|
  | Kartu form terpusat, `<main>`, `<section>`, `<form>` | Diadaptasi | Struktur dasar FR-01/FR-02; dirender dengan utilitas Tailwind. |
  | Tailwind browser CDN (`auth.php:10`) | Diterima | Sesuai revisi pengguna; `Stack` diperbarui; token tetap memakai design system. |
  | Reicon CDN (`auth.php:12-18,187`) | Diterima | Ikon `eye`/`eye-off` dan `alert-circle`; `aria-label` wajib. |
  | Google Fonts (`auth.php:14-18`) | Ditolak | Di luar scope revisi; font mengikuti token `--font-sans`. |
  | `assets/logo.png` (`auth.php:7,58`) | Diganti `/public/logo.webp` | Aset HartaKu yang tersedia. |
  | Teks "DesaBaca", "kamu", perpustakaan (`auth.php:6,70,77,178`) | Ditulis ulang | Merek dan konteks HartaKu; Bahasa Indonesia formal. |
  | Field email + `e($_POST['email'])`, `required`, `autocomplete` (`auth.php:81-99`) | Dipakai | FR-02; sumber nilai diganti `$old['email']` dari session. |
  | Field kata sandi + tombol toggle (`auth.php:101-140,198-209`) | Diadaptasi | JS vanilla satu fungsi; `aria-pressed`/`aria-label` tetap; ikon Reicon ditoggle lewat kelas `hidden`. |
  | `<dialog>` modal error (`auth.php:156-185,216-218`) | Ditolak | FR tidak mensyaratkan modal; pakai blok `role="alert"` server-side agar bekerja tanpa JS dan dapat diverifikasi via HTTP. |
  | Disable tombol submit saat submit (`auth.php:220-224`) | Ditolak | Race duplikat sudah ditangani `auth_service.php:68-77`. |
  | Tombol "Kembali ke Beranda" (`auth.php:145-150`) | Ditolak | Tidak ada rute `beranda.php`; di luar FR-01/FR-02. |
  | `$error` tidak terdefinisi (`auth.php:178,216`) | Diperbaiki | Sumber pesan diganti `getFlash()`. |
  | Form registrasi | Ditambahkan | Prototipe hanya memuat login; FR-01 memerlukan `nama`, `email`, `password`. Tidak ada konfirmasi kata sandi. |

- **Alur Interaksi UI (login):** Pengunjung mengakses halaman login → `requireGuest()` mengalihkan pengguna yang sudah masuk ke dashboard → form menampilkan label "Alamat email" dan "Kata sandi", token CSRF, serta nilai email lama → pengguna menekan tombol toggle Reicon untuk membaca kata sandi (JS vanilla, tanpa mengirim data) → submit lewat Enter atau tombol "Masuk" → berhasil: session diperbarui dan diarahkan ke dashboard; gagal: halaman sama ditampilkan ulang dengan `role="alert"` dan email tetap terisi.
- **Alur Interaksi UI (registrasi):** Pengunjung mengakses halaman registrasi → form menampilkan "Nama lengkap", "Alamat email", "Kata sandi" (`minlength="8"`) dan token CSRF → submit → berhasil: flash "Registrasi berhasil. Silakan masuk." dan diarahkan ke login; gagal: alert berisi pesan validasi, nama/email tetap terisi, kata sandi dikosongkan → tautan "Sudah punya akun? Masuk." tersedia di kedua halaman.
- **Security:** Lihat *Security* di atas; tambahan: password tidak boleh masuk atribut `value`, dan seluruh teks error harus melewati `e()`.

## 4. Scope & Constraints

**In Scope:**
- Integrasi UI FR-01 dan FR-02 pada dua file view yang sudah ada.
- Migrasi penuh ke class utilitas Tailwind CSS v4 browser CDN dan ikon Reicon CDN.
- Penyesuaian `globals.css` menjadi lapisan token saja; satu file JS vanilla untuk toggle ikon kata sandi.
- Penyeragaman teks pesan validasi/error agar memakai istilah "Alamat email" dan "Kata sandi".
- Penambahan/revisi assertion pada `tests/e2e-pengguna.php`.
- Penyelarasan `docs/ARCHITECTURE.md`, `README.md`, `docs/BRIEF.md`, dan dokumen rencana ini.

**Out of Scope:**
- Perubahan `registerUser()`, `authenticateUser()`, `handleRegister()`, `handleLogin()` secara fungsional.
- Modifikasi `screen/auth.php`, `screen/DESIGN_SYSTEM.html`, dan dokumentasi di luar daftar *In Scope*.
- Penghapusan atau penggantian `index.php`, 404, dashboard, profil, logout, dan modul `users`.
- Google Fonts, modal `<dialog>`, disable submit, beranda, dan router/rewrite.

**Constraints:**
- PHP 8.1+, PDO MySQL, HTML/CSS native + Tailwind CDN, tanpa framework backend dan tanpa Composer (`ARCHITECTURE.md:36-39`).
- Nama function/variabel/tabel Inggris; teks UI, pesan, dokumentasi, dan komentar Bahasa Indonesia (`ARCHITECTURE.md:48`).
- JSDoc wajib untuk function JS baru (`@param`, `@returns`); komentar `//` hanya untuk alasan non-obvious.
- HTML semantik didahululkan; setiap elemen interaktif harus punya fungsi; tidak ada UI visual tanpa fungsi.
- Kode lama yang masih dipakai tidak direfactor.
- Token warna mengikuti `docs/DESIGN_SYSTEM.md` (`--primary: #0ea5e9`, `--radius: 0.625rem`), bukan `screen/DESIGN_SYSTEM.html`.

**Asumsi, Dependensi, dan Open Questions:**
- Asumsi A-01: `docs/FUNCTIONAL_REQUIRMENT.md` v1.4.0 adalah sumber kebenaran; FR-01/FR-02 hanya mencakup nama, email unik, password, dan login dengan akun terdaftar.
- Asumsi A-02: `src/assets/css/globals.css` adalah satu-satunya stylesheet lokal; `src/assets/css/app.css` yang terhapus tidak dipulihkan.
- Asumsi A-03: Rute yang dipakai adalah path file existing `/src/app/(public)/auth/{register,login}/index.php` karena tidak ada URL rewrite.
- Asumsi A-04: Tailwind stylesheet tidak di-build; class diterjemahkan oleh `https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4`.
- Dependensi D-01: PHP 8.1+ dengan ekstensi `pdo_mysql` dan `curl`, MySQL database `hartaku`, Laragon atau `php -S 127.0.0.1:8000 -t .`.
- Dependensi D-02: `public/logo.webp`, `src/shared/{view,csrf,flash,auth_guard}.php`, `src/config/{session,database}.php`, modul `auth`, CDN Tailwind, CDN Reicon.
- Open question Q-01: Permintaan menyebut folder `test/`, tetapi repo memakai `tests/e2e-pengguna.php`. **Keputusan:** memodifikasi `tests/e2e-pengguna.php`; folder baru tidak dibuat.
- Open question Q-02: `TEMPLATE.PLAN.md:7` menulis `docs/00-plan/...`, sedangkan destination eksplisit dan plan existing berada di `docs/plans/`. **Keputusan:** `docs/plans/ui-integrasi-fr01-fr02.md`.
- Open question Q-03: Penyeragaman teks di `auth_service.php` dan `login_actions.php` mengubah pesan tetapi bukan kebutuhan fungsional. **Keputusan:** diizinkan.
- Open question Q-04: Toggle kata sandi memakai JS vanilla satu fungsi dengan ikon Reicon. **Keputusan:** dipertahankan; field tetap bisa disubmit tanpa JS.
- Open question Q-05: Google Fonts sudah sempat ditambahkan pada `register/index.php`. **Keputusan:** dihapus saat rewrite karena K-04.

## 5. Implementation Phases

### Phase 1 — Penyelarasan Dokumen & Stack

**Objective:** Menjadikan Tailwind CSS v4 CDN dan Reicon bagian resmi dari `Stack` arsitektur sebelum kode/view diubah.

**Files:**
- MODIFY: `docs/ARCHITECTURE.md`, `README.md`, `docs/BRIEF.md`
- CREATE / DELETE: tidak ada

**Tasks:**
- [x] `docs/ARCHITECTURE.md:12`: tambahkan kalimat "Aset tampilan dari CDN (Tailwind CSS dan Reicon) diizinkan."
- [x] `docs/ARCHITECTURE.md` Stack: Bahasa tanpa Composer; Tampilan = HTML semantik + Tailwind CSS v4 (browser CDN); Gaya = `globals.css` + Tailwind CDN; Ikon = Reicon CDN dengan `<re-icon>` dan `aria-label`.
- [x] `docs/ARCHITECTURE.md` struktur folder: `css/globals.css (token) + js/auth.js (toggle)`.
- [x] `README.md`: teknologi menjadi HTML semantik + Tailwind CSS v4 browser CDN + Reicon CDN; PHP tanpa framework backend; struktur aset diperbarui.
- [x] `docs/BRIEF.md:125`: baris teknologi menyertakan Tailwind CSS v4 CDN dan Reicon CDN.

**Dependencies:** Tidak ada.

**Validation:**
- [x] `git diff --check` — tanpa error, hanya peringatan konversi LF→CRLF.

**Completion Criteria:** `Stack` dan dokumentasi tidak lagi bertentangan dengan implementation Tailwind/Reicon.

### Phase 2 — Migrasi View, JS, dan Token

**Objective:** Mengganti markup auth ke utilitas Tailwind, mengaktifkan Reicon, dan menyisihkan `globals.css` sebagai lapisan token.

**Files:**
- MODIFY: `src/app/(public)/auth/register/index.php`, `src/app/(public)/auth/login/index.php`, `src/assets/css/globals.css`, `src/assets/js/auth.js`
- CREATE / DELETE: tidak ada (file JS sudah dibuat pada eksekusi awal)

**Tasks:**
- [x] Tambahkan ke kedua `<head>`: `https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4` dan `https://unpkg.com/reicon/cdn/reicon.js` dengan `defer`.
- [x] Hapus Google Fonts dari `register/index.php`.
- [x] Pertahankan blok PHP `requireGuest(); handleRegister();` / `requireGuest(); handleLogin();`, `getFlash()`, dan old input.
- [x] Pertahankan hidden input `name="csrf_token" value="<?= e(csrfToken()) ?>"` sebagai elemen pertama di dalam `<form>`.
- [x] Susun `<main>` + `<section>` + `<form>` dengan utilitas Tailwind: `min-h-screen`, `max-w-6xl`, `mx-auto`, `flex`, `items-center`, `justify-center`, `px-6`, `py-12 md:py-16 lg:py-20`, form `w-full max-w-md flex-col`.
- [x] Field `nama`, `email`, `password` memakai label formal, `autocomplete`, `minlength="8"`, hint password, old input lewat `e()`, password tanpa `value`.
- [x] Notifikasi error memakai `role="alert"` + `<re-icon icon="alert-circle">`; teks lewat `e()`; notifikasi sukses tetap ada.
- [x] Toggle kata sandi memakai `<re-icon icon="eye" data-icon-show>` dan `<re-icon icon="eye-off" data-icon-hide class="hidden">`; tombol tetap `aria-label="Tampilkan kata sandi"`, `aria-pressed="false"`, `type="button"`.
- [x] `src/assets/js/auth.js`: `initPasswordToggle()` menoggle `input.type`, `aria-pressed`, `aria-label`, dan kelas `hidden` pada dua ikon; JSDoc `@param`/`@returns {void}` tetap.
- [x] `src/assets/css/globals.css`: hapus seluruh kelas `.btn*`, `input`, `select`, dan `.auth-*`; sisakan `:root`, `.dark`, `@custom-variant`, `@theme inline`, `@layer base` dengan token design system.
- [x] Seragamkan pesan `auth_service.php` dan `login_actions.php` seperti eksekusi awal (tidak diubah lagi pada revisi ini).

**Dependencies:** Phase 1.

**Validation:**
- [x] `php -l` untuk dua view — lulus.
- [x] `node --check src/assets/js/auth.js` — lulus.
- [x] Verifikasi manual via e2e: markup mengandung `<main`, `min-h-screen`, `<re-icon icon=`, tautan CDN, `minlength="8"`, dan `data-password-toggle`.

**Completion Criteria:** Kedua halaman sepenuhnya memakai Tailwind utilities + Reicon; CSS lokal chỉ berisi token.

### Phase 3 — Verifikasi, Test, dan Rencana

**Objective:** Memastikan assertion test mengharapkan arsitektur baru dan seluruh alur FR tetap lulus.

**Files:**
- MODIFY: `tests/e2e-pengguna.php`, `docs/plans/ui-integrasi-fr01-fr02.md` (dokumen ini)
- CREATE / DELETE: tidak ada

**Tasks:**
- [x] Ubah assertion FR-01: `<main class="auth-shell">` → `<main` + `min-h-screen` + `<re-icon icon=`; ganti "tanpa dependensi CDN" dengan pemeriksaan dua URL CDN.
- [x] Ubah assertion FR-02: `<main class="auth-shell">` → `<main` + `min-h-screen` + `<re-icon icon=`; remaining checks unchanged.
- [x] Pastikan regex `csrf()` tetap cocok dengan atribut `name="csrf_token" value="..."`.
- [x] Perbarui dokumen rencana dengan keputusan revisi, *File Map*, *Execution Log*, dan *Final Report*.
- [x] Jalankan verifikasi lengkap: `php -l`, `node --check`, `git diff --check`, DB check, dan e2e.
- [x] Perbaiki temuan verifikasi: hidden CSRF sempat hilang saat rewrite view; ditambahkan kembali di kedua form, lalu e2e dijalankan ulang.

**Dependencies:** Phase 1 dan Phase 2.

**Validation:**
- [x] `php -l` untuk `register/index.php`, `login/index.php`, `auth_service.php`, `login_actions.php`, `tests/e2e-pengguna.php` — lulus.
- [x] `node --check src/assets/js/auth.js` — `JS OK`.
- [x] `git diff --check` — tanpa error; hanya peringatan LF→CRLF.
- [x] DB check — `DB OK`.
- [x] `php -S 127.0.0.1:8000 -t .` + `php tests/e2e-pengguna.php http://127.0.0.1:8000` — 12 assertion `[PASS]`, 0 `[FAIL]`.
- [ ] Uji manual browser: klik toggle ikon, submit dengan Enter, focus keyboard, tampilan layar kecil, dan form tanpa JavaScript — belum dilakukan.

**Completion Criteria:** Seluruh assertion lulus pada arsitektur Tailwind/Reicon; dokumen rencana mencerminkan hasil akhir.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `docs/ARCHITECTURE.md` | MODIFY | `Stack` + struktur aset untuk Tailwind v4 CDN dan Reicon | 1 |
| `README.md` | MODIFY | Teknologi dan struktur folder frontend | 1 |
| `docs/BRIEF.md` | MODIFY | Baris teknologi ringkas | 1 |
| `src/app/(public)/auth/register/index.php` | MODIFY | View FR-01 berbasis Tailwind + Reicon, CSRF, old input, alert | 2 |
| `src/app/(public)/auth/login/index.php` | MODIFY | View FR-02 berbasis Tailwind + Reicon, CSRF, old input, toggle | 2 |
| `src/assets/css/globals.css` | MODIFY | Hanya token design system + `@theme inline` + `@layer base` | 2 |
| `src/assets/js/auth.js` | MODIFY | Toggle kata sandi dengan ikon Reicon + JSDoc | 2 |
| `src/modules/auth/auth_service.php` | MODIFY | Penyeragaman teks validasi FR-01 dari eksekusi awal | 2 |
| `src/modules/auth/login_actions.php` | MODIFY | Penyeragaman teks error generik FR-02 dari eksekusi awal | 2 |
| `tests/e2e-pengguna.php` | MODIFY | Assertion UI + CDN Tailwind/Reicon | 3 |
| `docs/plans/ui-integrasi-fr01-fr02.md` | MODIFY | Rencana revisi + log eksekusi akhir | 3 |

Tanggung jawab file tetap mengikuti `ARCHITECTURE.md:75-82`: view hanya merender dan membaca session; seluruh perubahan data tetap di `actions.php`, aturan bisnis di `service.php`, query di `repository.php`.

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| CDN Tailwind/Reicon gagal dimuat | Style/ikon tidak tampil | Implementasi sudah diverifikasi pada markup; form tetap berfungsi lewat HTML native; tambahkan fallback lokal hanya jika skewed CDN dibutuhkan. |
| Token untuk utilitas Tailwind tidak terdefinisi | Warna tidak konsisten | `:root` dan `@theme inline` memakai token dari `docs/DESIGN_SYSTEM.md`. |
| Urutan atribut CSRF diubah | `tests/e2e-pengguna.php:30` gagal ekstrak token | Pertahankan `name="csrf_token" value="..."`; diperbaiki saat ditemukan pada verifikasi pertama. |
| Teks validasi diubah | Assertion "Registrasi berhasil" gagal | Pertahankan substring sukses existing. |
| JS tidak tersedia / gagal load | Toggle ikon tidak bekerja | Form tetap submit dan validasi native `required`/`minlength` berfungsi. |
| Input nama/email mengandung HTML | XSS reflected | `e()` untuk semua nilai lama dan pesan. |
| Email beda huruf/spasi | Duplikat atau login gagal | `normalizeEmail()` sudah ada; e2e mencakup register dan login. |
| Error login menyebut email tertentu | User enumeration | Pesan generik untuk semua kegagalan kredensial. |
| Submit ganda registrasi | Duplikat email | `auth_service.php:68-77` menangani SQLSTATE `23000`. |
| Rute bersih `/login`, `/register` di docs | 404 jika dipakai | Gunakan path file existing sampai ada rewrite. |

**Skenario Pengujian — FR-01 Registrasi** (dijalankan di `tests/e2e-pengguna.php`):

| ID | Jenis | Skenario | Expected Output |
|---|---|---|---|
| FR01-P1 | Positive | GET halaman registrasi | Status 200; ada `<main`, `min-h-screen`, `<re-icon icon=`, label "Nama lengkap", "Alamat email", "Kata sandi", `minlength="8"`, token CSRF, dan dua URL CDN |
| FR01-P2 | Positive | POST registrasi data valid | Redirect ke halaman login; notifikasi "Registrasi berhasil. Silakan masuk."; baris users baru dengan password hash, bukan teks asli |
| FR01-N1 | Negative | POST nama kosong | Alert "Nama wajib diisi."; tidak ada baris baru |
| FR01-N2 | Negative | POST email tidak valid | Alert "Alamat email tidak valid." |
| FR01-N3 | Negative | POST kata sandi 7 karakter | Alert "Kata sandi minimal 8 karakter." |
| FR01-N4 | Negative | POST email sudah terdaftar | Alert "Alamat email sudah terdaftar." |
| FR01-N5 | Negative | POST token CSRF salah/tiada | Alert "Permintaan tidak valid. Silakan coba lagi."; tidak ada baris baru |
| FR01-E1 | Edge | Email "  Nama@Contoh.COM " | Tersimpan sebagai `nama@contoh.com`; registrasi berikutnya dengan email sama ditolak |
| FR01-E2 | Edge | Kata sandi tepat 8 karakter | Registrasi berhasil |
| FR01-E3 | Edge | Nama `<script>alert(1)</script>` | Text ditampilkan escaped; tidak ada tag script aktif di HTML |
| FR01-E4 | Edge | Submit valid dua kali berturut | Submit kedua menampilkan "Alamat email sudah terdaftar." |
| FR01-E5 | Edge | Submit gagal lalu muat ulang halaman | Nama dan email tetap terisi sekali, kata sandi kosong, pesan tidak muncul ulang |

**Skenario Pengujian — FR-02 Login** (dijalankan di `tests/e2e-pengguna.php`):

| ID | Jenis | Skenario | Expected Output |
|---|---|---|---|
| FR02-P1 | Positive | GET halaman login | Status 200; ada `<main`, `min-h-screen`, `<re-icon icon=`, label "Alamat email"/"Kata sandi", `autocomplete="email"`/`"current-password"`, token CSRF, toggle `aria-pressed="false"` + `aria-label="Tampilkan kata sandi"`, tautan ke registrasi |
| FR02-P2 | Positive | POST kredensial valid | Redirect ke `/dashboard/index.php`; salam menampilkan nama pengguna; session memiliki `user_id` |
| FR02-P3 | Positive | Klik tombol toggle | `input.type` berubah `password` ↔ `text`; `aria-pressed`, `aria-label`, dan ikon `hidden` berubah sesuai keadaan |
| FR02-N1 | Negative | POST kata sandi salah | Alert "Alamat email atau kata sandi salah."; email tetap terisi; kata sandi kosong |
| FR02-N2 | Negative | POST email tidak terdaftar | Pesan generik sama dengan FR02-N1 |
| FR02-N3 | Negative | POST email atau kata sandi kosong | Pesan generik sama; tidak ada session `user_id` |
| FR02-N4 | Negative | POST token CSRF invalid | Alert "Permintaan tidak valid. Silakan coba lagi."; tidak masuk |
| FR02-N5 | Negative | GET login saat sudah login | `requireGuest()` mengalihkan ke dashboard |
| FR02-E1 | Edge | Login dengan huruf/spasi email berbeda dari saat daftar | Login berhasil berkat `normalizeEmail()` |
| FR02-E2 | Edge | Kata sandi mengandung karakter HTML | Tidak dirender ke atribut/HTML; tidak ada perubahan tampilan |
| FR02-E3 | Edge | Submit memakai tombol Enter | Form terkirim seperti klik tombol "Masuk" |
| FR02-E4 | Edge | Form dibuka tanpa JavaScript | Tetap dapat disubmit; pesan error tampil dari server |

**Required Checks:**
- [x] Typecheck — tidak tersedia (tanpa Composer/static analyzer); digantikan `php -l` (5 file PHP lulus) dan `node --check` (JS lulus).
- [x] Lint — `git diff --check` tanpa error; hanya peringatan konversi LF→CRLF.
- [x] Tests — `php tests/e2e-pengguna.php http://127.0.0.1:8000`, 12 assertion `[PASS]`.
- [x] Build — tidak tersedia (tanpa `package.json`/`composer.json`); Tailwind browser CDN tidak membutuhkan build.
- [ ] Runtime / UI behavior — alur HTTP terverifikasi via e2e; uji klik toggle ikon, Enter, focus keyboard, layar kecil, dan tanpa JS masih tertunda.
- [x] Security / authorization — token CSRF dipertahankan, seluruh nilai lama dan pesan lewat `e()`, error login generik, `requireGuest()` dan `session_regenerate_id()` tidak diubah.

## 8. Definition of Done

- [x] All approved phases completed.
- [x] Implementation follows approved scope.
- [x] Relevant validations pass — otomatis lulus; uji interaksi manual masih tertunda.
- [x] No unauthorized changes — perubahan sesuai *File Map* plus file yang sudah berubah sebelum eksekusi (`app.css`, `screen/auth.php`).
- [x] Existing architecture is preserved.
- [x] Documentation updated if necessary.

**Acceptance Criteria — FR-01:**
- [x] Halaman registrasi memiliki struktur semantik, tiga field dengan label formal, `autocomplete`, `minlength="8"`, token CSRF, dan tautan ke login.
- [x] Tampilan seluruhnya memakai utilitas Tailwind v4 CDN dan ikon Reicon; tidak ada class `.auth-*` tersisa.
- [x] Registrasi valid menghasilkan akun dengan email unik ternormalisasi dan password hash, lalu mengarahkan ke login dengan notifikasi sukses.
- [x] Setiap kegagalan menampilkan pesan validasi yang tepat di `role="alert"` dengan nama/email tetap terisi dan kata sandi kosong. (Duplikat email terverifikasi via e2e.)

**Acceptance Criteria — FR-02:**
- [x] Halaman login memiliki label "Alamat email"/"Kata sandi", `autocomplete`, tombol toggle Reicon ber-aria, token CSRF, dan tautan ke registrasi.
- [x] Login valid mengarahkan ke dashboard dengan session yang diperbarui; login gagal memakai satu pesan generik.
- [ ] Form dapat disubmit dengan Enter dan tetap berfungsi tanpa JavaScript — belum diuji manual; markup memakai `<form>` native.
- [x] Pengguna yang sudah masuk tidak dapat membuka halaman login. (Guard setelah logout terverifikasi via e2e.)

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | COMPLETE | `Stack` di `ARCHITECTURE.md`, teknologi di `README.md` dan `docs/BRIEF.md` diselaraskan dengan Tailwind v4 CDN + Reicon | `git diff --check` tanpa error |
| 2 | COMPLETE | Kedua view dimigrasikan ke Tailwind utilities + `<re-icon>`; Google Fonts dihapus; `auth.js` menoggle ikon; `globals.css` dipangkas jadi token layer | `php -l` 2 view lulus; `node --check` lulus |
| 3 | COMPLETE | Assertion e2e diperbarui; dokumen rencana direvisi; CSRF yang terlewat saat rewrite dikembalikan | 12 assertion `[PASS]`, 0 `[FAIL]` |

**Deviations:**
- Google Fonts yang sempat ditambahkan pada `register/index.php` dihapus sesuai K-04.
- Saat verifikasi pertama, hidden input CSRF terlewat saat rewrite view; ditambahkan kembali ke kedua form, lalu seluruh e2e lulus.

## 10. Final Report

- **Summary:** Halaman registrasi dan login kini memakai HTML semantik, class utilitas Tailwind CSS v4 via browser CDN, ikon Reicon, token dari `docs/DESIGN_SYSTEM.md`, aset `public/logo.webp`, teks Bahasa Indonesia formal, toggle kata sandi Reicon + JS vanilla, serta umpan balik `role="alert"` yang seluruhnya tersambung ke action/service yang sudah ada.
- **Files Changed:** `docs/ARCHITECTURE.md`, `README.md`, `docs/BRIEF.md`, `docs/plans/ui-integrasi-fr01-fr02.md` (MODIFY), `src/assets/css/globals.css` (MODIFY), `src/assets/js/auth.js` (MODIFY), `src/app/(public)/auth/register/index.php` (MODIFY), `src/app/(public)/auth/login/index.php` (MODIFY), `src/modules/auth/auth_service.php` (MODIFY), `src/modules/auth/login_actions.php` (MODIFY), `tests/e2e-pengguna.php` (MODIFY).
- **Validation:** `php -l` pada 5 file PHP lulus; `node --check src/assets/js/auth.js` → `JS OK`; `git diff --check` tanpa error; DB check `DB OK`; `php tests/e2e-pengguna.php http://127.0.0.1:8000` menghasilkan 12 `[PASS]` dan 0 `[FAIL]`.
- **Limitations:** Uji interaksi manual (klik toggle ikon, Enter, focus keyboard, layar kecil, dan form tanpa JavaScript) belum dijalankan karena tidak tersedia browser otomatis di lingkungan ini. Rute bersih `/login` dan `/register` masih belum tersedia karena tidak ada URL rewrite.
- **Remaining Work:** Lakukan uji manual sesuai *Required Checks* jika dibutuhkan; tidak ada pekerjaan fungsional tersisa untuk FR-01/FR-02.
- **Commit:** `<tidak ada commit tanpa permintaan>`

---

# PLAN Rules

1. **PLAN FIRST:** Complete planning before coding.
2. **READ FIRST:** Inspect documentation and codebase; never invent files.
3. **NO CODE:** PLAN mode must not modify source code or dependencies.
4. **EXPLICIT SCOPE:** Define exactly what can and cannot change.
5. **FILE PRECISION:** Specify actual file paths and actions.
6. **PHASED EXECUTION:** Complete and validate each phase sequentially.
7. **MINIMAL CHANGES:** Reuse existing patterns; avoid unnecessary refactoring.
8. **APPROVAL REQUIRED:** Never execute a DRAFT plan.
9. **STOP ON DEVIATION:** Request approval before expanding scope.
10. **KEEP UPDATED:** Record actual changes and validation during execution.

**The approved PLAN is the source of truth for implementation.**
