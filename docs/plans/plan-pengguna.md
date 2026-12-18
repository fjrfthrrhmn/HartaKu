# Implementation Plan

**Task:** `Domain Pengguna (FR-01 s.d. FR-05) — rencana implementasi`
**Status:** `APPROVED`
**Created:** `2026-12-18`
**Updated:** `2026-12-18`

## 1. Discovery

- [x] `AGENTS.md` tidak ditemukan di root; konvensi dibaca dari `README.md`.
- [x] Dokumentasi relevan dibaca: `docs/BRIEF.md`, `docs/FUNCTIONAL_REQUIRMENT.md`, `docs/ERD.md`, `docs/ARCHITECTURE.md`, `docs/DESIGN_SYSTEM.md`, `docs/TEMPLATE.PLAN.md`.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] Data contracts (schema) diperiksa.

**Findings:**
- Relevant files: `src/app/(public)/auth/index.php` (placeholder), `src/config/database.php` (DSN salah/kosong), `database/schema.sql` (tabel `users` siap), `src/assets/css/app.css` (kosong), `index.php` (root belum ada), `README.md`.
- Current behavior: belum ada alur auth/profil; halaman auth hanya “Hello World”; koneksi DB belum menunjuk ke `hartaku` dan format DSN tidak valid (`mysql:host$host;dbname=$db;`).
- Dependencies: tabel `users` (`database/schema.sql`), session PHP, `password_hash()`/`password_verify()`, PDO prepared statement, routing berbasis folder `src/app/`.
- Limitations: tidak ada router/bootstrap session/shared layout; struktur route di codebase belum mengikuti peta route arsitektur (`/login`, `/register`, `/dashboard/profile`, `/logout` belum ada).

## 2. Task Understanding

- **Problem:** Domain Pengguna (registrasi, login, logout, kelola profil, ubah password) belum diimplementasikan, padahal menjadi fondasi akses seluruh domain dashboard (BR-01).
- **Expected Outcome:** Rencana implementasi yang jelas untuk FR-01..FR-05, sesuai arsitektur monolith modular, ERD, dan aturan bisnis.
- **Behavior Changes:** pengguna dapat daftar, masuk, keluar, melihat/mengubah nama-email, dan mengganti password; halaman dashboard terlindungi session; data user dibatasi `user_id` session.
- **Out of Scope:** FR-06 s.d. FR-32; UI/styling/CSS/visual design; fitur selain domain Pengguna; perubahan skema DB; framework/Composer.

## 3. Technical Approach

- **Selected Approach:** Ikuti pola arsitektur per domain (`index.php` halaman -> `actions.php` -> `service.php` -> `repository.php` -> `config/database.php`). Gunakan session PHP untuk autentikasi; `password_hash()`/`password_verify()` untuk password. Semua mutasi lewat POST + action handler; semua query prepared statement dan dibatasi `user_id`.
- **Architecture:** Modul baru `src/modules/auth/` dan `src/modules/users/`; halaman baru di `src/app/(public)/auth/login|register/index.php`, `src/app/(public)/auth/logout/index.php`, `src/app/dashboard/profile/index.php`; shared bootstrap/session/helper minimal di `src/shared/` dan/atau `src/config/`.
- **Data Flow:** Form (POST) -> `index.php` include/route ke `actions.php` -> validasi input + cek session -> `service.php` (aturan BR) -> `repository.php` (PDO prepared statement) -> redirect/response state -> `index.php` render pesan/status.
- **Database / API:** Pakai tabel `users` yang sudah ada. Tidak ada perubahan skema/API eksternal. Query utama: insert user, find by email/id, update profile, update password.
- **UI / State:** HTML semantik (`main`, `form`, `label`, `input`, `button`, `p`, `nav`) tanpa styling. State via session (`user_id`), flash message session sederhana, dan nilai form lama saat validasi gagal.
- **Security:** Prepared statement untuk semua input; `htmlspecialchars()` saat output; `password_hash()`/`password_verify()` (BR-11/BR-03); regenerasi session ID saat login; cek session server-side di action/guard halaman dashboard; CSRF token minimal untuk form mutasi (selaras NFR arsitektur).

