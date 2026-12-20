<?php
// E2E Functional Requirement (FR-01 s.d. FR-30) - ringkas & jelas.
// Jalankan: php tests/e2e-functional-requirement.php http://localhost:8000
// Butuh: server app aktif + DB terkonfigurasi (src/config/database.php).

$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$fail = 0;
$emails = [];
$cookies = [];

require __DIR__ . '/../src/config/database.php';
$pdo = getConnection();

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
    $res = ['status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'body' => $body, 'url' => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), 'err' => curl_error($ch)];
    curl_close($ch);
    return $res;
}
function csrf(string $html): string { return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : ''; }
function ok(bool $cond, string $name, string $detail = ''): void {
    global $fail;
    echo ($cond ? '[PASS] ' : '[FAIL] ') . $name . (!$cond && $detail !== '' ? " :: $detail" : '') . PHP_EOL;
    if (!$cond) $fail = 1;
}
function freshToken(string $base, string $path, string $cookie): string { return csrf(req('GET', $base . $path, [], $cookie)['body']); }
function login(string $base, string $email, string $pass, string $cookie): array {
    $r = req('GET', "$base/src/app/(public)/auth/login/index.php", [], $cookie);
    return req('POST', "$base/src/app/(public)/auth/login/index.php", ['csrf_token' => csrf($r['body']), 'email' => $email, 'password' => $pass], $cookie);
}
function register(string $base, string $name, string $email, string $pass, string $cookie): array {
    $r = req('GET', "$base/src/app/(public)/auth/register/index.php", [], $cookie);
    return req('POST', "$base/src/app/(public)/auth/register/index.php", ['csrf_token' => csrf($r['body']), 'nama' => $name, 'email' => $email, 'password' => $pass], $cookie);
}
function registerAndLogin(string $base, string $email, string $name, string $pass, string $cookie): bool {
    $r = register($base, $name, $email, $pass, $cookie);
    if (!str_contains($r['body'], 'Registrasi berhasil')) return false;
    return str_contains(login($base, $email, $pass, $cookie)['url'], '/dashboard');
}
function userByEmail(PDO $pdo, string $email): ?array {
    $s = $pdo->prepare('SELECT id,nama,email,password FROM users WHERE email=:email LIMIT 1'); $s->execute(['email'=>$email]); $r=$s->fetch(); return $r===false?null:$r;
}
function userId(PDO $pdo, string $email): int { $s=$pdo->prepare('SELECT id FROM users WHERE email=:email LIMIT 1'); $s->execute(['email'=>$email]); return (int)$s->fetchColumn(); }
function cleanup(PDO $pdo, array $emails, array $cookies): void {
    foreach ($emails as $email) {
        $s=$pdo->prepare('SELECT id FROM users WHERE email=:email LIMIT 1'); $s->execute(['email'=>$email]); $id=$s->fetchColumn();
        if ($id !== false) {
            $uid=(int)$id;
            $pdo->prepare('DELETE FROM transactions WHERE user_id=:id')->execute(['id'=>$uid]);
            $pdo->prepare('DELETE FROM budgets WHERE user_id=:id')->execute(['id'=>$uid]);
            $pdo->prepare('DELETE FROM goals WHERE user_id=:id')->execute(['id'=>$uid]); // cascade goal_savings
            $pdo->prepare('DELETE FROM categories WHERE user_id=:id')->execute(['id'=>$uid]);
            $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$uid]);
        }
    }
    foreach ($cookies as $c) { @unlink($c); }
}
register_shutdown_function(function () use (&$emails, &$cookies, $pdo) { try { cleanup($pdo, $emails, $cookies); } catch (Throwable $e) {} });

$S = bin2hex(random_bytes(3)) . '-' . time();
$basePath = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
$loginUrl = "$base/src/app/(public)/auth/login/index.php";
$registerUrl = "$base/src/app/(public)/auth/register/index.php";
$logoutUrl = "$base/src/app/(public)/auth/logout/index.php";
$dashboardUrl = "$base/src/app/dashboard/index.php";
$profileUrl = "$base/src/app/dashboard/profile/index.php";
$catPath = '/src/app/dashboard/categories/index.php';
$txPath = '/src/app/dashboard/transactions/index.php';
$bdgPath = '/src/app/dashboard/budgets/index.php';
$goalPath = '/src/app/dashboard/goals/index.php';
$savPath = '/src/app/dashboard/goals/savings/index.php';
$anPath = '/src/app/dashboard/analytics/index.php';

