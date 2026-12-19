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
    $res = [
        'status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'body' => $body,
        'url' => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
        'err' => (string) curl_error($ch),
    ];
    curl_close($ch);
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

    return str_contains($r['url'], '/src/app/dashboard/');
}

function freshToken(string $base, string $path, string $cookie): string
{
    return csrf(req('GET', $base . $path, [], $cookie)['body']);
}

function findUserId(PDO $pdo, string $email): int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    return (int) $stmt->fetchColumn();
}

function findCategory(PDO $pdo, int $userId, string $name): ?array
{
    $stmt = $pdo->prepare('SELECT id, user_id, nama, tipe FROM categories WHERE user_id = :user_id AND nama = :nama LIMIT 1');
    $stmt->execute(['user_id' => $userId, 'nama' => $name]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function categoryCount(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);
    return (int) $stmt->fetchColumn();
}

function cleanup(PDO $pdo, array $emails, array $cookies): void
{
    foreach ($emails as $email) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $userId = (int) $stmt->fetchColumn();
        if ($userId === 0) {
            continue;
        }
        // FK kategori RESTRICT: transaksi dan anggaran wajib dihapus sebelum user (dan kategarinya).
        $pdo->prepare('DELETE FROM transactions WHERE user_id = :user_id')->execute(['user_id' => $userId]);
        $pdo->prepare('DELETE FROM budgets WHERE user_id = :user_id')->execute(['user_id' => $userId]);
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);
    }
    foreach ($cookies as $cookie) {
        @unlink($cookie);
    }
}

$categoryPath = '/src/app/dashboard/categories/index.php';