## 4. Scope & Constraints

**In Scope:**
- FR-01 Registrasi akun (`nama`, `email`, `password`, email unik).
- FR-02 Login (email + password).
- FR-03 Logout (akhiri session).
- FR-04 Kelola profil (lihat/ubah `nama`, `email`).
- FR-05 Ubah password (wajib password lama benar, simpan hash baru).
- Guard session untuk halaman dashboard/profil dan redirect login.
- Perbaikan prasyarat koneksi DB agar modul bisa berjalan.

**Out of Scope:**
- Domain Kategori/Transaksi/Anggaran/Target/Dasbor/Analisis.
- CSS, layout visual, komponen desain, JS.
- Reset password, verifikasi email, role/permission, OAuth.
- Perubahan `database/schema.sql`.

**Constraints:**
- Ikuti arsitektur/layer/naming dokumen; teks UI/komentar Indonesia, kode/identifier Inggris.
- Tidak ada asumsi fitur di luar FR; info tidak jelas dicatat sebagai asumsi/open question.
- Tidak ada SQL di halaman; mutasi lewat actions/service/repository.

## 5. Implementation Phases

### Phase 1 — Prasyarat Fondasi (DB, Session, Shared)

**Objective:** Menyediakan koneksi DB valid, bootstrap session, helper bersama, dan guard auth yang dapat dipakai FR-01..FR-05.

**Files:**
- CREATE: `src/config/session.php`, `src/shared/auth_guard.php`, `src/shared/flash.php`, `src/shared/csrf.php`, `src/shared/view.php`.
- MODIFY: `src/config/database.php` (perbaiki DSN, dbname `hartaku`, charset `utf8mb4`, opsi PDO aman).
- DELETE: tidak ada.

