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

function approx(float $expected, ?float $actual, float $tolerance = 0.01): bool
{
    return $actual !== null && abs($expected - $actual) <= $tolerance;
}

function parseNumber(string $text): float
{
    $negative = str_contains($text, '-');
    $digits = (string) preg_replace('/[^0-9,]/', '', $text);
    $digits = str_replace(',', '.', $digits);
    return ($negative ? -1.0 : 1.0) * (float) $digits;
}

function parseDashboard(string $html): array
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);

    $textById = static function (string $id) use ($xp): ?string {
        $node = $xp->query('//*[@id="' . $id . '"]')->item(0);
        return $node === null ? null : trim($node->textContent);
    };
    $numberById = static function (string $id) use ($textById): ?float {
        $text = $textById($id);
        return $text === null ? null : parseNumber($text);
    };

    $trend = [];
    foreach ($xp->query('//table[@id="cashflow-trend"]/tbody/tr') as $tr) {
        $cells = [];
        foreach ($xp->query('.//td[@data-field]', $tr) as $td) {
            $cells[$td->getAttribute('data-field')] = parseNumber($td->textContent);
        }
        $trend[] = [
            'period' => $tr->getAttribute('data-period'),
            'income' => $cells['income'] ?? null,
            'expense' => $cells['expense'] ?? null,
            'net_cash_flow' => $cells['net-cash-flow'] ?? null,
        ];
    }

    return [
        'income' => $numberById('summary-income'),
        'expense' => $numberById('summary-expense'),
        'net_cash_flow' => $numberById('summary-net-cash-flow'),
        'ratio' => $numberById('remaining-income-ratio'),
        'trend' => $trend,
        'empty_summary' => $textById('monthly-summary-empty'),
        'empty_trend' => $textById('cashflow-trend-empty'),
        'has_profile_link' => str_contains($html, '/src/app/dashboard/profile/index.php'),
        'has_logout_form' => str_contains($html, '/src/app/(public)/auth/logout/index.php'),
        'has_csrf' => csrf($html) !== '',
    ];
}

function registerAndLogin(string $base, string $email, string $name, string $password, string $cookie): bool
{
    $r = req('GET', "$base/src/app/(public)/auth/register/index.php", [], $cookie);
    $token = csrf($r['body']);
    if ($token === '') {
        return false;
    }
    $r = req('POST', "$base/src/app/(public)/auth/register/index.php", [
        'csrf_token' => $token,
        'nama' => $name,
        'email' => $email,
        'password' => $password,
    ], $cookie);
    if (!str_contains($r['body'], 'Registrasi berhasil')) {
        return false;
    }
    $r = req('GET', "$base/src/app/(public)/auth/login/index.php", [], $cookie);
    $token = csrf($r['body']);
    if ($token === '') {
        return false;
    }
    $r = req('POST', "$base/src/app/(public)/auth/login/index.php", [
        'csrf_token' => $token,
        'email' => $email,
        'password' => $password,
    ], $cookie);

    return str_contains($r['url'], '/dashboard/index.php');
}

function findUserId(PDO $pdo, string $email): int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    return (int) $stmt->fetchColumn();
}

function insertCategory(PDO $pdo, int $userId, string $name, string $type): int
{
    $stmt = $pdo->prepare('INSERT INTO categories (user_id, nama, tipe) VALUES (:user_id, :nama, :tipe)');
    $stmt->execute(['user_id' => $userId, 'nama' => $name, 'tipe' => $type]);
    return (int) $pdo->lastInsertId();
}

function insertTransaction(PDO $pdo, int $userId, int $categoryId, float $amount, string $date, string $note = ''): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO transactions (user_id, category_id, jumlah, tanggal, catatan)
         VALUES (:user_id, :category_id, :jumlah, :tanggal, :catatan)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'category_id' => $categoryId,
        'jumlah' => $amount,
        'tanggal' => $date,
        'catatan' => $note,
    ]);
}

