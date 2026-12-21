<?php
$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$cookie = tempnam(sys_get_temp_dir(), 'hk');
$cookie2 = tempnam(sys_get_temp_dir(), 'hk');
$cookie3 = tempnam(sys_get_temp_dir(), 'hk');
$email = 'e2e+' . time() . '@example.com';
$email2 = 'e2e2+' . time() . '@example.com';
$pass = 'password123';
$pass2 = 'password456';
$fail = 0;

function req(string $method, string $url, array $data = [], string $cookie = ''): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    $body = (string) curl_exec($ch);
    $err = curl_error($ch);
    $res = ['status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'body' => $body, 'url' => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), 'err' => $err];
    curl_close($ch);
    return $res;
}

function csrf(string $html): string {
    return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function ok(bool $cond, string $name, string $detail = ''): void {
    global $fail;
    echo ($cond ? '[PASS] ' : '[FAIL] ') . $name;
    if (!$cond && $detail !== '') echo ' :: ' . $detail;
    echo PHP_EOL;
    if (!$cond) $fail = 1;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        require_once __DIR__ . '/../src/config/database.php';
        $pdo = getConnection();
    }
    return $pdo;
}

function userByEmail(string $email): ?array {
    $stmt = db()->prepare('SELECT id, nama, email, password FROM users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function countByEmail(string $email): int {
    $stmt = db()->prepare('SELECT COUNT(*) c FROM users WHERE email = :email');
    $stmt->execute(['email' => $email]);
    return (int) $stmt->fetchColumn();
}

function deleteUsers(array $emails): void {
    $stmt = db()->prepare('DELETE FROM users WHERE email = :email');
    foreach ($emails as $email) $stmt->execute(['email' => $email]);
}

register_shutdown_function(function () use ($cookie, $cookie2, $cookie3, $email, $email2) {
    foreach ([$cookie, $cookie2, $cookie3] as $f) if (is_file($f)) @unlink($f);
    try { deleteUsers([$email, $email2, strtoupper($email), "csrf+$email", "empty+$email", "short+$email"]); } catch (Throwable $e) {}
});

$basePath = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
$loginUrl = "$base/src/app/(public)/auth/login/index.php";
$registerUrl = "$base/src/app/(public)/auth/register/index.php";
$logoutUrl = "$base/src/app/(public)/auth/logout/index.php";
$dashboardUrl = "$base/src/app/dashboard/index.php";
$profileUrl = "$base/src/app/dashboard/profile/index.php";

echo "== FR-01 Registrasi Akun ==\n";
$r = req('GET', $registerUrl, [], $cookie);
ok($r['status'] === 200 && csrf($r['body']) !== '', 'FR-01 GET form registrasi mengembalikan 200 dan CSRF token', "status={$r['status']} err={$r['err']}");

$rBad = req('POST', $registerUrl, ['csrf_token' => 'invalid', 'nama' => 'Bad CSRF', 'email' => "csrf+$email", 'password' => $pass], $cookie);
ok(str_contains($rBad['body'], 'Permintaan tidak valid') && countByEmail("csrf+$email") === 0, 'FR-01 tolak registrasi saat CSRF tidak valid dan data tidak tersimpan', "url={$rBad['url']}");

$r = req('GET', $registerUrl, [], $cookie);
$rBad = req('POST', $registerUrl, ['csrf_token' => csrf($r['body']), 'nama' => '', 'email' => "empty+$email", 'password' => $pass], $cookie);
ok(str_contains($rBad['body'], 'Nama wajib diisi') && countByEmail("empty+$email") === 0, 'FR-01 tolak nama kosong', "url={$rBad['url']}");

$r = req('GET', $registerUrl, [], $cookie);
$rBad = req('POST', $registerUrl, ['csrf_token' => csrf($r['body']), 'nama' => 'E2E', 'email' => 'bukan-email', 'password' => $pass], $cookie);
ok(str_contains($rBad['body'], 'Alamat email tidak valid'), 'FR-01 tolak email tidak valid', "url={$rBad['url']}");

$r = req('GET', $registerUrl, [], $cookie);
$rBad = req('POST', $registerUrl, ['csrf_token' => csrf($r['body']), 'nama' => 'E2E', 'email' => "short+$email", 'password' => '123'], $cookie);
ok(str_contains($rBad['body'], 'Kata sandi minimal 8 karakter') && countByEmail("short+$email") === 0, 'FR-01 tolak password kurang dari 8 karakter', "url={$rBad['url']}");

$r = req('GET', $registerUrl, [], $cookie);
$rOk = req('POST', $registerUrl, ['csrf_token' => csrf($r['body']), 'nama' => 'E2E User', 'email' => $email, 'password' => $pass], $cookie);
$user = userByEmail($email);
ok(str_contains($rOk['body'], 'Registrasi berhasil') && $user !== null, 'FR-01 registrasi valid berhasil dan data user tersimpan', "url={$rOk['url']}");
ok($user !== null && password_verify($pass, $user['password']) && $user['password'] !== $pass, 'FR-01 password disimpan sebagai hash (bukan plain text)', 'password tidak ter-hash/verifikasi gagal');
ok($user !== null && $user['email'] === strtolower($email), 'FR-01 email tersimpan ternormalisasi', "email=" . ($user['email'] ?? 'null'));

$r = req('GET', $registerUrl, [], $cookie);
$rDup = req('POST', $registerUrl, ['csrf_token' => csrf($r['body']), 'nama' => 'E2E Duplikat', 'email' => strtoupper($email), 'password' => $pass], $cookie);
ok(str_contains($rDup['body'], 'Alamat email sudah terdaftar') && countByEmail($email) === 1, 'FR-01 tolak email duplikat (case-insensitive) dan tidak membuat row baru', "count=" . countByEmail($email));

echo "== FR-02 Login ==\n";
$r = req('GET', $loginUrl, [], $cookie);
$token = csrf($r['body']);
ok($r['status'] === 200 && $token !== '', 'FR-02 GET form login mengembalikan 200 dan CSRF token', "status={$r['status']}");

$rBad = req('POST', $loginUrl, ['csrf_token' => $token, 'email' => $email, 'password' => 'salah'], $cookie);
ok(str_contains($rBad['body'], 'Alamat email atau kata sandi salah'), 'FR-02 tolak password salah', "url={$rBad['url']}");

$rBad = req('POST', $loginUrl, ['csrf_token' => $token, 'email' => 'tidakada+' . $email, 'password' => $pass], $cookie);
ok(str_contains($rBad['body'], 'Alamat email atau kata sandi salah'), 'FR-02 tolak email tidak terdaftar', "url={$rBad['url']}");

$rBad = req('POST', $loginUrl, ['csrf_token' => 'invalid', 'email' => $email, 'password' => $pass], $cookie);
ok(str_contains($rBad['body'], 'Permintaan tidak valid'), 'FR-02 tolak login saat CSRF tidak valid', "url={$rBad['url']}");

$r = req('GET', $loginUrl, [], $cookie);
$rLogin = req('POST', $loginUrl, ['csrf_token' => csrf($r['body']), 'email' => $email, 'password' => $pass], $cookie);
ok(str_contains($rLogin['url'], '/dashboard') && str_contains($rLogin['body'], 'E2E User'), 'FR-02 login valid redirect ke dashboard dan session menampilkan identitas user', "url={$rLogin['url']}");

$rDash = req('GET', $dashboardUrl, [], $cookie);
ok($rDash['status'] === 200 && str_contains($rDash['url'], '/dashboard') && str_contains($rDash['body'], 'E2E User'), 'FR-02 session aktif mempertahankan akses dashboard', "status={$rDash['status']} url={$rDash['url']}");

$rGuest = req('GET', $loginUrl, [], $cookie);
ok(str_contains($rGuest['url'], '/dashboard'), 'FR-02 guard guest: user login tidak bisa akses halaman login', "url={$rGuest['url']}");

echo "== FR-03 Logout ==\n";
$rDash = req('GET', $dashboardUrl, [], $cookie);
$dashToken = csrf($rDash['body']);
$rGetLogout = req('GET', $logoutUrl, [], $cookie);
ok(str_contains($rGetLogout['url'], '/dashboard'), 'FR-03 GET logout tidak memproses logout (redirect aman, session tetap ada)', "url={$rGetLogout['url']}");

$rDashAfterGet = req('GET', $dashboardUrl, [], $cookie);
ok(str_contains($rDashAfterGet['url'], '/dashboard') && str_contains($rDashAfterGet['body'], 'E2E User'), 'FR-03 session tetap aktif setelah GET logout', "url={$rDashAfterGet['url']}");

$rBadCsrf = req('POST', $logoutUrl, ['csrf_token' => 'invalid'], $cookie);
ok(str_contains($rBadCsrf['url'], $basePath . '/src/app/dashboard/'), 'FR-03 tolak logout saat CSRF tidak valid (session tetap aktif)', "url={$rBadCsrf['url']}");
$rStill = req('GET', $dashboardUrl, [], $cookie);
ok(str_contains($rStill['url'], '/dashboard') && str_contains($rStill['body'], 'E2E User'), 'FR-03 session masih aktif setelah logout CSRF invalid', "url={$rStill['url']}");

$rDash = req('GET', $dashboardUrl, [], $cookie);
$rLogout = req('POST', $logoutUrl, ['csrf_token' => csrf($rDash['body'])], $cookie);
ok(str_contains($rLogout['url'], $basePath . '/src/app/(public)/auth/login/') && str_contains($rLogout['body'], 'Anda berhasil keluar'), 'FR-03 logout valid mengakhiri session dan menampilkan pesan sukses', "url={$rLogout['url']}");

$rAfter = req('GET', $dashboardUrl, [], $cookie);
ok(str_contains($rAfter['url'], $basePath . '/src/app/(public)/auth/login/'), 'FR-03 guard auth: dashboard redirect ke login setelah logout', "url={$rAfter['url']}");

echo "== FR-04 Mengelola Profil ==\n";
$rNoAuth = req('GET', $profileUrl, [], $cookie2);
ok(str_contains($rNoAuth['url'], $basePath . '/src/app/(public)/auth/login/'), 'FR-04 guard auth: profil redirect ke login saat belum login', "url={$rNoAuth['url']}");

$r = req('GET', $loginUrl, [], $cookie);
req('POST', $loginUrl, ['csrf_token' => csrf($r['body']), 'email' => $email, 'password' => $pass], $cookie);
$rProfile = req('GET', $profileUrl, [], $cookie);
$profileToken = csrf($rProfile['body']);
ok($rProfile['status'] === 200 && $profileToken !== '' && str_contains($rProfile['body'], $email), 'FR-04 GET profil menampilkan data user dan CSRF token', "status={$rProfile['status']}");

$rBad = req('POST', $profileUrl, ['csrf_token' => 'invalid', 'action' => 'update_profile', 'nama' => 'Hacker', 'email' => $email], $cookie);
$unchanged = userByEmail($email);
ok(str_contains($rBad['body'], 'Permintaan tidak valid') && $unchanged !== null && $unchanged['nama'] === 'E2E User', 'FR-04 tolak update profil saat CSRF tidak valid dan data DB tidak berubah', "nama=" . ($unchanged['nama'] ?? 'null'));

$r = req('GET', $profileUrl, [], $cookie);
$rBad = req('POST', $profileUrl, ['csrf_token' => csrf($r['body']), 'action' => 'update_profile', 'nama' => 'E2E', 'email' => 'email-buruk'], $cookie);
ok(str_contains($rBad['body'], 'Email tidak valid'), 'FR-04 tolak update profil dengan email tidak valid', "url={$rBad['url']}");

$stmt = db()->prepare('INSERT INTO users (nama, email, password) VALUES (:nama, :email, :password)');
$stmt->execute(['nama' => 'User Lain', 'email' => $email2, 'password' => password_hash($pass, PASSWORD_DEFAULT)]);
$r = req('GET', $profileUrl, [], $cookie);
$rBad = req('POST', $profileUrl, ['csrf_token' => csrf($r['body']), 'action' => 'update_profile', 'nama' => 'E2E', 'email' => $email2], $cookie);
ok(str_contains($rBad['body'], 'Email sudah digunakan'), 'FR-04 tolak update profil dengan email milik user lain (unik)', "url={$rBad['url']}");

$r = req('GET', $profileUrl, [], $cookie);
$rUpd = req('POST', $profileUrl, ['csrf_token' => csrf($r['body']), 'action' => 'update_profile', 'nama' => 'E2E Baru', 'email' => $email], $cookie);
$updated = userByEmail($email);
$rDash = req('GET', $dashboardUrl, [], $cookie);
ok(str_contains($rUpd['body'], 'Profil berhasil diperbarui') && $updated !== null && $updated['nama'] === 'E2E Baru' && str_contains($rDash['body'], 'E2E Baru'), 'FR-04 update profil valid memperbarui DB dan session nama user', "nama=" . ($updated['nama'] ?? 'null'));

echo "== FR-05 Mengubah Password ==\n";
$rNoAuth = req('POST', $profileUrl, ['csrf_token' => 'x', 'action' => 'change_password', 'old_password' => $pass, 'new_password' => $pass2], $cookie3);
ok(str_contains($rNoAuth['url'], $basePath . '/src/app/(public)/auth/login/'), 'FR-05 guard auth: ubah password redirect ke login saat belum login', "url={$rNoAuth['url']}");

$r = req('GET', $profileUrl, [], $cookie);
$rBad = req('POST', $profileUrl, ['csrf_token' => csrf($r['body']), 'action' => 'change_password', 'old_password' => 'salah', 'new_password' => $pass2], $cookie);
$afterBadOld = userByEmail($email);
ok(str_contains($rBad['body'], 'Password lama tidak benar') && $afterBadOld !== null && password_verify($pass, $afterBadOld['password']), 'FR-05 tolak ubah password saat password lama salah dan hash tidak berubah', "url={$rBad['url']}");

$r = req('GET', $profileUrl, [], $cookie);
$rBad = req('POST', $profileUrl, ['csrf_token' => csrf($r['body']), 'action' => 'change_password', 'old_password' => $pass, 'new_password' => '123'], $cookie);
$afterShort = userByEmail($email);
ok(str_contains($rBad['body'], 'Password baru minimal 8 karakter') && $afterShort !== null && password_verify($pass, $afterShort['password']), 'FR-05 tolak password baru kurang dari 8 karakter', "url={$rBad['url']}");

$r = req('GET', $profileUrl, [], $cookie);
$rSame = req('POST', $profileUrl, ['csrf_token' => csrf($r['body']), 'action' => 'change_password', 'old_password' => $pass, 'new_password' => $pass], $cookie);
$afterSame = userByEmail($email);
ok(str_contains($rSame['body'], 'Password baru tidak boleh sama dengan password saat ini.') && $afterSame !== null && password_verify($pass, $afterSame['password']), 'FR-05 tolak password baru sama dengan password saat ini dan hash tidak berubah', "url={$rSame['url']}");

$r = req('GET', $profileUrl, [], $cookie);
$rSameType = req('POST', $profileUrl, ['csrf_token' => csrf($r['body']), 'action' => 'update_profile', 'nama' => 'E2E Baru', 'email' => $email, 'old_password' => $pass, 'new_password' => $pass], $cookie);
$afterSameType = userByEmail($email);
ok(str_contains($rSameType['body'], 'Password baru tidak boleh sama dengan password saat ini.') && $afterSameType !== null && password_verify($pass, $afterSameType['password']), 'FR-05 tolak password baru sama lewat jalur update_profile dan hash tidak berubah', "url={$rSameType['url']}");

$r = req('GET', $profileUrl, [], $cookie);
$rOkPw = req('POST', $profileUrl, ['csrf_token' => csrf($r['body']), 'action' => 'change_password', 'old_password' => $pass, 'new_password' => $pass2], $cookie);
$afterPw = userByEmail($email);
ok(str_contains($rOkPw['body'], 'Password berhasil diubah') && $afterPw !== null && password_verify($pass2, $afterPw['password']) && !password_verify($pass, $afterPw['password']), 'FR-05 ubah password valid memperbarui hash di DB', 'verifikasi password baru/lama gagal');

$r = req('GET', $loginUrl, [], $cookie2);
$rOld = req('POST', $loginUrl, ['csrf_token' => csrf($r['body']), 'email' => $email, 'password' => $pass], $cookie2);
ok(str_contains($rOld['body'], 'Alamat email atau kata sandi salah'), 'FR-05 password lama ditolak setelah password diubah', "url={$rOld['url']}");

$r = req('GET', $loginUrl, [], $cookie2);
$rNew = req('POST', $loginUrl, ['csrf_token' => csrf($r['body']), 'email' => $email, 'password' => $pass2], $cookie2);
ok(str_contains($rNew['url'], '/dashboard'), 'FR-05 password baru dapat digunakan untuk login', "url={$rNew['url']}");

echo "== FR-06 s.d. FR-32 (belum diimplementasi) ==\n";
$pending = [
    'FR-06' => 'Melihat daftar kategori (belum ada endpoint/halaman kategori)',
    'FR-07' => 'Menambah kategori (belum ada endpoint/aksi tambah kategori)',
    'FR-08' => 'Mengubah kategori (belum ada endpoint/aksi ubah kategori)',
    'FR-09' => 'Menghapus kategori (belum ada endpoint/aksi hapus kategori + proteksi BR-04)',
    'FR-10' => 'Melihat daftar transaksi (belum ada endpoint/halaman transaksi)',
    'FR-11' => 'Menambah transaksi (belum ada endpoint/aksi tambah transaksi)',
    'FR-12' => 'Mengubah transaksi (belum ada endpoint/aksi ubah transaksi)',
    'FR-13' => 'Menghapus transaksi (belum ada endpoint/aksi hapus transaksi)',
    'FR-14' => 'Memfilter transaksi (belum ada filter tipe/kategori/rentang tanggal)',
    'FR-15' => 'Mencari transaksi (belum ada pencarian catatan/nama kategori)',
    'FR-16' => 'Melihat daftar anggaran (belum ada endpoint/halaman anggaran)',
    'FR-17' => 'Menambah anggaran (belum ada endpoint/aksi tambah anggaran)',
    'FR-18' => 'Mengubah anggaran (belum ada endpoint/aksi ubah anggaran)',
    'FR-19' => 'Menghapus anggaran (belum ada endpoint/aksi hapus anggaran)',
    'FR-20' => 'Melihat ringkasan dasbor (belum ada perhitungan ringkasan bulan berjalan)',
    'FR-21' => 'Melihat rasio sisa pemasukan (belum ada perhitungan rasio pada dasbor)',
    'FR-22' => 'Melihat tren arus kas 6 bulan (belum ada tampilan tren 6 bulan)',
    'FR-23' => 'Melihat daftar target tabungan (belum ada endpoint/halaman target tabungan)',
    'FR-24' => 'Menambah target tabungan (belum ada endpoint/aksi tambah target)',
    'FR-25' => 'Mengubah target tabungan (belum ada endpoint/aksi ubah target)',
    'FR-26' => 'Menghapus target tabungan (belum ada endpoint/aksi hapus target)',
    'FR-27' => 'Menabung ke target (belum ada endpoint/aksi setoran target)',
    'FR-28' => 'Melihat riwayat tabungan target (belum ada tampilan riwayat setoran)',
    'FR-29' => 'Melihat komposisi pengeluaran (belum ada halaman/visual analisis komposisi)',
    'FR-30' => 'Melihat peringkat pengeluaran per kategori (belum ada laporan peringkat)',
    'FR-31' => 'Melihat pengeluaran terbesar (belum ada laporan top 5 transaksi)',
    'FR-32' => 'Membandingkan pengeluaran dengan bulan sebelumnya (belum ada laporan perbandingan)',
];
foreach ($pending as $fr => $desc) {
    ok(false, "$fr $desc", 'belum diimplementasi');
}

deleteUsers([$email, $email2, strtoupper($email), "csrf+$email", "empty+$email", "short+$email"]);
foreach ([$cookie, $cookie2, $cookie3] as $f) if (is_file($f)) @unlink($f);

exit($fail);
