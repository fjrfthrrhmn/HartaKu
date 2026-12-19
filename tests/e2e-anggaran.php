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

function createCategory(PDO $pdo, int $userId, string $name, string $type): int
{
    $stmt = $pdo->prepare('INSERT INTO categories (user_id, nama, tipe) VALUES (:user_id, :nama, :tipe)');
    $stmt->execute(['user_id' => $userId, 'nama' => $name, 'tipe' => $type]);
    return (int) $pdo->lastInsertId();
}

function createTransaction(PDO $pdo, int $userId, int $categoryId, string $amount, string $date, string $note): void
{
    $stmt = $pdo->prepare('INSERT INTO transactions (user_id, category_id, jumlah, tanggal, catatan) VALUES (:user_id, :category_id, :jumlah, :tanggal, :catatan)');
    $stmt->execute(['user_id' => $userId, 'category_id' => $categoryId, 'jumlah' => $amount, 'tanggal' => $date, 'catatan' => $note]);
}

function findBudget(PDO $pdo, int $userId, int $categoryId, int $month, int $year): ?array
{
    $stmt = $pdo->prepare('SELECT id, category_id, bulan, tahun, batas FROM budgets WHERE user_id = :user_id AND category_id = :category_id AND bulan = :bulan AND tahun = :tahun LIMIT 1');
    $stmt->execute(['user_id' => $userId, 'category_id' => $categoryId, 'bulan' => $month, 'tahun' => $year]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function cleanup(PDO $pdo, array $emails, array $cookies): void
{
    foreach ($emails as $email) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $userId = $stmt->fetchColumn();
        if ($userId !== false) {
            // FK kategori RESTRICT: anggaran dan transaksi wajib dihapus sebelum user (kategori ikut CASCADE).
            $pdo->prepare('DELETE FROM budgets WHERE user_id = :user_id')->execute(['user_id' => (int) $userId]);
            $pdo->prepare('DELETE FROM transactions WHERE user_id = :user_id')->execute(['user_id' => (int) $userId]);
        }
        $pdo->prepare('DELETE FROM users WHERE email = :email')->execute(['email' => $email]);
    }
    foreach ($cookies as $cookie) {
        @unlink($cookie);
    }
}

$budgetPath = '/src/app/dashboard/budgets/index.php';

try {
    $suffix = time() . '-' . bin2hex(random_bytes(3));
    $emailA = "e2e-budget-a-$suffix@example.com";
    $emailB = "e2e-budget-b-$suffix@example.com";
    $emails = [$emailA, $emailB];
    $password = 'password123';

    $anonCookie = tempnam(sys_get_temp_dir(), 'hkbudget');
    $cookieA = tempnam(sys_get_temp_dir(), 'hkbudget');
    $cookieB = tempnam(sys_get_temp_dir(), 'hkbudget');
    $cookies = [$anonCookie, $cookieA, $cookieB];

    // Periode uji mengikuti bulan berjalan agar anggaran default dan realisasi deterministik.
    $now = new DateTimeImmutable('first day of this month');
    $month = (int) $now->format('n');
    $year = (int) $now->format('Y');
    $prevMonthDate = $now->modify('-1 month');
    $prevMonth = (int) $prevMonthDate->format('n');
    $prevYear = (int) $prevMonthDate->format('Y');
    $futureDate = $now->modify('+2 months');
    $futureMonth = (int) $futureDate->format('n');
    $futureYear = (int) $futureDate->format('Y');

    // FR-16 negative: tanpa login diarahkan ke login.
    $r = req('GET', $base . $budgetPath, [], $anonCookie);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-16 tanpa login diarahkan ke halaman login', $r['url']);

    ok(registerAndLogin($base, $emailA, 'E2E Anggaran A', $password, $cookieA), 'Persiapan registrasi dan login user A', $emailA);
    ok(registerAndLogin($base, $emailB, 'E2E Anggaran B', $password, $cookieB), 'Persiapan registrasi dan login user B', $emailB);
    $userIdA = findUserId($pdo, $emailA);
    $userIdB = findUserId($pdo, $emailB);

    // Setup kategori dan transaksi uji langsung via DB.
    $catExpenseA = createCategory($pdo, $userIdA, 'MakanAnggaranE2E', 'pengeluaran');
    $catExpense2A = createCategory($pdo, $userIdA, 'TransportAnggaranE2E', 'pengeluaran');
    $catIncomeA = createCategory($pdo, $userIdA, 'GajiAnggaranE2E', 'pemasukan');
    $catB = createCategory($pdo, $userIdB, 'KategoriBE2E', 'pengeluaran');
    createTransaction($pdo, $userIdA, $catExpenseA, '75000', $now->format('Y-m-15'), 'Realisasi A1 E2E');
    createTransaction($pdo, $userIdA, $catExpenseA, '25000', $now->format('Y-m-16'), 'Realisasi A2 E2E');
    createTransaction($pdo, $userIdA, $catIncomeA, '5000000', $now->format('Y-m-15'), 'Pemasukan Tidak Dihitung E2E');
    createTransaction($pdo, $userIdA, $catExpenseA, '999999', $prevMonthDate->format('Y-m-15'), 'Pengeluaran Periode Lain E2E');
    createTransaction($pdo, $userIdA, $catExpense2A, '50000', $now->format('Y-m-15'), 'Realisasi B1 E2E');

    $r = req('GET', $base . '/src/app/dashboard/index.php', [], $cookieA);
    ok(str_contains($r['body'], '/src/app/dashboard/budgets/index.php'), 'Navigasi dasbor memuat tautan Anggaran');

    $r = req('GET', $base . $budgetPath . "?month=$month&year=$year", [], $cookieA);
    ok($r['status'] === 200 && str_contains($r['body'], 'Belum ada anggaran.'), 'FR-16 edge daftar kosong pada periode terpilih', "status={$r['status']}");

    // FR-17 positive: batas di bawah realisasi (over), batas di atas realisasi, dan batas desimal pada periode lain.
    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '80000',
    ], $cookieA);
    ok(str_contains($r['body'], 'Anggaran berhasil ditambahkan.'), 'FR-17 tambah anggaran valid', $r['err'] ?: $r['url']);
    $budgetA1 = findBudget($pdo, $userIdA, $catExpenseA, $month, $year);
    ok($budgetA1 !== null && abs((float) $budgetA1['batas'] - 80000.0) < 0.01, 'FR-17 anggaran tersimpan di database');
    if ($budgetA1 === null) {
        throw new RuntimeException('Anggaran kategori pengeluaran user A tidak ditemukan.');
    }
    $budgetA1Id = (int) $budgetA1['id'];

    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpense2A, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '100000',
    ], $cookieA);
    ok(str_contains($r['body'], 'Anggaran berhasil ditambahkan.'), 'FR-17 tambah anggaran kedua valid');
    $budgetA2 = findBudget($pdo, $userIdA, $catExpense2A, $month, $year);
    ok($budgetA2 !== null, 'FR-17 anggaran kedua tersimpan di database');

    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'bulan' => (string) $prevMonth, 'tahun' => (string) $prevYear, 'batas' => '12345.67',
    ], $cookieA);
    ok(str_contains($r['body'], 'Anggaran berhasil ditambahkan.'), 'FR-17 edge tambah anggaran desimal pada periode sebelumnya');
    $budgetPrev = findBudget($pdo, $userIdA, $catExpenseA, $prevMonth, $prevYear);
    ok($budgetPrev !== null && abs((float) $budgetPrev['batas'] - 12345.67) < 0.01, 'FR-17 anggaran desimal tersimpan di database');

    // FR-17 negative.
    $negatives = [
        ['kategori pemasukan', ['category_id' => (string) $catIncomeA, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '50000'], 'Kategori pengeluaran tidak ditemukan.', $catIncomeA, $month, $year],
        ['kategori milik user lain', ['category_id' => (string) $catB, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '50000'], 'Kategori pengeluaran tidak ditemukan.', $catB, $month, $year],
        ['batas nol', ['category_id' => (string) $catExpense2A, 'bulan' => (string) $prevMonth, 'tahun' => (string) $prevYear, 'batas' => '0'], 'Batas harus lebih besar dari 0.', $catExpense2A, $prevMonth, $prevYear],
        ['batas negatif', ['category_id' => (string) $catExpense2A, 'bulan' => (string) $prevMonth, 'tahun' => (string) $prevYear, 'batas' => '-1000'], 'Batas harus lebih besar dari 0.', $catExpense2A, $prevMonth, $prevYear],
        ['batas 3 desimal', ['category_id' => (string) $catExpense2A, 'bulan' => (string) $prevMonth, 'tahun' => (string) $prevYear, 'batas' => '10.005'], 'Batas maksimal 2 angka desimal.', $catExpense2A, $prevMonth, $prevYear],
        ['bulan 13', ['category_id' => (string) $catExpense2A, 'bulan' => '13', 'tahun' => (string) $prevYear, 'batas' => '50000'], 'Bulan tidak valid.', $catExpense2A, 13, $prevYear],
        ['bulan kosong', ['category_id' => (string) $catExpense2A, 'bulan' => '', 'tahun' => (string) $prevYear, 'batas' => '50000'], 'Bulan wajib diisi.', $catExpense2A, $prevMonth, $prevYear],
        ['tahun kosong', ['category_id' => (string) $catExpense2A, 'bulan' => (string) $prevMonth, 'tahun' => '', 'batas' => '50000'], 'Tahun wajib diisi.', $catExpense2A, $prevMonth, $prevYear],
        ['tahun 1999', ['category_id' => (string) $catExpense2A, 'bulan' => (string) $prevMonth, 'tahun' => '1999', 'batas' => '50000'], 'Tahun tidak valid.', $catExpense2A, $prevMonth, 1999],
        ['tahun bukan angka', ['category_id' => (string) $catExpense2A, 'bulan' => (string) $prevMonth, 'tahun' => 'abcd', 'batas' => '50000'], 'Tahun tidak valid.', $catExpense2A, $prevMonth, $prevYear],
        ['kategori kosong', ['category_id' => '', 'bulan' => (string) $prevMonth, 'tahun' => (string) $prevYear, 'batas' => '50000'], 'Kategori wajib dipilih.', $catExpense2A, $prevMonth, $prevYear],
    ];
    foreach ($negatives as [$label, $data, $message, $checkCat, $checkMonth, $checkYear]) {
        $r = req('POST', $base . $budgetPath, [
            'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'create',
        ] + $data, $cookieA);
        ok(
            str_contains($r['body'], $message) && findBudget($pdo, $userIdA, $checkCat, $checkMonth, $checkYear) === null,
            "FR-17 negative: $label ditolak dan tidak tersimpan"
        );
    }
    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '1',
    ], $cookieA);
    $afterDuplicate = findBudget($pdo, $userIdA, $catExpenseA, $month, $year);
    ok(
        str_contains($r['body'], 'Kategori sudah memiliki anggaran pada bulan dan tahun tersebut.')
        && $afterDuplicate !== null && abs((float) $afterDuplicate['batas'] - 80000.0) < 0.01,
        'FR-17 negative: duplikat kategori+periode ditolak (BR-06), data tetap'
    );

    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => 'invalid', 'action' => 'create',
        'category_id' => (string) $catExpense2A, 'bulan' => (string) $prevMonth, 'tahun' => (string) $prevYear, 'batas' => '50000',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Permintaan tidak valid') && findBudget($pdo, $userIdA, $catExpense2A, $prevMonth, $prevYear) === null,
        'FR-17 negative: CSRF invalid ditolak dan tidak tersimpan'
    );

    // FR-16: realisasi hanya pengeluaran kategori+periode sama (BR-10); sisa negatif dan penanda over.
    $r = req('GET', $base . $budgetPath . "?month=$month&year=$year", [], $cookieA);
    ok(
        str_contains($r['body'], 'MakanAnggaranE2E') && str_contains($r['body'], 'Rp 80.000,00')
        && str_contains($r['body'], 'Rp 100.000,00') && str_contains($r['body'], '-20.000,00')
        && substr_count($r['body'], 'Melebihi anggaran') === 1,
        'FR-16 realisasi 100.000 (75000+25000), sisa negatif, satu penanda melebihi anggaran'
    );
    ok(
        str_contains($r['body'], 'TransportAnggaranE2E') && str_contains($r['body'], 'Rp 50.000,00') && str_contains($r['body'], 'Dalam batas'),
        'FR-16 anggaran kedua tampil dengan realisasi dan sisa dalam batas'
    );
    ok(!str_contains($r['body'], 'GajiAnggaranE2E'), 'BR-05 dropdown hanya kategori pengeluaran milik user');

    $r = req('GET', $base . $budgetPath, [], $cookieA);
    ok(str_contains($r['body'], 'Rp 80.000,00'), 'FR-16 default periode adalah bulan berjalan');

    $r = req('GET', $base . $budgetPath . "?month=$prevMonth&year=$prevYear", [], $cookieA);
    ok(
        str_contains($r['body'], 'Rp 12.345,67') && !str_contains($r['body'], 'Rp 80.000,00'),
        'FR-16 filter periode sebelumnya menampilkan anggaran periode tersebut saja'
    );

    $r = req('GET', $base . $budgetPath . "?month=$futureMonth&year=$futureYear", [], $cookieA);
    ok(str_contains($r['body'], 'Belum ada anggaran.'), 'FR-16 edge periode tanpa anggaran');

    $r = req('GET', $base . $budgetPath . '?month=13&year=abcd', [], $cookieA);
    ok(
        str_contains($r['body'], 'Rp 80.000,00') && !str_contains($r['body'], 'SQLSTATE'),
        'FR-16 negative: filter periode invalid fallback ke bulan berjalan tanpa error SQL'
    );

    $r = req('GET', $base . $budgetPath . "?month=$month&year=$year", [], $cookieB);
    ok(!str_contains($r['body'], 'MakanAnggaranE2E') && str_contains($r['body'], 'Belum ada anggaran.'), 'BR-01 daftar B tidak memuat anggaran A');

    // FR-18 ubah: prefill, valid (termasuk pindah kategori+periode), invalid, duplikat, milik user lain, CSRF.
    $r = req('GET', $base . $budgetPath . "?edit=$budgetA1Id&month=$month&year=$year", [], $cookieA);
    ok(
        str_contains($r['body'], 'Ubah Anggaran') && str_contains($r['body'], 'value="80000"')
        && str_contains($r['body'], 'value="' . $year . '"')
        && str_contains($r['body'], 'name="budget_id" value="' . $budgetA1Id . '"')
        && str_contains($r['body'], 'value="' . $catExpenseA . '" selected'),
        'FR-18 mode ubah terisi data tersimpan (prefill)'
    );

    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'update', 'budget_id' => (string) $budgetA1Id,
        'category_id' => (string) $catExpenseA, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '200000',
    ], $cookieA);
    $updatedA1 = findBudget($pdo, $userIdA, $catExpenseA, $month, $year);
    ok(
        str_contains($r['body'], 'Anggaran berhasil diperbarui.') && str_contains($r['body'], 'Rp 200.000,00')
        && $updatedA1 !== null && abs((float) $updatedA1['batas'] - 200000.0) < 0.01
        && substr_count($r['body'], 'Melebihi anggaran') === 0,
        'FR-18 ubah batas valid, tidak lagi melebihi anggaran'
    );

    if ($budgetPrev !== null) {
        $budgetPrevId = (int) $budgetPrev['id'];
        $r = req('POST', $base . $budgetPath, [
            'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'update', 'budget_id' => (string) $budgetPrevId,
            'category_id' => (string) $catExpense2A, 'bulan' => (string) $prevMonth, 'tahun' => (string) $prevYear, 'batas' => '60000',
        ], $cookieA);
        $moved = findBudget($pdo, $userIdA, $catExpense2A, $prevMonth, $prevYear);
        ok(
            str_contains($r['body'], 'Anggaran berhasil diperbarui.') && $moved !== null
            && abs((float) $moved['batas'] - 60000.0) < 0.01
            && findBudget($pdo, $userIdA, $catExpenseA, $prevMonth, $prevYear) === null,
            'FR-18 ubah kategori+periode anggaran valid'
        );
    }

    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'update', 'budget_id' => (string) $budgetA1Id,
        'category_id' => (string) $catExpenseA, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '0',
    ], $cookieA);
    $afterInvalid = findBudget($pdo, $userIdA, $catExpenseA, $month, $year);
    ok(
        str_contains($r['body'], 'Batas harus lebih besar dari 0.') && $afterInvalid !== null && abs((float) $afterInvalid['batas'] - 200000.0) < 0.01,
        'FR-18 negative: batas invalid ditolak, data tetap'
    );

    if ($budgetA2 !== null) {
        $budgetA2Id = (int) $budgetA2['id'];
        $r = req('POST', $base . $budgetPath, [
            'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'update', 'budget_id' => (string) $budgetA2Id,
            'category_id' => (string) $catExpenseA, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '100000',
        ], $cookieA);
        $afterDuplicateUpdate = findBudget($pdo, $userIdA, $catExpense2A, $month, $year);
        ok(
            str_contains($r['body'], 'Kategori sudah memiliki anggaran pada bulan dan tahun tersebut.')
            && $afterDuplicateUpdate !== null && (int) $afterDuplicateUpdate['category_id'] === $catExpense2A,
            'FR-18 negative: ubah ke kategori+periode yang sudah ada ditolak (BR-06)'
        );

        $r = req('POST', $base . $budgetPath, [
            'csrf_token' => freshToken($base, $budgetPath, $cookieB), 'action' => 'update', 'budget_id' => (string) $budgetA2Id,
            'category_id' => (string) $catB, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '1',
        ], $cookieB);
        ok(
            str_contains($r['body'], 'Anggaran tidak ditemukan.') && findBudget($pdo, $userIdA, $catExpense2A, $month, $year) !== null,
            'FR-18 negative: ubah anggaran milik user lain ditolak (BR-01)'
        );
    }

    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => 'invalid', 'action' => 'update', 'budget_id' => (string) $budgetA1Id,
        'category_id' => (string) $catExpenseA, 'bulan' => (string) $month, 'tahun' => (string) $year, 'batas' => '1',
    ], $cookieA);
    $afterCsrf = findBudget($pdo, $userIdA, $catExpenseA, $month, $year);
    ok(
        str_contains($r['body'], 'Permintaan tidak valid') && $afterCsrf !== null && abs((float) $afterCsrf['batas'] - 200000.0) < 0.01,
        'FR-18 negative: CSRF invalid ditolak, data tetap'
    );

    $r = req('GET', $base . $budgetPath . "?edit=$budgetA1Id&month=$month&year=$year", [], $cookieB);
    ok(
        str_contains($r['url'], '/dashboard/budgets/index.php') && str_contains($r['body'], 'Anggaran tidak ditemukan.')
        && !str_contains($r['body'], '200000'),
        'FR-18 negative: edit anggaran milik user lain ditolak (BR-01)',
        $r['url']
    );

    // FR-19 hapus: CSRF invalid, milik user lain, ID tidak ada, valid.
    if ($budgetA2 !== null) {
        $budgetA2Id = (int) $budgetA2['id'];
        $r = req('POST', $base . $budgetPath, [
            'csrf_token' => 'invalid', 'action' => 'delete', 'budget_id' => (string) $budgetA2Id,
        ], $cookieA);
        ok(
            str_contains($r['body'], 'Permintaan tidak valid') && findBudget($pdo, $userIdA, $catExpense2A, $month, $year) !== null,
            'FR-19 negative: CSRF invalid ditolak, data tetap'
        );

        $r = req('POST', $base . $budgetPath, [
            'csrf_token' => freshToken($base, $budgetPath, $cookieB), 'action' => 'delete', 'budget_id' => (string) $budgetA2Id,
        ], $cookieB);
        ok(
            str_contains($r['body'], 'Anggaran tidak ditemukan.') && findBudget($pdo, $userIdA, $catExpense2A, $month, $year) !== null,
            'FR-19 negative: hapus anggaran milik user lain ditolak (BR-01)'
        );
    }

    $r = req('POST', $base . $budgetPath, [
        'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'delete', 'budget_id' => '999999999',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Anggaran tidak ditemukan.') && !str_contains($r['body'], 'SQLSTATE'),
        'FR-19 negative: hapus ID tidak ada tanpa error SQL mentah'
    );

    if ($budgetA2 !== null) {
        $budgetA2Id = (int) $budgetA2['id'];
        $r = req('POST', $base . $budgetPath . "?month=$month&year=$year", [
            'csrf_token' => freshToken($base, $budgetPath, $cookieA), 'action' => 'delete', 'budget_id' => (string) $budgetA2Id,
            'month' => (string) $month, 'year' => (string) $year,
        ], $cookieA);
        ok(
            str_contains($r['body'], 'Anggaran berhasil dihapus.') && str_contains($r['body'], 'MakanAnggaranE2E')
            && findBudget($pdo, $userIdA, $catExpense2A, $month, $year) === null,
            'FR-19 hapus anggaran milik sendiri'
        );
    }
} catch (Throwable $e) {
    ok(false, 'Test berhenti karena error', $e->getMessage());
} finally {
    cleanup($pdo, $emails, $cookies);
}

exit($fail);