function checkTrendRows(array $data, array $expectedPeriods, array $expectedValues, string $label): void
{
    $periods = array_column($data['trend'], 'period');
    ok(
        count($data['trend']) === 6 && $periods === $expectedPeriods,
        "$label: 6 periode berurutan",
        'periode=' . implode(',', $periods)
    );

    foreach ($expectedValues as $period => $values) {
        $row = null;
        foreach ($data['trend'] as $candidate) {
            if ($candidate['period'] === $period) {
                $row = $candidate;
                break;
            }
        }
        $cond = $row !== null
            && approx($values[0], $row['income'])
            && approx($values[1], $row['expense'])
            && approx($values[2], $row['net_cash_flow']);
        $detail = $row === null
            ? "periode $period tidak ditemukan"
            : sprintf('income=%s expense=%s net=%s', $row['income'], $row['expense'], $row['net_cash_flow']);
        ok($cond, "$label: baris $period", $detail);
    }
}

function cleanup(PDO $pdo, array $emails, array $cookies): void
{
    foreach ($emails as $email) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $userId = $stmt->fetchColumn();
        if ($userId === false) {
            continue;
        }

        // Hapus anak lebih dulu karena FK transactions -> categories memakai ON DELETE RESTRICT.
        $pdo->prepare('DELETE FROM transactions WHERE user_id = :user_id')->execute(['user_id' => $userId]);
        $pdo->prepare('DELETE FROM categories WHERE user_id = :user_id')->execute(['user_id' => $userId]);
        $pdo->prepare('DELETE FROM goals WHERE user_id = :user_id')->execute(['user_id' => $userId]);
        $pdo->prepare('DELETE FROM users WHERE id = :user_id')->execute(['user_id' => $userId]);
    }
    foreach ($cookies as $cookie) {
        @unlink($cookie);
    }
}