try {
    $suffix = time() . '-' . bin2hex(random_bytes(3));
    $emailA = "e2e-cat-a-$suffix@example.com";
    $emailB = "e2e-cat-b-$suffix@example.com";
    $emails = [$emailA, $emailB];
    $password = 'password123';

    $anonCookie = tempnam(sys_get_temp_dir(), 'hkcat');
    $cookieA = tempnam(sys_get_temp_dir(), 'hkcat');
    $cookieB = tempnam(sys_get_temp_dir(), 'hkcat');
    $cookies = [$anonCookie, $cookieA, $cookieB];

    $r = req('GET', $base . $categoryPath, [], $anonCookie);
    ok(str_contains($r['url'], '/auth/login/'), 'FR-06 tanpa login diarahkan ke halaman login', $r['url']);

    ok(registerAndLogin($base, $emailA, 'E2E Kategori A', $password, $cookieA), 'Persiapan registrasi dan login user A', $emailA);
    ok(registerAndLogin($base, $emailB, 'E2E Kategori B', $password, $cookieB), 'Persiapan registrasi dan login user B', $emailB);
    $userIdA = findUserId($pdo, $emailA);
    $userIdB = findUserId($pdo, $emailB);

    $r = req('GET', $base . '/src/app/dashboard/index.php', [], $cookieA);
    ok(str_contains($r['body'], '/src/app/dashboard/categories/'), 'Navigasi dasbor memuat tautan Kategori');

    $r = req('GET', $base . $categoryPath, [], $cookieA);
    ok($r['status'] === 200 && str_contains($r['body'], 'Belum ada kategori.'), 'FR-06 edge daftar kosong', "status={$r['status']}");

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'create',
        'nama' => 'Gaji E2E', 'tipe' => 'pemasukan',
    ], $cookieA);
    ok(str_contains($r['body'], 'Kategori berhasil ditambahkan.'), 'FR-07 tambah kategori pemasukan valid', $r['err'] ?: $r['url']);
    ok(
        str_contains($r['body'], 'Gaji E2E') && str_contains($r['body'], 'pemasukan'),
        'FR-06 kategori baru tampil di daftar dengan tipe'
    );
    $income = findCategory($pdo, $userIdA, 'Gaji E2E');
    ok($income !== null && $income['tipe'] === 'pemasukan', 'FR-07 kategori pemasukan tersimpan di database');
    if ($income === null) {
        throw new RuntimeException('Kategori pemasukan user A tidak ditemukan.');
    }
    $incomeId = (int) $income['id'];

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'create',
        'nama' => 'Makan E2E', 'tipe' => 'pengeluaran',
    ], $cookieA);
    ok(str_contains($r['body'], 'Kategori berhasil ditambahkan.') && str_contains($r['body'], 'pengeluaran'), 'FR-07 tambah kategori pengeluaran valid');
    $expense = findCategory($pdo, $userIdA, 'Makan E2E');
    ok($expense !== null && $expense['tipe'] === 'pengeluaran', 'FR-07 kategori pengeluaran tersimpan di database');

    $before = categoryCount($pdo, $userIdA);
    $negatives = [
        ['nama kosong', ['nama' => '', 'tipe' => 'pemasukan'], 'Nama kategori wajib diisi.'],
        ['tipe invalid', ['nama' => 'Tipe Invalid E2E', 'tipe' => 'lain'], 'Tipe kategori tidak valid.'],
        ['nama duplikat', ['nama' => 'Gaji E2E', 'tipe' => 'pengeluaran'], 'Nama kategori sudah digunakan.'],
        ['nama terlalu panjang', ['nama' => str_repeat('a', 51), 'tipe' => 'pemasukan'], 'Nama kategori maksimal 50 karakter.'],
    ];
    foreach ($negatives as [$label, $data, $message]) {
        $r = req('POST', $base . $categoryPath, [
            'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'create',
        ] + $data, $cookieA);
        ok(
            str_contains($r['body'], $message) && categoryCount($pdo, $userIdA) === $before,
            "FR-07 negative: $label ditolak dan tidak tersimpan"
        );
    }

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => 'invalid', 'action' => 'create', 'nama' => 'CSRF E2E', 'tipe' => 'pemasukan',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Permintaan tidak valid') && findCategory($pdo, $userIdA, 'CSRF E2E') === null,
        'FR-07 negative: CSRF invalid ditolak dan tidak tersimpan'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'create',
        'nama' => '  Gaji Trim E2E  ', 'tipe' => 'pemasukan',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Kategori berhasil ditambahkan.') && findCategory($pdo, $userIdA, 'Gaji Trim E2E') !== null,
        'FR-07 edge: nama ditrim sebelum disimpan'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'create',
        'nama' => str_repeat('b', 50), 'tipe' => 'pengeluaran',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Kategori berhasil ditambahkan.') && findCategory($pdo, $userIdA, str_repeat('b', 50)) !== null,
        'FR-07 edge: nama 50 karakter diterima'
    );

    $r = req('GET', $base . $categoryPath . '?edit=' . $incomeId, [], $cookieA);
    ok(
        str_contains($r['body'], 'Ubah Kategori') && str_contains($r['body'], 'value="Gaji E2E"')
        && str_contains($r['body'], 'name="category_id" value="' . $incomeId . '"'),
        'FR-08 mode ubah terisi data tersimpan (prefill)'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'update',
        'category_id' => (string) $incomeId, 'nama' => 'Gaji Diubah E2E', 'tipe' => 'pengeluaran',
    ], $cookieA);
    $updated = findCategory($pdo, $userIdA, 'Gaji Diubah E2E');
    ok(
        str_contains($r['body'], 'Kategori berhasil diperbarui.') && $updated !== null
        && (int) $updated['id'] === $incomeId && $updated['tipe'] === 'pengeluaran',
        'FR-08 ubah nama dan tipe kategori valid'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'update',
        'category_id' => (string) $incomeId, 'nama' => 'Makan E2E', 'tipe' => 'pemasukan',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Nama kategori sudah digunakan.') && findCategory($pdo, $userIdA, 'Gaji Diubah E2E') !== null,
        'FR-08 negative: update ke nama duplikat ditolak, data tetap'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'update',
        'category_id' => (string) $incomeId, 'nama' => 'Gaji Diubah E2E', 'tipe' => 'invalid',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Tipe kategori tidak valid.') && findCategory($pdo, $userIdA, 'Gaji Diubah E2E') !== null,
        'FR-08 negative: tipe invalid ditolak, data tetap'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieB), 'action' => 'update',
        'category_id' => (string) $incomeId, 'nama' => 'Hacked E2E', 'tipe' => 'pemasukan',
    ], $cookieB);
    ok(
        str_contains($r['body'], 'Kategori tidak ditemukan.') && findCategory($pdo, $userIdA, 'Gaji Diubah E2E') !== null
        && findCategory($pdo, $userIdB, 'Hacked E2E') === null,
        'FR-08 negative: ubah kategori milik user lain ditolak (BR-01)'
    );

    $r = req('GET', $base . $categoryPath . '?edit=' . $incomeId, [], $cookieB);
    ok(
        str_contains($r['url'], '/dashboard/categories/index.php') && str_contains($r['body'], 'Kategori tidak ditemukan.')
        && !str_contains($r['body'], 'Gaji Diubah E2E'),
        'FR-08 negative: edit kategori milik user lain ditolak (BR-01)', $r['url']
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieB), 'action' => 'create',
        'nama' => 'Kategori B E2E', 'tipe' => 'pengeluaran',
    ], $cookieB);
    ok(str_contains($r['body'], 'Kategori berhasil ditambahkan.'), 'Persiapan kategori milik user B');
    $r = req('GET', $base . $categoryPath, [], $cookieA);
    ok(!str_contains($r['body'], 'Kategori B E2E'), 'BR-01: daftar A tidak memuat kategori B');

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => 'invalid', 'action' => 'delete', 'category_id' => (string) $incomeId,
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Permintaan tidak valid') && findCategory($pdo, $userIdA, 'Gaji Diubah E2E') !== null,
        'FR-09 negative: CSRF invalid ditolak, data tetap'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieB), 'action' => 'delete', 'category_id' => (string) $incomeId,
    ], $cookieB);
    ok(
        str_contains($r['body'], 'Kategori tidak ditemukan.') && findCategory($pdo, $userIdA, 'Gaji Diubah E2E') !== null,
        'FR-09 negative: hapus kategori milik user lain ditolak (BR-01)'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'delete', 'category_id' => '999999999',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Kategori tidak ditemukan.') && !str_contains($r['body'], 'SQLSTATE'),
        'FR-09 negative: hapus ID tidak ada tanpa error SQL mentah'
    );

    $usedCategory = findCategory($pdo, $userIdA, 'Makan E2E');
    if ($usedCategory === null) {
        throw new RuntimeException('Kategori Makan E2E tidak ditemukan.');
    }
    $usedId = (int) $usedCategory['id'];
    $pdo->prepare('INSERT INTO transactions (user_id, category_id, jumlah, tanggal, catatan) VALUES (:user_id, :category_id, :jumlah, :tanggal, :catatan)')
        ->execute(['user_id' => $userIdA, 'category_id' => $usedId, 'jumlah' => '10000', 'tanggal' => '2026-12-01', 'catatan' => 'E2E Kategori Dipakai']);
    $pdo->prepare('INSERT INTO budgets (user_id, category_id, bulan, tahun, batas) VALUES (:user_id, :category_id, :bulan, :tahun, :batas)')
        ->execute(['user_id' => $userIdA, 'category_id' => $usedId, 'bulan' => 12, 'tahun' => 2026, 'batas' => '100000']);

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'delete', 'category_id' => (string) $usedId,
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Kategori tidak dapat dihapus karena sudah digunakan.')
        && findCategory($pdo, $userIdA, 'Makan E2E') !== null && !str_contains($r['body'], 'SQLSTATE'),
        'FR-09 negative/BR-04: kategori dipakai transaksi dan anggaran ditolak ramah'
    );

    $pdo->prepare('DELETE FROM budgets WHERE user_id = :user_id AND category_id = :category_id')->execute(['user_id' => $userIdA, 'category_id' => $usedId]);
    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'delete', 'category_id' => (string) $usedId,
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Kategori tidak dapat dihapus karena sudah digunakan.') && findCategory($pdo, $userIdA, 'Makan E2E') !== null,
        'FR-09 negative/BR-04: kategori masih dipakai transaksi tetap ditolak'
    );
    $pdo->prepare('DELETE FROM transactions WHERE user_id = :user_id AND category_id = :category_id')->execute(['user_id' => $userIdA, 'category_id' => $usedId]);

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'delete', 'category_id' => (string) $usedId,
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Kategori berhasil dihapus.') && findCategory($pdo, $userIdA, 'Makan E2E') === null,
        'FR-09 hapus kategori milik sendiri yang sudah tidak dipakai'
    );

    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'create',
        'nama' => 'Anggaran E2E', 'tipe' => 'pengeluaran',
    ], $cookieA);
    $budgetCategory = findCategory($pdo, $userIdA, 'Anggaran E2E');
    if ($budgetCategory === null) {
        throw new RuntimeException('Kategori Anggaran E2E tidak ditemukan.');
    }
    $budgetCategoryId = (int) $budgetCategory['id'];
    $pdo->prepare('INSERT INTO budgets (user_id, category_id, bulan, tahun, batas) VALUES (:user_id, :category_id, :bulan, :tahun, :batas)')
        ->execute(['user_id' => $userIdA, 'category_id' => $budgetCategoryId, 'bulan' => 11, 'tahun' => 2026, 'batas' => '50000']);
    $r = req('POST', $base . $categoryPath, [
        'csrf_token' => freshToken($base, $categoryPath, $cookieA), 'action' => 'delete', 'category_id' => (string) $budgetCategoryId,
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Kategori tidak dapat dihapus karena sudah digunakan.') && findCategory($pdo, $userIdA, 'Anggaran E2E') !== null,
        'FR-09 negative/BR-04: kategori dipakai anggaran saja ditolak'
    );
    $pdo->prepare('DELETE FROM budgets WHERE user_id = :user_id AND category_id = :category_id')->execute(['user_id' => $userIdA, 'category_id' => $budgetCategoryId]);
} catch (Throwable $e) {
    ok(false, 'Test berhenti karena error', $e->getMessage());
} finally {
    cleanup($pdo, $emails, $cookies);
}

exit($fail);