**Tasks:**
- [ ] Perbaiki `getConnection()` agar memakai DSN valid (`mysql:host=...;dbname=hartaku;charset=utf8mb4`) dan opsi PDO (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, non-emulated prepares).
- [ ] Buat bootstrap session (`session_start` aman, config dasar).
- [ ] Buat helper `e()` untuk `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- [ ] Buat helper flash message (set/get di session) untuk sukses/error form.
- [ ] Buat guard: `requireGuest()` (untuk login/register) dan `requireAuth()` (untuk dashboard/profile/logout).
- [ ] Buat helper CSRF token minimal untuk form POST mutasi.

**Dependencies:** `database/schema.sql` sudah diimpor; konfigurasi DB lokal tersedia.

**Validation:**
- [ ] `php -l` untuk semua file PHP baru/diubah.
- [ ] Script cek koneksi DB berjalan.
- [ ] Halaman guest redirect ke login saat belum auth; halaman login redirect ke dashboard saat sudah auth (uji manual).

**Completion Criteria:** Fondasi session/DB/helper siap dipakai modul auth/users tanpa query di halaman.

### Phase 2 — FR-01 Registrasi

**Objective:** Pengguna dapat membuat akun baru dengan nama, email unik, dan password hash.

**Files:**
- CREATE: `src/app/(public)/auth/register/index.php`, `src/modules/auth/auth_repository.php`, `src/modules/auth/auth_service.php`, `src/modules/auth/register_actions.php`.
- MODIFY: `src/app/(public)/auth/index.php` (ganti placeholder menjadi redirect/entry auth yang jelas).
- DELETE: tidak ada.

**Tasks:**
- [ ] Buat form registrasi semantik: nama, email, password, submit + token CSRF.
- [ ] Action POST: baca input, trim/validasi wajib, validasi format email dasar, validasi password minimal (asumsi A-02), normalisasi email.
- [ ] Service: tolak email duplikat (BR-02) dengan cek repository; hash password `password_hash()` (BR-11).
- [ ] Repository: `findUserByEmail($email)`, `createUser($name, $email, $passwordHash)` dengan prepared statement.
- [ ] Tangani error unik DB (`uq_users_email`) sebagai fallback race condition.
- [ ] Setelah sukses: redirect ke login dengan flash sukses (default A-01).

**Dependencies:** Phase 1.

**Validation:**
- [ ] Registrasi valid membuat row `users` dengan password hash.
- [ ] Email duplikat ditolak (form normal dan submit ganda).
- [ ] Input kosong/invalid menampilkan pesan error dan tidak menyimpan data.

**Completion Criteria:** FR-01 terpenuhi; BR-02 dan BR-11 terpenuhi untuk registrasi.

### Phase 3 — FR-02 Login & FR-03 Logout

**Objective:** Pengguna dapat login dengan akun terdaftar dan logout dengan aman.

**Files:**
- CREATE: `src/app/(public)/auth/login/index.php`, `src/app/(public)/auth/logout/index.php`, `src/modules/auth/login_actions.php`, `src/modules/auth/logout_action.php`.
- MODIFY: `index.php` (root, redirect sesuai session), `src/modules/auth/auth_service.php`/`auth_repository.php` seperlunya.
- DELETE: tidak ada.

**Tasks:**
- [ ] Buat form login semantik: email, password, submit + CSRF.
- [ ] Action login: validasi input, cari user by email, `password_verify()`; pesan gagal generik.
- [ ] Saat sukses: `session_regenerate_id(true)`, simpan `user_id` di session, redirect ke `/dashboard`.
- [ ] Buat endpoint/halaman logout (POST diprioritaskan; GET redirect aman): cek auth, hapus data session, destroy session/cookie, redirect ke login.
- [ ] Pastikan guard guest/auth diterapkan (login/register untuk guest; logout/dashboard butuh login).

**Dependencies:** Phase 1, Phase 2 (atau akun demo schema).

**Validation:**
- [ ] Login berhasil dengan akun demo `demo@hartaku.id` / `HartakuDemo2026!`.
- [ ] Password salah/email tidak ada ditolak dengan pesan aman.
- [ ] Logout mengakhiri session dan akses dashboard/profile tertolak setelah logout.

**Completion Criteria:** FR-02 dan FR-03 terpenuhi; session lifecycle aman dasar.

### Phase 4 — FR-04 Kelola Profil & FR-05 Ubah Password

**Objective:** Pengguna terautentikasi dapat melihat/mengubah nama-email dan mengganti password dengan verifikasi password lama.

**Files:**
- CREATE: `src/app/dashboard/profile/index.php`, `src/app/dashboard/index.php`, `src/modules/users/user_repository.php`, `src/modules/users/user_service.php`, `src/modules/users/profile_actions.php`.
- MODIFY: shared guard/helper jika diperlukan.
- DELETE: tidak ada.

**Tasks:**
- [ ] Buat halaman profil terproteksi (`requireAuth()`), tampilkan data user saat ini (nama, email) via repository by `user_id` session.
- [ ] Form ubah profil (nama, email) + CSRF; action: validasi, cek kepemilikan by session `user_id` (BR-01), cek email unik saat diubah (BR-02), update repository.
- [ ] Form ubah password terpisah (password lama, password baru) + CSRF.
- [ ] Service ubah password: wajib `password_verify()` password lama (BR-03), tolak jika salah; hash password baru (BR-11); update repository.
- [ ] Repository: `findUserById($id)`, `updateProfile($userId, $name, $email)`, `updatePassword($userId, $passwordHash)`, query cek email unik kecuali user sendiri.
- [ ] Pastikan semua query user scoped by `id = user_id session`.

**Dependencies:** Phase 1, Phase 3.

**Validation:**
- [ ] Profil menampilkan data user login yang benar.
- [ ] Ubah nama/email sukses tersimpan; email duplikat ditolak.
- [ ] Ubah password gagal saat password lama salah; berhasil saat benar; login berikutnya memakai password baru.
- [ ] User tidak bisa mengubah data user lain (query selalu pakai `user_id` session).

**Completion Criteria:** FR-04 dan FR-05 terpenuhi; BR-01/BR-02/BR-03/BR-11 terpenuhi.

### Phase 5 — Hardening, Konsistensi Routing, dan Verifikasi

**Objective:** Merapikan wiring route/file agar sesuai peta arsitektur dan semua kriteria domain Pengguna lolos.

**Files:**
- CREATE: `src/app/404.php` (minimal, jika diperlukan konsistensi route).
- MODIFY: file route/actions yang butuh penyesuaian path/include; `src/app/(public)/auth/index.php`.
- DELETE: tidak ada.

**Tasks:**
- [ ] Pastikan struktur route akhir sesuai arsitektur: `/`, `/login`, `/register`, `/logout`, `/dashboard`, `/dashboard/profile`.
- [ ] Pastikan tidak ada SQL di `index.php` halaman; tidak ada mutasi langsung dari halaman.
- [ ] Pastikan semua output user-facing di-escape; semua input user di prepared statement.
- [ ] Jalankan `php -l` untuk seluruh file PHP domain Pengguna.
- [ ] Uji manual end-to-end flow FR-01..FR-05 dengan akun baru dan akun demo.

**Dependencies:** Phase 1–4.

**Validation:**
- [ ] Semua acceptance criteria checklist lulus.
- [ ] Tidak ada perubahan domain/fitur lain.

**Completion Criteria:** Domain Pengguna siap sebagai fondasi domain berikutnya.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/config/database.php` | MODIFY | Perbaiki DSN PDO ke `hartaku` + opsi aman | 1 |
| `src/config/session.php` | CREATE | Bootstrap session | 1 |
| `src/shared/view.php` | CREATE | Helper escape HTML (`e()`) | 1 |
| `src/shared/flash.php` | CREATE | Flash message session | 1 |
| `src/shared/csrf.php` | CREATE | Token CSRF minimal form mutasi | 1 |
| `src/shared/auth_guard.php` | CREATE | `requireAuth()` / `requireGuest()` | 1 |
| `src/modules/auth/auth_repository.php` | CREATE | Query user untuk auth (prepared statement) | 2 |
| `src/modules/auth/auth_service.php` | CREATE | Aturan registrasi/login/password hash/verify | 2 |
| `src/modules/auth/register_actions.php` | CREATE | Handler POST registrasi | 2 |
| `src/app/(public)/auth/register/index.php` | CREATE | Halaman/form registrasi (FR-01) | 2 |
| `src/app/(public)/auth/index.php` | MODIFY | Ganti placeholder jadi redirect/entry auth | 2 |
| `src/modules/auth/login_actions.php` | CREATE | Handler POST login | 3 |
| `src/modules/auth/logout_action.php` | CREATE | Handler logout + destroy session | 3 |
| `src/app/(public)/auth/login/index.php` | CREATE | Halaman/form login (FR-02) | 3 |
| `src/app/(public)/auth/logout/index.php` | CREATE | Endpoint logout (FR-03) | 3 |
| `index.php` | CREATE/MODIFY | Entry root: redirect sesuai session | 3 |
| `src/modules/users/user_repository.php` | CREATE | Query profil/password by `user_id` | 4 |
| `src/modules/users/user_service.php` | CREATE | Aturan profil/email unik/password lama (BR-02/03/11) | 4 |
| `src/modules/users/profile_actions.php` | CREATE | Handler POST ubah profil & password | 4 |
| `src/app/dashboard/profile/index.php` | CREATE | Halaman profil + form ubah profil/password (FR-04/05) | 4 |
| `src/app/dashboard/index.php` | CREATE | Shell dashboard minimal untuk redirect login sukses | 4 |
| `src/app/404.php` | CREATE | Halaman tidak ditemukan minimal (opsional) | 5 |