try {
    $now = new DateTimeImmutable();
    $currentMonth = $now->modify('first day of this month');
    $expectedPeriods = [];
    for ($offset = -5; $offset <= 0; $offset++) {
        $expectedPeriods[] = $currentMonth->modify("$offset months")->format('Y-m');
    }
    $monthDates = [];
    for ($offset = -5; $offset <= 0; $offset++) {
        $monthDates[$offset] = $currentMonth->modify("$offset months")->format('Y-m-01');
    }

    $suffix = time() . '-' . bin2hex(random_bytes(3));
    $emailA = "e2e-dasbor-a-$suffix@example.com";
    $emailB = "e2e-dasbor-b-$suffix@example.com";
    $emailC = "e2e-dasbor-c-$suffix@example.com";
    $emailD = "e2e-dasbor-d-$suffix@example.com";
    $emails = [$emailA, $emailB, $emailC, $emailD];
    $password = 'password123';

    $anonCookie = tempnam(sys_get_temp_dir(), 'hkd');
    $cookieA = tempnam(sys_get_temp_dir(), 'hkd');
    $cookieC = tempnam(sys_get_temp_dir(), 'hkd');
    $cookieD = tempnam(sys_get_temp_dir(), 'hkd');
    $cookies = [$anonCookie, $cookieA, $cookieC, $cookieD];

    // FR-20..FR-22 negative: halaman dasbor wajib login.
    $r = req('GET', "$base/src/app/dashboard/index.php", [], $anonCookie);
    ok(
        $r['status'] === 200
            && str_contains($r['url'], '/auth/login/index.php')
            && !str_contains($r['body'], 'Ringkasan Bulan Berjalan'),
        'FR-20..FR-22 tanpa login diarahkan ke halaman login',
        $r['err'] ?: "url={$r['url']} status={$r['status']}"
    );

    $loginA = registerAndLogin($base, $emailA, 'E2E Dasbor A', $password, $cookieA);
    ok($loginA, 'Persiapan registrasi dan login user A', $emailA);
    if (!$loginA) {
        throw new RuntimeException('Login user A gagal.');
    }
    $userIdA = findUserId($pdo, $emailA);

    // Edge: user tanpa transaksi menampilkan nol, rasio 0%, dan tren 6 baris nol.
    $r = req('GET', "$base/src/app/dashboard/index.php", [], $cookieA);
    $empty = parseDashboard($r['body']);
    ok($r['status'] === 200, 'FR-20 dasbor user tanpa transaksi 200', "status={$r['status']}");
    ok(
        approx(0.0, $empty['income']) && approx(0.0, $empty['expense']) && approx(0.0, $empty['net_cash_flow']),
        'FR-20 edge tanpa transaksi: nilai 0',
        "income={$empty['income']} expense={$empty['expense']} net={$empty['net_cash_flow']}"
    );
    ok(approx(0.0, $empty['ratio']), 'FR-21 edge tanpa pemasukan: rasio 0% (BR-09)', 'ratio=' . var_export($empty['ratio'], true));
    ok($empty['empty_summary'] !== null, 'FR-20 edge tanpa transaksi: empty state ringkasan tampil');
    checkTrendRows(
        $empty,
        $expectedPeriods,
        array_fill_keys($expectedPeriods, [0.0, 0.0, 0.0]),
        'FR-22 edge tanpa transaksi'
    );
    ok($empty['empty_trend'] !== null, 'FR-22 edge tanpa transaksi: empty state tren tampil');
    ok($empty['has_profile_link'] && $empty['has_logout_form'] && $empty['has_csrf'], 'Navigasi profil, logout, dan CSRF tetap ada');

    // Data terkontrol user A: bulan berjalan + bulan -5 + bulan -2, bulan lain kosong.
    $incomeCategoryA = insertCategory($pdo, $userIdA, 'Gaji E2E', 'pemasukan');
    $expenseCategoryA = insertCategory($pdo, $userIdA, 'Pengeluaran E2E', 'pengeluaran');

    insertTransaction($pdo, $userIdA, $incomeCategoryA, 8000000.00, $monthDates[0], 'Gaji utama');
    insertTransaction($pdo, $userIdA, $incomeCategoryA, 2000000.00, $monthDates[0], 'Pemasukan tambahan');
    insertTransaction($pdo, $userIdA, $expenseCategoryA, 2500000.00, $monthDates[0], 'Pengeluaran utama');
    insertTransaction($pdo, $userIdA, $expenseCategoryA, 500000.00, $monthDates[0], 'Pengeluaran tambahan');

    insertTransaction($pdo, $userIdA, $incomeCategoryA, 1000000.00, $monthDates[-5], 'Pemasukan bulan -5');
    insertTransaction($pdo, $userIdA, $expenseCategoryA, 400000.00, $monthDates[-5], 'Pengeluaran bulan -5');
    insertTransaction($pdo, $userIdA, $incomeCategoryA, 2000000.00, $monthDates[-2], 'Pemasukan bulan -2');
    insertTransaction($pdo, $userIdA, $expenseCategoryA, 2500000.00, $monthDates[-2], 'Pengeluaran bulan -2');

    // BR-14: setoran target tabungan tidak boleh memengaruhi arus kas.
    $stmt = $pdo->prepare('INSERT INTO goals (user_id, nama, target_nominal) VALUES (:user_id, :nama, :target_nominal)');
    $stmt->execute(['user_id' => $userIdA, 'nama' => 'Target E2E', 'target_nominal' => 50000000.00]);
    $goalId = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare('INSERT INTO goal_savings (goal_id, jumlah, tanggal) VALUES (:goal_id, :jumlah, :tanggal)');
    $stmt->execute(['goal_id' => $goalId, 'jumlah' => 4000000.00, 'tanggal' => $monthDates[0]]);

    // BR-01: user lain punya transaksi besar pada bulan berjalan, tidak boleh ikut terhitung.
    $stmt = $pdo->prepare('INSERT INTO users (nama, email, password) VALUES (:nama, :email, :password)');
    $stmt->execute([
        'nama' => 'E2E Dasbor B',
        'email' => $emailB,
        'password' => password_hash($password, PASSWORD_DEFAULT),
    ]);
    $userIdB = (int) $pdo->lastInsertId();
    $incomeCategoryB = insertCategory($pdo, $userIdB, 'Gaji E2E B', 'pemasukan');
    insertTransaction($pdo, $userIdB, $incomeCategoryB, 99000000.00, $monthDates[0], 'Data user lain');

    $r = req('GET', "$base/src/app/dashboard/index.php", [], $cookieA);
    $dataA = parseDashboard($r['body']);
    ok(
        $r['status'] === 200
            && approx(10000000.0, $dataA['income'])
            && approx(3000000.0, $dataA['expense'])
            && approx(7000000.0, $dataA['net_cash_flow']),
        'FR-20 positive: ringkasan bulan berjalan benar (BR-01, BR-08, BR-14)',
        "income={$dataA['income']} expense={$dataA['expense']} net={$dataA['net_cash_flow']}"
    );
    ok(
        approx(70.0, $dataA['ratio']),
        'FR-21 positive: rasio sisa pemasukan 70,00% (BR-09)',
        'ratio=' . var_export($dataA['ratio'], true)
    );
    ok($dataA['empty_summary'] === null, 'FR-20 positive: empty state tidak tampil saat ada transaksi');
    checkTrendRows(
        $dataA,
        $expectedPeriods,
        [
            $expectedPeriods[0] => [1000000.0, 400000.0, 600000.0],
            $expectedPeriods[1] => [0.0, 0.0, 0.0],
            $expectedPeriods[2] => [0.0, 0.0, 0.0],
            $expectedPeriods[3] => [2000000.0, 2500000.0, -500000.0],
            $expectedPeriods[4] => [0.0, 0.0, 0.0],
            $expectedPeriods[5] => [10000000.0, 3000000.0, 7000000.0],
        ],
        'FR-22 positive'
    );

    // FR-21 edge: pemasukan 0 dan pengeluaran > 0 harus menghasilkan rasio 0% (BR-09).
    $loginC = registerAndLogin($base, $emailC, 'E2E Dasbor C', $password, $cookieC);
    ok($loginC, 'Persiapan registrasi dan login user C', $emailC);
    if (!$loginC) {
        throw new RuntimeException('Login user C gagal.');
    }
    $userIdC = findUserId($pdo, $emailC);
    $expenseCategoryC = insertCategory($pdo, $userIdC, 'Pengeluaran E2E C', 'pengeluaran');
    insertTransaction($pdo, $userIdC, $expenseCategoryC, 500000.00, $monthDates[0], 'Pengeluaran tanpa pemasukan');

    $r = req('GET', "$base/src/app/dashboard/index.php", [], $cookieC);
    $dataC = parseDashboard($r['body']);
    ok(
        approx(0.0, $dataC['income'])
            && approx(500000.0, $dataC['expense'])
            && approx(-500000.0, $dataC['net_cash_flow']),
        'FR-20 edge pemasukan 0: arus kas bersih negatif',
        "income={$dataC['income']} expense={$dataC['expense']} net={$dataC['net_cash_flow']}"
    );
    ok(approx(0.0, $dataC['ratio']), 'FR-21 edge pemasukan 0: rasio 0% (BR-09)', 'ratio=' . var_export($dataC['ratio'], true));

    // FR-21 edge: pengeluaran lebih besar dari pemasukan menghasilkan rasio negatif.
    $loginD = registerAndLogin($base, $emailD, 'E2E Dasbor D', $password, $cookieD);
    ok($loginD, 'Persiapan registrasi dan login user D', $emailD);
    if (!$loginD) {
        throw new RuntimeException('Login user D gagal.');
    }
    $userIdD = findUserId($pdo, $emailD);
    $incomeCategoryD = insertCategory($pdo, $userIdD, 'Pemasukan E2E D', 'pemasukan');
    $expenseCategoryD = insertCategory($pdo, $userIdD, 'Pengeluaran E2E D', 'pengeluaran');
    insertTransaction($pdo, $userIdD, $incomeCategoryD, 1000000.00, $monthDates[0], 'Pemasukan kecil');
    insertTransaction($pdo, $userIdD, $expenseCategoryD, 1500000.00, $monthDates[0], 'Pengeluaran besar');

    $r = req('GET', "$base/src/app/dashboard/index.php", [], $cookieD);
    $dataD = parseDashboard($r['body']);
    ok(
        approx(1000000.0, $dataD['income'])
            && approx(1500000.0, $dataD['expense'])
            && approx(-500000.0, $dataD['net_cash_flow']),
        'FR-20 edge pengeluaran > pemasukan: arus kas bersih -500.000',
        "income={$dataD['income']} expense={$dataD['expense']} net={$dataD['net_cash_flow']}"
    );
    ok(approx(-50.0, $dataD['ratio']), 'FR-21 edge pengeluaran > pemasukan: rasio -50,00%', 'ratio=' . var_export($dataD['ratio'], true));
} catch (Throwable $e) {
    ok(false, 'Test berhenti karena error', $e->getMessage());
} finally {
    cleanup($pdo, $emails, $cookies);
}

exit($fail);
