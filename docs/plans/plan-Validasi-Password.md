# Implementation Plan

**Task:** `Validasi Password Baru Berbeda dari Password Saat Ini`
**Status:** `DRAFT`
**Created:** `2026-12-21`
**Updated:** `2026-12-21`

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca (`docs/FUNCTIONAL_REQUIRMENT.md` FR-05/BR-03, `docs/ARCHITECTURE.md`, `docs/TEMPLATE.PLAN.md`).
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] Data contract diperiksa (`users.password` hash bcrypt/`PASSWORD_DEFAULT`).

**Findings:**
- Relevant files:
  - `src/modules/users/user_service.php` — `changePasswordForUser(PDO $pdo, int $userId, string $oldPassword, string $newPassword): array`.
  - `src/modules/users/user_repository.php` — `findUserById`, `updatePassword` (menyimpan `password_hash`).
  - `src/modules/users/profile_actions.php` — `handleProfileActions()` memanggil `changePasswordForUser` pada aksi `update_profile` (bila field password diisi) dan `change_password`.
  - `src/app/dashboard/profile/index.php` — dialog kata sandi, teks hint `#new-password-hint`: "Kata sandi baru minimal 8 karakter."
  - `tests/e2e-pengguna.php` — pola E2E FR-04/FR-05.
- Current behavior: `changePasswordForUser` memeriksa `password_verify($oldPassword, $user['password'])` dan `strlen($newPassword) < 8`, tetapi **tidak** menolak password baru yang sama dengan password lama.
- Dependencies: tidak ada modul lain; tabel `users`.
- Limitations: tidak ada aturan kekuatan password lain di luar minimal 8 karakter.

## 2. Task Understanding

- **Problem:** Feedback dosen: password baru bisa sama dengan password saat ini.
- **Expected Outcome:** Perubahan password ditolak dengan pesan error bila password baru sama dengan password saat ini (baik lewat aksi `change_password` maupun jalur `update_profile` yang menyertakan password). Password lama di DB tidak berubah. Hint UI menjelaskan syarat baru.
- **Behavior Changes:** `changePasswordForUser` menambah satu validasi; pesan error baru; hint teks di profil.
- **Out of Scope:** Kebijakan kekuatan password baru (kompleksitas), riwayat password, reset password via email, perubahan skema, refactor `user_service`.

## 3. Technical Approach

- **Selected Approach:** Tambahkan pengecekan `password_verify($newPassword, $user['password'])` di `changePasswordForUser()` right setelah validasi password lama / sebelum minimal 8 karakter (atau sesudahnya; keduanya terakumulasi dalam `$errors`). Jika cocok, tambahkan error `'Password baru tidak boleh sama dengan password saat ini.'`. Karena semua jalur (form ganti password dan form profil gabungan) memanggil fungsi ini, satu perubahan menutupi semuanya.
- **Architecture:** Perubahan kecil di modul users; tanpa file baru.
- **Data Flow:** POST profil → `handleProfileActions()` → `changePasswordForUser()` → cek password lama, cek password baru != saat ini (berdasarkan `password_verify` ke hash `$user['password']`, bukan perbandingan string biasa), cek minimal 8 karakter → bila error return errors (tidak update DB) → flash error + redirect/display → bila valid `updatePassword()`.
- **Database / API:** Tidak ada perubahan skema/query.
- **UI / State:** Update hint di `src/app/dashboard/profile/index.php` menjadi "Kata sandi baru minimal 8 karakter dan harus berbeda dari kata sandi saat ini." Pesan error tampil lewat flash existing.
- **Security:** Perbandingan dilakukan terhadap hash (bukan menyimpan/membandingkan plaintext); password lama tetap wajib benar (BR-03); hash tetap via `password_hash`; tidak membocorkan hash ke output.

## 4. Scope & Constraints

**In Scope:**
- Validasi password baru ≠ password saat ini di `changePasswordForUser`.
- Pesan error yang jelas (bahasa Indonesia).
- Update teks hint di halaman profil.
- Tambahan skenario E2E di `tests/e2e-pengguna.php`.

**Out of Scope:**
- Fitur/aturan password lain (panjang selain 8, simbol, angka, dll).
- Perubahan `profile_actions.php` (logika pemanggilan sudah benar).
- Perubahan skema DB, file lain.

**Constraints:**
- PHP procedural; pesan Indonesia; identifier Inggris; tanpa BOM/whitespace sebelum `<?php`; file PHP murni tanpa `?>`.
- Ikuti pola error existing (`$errors[]`, `return ['errors' => $errors]`).

## 5. Implementation Phases

### Phase 1 — Validasi Service & Hint UI

**Objective:** Password baru yang sama dengan password saat ini ditolak di semua jalur, dan UI menjelaskan syaratnya.

**Files:**
- MODIFY: `src/modules/users/user_service.php`, `src/app/dashboard/profile/index.php`
- CREATE / DELETE: tidak ada

**Tasks:**
- [ ] Di `changePasswordForUser()` tambah validasi: `if (password_verify($newPassword, $user['password'])) { $errors[] = 'Password baru tidak boleh sama dengan password saat ini.'; }`.
- [ ] Pastikan saat sudah ada error, `updatePassword()` tidak dipanggil (sudah ada `if ($errors !== []) return`).
- [ ] Update hint `#new-password-hint` di `src/app/dashboard/profile/index.php`.
- [ ] Cek tidak ada BOM / output sebelum `<?php`.

**Dependencies:** tidak ada.