> Catatan: penamaan file action dapat dikonsolidasi ke `src/modules/*/actions.php` saat implementasi bila lebih konsisten; peta ini adalah tanggung jawab minimum.

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| DSN/config DB saat ini salah/kosong | Auth tidak bisa diuji/jalan | Phase 1 perbaiki `getConnection()`; verifikasi dengan script koneksi |
| Email duplikat saat submit bersamaan | Data ganda / error tak ramah | Cek service + tangkap constraint `uq_users_email` |
| Session fixation / session bocor | Akses akun tidak aman | Regenerasi session ID saat login; destroy session saat logout; guard server-side |
| Halaman dashboard diakses tanpa login | Pelanggaran BR-01/akses | `requireAuth()` di dashboard/profile/logout |
| User mengubah email ke email milik user lain | Pelanggaran BR-02 | Query uniqueness exclude current user + unique constraint |
| Password lama salah tapi password terganti | Pelanggaran BR-03 | `password_verify()` wajib sebelum update hash |
| Password disimpan plain text | Pelanggaran BR-11 | Hanya `password_hash()`; tidak pernah simpan/input balik plain text |
| CSRF pada form POST | Mutasi tidak sah | Token CSRF minimal di form mutasi (selaras NFR arsitektur) |
| Ketidaksesuaian route folder vs URL Laragon | Halaman tidak ditemukan | Ikuti peta route arsitektur; uji dengan Laragon/`php -S` |

