<?php
$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$fail = 0;
$emails = [];
$cookies = [];

require __DIR__ . '/../src/config/database.php';
$pdo = getConnection();

function req(string $method, string $url, array $data = [], string $cookie = ''): array
{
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
    return $res;
}

function csrf(string $html): string
{
    return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function ok(bool $cond, string $name, string $detail = ''): void
{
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

function registerAndLogin(string $base, string $email, string $name, string $password, string $cookie): bool
{
    $r = req('GET', "$base/src/app/(public)/auth/register/index.php", [], $cookie);
    $r = req('POST', "$base/src/app/(public)/auth/register/index.php", [
        'csrf_token' => csrf($r['body']), 'nama' => $name, 'email' => $email, 'password' => $password,
    ], $cookie);
    if (!str_contains($r['body'], 'Registrasi berhasil')) {
        return false;
    }
    $r = req('GET', "$base/src/app/(public)/auth/login/index.php", [], $cookie);
    $r = req('POST', "$base/src/app/(public)/auth/login/index.php", [
        'csrf_token' => csrf($r['body']), 'email' => $email, 'password' => $password,
    ], $cookie);

    return str_contains($r['url'], '/dashboard/index.php');
}

function freshToken(string $base, string $path, string $cookie): string
{
    $r = req('GET', $base . $path, [], $cookie);
    return csrf($r['body']);
}

function findUserId(PDO $pdo, string $email): int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    return (int) $stmt->fetchColumn();
}

function findGoalId(PDO $pdo, int $userId, string $name): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM goals WHERE user_id = :user_id AND nama = :nama ORDER BY id DESC LIMIT 1');
    $stmt->execute(['user_id' => $userId, 'nama' => $name]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

function goalSavingsTotal(PDO $pdo, int $goalId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(jumlah), 0) FROM goal_savings WHERE goal_id = :goal_id');
    $stmt->execute(['goal_id' => $goalId]);
    return (float) $stmt->fetchColumn();
}

function cleanup(PDO $pdo, array $emails, array $cookies): void
{
    foreach ($emails as $email) {
        // goals -> goal_savings ikut terhapus via CASCADE.
        $pdo->prepare('DELETE FROM users WHERE email = :email')->execute(['email' => $email]);
    }
    foreach ($cookies as $cookie) {
        @unlink($cookie);
    }
}

$goalsPath = '/src/app/dashboard/goals/index.php';
$savingsPath = '/src/app/dashboard/goals/savings/index.php';

try {
    $suffix = time() . '-' . bin2hex(random_bytes(3));
    $emailA = "e2e-goals-a-$suffix@example.com";
    $emailB = "e2e-goals-b-$suffix@example.com";
    $emails = [$emailA, $emailB];
    $password = 'password123';

    $anonCookie = tempnam(sys_get_temp_dir(), 'hkgo');
    $cookieA = tempnam(sys_get_temp_dir(), 'hkgo');
    $cookieB = tempnam(sys_get_temp_dir(), 'hkgo');
    $cookies = [$anonCookie, $cookieA, $cookieB];

    // Negative: tanpa login diarahkan ke login.
    $r = req('GET', $base . $goalsPath, [], $anonCookie);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-23 tanpa login diarahkan ke halaman login', $r['url']);
    $r = req('GET', $base . $savingsPath . '?goal_id=1', [], $anonCookie);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-28 tanpa login diarahkan ke halaman login', $r['url']);

    ok(registerAndLogin($base, $emailA, 'E2E Target A', $password, $cookieA), 'Persiapan registrasi dan login user A', $emailA);
    ok(registerAndLogin($base, $emailB, 'E2E Target B', $password, $cookieB), 'Persiapan registrasi dan login user B', $emailB);
    $userIdA = findUserId($pdo, $emailA);
    $userIdB = findUserId($pdo, $emailB);

    $r = req('GET', $base . '/src/app/dashboard/index.php', [], $cookieA);
    ok(str_contains($r['body'], '/src/app/dashboard/goals/index.php'), 'Navigasi dasbor memuat tautan Target Tabungan');

    $r = req('GET', $base . $goalsPath, [], $cookieA);
    ok($r['status'] === 200 && str_contains($r['body'], 'Belum ada target tabungan'), 'FR-23 edge daftar kosong', "status={$r['status']}");

    // FR-24 positive: dengan dan tanpa tanggal target.
    $r = req('POST', $base . $goalsPath, [
        'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'create',
        'nama' => 'Laptop E2E', 'target_nominal' => '2000000', 'tanggal_target' => '2027-01-31',
    ], $cookieA);
    ok(str_contains($r['body'], 'Target tabungan berhasil ditambahkan.'), 'FR-24 tambah target valid', $r['err'] ?: $r['url']);
    ok(
        str_contains($r['body'], 'Laptop E2E') && str_contains($r['body'], 'Rp 2.000.000,00')
        && str_contains($r['body'], 'Rp 0,00') && str_contains($r['body'], '0,00%') && str_contains($r['body'], 'Belum tercapai'),
        'FR-23 target baru tampil dengan terkumpul 0, progres 0%',
        'body tidak memuat nilai terformat yang diharapkan'
    );
    $goalIdA = findGoalId($pdo, $userIdA, 'Laptop E2E');
    ok($goalIdA !== null, 'FR-24 target tersimpan di database');
    if ($goalIdA === null) {
        throw new RuntimeException('Goal user A tidak ditemukan.');
    }

    $r = req('POST', $base . $goalsPath, [
        'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'create',
        'nama' => 'Tanpa Tanggal E2E', 'target_nominal' => '500000', 'tanggal_target' => '',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Target tabungan berhasil ditambahkan.') && str_contains($r['body'], 'Tanpa Tanggal E2E'),
        'FR-24 tambah target tanpa tanggal target'
    );

    // FR-24 negative.
    $negatives = [
        ['nama kosong', ['nama' => '', 'target_nominal' => '1000', 'tanggal_target' => ''], 'Nama target wajib diisi.'],
        ['nominal nol', ['nama' => 'Nominal Nol', 'target_nominal' => '0', 'tanggal_target' => ''], 'Nominal target harus lebih besar dari 0.'],
        ['tanggal invalid', ['nama' => 'Tanggal Invalid', 'target_nominal' => '1000', 'tanggal_target' => '2026-02-30'], 'Tanggal target tidak valid.'],
    ];
    foreach ($negatives as [$label, $data, $message]) {
        $r = req('POST', $base . $goalsPath, [
            'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'create',
        ] + $data, $cookieA);
        ok(str_contains($r['body'], $message), "FR-24 negative: $label ditolak");
    }
    $r = req('POST', $base . $goalsPath, [
        'csrf_token' => 'invalid', 'action' => 'create',
        'nama' => 'CSRF Jahat', 'target_nominal' => '1000', 'tanggal_target' => '',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Permintaan tidak valid') && findGoalId($pdo, $userIdA, 'CSRF Jahat') === null,
        'FR-24 negative: CSRF invalid ditolak dan tidak tersimpan'
    );

    // FR-28 + FR-27 positive.
    $r = req('GET', $base . $savingsPath . '?goal_id=' . $goalIdA, [], $cookieA);
    ok(
        $r['status'] === 200 && str_contains($r['body'], 'Belum ada setoran untuk target ini.') && str_contains($r['body'], 'Rp 0,00'),
        'FR-28 edge target belum punya setoran',
        "status={$r['status']} url={$r['url']}"
    );

    $r = req('POST', $base . $savingsPath . '?goal_id=' . $goalIdA, [
        'csrf_token' => freshToken($base, $savingsPath . '?goal_id=' . $goalIdA, $cookieA), 'action' => 'create_saving',
        'goal_id' => (string) $goalIdA, 'jumlah' => '500000', 'tanggal' => '2026-12-01', 'catatan' => 'Setoran pertama',
    ], $cookieA);
    ok(str_contains($r['body'], 'Setoran berhasil ditambahkan.'), 'FR-27 tambah setoran valid', $r['url']);

    $r = req('POST', $base . $savingsPath . '?goal_id=' . $goalIdA, [
        'csrf_token' => freshToken($base, $savingsPath . '?goal_id=' . $goalIdA, $cookieA), 'action' => 'create_saving',
        'goal_id' => (string) $goalIdA, 'jumlah' => '250000', 'tanggal' => '2026-12-10', 'catatan' => '',
    ], $cookieA);
    ok(str_contains($r['body'], 'Setoran berhasil ditambahkan.'), 'FR-27 tambah setoran tanpa catatan');

    $r = req('GET', $base . $savingsPath . '?goal_id=' . $goalIdA, [], $cookieA);
    ok(
        str_contains($r['body'], 'Setoran pertama') && str_contains($r['body'], '2026-12-01')
        && str_contains($r['body'], 'Rp 750.000,00') && str_contains($r['body'], '37,50%') && str_contains($r['body'], 'Rp 1.250.000,00'),
        'FR-28 riwayat tampil dengan total terkumpul dan progres (BR-12)',
        'riwayat tidak memuat catatan/total/progres yang diharapkan'
    );

    $r = req('GET', $base . $goalsPath, [], $cookieA);
    ok(
        str_contains($r['body'], 'Rp 750.000,00') && str_contains($r['body'], 'Rp 1.250.000,00') && str_contains($r['body'], '37,50%'),
        'FR-23 daftar menampilkan terkumpul, sisa, progres'
    );

    // FR-27 negative.
    $savingNegatives = [
        ['jumlah nol', ['jumlah' => '0', 'tanggal' => '2026-12-11', 'catatan' => ''], 'Jumlah setoran harus lebih besar dari 0.'],
        ['tanggal invalid', ['jumlah' => '1000', 'tanggal' => '2026-02-30', 'catatan' => ''], 'Tanggal setoran tidak valid.'],
        ['catatan terlalu panjang', ['jumlah' => '1000', 'tanggal' => '2026-12-11', 'catatan' => str_repeat('a', 256)], 'Catatan maksimal 255 karakter.'],
    ];
    foreach ($savingNegatives as [$label, $data, $message]) {
        $r = req('POST', $base . $savingsPath . '?goal_id=' . $goalIdA, [
            'csrf_token' => freshToken($base, $savingsPath . '?goal_id=' . $goalIdA, $cookieA), 'action' => 'create_saving',
            'goal_id' => (string) $goalIdA,
        ] + $data, $cookieA);
        ok(str_contains($r['body'], $message), "FR-27 negative: $label ditolak");
    }
    $r = req('POST', $base . $savingsPath . '?goal_id=' . $goalIdA, [
        'csrf_token' => 'invalid', 'action' => 'create_saving',
        'goal_id' => (string) $goalIdA, 'jumlah' => '1000', 'tanggal' => '2026-12-11', 'catatan' => 'CSRF',
    ], $cookieA);
    ok(str_contains($r['body'], 'Permintaan tidak valid'), 'FR-27 negative: CSRF invalid ditolak');
    ok(abs(goalSavingsTotal($pdo, $goalIdA) - 750000.0) < 0.01, 'FR-27 negative: total setoran tidak berubah', 'total=' . goalSavingsTotal($pdo, $goalIdA));

    // BR-01: user B tidak dapat melihat/menambah setoran goal milik A.
    $r = req('GET', $base . $savingsPath . '?goal_id=' . $goalIdA, [], $cookieB);
    ok(
        str_contains($r['url'], '/dashboard/goals/index.php') && !str_contains($r['body'], 'Setoran pertama'),
        'FR-28 negative: goal milik user lain tidak dapat dibuka (BR-01)',
        $r['url']
    );
    $r = req('POST', $base . $savingsPath . '?goal_id=' . $goalIdA, [
        'csrf_token' => freshToken($base, $goalsPath, $cookieB), 'action' => 'create_saving',
        'goal_id' => (string) $goalIdA, 'jumlah' => '999000', 'tanggal' => '2026-12-11', 'catatan' => 'Milik orang',
    ], $cookieB);
    ok(
        str_contains($r['body'], 'Target tabungan tidak ditemukan.') && abs(goalSavingsTotal($pdo, $goalIdA) - 750000.0) < 0.01,
        'FR-27 negative: user lain tidak dapat menambah setoran (BR-01)'
    );

    // BR-14: setoran tidak menyentuh tabel transaksi.
    $reqCount = static fn (): float => (float) $pdo->query("SELECT COUNT(*) FROM transactions WHERE user_id = $userIdA")->fetchColumn();
    $before = $reqCount();
    req('POST', $base . $savingsPath . '?goal_id=' . $goalIdA, [
        'csrf_token' => freshToken($base, $savingsPath . '?goal_id=' . $goalIdA, $cookieA), 'action' => 'create_saving',
        'goal_id' => (string) $goalIdA, 'jumlah' => '1', 'tanggal' => '2026-12-12', 'catatan' => 'Uji BR-14',
    ], $cookieA);
    ok(abs($reqCount() - $before) < 0.01, 'BR-14: setoran tidak menambah transaksi', "before=$before after=" . $reqCount());

    // FR-25 positive + negative.
    $r = req('GET', $base . $goalsPath . '?edit=' . $goalIdA, [], $cookieA);
    ok(
        str_contains($r['body'], 'Ubah Target Tabungan') && str_contains($r['body'], 'value="Laptop E2E"')
        && str_contains($r['body'], 'value="2000000"') && str_contains($r['body'], '2027-01-31'),
        'FR-25 mode ubah terisi data tersimpan (prefill)'
    );

    $r = req('POST', $base . $goalsPath, [
        'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'update', 'goal_id' => (string) $goalIdA,
        'nama' => 'Laptop Baru E2E', 'target_nominal' => '3000000', 'tanggal_target' => '',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Target tabungan berhasil diperbarui.')
        && str_contains($r['body'], 'Laptop Baru E2E') && str_contains($r['body'], 'Rp 3.000.000,00'),
        'FR-25 ubah target valid (termasuk kosongkan tanggal)'
    );

    $r = req('POST', $base . $goalsPath, [
        'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'update', 'goal_id' => (string) $goalIdA,
        'nama' => 'Laptop Baru E2E', 'target_nominal' => '0', 'tanggal_target' => '',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Nominal target harus lebih besar dari 0.') && findGoalId($pdo, $userIdA, 'Laptop Baru E2E') === $goalIdA,
        'FR-25 negative: nominal invalid ditolak, data tetap'
    );

    $r = req('POST', $base . $goalsPath, [
        'csrf_token' => freshToken($base, $goalsPath, $cookieB), 'action' => 'update', 'goal_id' => (string) $goalIdA,
        'nama' => 'Hacked', 'target_nominal' => '1', 'tanggal_target' => '',
    ], $cookieB);
    ok(
        str_contains($r['body'], 'Target tabungan tidak ditemukan.') && findGoalId($pdo, $userIdA, 'Laptop Baru E2E') === $goalIdA,
        'FR-25 negative: ubah goal milik user lain ditolak (BR-01)'
    );

    $r = req('GET', $base . $goalsPath . '?edit=' . $goalIdA, [], $cookieB);
    ok(
        str_contains($r['url'], '/dashboard/goals/index.php') && str_contains($r['body'], 'Target tabungan tidak ditemukan.'),
        'FR-25 negative: edit goal milik user lain ditolak (BR-01)',
        $r['url']
    );

    // BR-12/BR-13: progres dibatasi 100% dan status tercapai saat terkumpul >= target.
    $r = req('POST', $base . $goalsPath, [
        'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'create',
        'nama' => 'Cap E2E', 'target_nominal' => '100000', 'tanggal_target' => '',
    ], $cookieA);
    $capId = findGoalId($pdo, $userIdA, 'Cap E2E');
    ok($capId !== null && str_contains($r['body'], 'Target tabungan berhasil ditambahkan.'), 'Persiapan target cap progres', 'cap=E2E');
    if ($capId !== null) {
        req('POST', $base . $savingsPath . '?goal_id=' . $capId, [
            'csrf_token' => freshToken($base, $savingsPath . '?goal_id=' . $capId, $cookieA), 'action' => 'create_saving',
            'goal_id' => (string) $capId, 'jumlah' => '150000', 'tanggal' => '2026-12-12', 'catatan' => 'Melebihi target',
        ], $cookieA);
        $r = req('GET', $base . $goalsPath, [], $cookieA);
        ok(
            str_contains($r['body'], '100,00%') && str_contains($r['body'], 'Tercapai') && str_contains($r['body'], 'Rp 150.000,00'),
            'BR-12/BR-13: progres maksimal 100% dan status tercapai'
        );
    }

    // FR-26 positive + negative.
    req('POST', $base . $goalsPath, [
        'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'create',
        'nama' => 'Hapus E2E', 'target_nominal' => '100000', 'tanggal_target' => '',
    ], $cookieA);
    $deleteId = findGoalId($pdo, $userIdA, 'Hapus E2E');
    ok($deleteId !== null, 'Persiapan target yang akan dihapus');
    if ($deleteId !== null) {
        req('POST', $base . $savingsPath . '?goal_id=' . $deleteId, [
            'csrf_token' => freshToken($base, $savingsPath . '?goal_id=' . $deleteId, $cookieA), 'action' => 'create_saving',
            'goal_id' => (string) $deleteId, 'jumlah' => '50000', 'tanggal' => '2026-12-12', 'catatan' => 'Akan terhapus',
        ], $cookieA);

        $r = req('POST', $base . $goalsPath, [
            'csrf_token' => freshToken($base, $goalsPath, $cookieB), 'action' => 'delete', 'goal_id' => (string) $deleteId,
        ], $cookieB);
        ok(
            str_contains($r['body'], 'Target tabungan tidak ditemukan.') && findGoalId($pdo, $userIdA, 'Hapus E2E') === $deleteId,
            'FR-26 negative: hapus goal milik user lain ditolak (BR-01)'
        );

        $r = req('POST', $base . $goalsPath, [
            'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'delete', 'goal_id' => '999999999',
        ], $cookieA);
        ok(
            str_contains($r['body'], 'Target tabungan tidak ditemukan.') && !str_contains($r['body'], 'SQLSTATE'),
            'FR-26 negative: hapus ID tidak ada tanpa error SQL mentah'
        );

        $r = req('POST', $base . $goalsPath, [
            'csrf_token' => freshToken($base, $goalsPath, $cookieA), 'action' => 'delete', 'goal_id' => (string) $deleteId,
        ], $cookieA);
        ok(
            str_contains($r['body'], 'Target tabungan berhasil dihapus.') && !str_contains($r['body'], 'Hapus E2E')
            && findGoalId($pdo, $userIdA, 'Hapus E2E') === null && abs(goalSavingsTotal($pdo, $deleteId)) < 0.01,
            'FR-26 hapus target beserta seluruh riwayat setoran'
        );

        $r = req('GET', $base . $savingsPath . '?goal_id=' . $deleteId, [], $cookieA);
        ok(
            str_contains($r['url'], '/dashboard/goals/index.php') && !str_contains($r['body'], 'Akan terhapus'),
            'FR-26 riwayat target terhapus tidak dapat diakses'
        );
    }
} catch (Throwable $e) {
    ok(false, 'Test berhenti karena error', $e->getMessage());
} finally {
    cleanup($pdo, $emails, $cookies);
}

exit($fail);