**Validation:**
- [ ] `podman exec -w "$PWD" lerd-php85-fpm php -l src/modules/users/user_service.php` dan `php -l src/app/dashboard/profile/index.php`.
- [ ] Cek manual: POST `change_password` dengan `new_password` = password saat ini → pesan error, hash DB tidak berubah; dengan password baru berbeda → sukses dan dapat login dengan password baru.

**Completion Criteria:** Password baru sama ditolak dengan pesan yang tepat pada form ganti password dan form profil gabungan.

### Phase 2 — E2E & Dokumentasi

**Objective:** Perilaku terverifikasi otomatis dan aturan terdokumentasi.

**Files:**
- MODIFY: `tests/e2e-pengguna.php`, `docs/FUNCTIONAL_REQUIRMENT.md`
- CREATE / DELETE: tidak ada

**Tasks:**
- [ ] Tambah skenario E2E di `tests/e2e-pengguna.php` (bagian FR-05): ambil CSRF dari halaman profil, POST `change_password` dengan `old_password` benar dan `new_password` sama dengan password sekarang → assert pesan error "Password baru tidak boleh sama dengan password saat ini." dan `password_verify` password lama di DB masih true.
- [ ] Tambah skenario: POST `change_password` dengan `new_password` berbeda valid → sukses, password lama tidak berlaku, password baru berlaku (login ulang).
- [ ] Tambah skenario jalur `update_profile` dengan field password terisi sama → ditolak dengan pesan yang sama.
- [ ] Pastikan cleanup user test existing tetap jalan.
- [ ] Update `docs/FUNCTIONAL_REQUIRMENT.md`: perjelas FR-05 dan/atau BR-03 bahwa password baru harus berbeda dari password saat ini.

**Dependencies:** Phase 1; app + DB berjalan.

**Validation:**
- [ ] `php -l tests/e2e-pengguna.php`.
- [ ] `php tests/e2e-pengguna.php http://hartaku.test` semua PASS.
- [ ] Regression `e2e-transaksi` (bila menyentuh login) PASS.

**Completion Criteria:** E2E password PASS dan FR/BR tercatat.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `src/modules/users/user_service.php` | MODIFY | Tolak password baru sama dengan password saat ini | 1 |
| `src/app/dashboard/profile/index.php` | MODIFY | Perbarui hint kata sandi baru | 1 |
| `tests/e2e-pengguna.php` | MODIFY | Skenario E2E password baru sama/different | 2 |
| `docs/FUNCTIONAL_REQUIRMENT.md` | MODIFY | Perjelas FR-05 / BR-03 | 2 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Password lama salah + password baru sama | Dua pesan error sekaligus | Perilaku existing mengumpulkan `$errors`; pesan keduanya informatif; pastikan pesan "Password lama tidak benar" tetap muncul |
| Perbandingan plaintext yang salah | Bypass atau false reject | Gunakan `password_verify($newPassword, $user['password'])` terhadap hash DB |
| Password baru berbeda tipis (spasi) | Dianggap berbeda | Perbandingan persis setelah tidak di-trim (sesuai input existing); tidak ada perubahan normalisasi |
| Form gabungan `update_profile` | Jalur kedua terlewat | Validasi ada di service bersama; tambah test kedua jalur |
| User tidak ditemukan | Error lain | Penanganan existing (`Pengguna tidak ditemukan.`) tetap jalan |
| BOM/whitespace | Session/header error | Cek BOM setelah edit |

**Required Checks:**
- [ ] `php -l` file diubah
- [ ] Cek BOM
- [ ] E2E `tests/e2e-pengguna.php` PASS
- [ ] Manual/curl: password sama ditolak, hash DB tidak berubah

## 8. Definition of Done

- [ ] Password baru sama dengan password saat ini ditolak dengan pesan jelas.
- [ ] Semua jalur ganti password (form khusus dan `update_profile`) terkena.
- [ ] Hint UI diperbarui.
- [ ] E2E PASS; FR/BR diperbarui.
- [ ] Tidak ada perubahan di luar scope.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | PENDING | - | - |
| 2 | PENDING | - | - |

**Deviations:** -

## 10. Final Report

- **Summary:** -
- **Files Changed:** -
- **Validation:** -
- **Limitations:** -
- **Remaining Work:** -
- **Commit:** `fix(users): reject new password identical to current password`

## 11. Assumptions & Open Questions

- **A-01:** Pesan error: `'Password baru tidak boleh sama dengan password saat ini.'` (konsisten dengan istilah "password" yang dipakai service existing; UI memakai "kata sandi" sebagai label).
- **A-02:** Validasi diletakkan di `changePasswordForUser` agar kedua jalur otomatis tertutup.
- **A-03:** Password baru tidak di-trim; perbandingan persis seperti input (perilaku existing).

## 12. FR Coverage & Test Plan

| FR | Kebutuhan | File Implementasi | Script Test | Skenario Test | Expected Output |
|---|---|---|---|---|---|
| FR-05 / BR-03 | Ganti password dengan password lama benar dan password baru berbeda | `src/modules/users/user_service.php`, `src/app/dashboard/profile/index.php` | `tests/e2e-pengguna.php` | Positive: password lama benar, baru berbeda → sukses. Negative: password baru = password lama. Negative: password lama salah. Edge: jalur `update_profile` dengan password sama. | Sukses mengganti password & login pakai password baru; penolakan dengan pesan error dan hash lama tetap; password lama salah tetap ditolak. |