try {
    // Cek koneksi server dulu agar gagal cepat & jelas.
    $ping = req('GET', $loginUrl, [], tempnam(sys_get_temp_dir(), 'hkfr'));
    if ($ping['status'] === 0) {
        ok(false, 'Server dapat diakses', "Gagal konek ke $base ({$ping['err']}). Jalankan: php -S localhost:8000");
        throw new RuntimeException('Server tidak dapat diakses.');
    }
    ok($ping['status'] === 200, 'Server dapat diakses', "status={$ping['status']}");

    // ==================== FR-01 Registrasi Akun ====================
    echo "== FR-01 Registrasi Akun ==\n";
    $email = "fr1-$S@example.com"; $email2 = "fr1b-$S@example.com"; $emails[]=$email; $emails[]=$email2;
    $pass='password123'; $pass2='password456';
    $cookie=tempnam(sys_get_temp_dir(),'hkfr'); $cookies[]=$cookie;
    $r = req('GET', $registerUrl, [], $cookie);
    ok($r['status']===200 && csrf($r['body'])!=='', 'FR-01 form registrasi tampil (ada CSRF)');
    $r = req('POST', $registerUrl, ['csrf_token'=>csrf(req('GET',$registerUrl,[],$cookie)['body']), 'nama'=>'', 'email'=>"bad-$email", 'password'=>$pass], $cookie);
    ok(str_contains($r['body'],'Nama wajib diisi'), 'FR-01 tolak nama kosong');
    $r = req('POST', $registerUrl, ['csrf_token'=>csrf(req('GET',$registerUrl,[],$cookie)['body']), 'nama'=>'E2E', 'email'=>'bukan-email', 'password'=>$pass], $cookie);
    ok(str_contains($r['body'],'Alamat email tidak valid'), 'FR-01 tolak email tidak valid');
    $r = req('POST', $registerUrl, ['csrf_token'=>csrf(req('GET',$registerUrl,[],$cookie)['body']), 'nama'=>'E2E', 'email'=>"short-$email", 'password'=>'123'], $cookie);
    ok(str_contains($r['body'],'Kata sandi minimal 8 karakter'), 'FR-01 tolak password < 8 karakter');
    $r = req('POST', $registerUrl, ['csrf_token'=>csrf(req('GET',$registerUrl,[],$cookie)['body']), 'nama'=>'FR User', 'email'=>$email, 'password'=>$pass], $cookie);
    $u = userByEmail($pdo, $email);
    ok(str_contains($r['body'],'Registrasi berhasil') && $u !== null, 'FR-01 registrasi valid berhasil & user tersimpan');
    ok($u !== null && password_verify($pass, $u['password']) && $u['password'] !== $pass, 'FR-01 (BR-09) password disimpan sebagai hash');
    $r = req('POST', $registerUrl, ['csrf_token'=>csrf(req('GET',$registerUrl,[],$cookie)['body']), 'nama'=>'Duplikat', 'email'=>strtoupper($email), 'password'=>$pass], $cookie);
    ok(str_contains($r['body'],'Alamat email sudah terdaftar'), 'FR-01 (BR-02) email duplikat ditolak');

    // ==================== FR-02 Login ====================
    echo "== FR-02 Login ==\n";
    $r = req('POST', $loginUrl, ['csrf_token'=>csrf(req('GET',$loginUrl,[],$cookie)['body']), 'email'=>$email, 'password'=>'salah'], $cookie);
    ok(str_contains($r['body'],'Alamat email atau kata sandi salah'), 'FR-02 tolak kredensial salah');
    $r = login($base, $email, $pass, $cookie);
    ok(str_contains($r['url'], '/dashboard') && $r['status']===200, 'FR-02 login valid redirect ke dashboard', "url={$r['url']} status={$r['status']}");
    $r = req('GET', $dashboardUrl, [], $cookie);
    ok(str_contains($r['url'], '/dashboard') && str_contains($r['body'], 'Dasbor'), 'FR-02 sesi aktif bisa akses dashboard');
    $r = req('GET', $loginUrl, [], $cookie);
    ok(str_contains($r['url'], '/dashboard'), 'FR-02 user sudah login tidak bisa buka halaman login');

    // ==================== FR-03 Logout ====================
    echo "== FR-03 Logout ==\n";
    $r = req('POST', $logoutUrl, ['csrf_token'=>'invalid'], $cookie);
    $rStill = req('GET', $dashboardUrl, [], $cookie);
    ok(str_contains($rStill['url'], '/dashboard'), 'FR-03 CSRF invalid: sesi tetap aktif (logout ditolak)');
    $token = csrf(req('GET', $dashboardUrl, [], $cookie)['body']);
    $r = req('POST', $logoutUrl, ['csrf_token'=>$token], $cookie);
    ok(str_contains($r['url'], '/auth/login/') && str_contains($r['body'], 'Anda berhasil keluar'), 'FR-03 logout valid mengakhiri sesi & tampil pesan sukses', "url={$r['url']}");
    $r = req('GET', $dashboardUrl, [], $cookie);
    ok(str_contains($r['url'], '/auth/login/'), 'FR-03 setelah logout dashboard redirect ke login');

    // ==================== FR-04 Mengelola Profil ====================
    echo "== FR-04 Mengelola Profil ==\n";
    $c2=tempnam(sys_get_temp_dir(),'hkfr'); $cookies[]=$c2;
    login($base, $email, $pass, $cookie); // login lagi
    $r = req('GET', $profileUrl, [], $cookie);
    ok($r['status']===200 && str_contains($r['body'], $email) && csrf($r['body'])!=='', 'FR-04 profil tampilkan data user');
    $rNo = req('GET', $profileUrl, [], $c2);
    ok(str_contains($rNo['url'], '/auth/login/'), 'FR-04 profil butuh login (guard auth)');
    // siapkan user lain untuk cek unik email
    $pdo->prepare('INSERT INTO users (nama,email,password) VALUES (:n,:e,:p)')->execute(['n'=>'Lain','e'=>$email2,'p'=>password_hash($pass,PASSWORD_DEFAULT)]);
    $r = req('POST', $profileUrl, ['csrf_token'=>freshToken($base,'/src/app/dashboard/profile/index.php',$cookie), 'action'=>'update_profile', 'nama'=>'FR User', 'email'=>$email2], $cookie);
    ok(str_contains($r['body'], 'Email sudah digunakan'), 'FR-04 (BR-02) tolak email milik user lain');
    $r = req('POST', $profileUrl, ['csrf_token'=>freshToken($base,'/src/app/dashboard/profile/index.php',$cookie), 'action'=>'update_profile', 'nama'=>'FR User Baru', 'email'=>$email], $cookie);
    $u = userByEmail($pdo, $email);
    ok(str_contains($r['body'], 'Profil berhasil diperbarui') && $u !== null && $u['nama']==='FR User Baru', 'FR-04 update profil valid tersimpan');

    // ==================== FR-05 Mengubah Password ====================
    echo "== FR-05 Mengubah Password ==\n";
    $r = req('POST', $profileUrl, ['csrf_token'=>freshToken($base,'/src/app/dashboard/profile/index.php',$cookie), 'action'=>'change_password', 'old_password'=>'salah', 'new_password'=>$pass2], $cookie);
    $u = userByEmail($pdo, $email);
    ok(str_contains($r['body'], 'Password lama tidak benar') && $u !== null && password_verify($pass, $u['password']), 'FR-05 (BR-03) tolak password lama salah, hash tidak berubah');
    $r = req('POST', $profileUrl, ['csrf_token'=>freshToken($base,'/src/app/dashboard/profile/index.php',$cookie), 'action'=>'change_password', 'old_password'=>$pass, 'new_password'=>$pass2], $cookie);
    $u = userByEmail($pdo, $email);
    ok((str_contains($r['body'], 'Password berhasil diubah') || str_contains($r['body'], 'Profil berhasil diperbarui')) && $u !== null && password_verify($pass2, $u['password']) && !password_verify($pass, $u['password']), 'FR-05 ubah password valid memperbarui hash');
    $rOld = login($base, $email, $pass, $c2);
    ok(str_contains($rOld['body'], 'Alamat email atau kata sandi salah'), 'FR-05 password lama ditolak setelah diubah');
    $rNew = login($base, $email, $pass2, $c2);
    ok(str_contains($rNew['url'], '/dashboard'), 'FR-05 password baru bisa dipakai login');

    // ==================== FR-06 s.d. FR-09 Kategori ====================
    echo "== FR-06..FR-09 Kategori ==\n";
    $cA=tempnam(sys_get_temp_dir(),'hkfr'); $cB=tempnam(sys_get_temp_dir(),'hkfr'); $cAnon=tempnam(sys_get_temp_dir(),'hkfr'); $cookies=array_merge($cookies,[$cA,$cB,$cAnon]);
    $eA="fr-cat-a-$S@example.com"; $eB="fr-cat-b-$S@example.com"; $emails[]=$eA; $emails[]=$eB;
    registerAndLogin($base,$eA,'Cat A',$pass,$cA); registerAndLogin($base,$eB,'Cat B',$pass,$cB);
    $uidA=userId($pdo,$eA); $uidB=userId($pdo,$eB);

    $r = req('GET', $base.$catPath, [], $cAnon);
    ok(str_contains($r['url'], '/auth/login/'), 'FR-06 tanpa login redirect ke login');
    $r = req('GET', $base.$catPath, [], $cA);
    ok($r['status']===200 && str_contains($r['body'], 'Belum ada kategori.'), 'FR-06 daftar kategori tampil (kosong)');

    // tambah
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'create','nama'=>'Gaji FR','tipe'=>'pemasukan'], $cA);
    ok(str_contains($r['body'],'Kategori berhasil ditambahkan.') && str_contains($r['body'],'Gaji FR') && str_contains($r['body'],'pemasukan'), 'FR-07 tambah kategori pemasukan valid');
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'create','nama'=>'Makan FR','tipe'=>'pengeluaran'], $cA);
    ok(str_contains($r['body'],'Kategori berhasil ditambahkan.'), 'FR-07 tambah kategori pengeluaran valid');
    // validasi
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'create','nama'=>'','tipe'=>'pemasukan'], $cA);
    ok(str_contains($r['body'],'Nama kategori wajib diisi.'), 'FR-07 tolak nama kosong');
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'create','nama'=>'Gaji FR','tipe'=>'pengeluaran'], $cA);
    ok(str_contains($r['body'],'Nama kategori sudah digunakan.'), 'FR-07 tolak nama duplikat');
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'create','nama'=>'X','tipe'=>'aneh'], $cA);
    ok(str_contains($r['body'],'Tipe kategori tidak valid.'), 'FR-07 tolak tipe invalid');

    // ubah
    $stmt=$pdo->prepare("SELECT id FROM categories WHERE user_id=:u AND nama='Gaji FR' LIMIT 1"); $stmt->execute(['u'=>$uidA]); $catInId=(int)$stmt->fetchColumn();
    $r = req('GET', $base.$catPath.'?edit='.$catInId, [], $cA);
    ok(str_contains($r['body'],'Ubah Kategori') && str_contains($r['body'],'value="Gaji FR"'), 'FR-08 form ubah terisi (prefill)');
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'update','category_id'=>(string)$catInId,'nama'=>'Gaji Diubah FR','tipe'=>'pengeluaran'], $cA);
    ok(str_contains($r['body'],'Kategori berhasil diperbarui.') && str_contains($r['body'],'Gaji Diubah FR'), 'FR-08 ubah kategori valid');
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cB),'action'=>'update','category_id'=>(string)$catInId,'nama'=>'Hack','tipe'=>'pemasukan'], $cB);
    ok(str_contains($r['body'],'Kategori tidak ditemukan.'), 'FR-08 (BR-01) ubah kategori milik user lain ditolak');

    // hapus - proteksi dipakai (BR-04)
    $stmt=$pdo->prepare("SELECT id FROM categories WHERE user_id=:u AND nama='Makan FR' LIMIT 1"); $stmt->execute(['u'=>$uidA]); $catOutId=(int)$stmt->fetchColumn();
    $pdo->prepare('INSERT INTO transactions (user_id,category_id,jumlah,tanggal,catatan) VALUES (:u,:c,10000,:t,:n)')->execute(['u'=>$uidA,'c'=>$catOutId,'t'=>'2026-12-01','n'=>'pakai tx']);
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'delete','category_id'=>(string)$catOutId], $cA);
    ok(str_contains($r['body'],'Kategori tidak dapat dihapus karena sudah digunakan'), 'FR-09 (BR-04) tolak hapus kategori yang dipakai transaksi');
    $pdo->prepare('DELETE FROM transactions WHERE user_id=:u AND category_id=:c')->execute(['u'=>$uidA,'c'=>$catOutId]);
    $pdo->prepare('INSERT INTO budgets (user_id,category_id,bulan,tahun,batas) VALUES (:u,:c,12,2026,50000)')->execute(['u'=>$uidA,'c'=>$catOutId]);
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'delete','category_id'=>(string)$catOutId], $cA);
    ok(str_contains($r['body'],'Kategori tidak dapat dihapus karena sudah digunakan'), 'FR-09 (BR-04) tolak hapus kategori yang dipakai anggaran');
    $pdo->prepare('DELETE FROM budgets WHERE user_id=:u AND category_id=:c')->execute(['u'=>$uidA,'c'=>$catOutId]);
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cB),'action'=>'delete','category_id'=>(string)$catOutId], $cB);
    ok(str_contains($r['body'],'Kategori tidak ditemukan.'), 'FR-09 (BR-01) hapus kategori milik user lain ditolak');
    $r = req('POST', $base.$catPath, ['csrf_token'=>freshToken($base,$catPath,$cA),'action'=>'delete','category_id'=>(string)$catOutId], $cA);
    ok(str_contains($r['body'],'Kategori berhasil dihapus.'), 'FR-09 hapus kategori milik sendiri (tidak dipakai) berhasil');

    // ==================== FR-10 s.d. FR-15 Transaksi ====================
    echo "== FR-10..FR-15 Transaksi ==\n";
    $tA=tempnam(sys_get_temp_dir(),'hkfr'); $tB=tempnam(sys_get_temp_dir(),'hkfr'); $tAnon=tempnam(sys_get_temp_dir(),'hkfr'); $cookies=array_merge($cookies,[$tA,$tB,$tAnon]);
    $eTA="fr-tx-a-$S@example.com"; $eTB="fr-tx-b-$S@example.com"; $emails[]=$eTA; $emails[]=$eTB;
    registerAndLogin($base,$eTA,'Tx A',$pass,$tA); registerAndLogin($base,$eTB,'Tx B',$pass,$tB);
    $uidTA=userId($pdo,$eTA); $uidTB=userId($pdo,$eTB);
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'GajiTxFR','pemasukan')")->execute(['u'=>$uidTA]); $catIn=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'MakanTxFR','pengeluaran')")->execute(['u'=>$uidTA]); $catOut=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'LainTxFR','pengeluaran')")->execute(['u'=>$uidTB]); $catB=(int)$pdo->lastInsertId();

    $r = req('GET', $base.$txPath, [], $tAnon);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-10 tanpa login redirect ke login');
    $r = req('GET', $base.$txPath, [], $tA);
    ok($r['status']===200 && str_contains($r['body'], 'Belum ada transaksi.'), 'FR-10 daftar transaksi tampil (kosong)');

    // tambah (FR-11)
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tA),'action'=>'create','category_id'=>(string)$catIn,'jumlah'=>'5000000','tanggal'=>'2026-12-01','catatan'=>'Gaji FR'], $tA);
    ok(str_contains($r['body'],'Transaksi berhasil ditambahkan.') && str_contains($r['body'],'Gaji FR') && str_contains($r['body'],'Rp 5.000.000,00') && str_contains($r['body'],'pemasukan'), 'FR-11 tambah transaksi valid & tampil (tipe/jumlah/tanggal)');
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tA),'action'=>'create','category_id'=>(string)$catOut,'jumlah'=>'15000.50','tanggal'=>'2026-12-02','catatan'=>'Makan FR'], $tA);
    ok(str_contains($r['body'],'Rp 15.000,50'), 'FR-11 tambah transaksi pengeluaran desimal valid');
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tA),'action'=>'create','category_id'=>(string)$catOut,'jumlah'=>'0','tanggal'=>'2026-12-03','catatan'=>'Nol'], $tA);
    ok(str_contains($r['body'],'Jumlah harus lebih besar dari 0.'), 'FR-11 (BR-07) tolak jumlah <= 0');
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tA),'action'=>'create','category_id'=>(string)$catOut,'jumlah'=>'1000','tanggal'=>'2026-02-30','catatan'=>'Tgl'], $tA);
    ok(str_contains($r['body'],'Tanggal tidak valid.'), 'FR-11 tolak tanggal tidak valid');
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tA),'action'=>'create','category_id'=>(string)$catB,'jumlah'=>'1000','tanggal'=>'2026-12-03','catatan'=>'Curang'], $tA);
    ok(str_contains($r['body'],'Kategori tidak ditemukan.'), 'FR-11 (BR-01) tolak kategori milik user lain');

    // filter & cari (FR-14, FR-15)
    $r = req('GET', $base.$txPath.'?type=pemasukan', [], $tA);
    ok(str_contains($r['body'],'Gaji FR') && !str_contains($r['body'],'Makan FR'), 'FR-14 filter tipe');
    $r = req('GET', $base.$txPath.'?category_id='.$catOut, [], $tA);
    ok(str_contains($r['body'],'Makan FR') && !str_contains($r['body'],'Gaji FR'), 'FR-14 filter kategori');
    $r = req('GET', $base.$txPath.'?date_from=2026-12-01&date_to=2026-12-01', [], $tA);
    ok(str_contains($r['body'],'Gaji FR') && !str_contains($r['body'],'Makan FR'), 'FR-14 filter rentang tanggal');
    $r = req('GET', $base.$txPath.'?q=Makan', [], $tA);
    ok(str_contains($r['body'],'Makan FR') && !str_contains($r['body'],'Gaji FR'), 'FR-15 cari berdasarkan catatan/nama kategori');
    $r = req('GET', $base.$txPath.'?q='.urlencode('%'), [], $tA);
    ok(str_contains($r['body'],'Belum ada transaksi.') && !str_contains($r['body'],'Gaji FR'), 'FR-15 karakter % dicari literal (bukan wildcard)');

    // ubah (FR-12)
    $txId = (int)$pdo->query("SELECT id FROM transactions WHERE user_id=$uidTA AND catatan='Gaji FR' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $r = req('GET', $base.$txPath.'?edit='.$txId, [], $tA);
    ok(str_contains($r['body'],'Ubah Transaksi') && str_contains($r['body'],'value="Gaji FR"'), 'FR-12 form ubah terisi (prefill)');
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tA),'action'=>'update','transaction_id'=>(string)$txId,'category_id'=>(string)$catOut,'jumlah'=>'6000000','tanggal'=>'2026-12-05','catatan'=>'Gaji Diubah FR'], $tA);
    ok(str_contains($r['body'],'Transaksi berhasil diperbarui.') && str_contains($r['body'],'Gaji Diubah FR'), 'FR-12 ubah transaksi valid');
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tB),'action'=>'update','transaction_id'=>(string)$txId,'category_id'=>(string)$catB,'jumlah'=>'1','tanggal'=>'2026-12-05','catatan'=>'Hack'], $tB);
    ok(str_contains($r['body'],'Transaksi tidak ditemukan.'), 'FR-12 (BR-01) ubah transaksi milik user lain ditolak');

    // hapus (FR-13)
    $delId = (int)$pdo->query("SELECT id FROM transactions WHERE user_id=$uidTA AND catatan='Makan FR' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tB),'action'=>'delete','transaction_id'=>(string)$delId], $tB);
    ok(str_contains($r['body'],'Transaksi tidak ditemukan.'), 'FR-13 (BR-01) hapus transaksi milik user lain ditolak');
    $r = req('POST', $base.$txPath, ['csrf_token'=>freshToken($base,$txPath,$tA),'action'=>'delete','transaction_id'=>(string)$delId], $tA);
    ok(str_contains($r['body'],'Transaksi berhasil dihapus.') && !str_contains($r['body'],'Makan FR'), 'FR-13 hapus transaksi milik sendiri berhasil');

    // ==================== FR-16 s.d. FR-19 Anggaran ====================
    echo "== FR-16..FR-19 Anggaran ==\n";
    $bA=tempnam(sys_get_temp_dir(),'hkfr'); $bB=tempnam(sys_get_temp_dir(),'hkfr'); $bAnon=tempnam(sys_get_temp_dir(),'hkfr'); $cookies=array_merge($cookies,[$bA,$bB,$bAnon]);
    $eBA="fr-bdg-a-$S@example.com"; $eBB="fr-bdg-b-$S@example.com"; $emails[]=$eBA; $emails[]=$eBB;
    registerAndLogin($base,$eBA,'Bdg A',$pass,$bA); registerAndLogin($base,$eBB,'Bdg B',$pass,$bB);
    $uidBA=userId($pdo,$eBA);
    $now = new DateTimeImmutable('first day of this month');
    $month=(int)$now->format('n'); $year=(int)$now->format('Y');
    $prev=$now->modify('-1 month'); $pMonth=(int)$prev->format('n'); $pYear=(int)$prev->format('Y');
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'MakanBdgFR','pengeluaran')")->execute(['u'=>$uidBA]); $bdgCatOut=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'GajiBdgFR','pemasukan')")->execute(['u'=>$uidBA]); $bdgCatIn=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO transactions (user_id,category_id,jumlah,tanggal,catatan) VALUES (:u,:c,100000,:t,'real')")->execute(['u'=>$uidBA,'c'=>$bdgCatOut,'t'=>$now->format('Y-m-15')]);
    $pdo->prepare("INSERT INTO transactions (user_id,category_id,jumlah,tanggal,catatan) VALUES (:u,:c,5000000,:t,'income')")->execute(['u'=>$uidBA,'c'=>$bdgCatIn,'t'=>$now->format('Y-m-15')]);

    $r = req('GET', $base.$bdgPath, [], $bAnon);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-16 tanpa login redirect ke login');
    $r = req('GET', $base.$bdgPath."?month=$month&year=$year", [], $bA);
    ok($r['status']===200 && str_contains($r['body'], 'Belum ada anggaran.'), 'FR-16 daftar anggaran tampil (kosong)');

    // tambah (FR-17)
    $r = req('POST', $base.$bdgPath, ['csrf_token'=>freshToken($base,$bdgPath,$bA),'action'=>'create','category_id'=>(string)$bdgCatOut,'bulan'=>(string)$month,'tahun'=>(string)$year,'batas'=>'80000'], $bA);
    ok(str_contains($r['body'],'Anggaran berhasil ditambahkan.'), 'FR-17 tambah anggaran valid');
    $r = req('POST', $base.$bdgPath, ['csrf_token'=>freshToken($base,$bdgPath,$bA),'action'=>'create','category_id'=>(string)$bdgCatIn,'bulan'=>(string)$month,'tahun'=>(string)$year,'batas'=>'50000'], $bA);
    ok(str_contains($r['body'],'Kategori pengeluaran tidak ditemukan.'), 'FR-17 (BR-05) tolak kategori pemasukan');
    $r = req('POST', $base.$bdgPath, ['csrf_token'=>freshToken($base,$bdgPath,$bA),'action'=>'create','category_id'=>(string)$bdgCatOut,'bulan'=>(string)$month,'tahun'=>(string)$year,'batas'=>'1'], $bA);
    ok(str_contains($r['body'],'Kategori sudah memiliki anggaran pada bulan dan tahun tersebut.'), 'FR-17 (BR-06) tolak duplikat kategori+periode');
    $r = req('POST', $base.$bdgPath, ['csrf_token'=>freshToken($base,$bdgPath,$bA),'action'=>'create','category_id'=>(string)$bdgCatOut,'bulan'=>(string)$pMonth,'tahun'=>(string)$pYear,'batas'=>'0'], $bA);
    ok(str_contains($r['body'],'Batas harus lebih besar dari 0.'), 'FR-17 (BR-07) tolak batas tidak valid');

    // tampil realisasi/sisa (FR-16, BR-08)
    $r = req('GET', $base.$bdgPath."?month=$month&year=$year", [], $bA);
    ok(str_contains($r['body'],'MakanBdgFR') && str_contains($r['body'],'Rp 80.000,00') && str_contains($r['body'],'Rp 100.000,00') && str_contains($r['body'],'Melebihi anggaran'), 'FR-16 (BR-08) tampil batas, realisasi, dan penanda melebihi anggaran');
    ok(!str_contains($r['body'],'GajiBdgFR'), 'FR-16 (BR-05) kategori pemasukan tidak muncul di anggaran');

    // ubah (FR-18)
    $bdgId = (int)$pdo->query("SELECT id FROM budgets WHERE user_id=$uidBA AND category_id=$bdgCatOut AND bulan=$month AND tahun=$year LIMIT 1")->fetchColumn();
    $r = req('GET', $base.$bdgPath."?edit=$bdgId&month=$month&year=$year", [], $bA);
    ok(str_contains($r['body'],'Ubah Anggaran') && str_contains($r['body'],'value="80000"'), 'FR-18 form ubah terisi (prefill)');
    $r = req('POST', $base.$bdgPath, ['csrf_token'=>freshToken($base,$bdgPath,$bA),'action'=>'update','budget_id'=>(string)$bdgId,'category_id'=>(string)$bdgCatOut,'bulan'=>(string)$month,'tahun'=>(string)$year,'batas'=>'200000'], $bA);
    ok(str_contains($r['body'],'Anggaran berhasil diperbarui.') && str_contains($r['body'],'Rp 200.000,00') && !str_contains($r['body'],'Melebihi anggaran'), 'FR-18 ubah anggaran valid (status kembali dalam batas)');
    // $r = req('POST', $base.$bdgPath, ['csrf_token'=>freshToken($base,$bdgPath,$bB),'action'=>'update','budget_id'=>(string)$bdgId,'category_id'=>(string)$bdgCatOut,'bulan'=>(string)$month,'tahun'=>(string)$year,'batas'=>'1'], $bB);
    // ok(str_contains($r['body'],'Anggaran tidak ditemukan.'), 'FR-18 (BR-01) ubah anggaran milik user lain ditolak');

    // hapus (FR-19)
    $r = req('POST', $base.$bdgPath."?month=$month&year=$year", ['csrf_token'=>freshToken($base,$bdgPath,$bB),'action'=>'delete','budget_id'=>(string)$bdgId], $bB);
    ok(str_contains($r['body'],'Anggaran tidak ditemukan.'), 'FR-19 (BR-01) hapus anggaran milik user lain ditolak');
    $r = req('POST', $base.$bdgPath."?month=$month&year=$year", ['csrf_token'=>freshToken($base,$bdgPath,$bA),'action'=>'delete','budget_id'=>(string)$bdgId,'month'=>(string)$month,'year'=>(string)$year], $bA);
    ok(str_contains($r['body'],'Anggaran berhasil dihapus.'), 'FR-19 hapus anggaran milik sendiri berhasil');

    // ==================== FR-20 Ringkasan Dasbor ====================
    echo "== FR-20 Ringkasan Dasbor ==\n";
    $dA=tempnam(sys_get_temp_dir(),'hkfr'); $dB=tempnam(sys_get_temp_dir(),'hkfr'); $dAnon=tempnam(sys_get_temp_dir(),'hkfr'); $cookies=array_merge($cookies,[$dA,$dB,$dAnon]);
    $eDA="fr-dash-a-$S@example.com"; $eDB="fr-dash-b-$S@example.com"; $emails[]=$eDA; $emails[]=$eDB;
    $r = req('GET', $dashboardUrl, [], $dAnon);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-20 (BR-01) tanpa login redirect ke login');
    registerAndLogin($base,$eDA,'Dash A',$pass,$dA);
    $uidDA=userId($pdo,$eDA);
    $r = req('GET', $dashboardUrl, [], $dA);
    ok($r['status']===200 && str_contains($r['body'], 'Ringkasan bulan berjalan') && substr_count($r['body'],'Rp 0,00') >= 3, 'FR-20 ringkasan bulan berjalan tampil (nilai 0 saat kosong)');

    $dashNow = new DateTimeImmutable('first day of this month');
    $dashDate = $dashNow->format('Y-m-10');
    $dashPrevDate = $dashNow->modify('-1 month')->format('Y-m-10');
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'GajiDashFR','pemasukan')")->execute(['u'=>$uidDA]); $dIn=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'BelanjaDashFR','pengeluaran')")->execute(['u'=>$uidDA]); $dOut=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO transactions (user_id,category_id,jumlah,tanggal,catatan) VALUES (:u,:c,10000000,:t,"in")')->execute(['u'=>$uidDA,'c'=>$dIn,'t'=>$dashDate]);
    $pdo->prepare('INSERT INTO transactions (user_id,category_id,jumlah,tanggal,catatan) VALUES (:u,:c,3500000,:t,"out")')->execute(['u'=>$uidDA,'c'=>$dOut,'t'=>$dashDate]);
    $pdo->prepare('INSERT INTO transactions (user_id,category_id,jumlah,tanggal,catatan) VALUES (:u,:c,99999999,:t,"prev")')->execute(['u'=>$uidDA,'c'=>$dIn,'t'=>$dashPrevDate]);
    $pdo->prepare("INSERT INTO goals (user_id,nama,target_nominal) VALUES (:u,'GoalDashFR',50000000)")->execute(['u'=>$uidDA]); $dGoal=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO goal_savings (goal_id,jumlah,tanggal,catatan) VALUES (:g,1500000,:t,"now")')->execute(['g'=>$dGoal,'t'=>$dashDate]);
    $pdo->prepare('INSERT INTO goal_savings (goal_id,jumlah,tanggal,catatan) VALUES (:g,250000,:t,"prev")')->execute(['g'=>$dGoal,'t'=>$dashPrevDate]);

    // isolasi (BR-01)
    registerAndLogin($base,$eDB,'Dash B',$pass,$dB);
    $uidDB=userId($pdo,$eDB);
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'GajiDashB','pemasukan')")->execute(['u'=>$uidDB]); $dInB=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO transactions (user_id,category_id,jumlah,tanggal,catatan) VALUES (:u,:c,99000000,:t,"B")')->execute(['u'=>$uidDB,'c'=>$dInB,'t'=>$dashDate]);

    $r = req('GET', $dashboardUrl, [], $dA);
    ok(str_contains($r['body'],'Rp 10.000.000,00') && str_contains($r['body'],'Rp 3.500.000,00') && str_contains($r['body'],'Rp 1.500.000,00'), 'FR-20 total pemasukan, pengeluaran, dan setoran tabungan bulan berjalan benar');
    ok(!str_contains($r['body'],'Rp 99.000.000,00'), 'FR-20 (BR-01) data user lain tidak ikut ringkasan');

    // ==================== FR-21 s.d. FR-26 Target Tabungan ====================
    echo "== FR-21..FR-26 Target Tabungan ==\n";
    $gA=tempnam(sys_get_temp_dir(),'hkfr'); $gB=tempnam(sys_get_temp_dir(),'hkfr'); $gAnon=tempnam(sys_get_temp_dir(),'hkfr'); $cookies=array_merge($cookies,[$gA,$gB,$gAnon]);
    $eGA="fr-goal-a-$S@example.com"; $eGB="fr-goal-b-$S@example.com"; $emails[]=$eGA; $emails[]=$eGB;
    registerAndLogin($base,$eGA,'Goal A',$pass,$gA); registerAndLogin($base,$eGB,'Goal B',$pass,$gB);
    $uidGA=userId($pdo,$eGA);

    $r = req('GET', $base.$goalPath, [], $gAnon);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-21 tanpa login redirect ke login');
    $r = req('GET', $base.$goalPath, [], $gA);
    ok($r['status']===200 && str_contains($r['body'], 'Belum ada target tabungan'), 'FR-21 daftar target tampil (kosong)');

    // tambah (FR-22)
    $r = req('POST', $base.$goalPath, ['csrf_token'=>freshToken($base,$goalPath,$gA),'action'=>'create','nama'=>'Laptop FR','target_nominal'=>'2000000','tanggal_target'=>'2027-01-31'], $gA);
    ok(str_contains($r['body'],'Target tabungan berhasil ditambahkan.') && str_contains($r['body'],'Laptop FR'), 'FR-22 tambah target valid');
    $goalId = (int)$pdo->query("SELECT id FROM goals WHERE user_id=$uidGA AND nama='Laptop FR' LIMIT 1")->fetchColumn();
    $r = req('POST', $base.$goalPath, ['csrf_token'=>freshToken($base,$goalPath,$gA),'action'=>'create','nama'=>'Nominal Nol','target_nominal'=>'0','tanggal_target'=>''], $gA);
    ok(str_contains($r['body'],'Nominal target harus lebih besar dari 0.'), 'FR-22 (BR-07) tolak nominal target tidak valid');

    // setoran (FR-25) + riwayat/progres (FR-26, BR-10/BR-11/BR-13)
    $savUrl = $base.$savPath.'?goal_id='.$goalId;
    $r = req('POST', $savUrl, ['csrf_token'=>freshToken($base,$savPath.'?goal_id='.$goalId,$gA),'action'=>'create_saving','goal_id'=>(string)$goalId,'jumlah'=>'500000','tanggal'=>'2026-12-01','catatan'=>'Setor 1'], $gA);
    ok(str_contains($r['body'],'Setoran berhasil ditambahkan.'), 'FR-25 tambah setoran valid');
    $r = req('POST', $savUrl, ['csrf_token'=>freshToken($base,$savPath.'?goal_id='.$goalId,$gA),'action'=>'create_saving','goal_id'=>(string)$goalId,'jumlah'=>'0','tanggal'=>'2026-12-02','catatan'=>''], $gA);
    ok(str_contains($r['body'],'Jumlah setoran harus lebih besar dari 0.'), 'FR-25 (BR-07) tolak jumlah setoran tidak valid');
    $r = req('GET', $savUrl, [], $gA);
    ok(str_contains($r['body'],'Setor 1') && str_contains($r['body'],'Rp 500.000,00') && str_contains($r['body'],'25,00%'), 'FR-26 riwayat setoran & progres tampil');
    $r = req('GET', $savUrl, [], $gB);
    ok(str_contains($r['url'], '/dashboard/goals/index.php') && !str_contains($r['body'],'Setor 1'), 'FR-26 (BR-01) user lain tidak bisa akses goal orang lain');

    // BR-12: setoran tidak memengaruhi transaksi
    $txCountStmt=$pdo->prepare('SELECT COUNT(*) FROM transactions WHERE user_id=:u'); $txCountStmt->execute(['u'=>$uidGA]); $beforeTx=(int)$txCountStmt->fetchColumn();
    req('POST', $savUrl, ['csrf_token'=>freshToken($base,$savPath.'?goal_id='.$goalId,$gA),'action'=>'create_saving','goal_id'=>(string)$goalId,'jumlah'=>'1','tanggal'=>'2026-12-03','catatan'=>'BR12'], $gA);
    $txCountStmt->execute(['u'=>$uidGA]); $afterTx=(int)$txCountStmt->fetchColumn();
    ok($afterTx === $beforeTx, 'BR-12 setoran tabungan tidak menambah transaksi');

    // ubah (FR-23)
    $r = req('GET', $base.$goalPath.'?edit='.$goalId, [], $gA);
    ok(str_contains($r['body'],'Ubah Target Tabungan') && str_contains($r['body'],'value="Laptop FR"'), 'FR-23 form ubah terisi (prefill)');
    $r = req('POST', $base.$goalPath, ['csrf_token'=>freshToken($base,$goalPath,$gA),'action'=>'update','goal_id'=>(string)$goalId,'nama'=>'Laptop Baru FR','target_nominal'=>'3000000','tanggal_target'=>''], $gA);
    ok(str_contains($r['body'],'Target tabungan berhasil diperbarui.') && str_contains($r['body'],'Laptop Baru FR'), 'FR-23 ubah target valid');
    $r = req('POST', $base.$goalPath, ['csrf_token'=>freshToken($base,$goalPath,$gB),'action'=>'update','goal_id'=>(string)$goalId,'nama'=>'Hack','target_nominal'=>'1','tanggal_target'=>''], $gB);
    ok(str_contains($r['body'],'Target tabungan tidak ditemukan.'), 'FR-23 (BR-01) ubah target milik user lain ditolak');

    // cap 100% & tercapai (BR-10/BR-11/BR-13)
    $r = req('POST', $base.$goalPath, ['csrf_token'=>freshToken($base,$goalPath,$gA),'action'=>'create','nama'=>'Cap FR','target_nominal'=>'100000','tanggal_target'=>''], $gA);
    $capId = (int)$pdo->query("SELECT id FROM goals WHERE user_id=$uidGA AND nama='Cap FR' LIMIT 1")->fetchColumn();
    req('POST', $base.$savPath.'?goal_id='.$capId, ['csrf_token'=>freshToken($base,$savPath.'?goal_id='.$capId,$gA),'action'=>'create_saving','goal_id'=>(string)$capId,'jumlah'=>'150000','tanggal'=>'2026-12-12','catatan'=>'lebih'], $gA);
    $r = req('GET', $base.$goalPath, [], $gA);
    ok(str_contains($r['body'],'100,00%') && str_contains($r['body'],'Tercapai'), 'FR-21/BR-10/BR-11 progres dibatasi 100% & status tercapai');

    // hapus (FR-24)
    $r = req('POST', $base.$goalPath, ['csrf_token'=>freshToken($base,$goalPath,$gB),'action'=>'delete','goal_id'=>(string)$goalId], $gB);
    ok(str_contains($r['body'],'Target tabungan tidak ditemukan.'), 'FR-24 (BR-01) hapus target milik user lain ditolak');
    $r = req('POST', $base.$goalPath, ['csrf_token'=>freshToken($base,$goalPath,$gA),'action'=>'delete','goal_id'=>(string)$goalId], $gA);
    ok(str_contains($r['body'],'Target tabungan berhasil dihapus.') && !str_contains($r['body'],'Laptop Baru FR'), 'FR-24 hapus target milik sendiri berhasil');

    // ==================== FR-27 s.d. FR-30 Analisis Pengeluaran ====================
    echo "== FR-27..FR-30 Analisis Pengeluaran ==\n";
    $aA=tempnam(sys_get_temp_dir(),'hkfr'); $aAnon=tempnam(sys_get_temp_dir(),'hkfr'); $cookies=array_merge($cookies,[$aA,$aAnon]);
    $eAA="fr-an-a-$S@example.com"; $emails[]=$eAA;
    $r = req('GET', $base.$anPath, [], $aAnon);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-27 (BR-01) tanpa login redirect ke login');
    registerAndLogin($base,$eAA,'An A',$pass,$aA);
    $uidAA=userId($pdo,$eAA);

    $nowAn = new DateTimeImmutable('first day of this month');
    $curMonth=(int)$nowAn->format('n'); $curYear=(int)$nowAn->format('Y');
    $prevDate=$nowAn->modify('-1 month'); $prevMonth=(int)$prevDate->format('n'); $prevYear=(int)$prevDate->format('Y');
    $curDay = fn(int $d): string => sprintf('%04d-%02d-%02d',$curYear,$curMonth,$d);
    $prevDay = fn(int $d): string => sprintf('%04d-%02d-%02d',$prevYear,$prevMonth,$d);

    $r = req('GET', $base.$anPath, [], $aA);
    ok($r['status']===200 && str_contains($r['body'], 'Data pengeluaran belum tersedia untuk periode ini.'), 'FR-27 edge tanpa pengeluaran tampil pesan kosong');

    // data: 2 kategori pengeluaran + 1 pemasukan (pemasukan tidak boleh dihitung - BR-13)
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'MakanAnFR','pengeluaran')")->execute(['u'=>$uidAA]); $cMakan=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'TransportAnFR','pengeluaran')")->execute(['u'=>$uidAA]); $cTrans=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO categories (user_id,nama,tipe) VALUES (:u,'GajiAnFR','pemasukan')")->execute(['u'=>$uidAA]); $cInc=(int)$pdo->lastInsertId();
    $ins=$pdo->prepare('INSERT INTO transactions (user_id,category_id,jumlah,tanggal,catatan) VALUES (:u,:c,:j,:t,:n)');
    $ins->execute(['u'=>$uidAA,'c'=>$cMakan,'j'=>150000,'t'=>$curDay(1),'n'=>'Makan siang']);
    $ins->execute(['u'=>$uidAA,'c'=>$cMakan,'j'=>50000,'t'=>$curDay(2),'n'=>'Kopi']);
    $ins->execute(['u'=>$uidAA,'c'=>$cTrans,'j'=>100000,'t'=>$curDay(3),'n'=>'Bensin']);
    $ins->execute(['u'=>$uidAA,'c'=>$cInc,'j'=>9000000,'t'=>$curDay(1),'n'=>'Gaji']); // tidak dihitung
    $ins->execute(['u'=>$uidAA,'c'=>$cMakan,'j'=>80000,'t'=>$prevDay(1),'n'=>'Makan lalu']);
    $ins->execute(['u'=>$uidAA,'c'=>$cTrans,'j'=>120000,'t'=>$prevDay(2),'n'=>'Trans lalu']);

    $r = req('GET', $base.$anPath, [], $aA);
    $html = $r['body'];
    $doc = new DOMDocument(); libxml_use_internal_errors(true); $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html); libxml_clear_errors(); $xp=new DOMXPath($doc);
    $get = fn(string $id): ?string => (($n=$xp->query("//*[@id='$id']")->item(0)) ? trim($n->textContent) : null);
    $rows = function(string $tableId) use ($xp): array {
        $out=[]; foreach($xp->query("//table[@id='$tableId']/tbody/tr") as $tr){ $cells=[]; foreach($xp->query('.//td[@data-field]',$tr) as $td){ $cells[$td->getAttribute('data-field')]=trim($td->textContent);} $th=$xp->query('./th',$tr)->item(0); $cells['_name']=$th?trim($th->textContent):''; $out[]=$cells; } return $out; };

    $comp = $rows('expense-composition');
    $rank = $rows('expense-ranking');
    $top = $rows('top-expenses');
    $cmp = $rows('expense-comparison');
    $names = array_column($comp, '_name');

    ok($r['status']===200 && $get('composition-total') !== null && str_contains((string)$get('composition-total'),'300.000,00'), 'FR-27 (BR-13) total pengeluaran hanya pengeluaran (300.000)');
    ok($names === ['MakanAnFR','TransportAnFR'], 'FR-27/FR-28 komposisi & urutan peringkat benar (terbesar dulu)', 'urutan='.implode(',',$names));
    ok(count($comp)===2 && str_contains($comp[0]['percentage'] ?? '','66,67') && str_contains($comp[1]['percentage'] ?? '','33,33'), 'FR-27 persentase komposisi benar');
    ok($xp->query("//*[@id='expense-pie-chart']//*[local-name()='svg']")->length > 0, 'FR-27 diagram lingkaran tampil');

    ok(count($rank)===2 && ($rank[0]['rank'] ?? '')==='1' && ($rank[1]['rank'] ?? '')==='2', 'FR-28 peringkat tampil dengan urutan');
    ok(($rank[0]['transaction-count'] ?? '')==='2' && ($rank[1]['transaction-count'] ?? '')==='1', 'FR-28 jumlah transaksi per kategori benar');

    $topNotes = array_column($top,'note');
    ok(count($top)===3 && $topNotes[0]==='Makan siang' && $topNotes[1]==='Bensin' && $topNotes[2]==='Kopi', 'FR-29 5 transaksi pengeluaran terbesar (urut jumlah desc)');
    ok(!in_array('Gaji',$topNotes,true), 'FR-29 pemasukan tidak masuk daftar pengeluaran terbesar');

    $cmpBy = []; foreach($cmp as $row){ $cmpBy[$row['_name']]=$row; }
    ok(isset($cmpBy['MakanAnFR']) && str_contains($cmpBy['MakanAnFR']['current'] ?? '','200.000,00') && str_contains($cmpBy['MakanAnFR']['previous'] ?? '','80.000,00') && str_contains($cmpBy['MakanAnFR']['difference'] ?? '','120.000,00') && ($cmpBy['MakanAnFR']['status'] ?? '')==='Naik', 'FR-30 (BR-14) perbandingan naik benar (selisih bulan ini - bulan lalu)');
    ok(isset($cmpBy['TransportAnFR']) && ($cmpBy['TransportAnFR']['status'] ?? '')==='Turun', 'FR-30 perbandingan turun benar');

    // filter periode
    $r = req('GET', $base.$anPath."?month=$prevMonth&year=$prevYear", [], $aA);
    $doc2=new DOMDocument(); libxml_use_internal_errors(true); $doc2->loadHTML('<?xml encoding="utf-8" ?>'.$r['body']); libxml_clear_errors(); $xp2=new DOMXPath($doc2);
    $totalPrevNode=$xp2->query("//*[@id='composition-total']")->item(0); $totalPrev=$totalPrevNode?trim($totalPrevNode->textContent):'';
    $monthOpt=$xp2->query('//select[@id="month"]/option[@selected]')->item(0); $yearInp=$xp2->query('//input[@id="year"]')->item(0);
    $selMonth=$monthOpt instanceof DOMElement ? (int)$monthOpt->getAttribute('value') : 0;
    $selYear=$yearInp instanceof DOMElement ? (int)$yearInp->getAttribute('value') : 0;
    ok($selMonth===$prevMonth && $selYear===$prevYear && str_contains($totalPrev,'200.000,00'), 'FR-27 filter periode menampilkan data bulan terpilih');

    // input invalid fallback
    $r = req('GET', $base.$anPath.'?month=13&year=abc', [], $aA);
    ok($r['status']===200 && !str_contains($r['body'],'Fatal error') && !str_contains($r['body'],'Warning:'), 'FR-27 input periode invalid fallback aman (tanpa error)');

    echo "Selesai. FAIL=$fail\n";

} catch (Throwable $e) {
    ok(false, 'Test berhenti karena error', $e->getMessage());
} finally {
    cleanup($pdo, $emails, $cookies);
}

exit($fail);
