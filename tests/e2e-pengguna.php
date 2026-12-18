<?php
$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$cookie = tempnam(sys_get_temp_dir(), 'hk');
$email = 'e2e+' . time() . '@example.com';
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
        CURLOPT_TIMEOUT => 15,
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
    if (!$cond && $detail !== '') {
        echo ' :: ' . $detail;
    }
    echo PHP_EOL;
    if (!$cond) {
        $fail = 1;
    }
}

$r = req('GET', "$base/src/app/(public)/auth/register/index.php", [], $cookie);
ok($r['status'] === 200 && csrf($r['body']) !== '', 'FR-01 form register', $r['err'] ?: "status={$r['status']}");

$r = req('POST', "$base/src/app/(public)/auth/register/index.php", ['csrf_token' => csrf($r['body']), 'nama' => 'E2E User', 'email' => $email, 'password' => $pass], $cookie);
ok(str_contains($r['body'], 'Registrasi berhasil'), 'FR-01 register', $r['err'] ?: "url={$r['url']}");

$r = req('GET', "$base/src/app/(public)/auth/login/index.php", [], $cookie);
$token = csrf($r['body']);
$r = req('POST', "$base/src/app/(public)/auth/login/index.php", ['csrf_token' => $token, 'email' => $email, 'password' => $pass], $cookie);
ok(str_contains($r['url'], '/dashboard/index.php') && str_contains($r['body'], 'E2E User'), 'FR-02 login', $r['err'] ?: "url={$r['url']}");

$r = req('GET', "$base/src/app/dashboard/profile/index.php", [], $cookie);
$token = csrf($r['body']);
$r = req('POST', "$base/src/app/dashboard/profile/index.php", ['csrf_token' => $token, 'action' => 'update_profile', 'nama' => 'E2E Baru', 'email' => $email], $cookie);
ok(str_contains($r['body'], 'Profil berhasil diperbarui') && str_contains($r['body'], 'E2E Baru'), 'FR-04 update profil', $r['err'] ?: "url={$r['url']}");

$r = req('GET', "$base/src/app/dashboard/profile/index.php", [], $cookie);
$token = csrf($r['body']);
$r = req('POST', "$base/src/app/dashboard/profile/index.php", ['csrf_token' => $token, 'action' => 'change_password', 'old_password' => $pass, 'new_password' => $pass2], $cookie);
ok(str_contains($r['body'], 'Password berhasil diubah'), 'FR-05 ubah password', $r['err'] ?: "url={$r['url']}");

$r = req('GET', "$base/src/app/dashboard/index.php", [], $cookie);
$token = csrf($r['body']);
$r = req('POST', "$base/src/app/(public)/auth/logout/index.php", ['csrf_token' => $token], $cookie);
ok(str_contains($r['url'], '/auth/login/index.php') && str_contains($r['body'], 'Anda berhasil keluar'), 'FR-03 logout', $r['err'] ?: "url={$r['url']}");

$r = req('GET', "$base/src/app/dashboard/index.php", [], $cookie);
ok(str_contains($r['url'], '/auth/login/index.php'), 'Guard setelah logout', $r['err'] ?: "url={$r['url']}");

require __DIR__ . '/../src/config/database.php';
$pdo = getConnection();
$pdo->prepare('DELETE FROM users WHERE email = :email')->execute(['email' => $email]);
@unlink($cookie);

exit($fail);