**Required Checks:**
- [ ] `php -l` pada semua file PHP domain Pengguna
- [ ] Uji koneksi DB (`getConnection()`)
- [ ] Uji manual FR-01..FR-05 (alur sukses/gagal)
- [ ] Cek tidak ada query SQL di `src/app/**/index.php`
- [ ] Cek prepared statement untuk semua input user
- [ ] Cek `htmlspecialchars()` pada output

## 8. Definition of Done

- [ ] Semua fase domain Pengguna (FR-01..FR-05) selesai sesuai scope.
- [ ] Implementasi mengikuti arsitektur modul/layer proyek.
- [ ] Validasi PHP lint dan uji manual lolos.
- [ ] Tidak ada perubahan di luar domain Pengguna (kecuali prasyarat fondasi yang terdokumentasi).
- [ ] Arsitektur/konvensi existing dipertahankan.
- [ ] Dokumentasi diperbarui hanya jika diperlukan.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | PENDING | - | - |
| 2 | PENDING | - | - |
| 3 | PENDING | - | - |
| 4 | PENDING | - | - |
| 5 | PENDING | - | - |

**Deviations:** belum ada.

## 10. Final Report

- **Summary:** Plan disetujui; implementasi belum dijalankan.
- **Files Changed:** `docs/plans/plan-pengguna.md` (plan).
- **Validation:** belum ada.
- **Limitations:** Belum ada eksekusi kode.
- **Remaining Work:** Implementasi Phase 1–5 setelah ini.
- **Commit:** `feat(auth): implement user domain (FR-01-FR-05)` (usulan saat implementasi).

## 11. Assumptions & Open Questions

- **A-01:** Setelah registrasi sukses, default redirect ke login (bukan auto-login).
- **A-02:** Password minimal 8 karakter (validasi aplikasi; FR tidak menyebut angka pasti).
- **A-03:** Konfirmasi password tidak diwajibkan FR; default minimal.
- **A-04:** CSRF token ditambahkan sebagai kontrol keamanan minimal untuk form POST mutasi.
- **A-05:** Root `index.php` akan menjadi redirect sederhana sesuai session (selaras route map `/`).
- **Q-01:** Logout via POST saja atau boleh GET? (Default: POST, GET redirect aman).
- **Q-02:** Route final mengikuti arsitektur (`/login`, `/register`, `/logout`) atau mempertahankan `/auth/` lama? (Default: ikuti arsitektur).
- **Q-03:** Perlu field konfirmasi password pada registrasi/ubah password? (Default: tidak, karena tidak ada di FR).
- **Q-04:** `src/config/database.php` saat ini hardcoded/salah; saat implementasi akan disesuaikan ke DB `hartaku` dengan opsi PDO aman. Apakah perlu juga memisah ke pola `database.local.php` seperti README? (Default: perbaiki minimal agar jalan; bisa selaraskan dengan README).
