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
    return [
        'status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'body' => $body,
        'url' => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
        'err' => $err,
    ];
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

function parseAnalytics(string $html): array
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

    $selectedMonth = null;
    $monthOption = $xp->query('//select[@id="month"]/option[@selected]')->item(0);
    if ($monthOption instanceof DOMElement) {
        $selectedMonth = (int) $monthOption->getAttribute('value');
    }
    $yearInput = $xp->query('//input[@id="year"]')->item(0);
    $selectedYear = $yearInput instanceof DOMElement ? (int) $yearInput->getAttribute('value') : null;

    $composition = [];
    foreach ($xp->query('//table[@id="expense-composition"]/tbody/tr') as $tr) {
        $cells = [];
        foreach ($xp->query('.//td[@data-field]', $tr) as $td) {
            $cells[$td->getAttribute('data-field')] = parseNumber($td->textContent);
        }
        $nameNode = $xp->query('./th', $tr)->item(0);
        $composition[] = [
            'category' => $nameNode !== null ? trim($nameNode->textContent) : '',
            'total' => $cells['total'] ?? null,
            'percentage' => $cells['percentage'] ?? null,
        ];
    }

    $ranking = [];
    foreach ($xp->query('//table[@id="expense-ranking"]/tbody/tr') as $tr) {
        $cells = [];
        foreach ($xp->query('.//td[@data-field]', $tr) as $td) {
            $field = $td->getAttribute('data-field');
            $cells[$field] = $field === 'transaction-count'
                ? (int) trim($td->textContent)
                : parseNumber($td->textContent);
        }
        $nameNode = $xp->query('./th', $tr)->item(0);
        $ranking[] = [
            'rank' => (int) ($cells['rank'] ?? 0),
            'category' => $nameNode !== null ? trim($nameNode->textContent) : '',
            'total' => $cells['total'] ?? null,
            'percentage' => $cells['percentage'] ?? null,
            'transaction_count' => $cells['transaction-count'] ?? null,
        ];
    }

    $topExpenses = [];
    foreach ($xp->query('//table[@id="top-expenses"]/tbody/tr') as $tr) {
        $cells = [];
        foreach ($xp->query('.//td[@data-field]', $tr) as $td) {
            $cells[$td->getAttribute('data-field')] = trim($td->textContent);
        }
        $topExpenses[] = [
            'date' => $cells['date'] ?? '',
            'category' => $cells['category'] ?? '',
            'amount' => isset($cells['amount']) ? parseNumber($cells['amount']) : null,
            'note' => $cells['note'] ?? '',
        ];
    }

    $comparison = [];
    foreach ($xp->query('//table[@id="expense-comparison"]/tbody/tr') as $tr) {
        $cells = [];
        foreach ($xp->query('.//td[@data-field]', $tr) as $td) {
            $cells[$td->getAttribute('data-field')] = trim($td->textContent);
        }
        $nameNode = $xp->query('./th', $tr)->item(0);
        $comparison[] = [
            'category' => $nameNode !== null ? trim($nameNode->textContent) : '',
            'current' => parseNumber($cells['current'] ?? ''),
            'previous' => parseNumber($cells['previous'] ?? ''),
            'difference' => parseNumber($cells['difference'] ?? ''),
            'status' => $cells['status'] ?? '',
            'status_key' => $tr instanceof DOMElement ? $tr->getAttribute('data-status') : '',
        ];
    }

    $pieSlices = $xp->query('//*[@id="expense-pie-chart"]//*[local-name()="path" or local-name()="circle"]');
    $pieCircles = $xp->query('//*[@id="expense-pie-chart"]//*[local-name()="circle"]');
    $piePaths = $xp->query('//*[@id="expense-pie-chart"]//*[local-name()="path"]');

    return [
        'month' => $selectedMonth,
        'year' => $selectedYear,
        'composition' => $composition,
        'ranking' => $ranking,
        'top_expenses' => $topExpenses,
        'comparison' => $comparison,
        'has_pie_chart' => $xp->query('//*[@id="expense-pie-chart"]//*[local-name()="svg"]')->length > 0,
        'pie_slice_count' => $pieSlices->length,
        'pie_circle_count' => $pieCircles->length,
        'pie_path_count' => $piePaths->length,
        'composition_empty' => $textById('composition-empty'),
        'ranking_empty' => $textById('ranking-empty'),
        'top_expenses_empty' => $textById('top-expenses-empty'),
        'comparison_empty' => $textById('comparison-empty'),
        'composition_total' => $textById('composition-total'),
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

function rowByCategory(array $rows, string $category): ?array
{
    foreach ($rows as $row) {
        if ($row['category'] === $category) {
            return $row;
        }
    }
    return null;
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
    $currentDate = $now->modify('first day of this month');
    $currentMonth = (int) $currentDate->format('n');
    $currentYear = (int) $currentDate->format('Y');
    $previousDate = $currentDate->modify('-1 month');
    $previousMonth = (int) $previousDate->format('n');
    $previousYear = (int) $previousDate->format('Y');
    $currentDay = static fn (int $day): string => sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
    $previousDay = static fn (int $day): string => sprintf('%04d-%02d-%02d', $previousYear, $previousMonth, $day);

    $suffix = time() . '-' . bin2hex(random_bytes(3));
    $emailA = "e2e-analisis-a-$suffix@example.com";
    $emailB = "e2e-analisis-b-$suffix@example.com";
    $emailC = "e2e-analisis-c-$suffix@example.com";
    $emailD = "e2e-analisis-d-$suffix@example.com";
    $emailE = "e2e-analisis-e-$suffix@example.com";
    $emails = [$emailA, $emailB, $emailC, $emailD, $emailE];
    $password = 'password123';

    $anonCookie = tempnam(sys_get_temp_dir(), 'hka');
    $cookieA = tempnam(sys_get_temp_dir(), 'hka');
    $cookieC = tempnam(sys_get_temp_dir(), 'hka');
    $cookieD = tempnam(sys_get_temp_dir(), 'hka');
    $cookieE = tempnam(sys_get_temp_dir(), 'hka');
    $cookies = [$anonCookie, $cookieA, $cookieC, $cookieD, $cookieE];
    $analyticsUrl = "$base/src/app/dashboard/analytics/index.php";

    // FR-29..FR-32 negative: halaman analisis wajib login.
    $r = req('GET', $analyticsUrl, [], $anonCookie);
    ok(
        $r['status'] === 200
            && str_contains($r['url'], '/auth/login/index.php')
            && !str_contains($r['body'], 'Komposisi Pengeluaran per Kategori'),
        'FR-29..FR-32 tanpa login diarahkan ke halaman login',
        $r['err'] ?: "url={$r['url']} status={$r['status']}"
    );

    $loginA = registerAndLogin($base, $emailA, 'E2E Analisis A', $password, $cookieA);
    ok($loginA, 'Persiapan registrasi dan login user A', $emailA);
    if (!$loginA) {
        throw new RuntimeException('Login user A gagal.');
    }
    $userIdA = findUserId($pdo, $emailA);

    $r = req('GET', "$base/src/app/dashboard/index.php", [], $cookieA);
    ok(
        $r['status'] === 200 && str_contains($r['body'], '/src/app/dashboard/analytics/index.php'),
        'Navigasi dasbor memuat tautan ke halaman analisis',
        "status={$r['status']}"
    );

    // Edge: user tanpa transaksi menampilkan pesan BR-15 dan tanpa diagram/tabel data.
    $r = req('GET', $analyticsUrl, [], $cookieA);
    $empty = parseAnalytics($r['body']);
    ok($r['status'] === 200, 'FR-29 halaman analisis user tanpa transaksi 200', "status={$r['status']}");
    ok(
        $empty['month'] === $currentMonth && $empty['year'] === $currentYear,
        'Filter default memakai bulan dan tahun berjalan',
        "month={$empty['month']} year={$empty['year']} expected={$currentMonth}/{$currentYear}"
    );
    ok(
        $empty['composition_empty'] === 'Data pengeluaran belum tersedia untuk periode ini.'
            && $empty['ranking_empty'] !== null
            && $empty['composition'] === []
            && $empty['ranking'] === [],
        'BR-15 edge tanpa pengeluaran: pesan data belum tersedia tampil',
        'composition_empty=' . var_export($empty['composition_empty'], true)
    );
    ok($empty['top_expenses_empty'] !== null && $empty['top_expenses'] === [], 'FR-31 edge tanpa transaksi: pesan kosong tampil');
    ok($empty['comparison_empty'] !== null && $empty['comparison'] === [], 'FR-32 edge kedua bulan kosong: pesan kosong tampil');
    ok(!$empty['has_pie_chart'], 'FR-29 edge tanpa pengeluaran: diagram lingkaran tidak dirender');

    // Data terkontrol user A: bulan berjalan + bulan sebelumnya.
    $categoryMakan = insertCategory($pdo, $userIdA, 'Makan E2E', 'pengeluaran');
    $categoryTransport = insertCategory($pdo, $userIdA, 'Transport E2E', 'pengeluaran');
    $categoryHiburan = insertCategory($pdo, $userIdA, 'Hiburan E2E', 'pengeluaran');
    $categoryBelanja = insertCategory($pdo, $userIdA, 'Belanja E2E', 'pengeluaran');
    $categoryTagihan = insertCategory($pdo, $userIdA, 'Tagihan E2E', 'pengeluaran');
    $categoryIncome = insertCategory($pdo, $userIdA, 'Gaji E2E', 'pemasukan');

    insertTransaction($pdo, $userIdA, $categoryMakan, 100000.00, $currentDay(1), 'Makan siang');
    insertTransaction($pdo, $userIdA, $categoryMakan, 50000.00, $currentDay(2), 'Kopi');
    insertTransaction($pdo, $userIdA, $categoryTransport, 250000.00, $currentDay(3), 'Bensin');
    insertTransaction($pdo, $userIdA, $categoryHiburan, 40000.00, $currentDay(4), 'Bioskop');
    insertTransaction($pdo, $userIdA, $categoryBelanja, 300000.00, $currentDay(5), 'Belanja bulanan');
    insertTransaction($pdo, $userIdA, $categoryBelanja, 20000.00, $currentDay(6), 'Snack');
    insertTransaction($pdo, $userIdA, $categoryTransport, 30000.00, $currentDay(7), 'Parkir');
    insertTransaction($pdo, $userIdA, $categoryIncome, 9000000.00, $currentDay(1), 'Gaji');

    insertTransaction($pdo, $userIdA, $categoryMakan, 200000.00, $previousDay(1), 'Makan bulan lalu');
    insertTransaction($pdo, $userIdA, $categoryHiburan, 40000.00, $previousDay(2), 'Hiburan bulan lalu');
    insertTransaction($pdo, $userIdA, $categoryTagihan, 300000.00, $previousDay(3), 'Tagihan bulan lalu');
    insertTransaction($pdo, $userIdA, $categoryIncome, 5000000.00, $previousDay(1), 'Gaji bulan lalu');

    // BR-01: user lain punya pengeluaran besar pada bulan berjalan, tidak boleh ikut terhitung.
    $stmt = $pdo->prepare('INSERT INTO users (nama, email, password) VALUES (:nama, :email, :password)');
    $stmt->execute([
        'nama' => 'E2E Analisis B',
        'email' => $emailB,
        'password' => password_hash($password, PASSWORD_DEFAULT),
    ]);
    $userIdB = (int) $pdo->lastInsertId();
    $categoryB = insertCategory($pdo, $userIdB, 'Belanja E2E B', 'pengeluaran');
    insertTransaction($pdo, $userIdB, $categoryB, 99000000.00, $currentDay(1), 'Data user lain');

    // FR-29..FR-32 positive: default bulan berjalan.
    $r = req('GET', $analyticsUrl, [], $cookieA);
    $dataA = parseAnalytics($r['body']);
    ok(
        $r['status'] === 200 && $dataA['month'] === $currentMonth && $dataA['year'] === $currentYear,
        'FR-29 positive: halaman 200 dengan periode default bulan berjalan',
        "status={$r['status']} month={$dataA['month']} year={$dataA['year']}"
    );
    ok(
        $dataA['composition_empty'] === null
            && $dataA['composition_total'] !== null
            && approx(790000.0, parseNumber($dataA['composition_total'])),
        'FR-29 positive: total pengeluaran 790.000 (pemasukan tidak dihitung, BR-15/BR-01)',
        'total=' . var_export($dataA['composition_total'], true)
    );

    $expectedComposition = [
        ['Belanja E2E', 320000.0, 40.51],
        ['Transport E2E', 280000.0, 35.44],
        ['Makan E2E', 150000.0, 18.99],
        ['Hiburan E2E', 40000.0, 5.06],
    ];
    $compositionNames = array_column($dataA['composition'], 'category');
    ok(
        $compositionNames === array_column($expectedComposition, 0),
        'FR-29/FR-30 positive: komposisi terurut dari total terbesar',
        'urutan=' . implode(',', $compositionNames)
    );
    $percentageSum = 0.0;
    foreach ($expectedComposition as $expected) {
        $row = rowByCategory($dataA['composition'], $expected[0]);
        $percentageSum += $row['percentage'] ?? 0.0;
        ok(
            $row !== null && approx($expected[1], $row['total']) && approx($expected[2], $row['percentage']),
            "FR-29 positive: baris komposisi {$expected[0]}",
            $row === null ? 'baris tidak ditemukan' : "total={$row['total']} pct={$row['percentage']}"
        );
    }
    ok(approx(100.0, $percentageSum, 0.05), 'BR-15 positive: total persentase komposisi 100%', "sum={$percentageSum}");
    ok(
        $dataA['has_pie_chart'] && $dataA['pie_slice_count'] === 4,
        'FR-29 positive: diagram lingkaran SVG memuat 4 kategori',
        "has={$dataA['has_pie_chart']} slices={$dataA['pie_slice_count']}"
    );

    $expectedRanking = [
        ['Belanja E2E', 320000.0, 40.51, 2],
        ['Transport E2E', 280000.0, 35.44, 2],
        ['Makan E2E', 150000.0, 18.99, 2],
        ['Hiburan E2E', 40000.0, 5.06, 1],
    ];
    $rankingNames = array_column($dataA['ranking'], 'category');
    ok($rankingNames === array_column($expectedRanking, 0), 'FR-30 positive: peringkat terurut dari total terbesar', 'urutan=' . implode(',', $rankingNames));
    foreach ($expectedRanking as $index => $expected) {
        $row = $dataA['ranking'][$index] ?? null;
        ok(
            $row !== null
                && $row['rank'] === $index + 1
                && $row['category'] === $expected[0]
                && approx($expected[1], $row['total'])
                && approx($expected[2], $row['percentage'])
                && $row['transaction_count'] === $expected[3],
            "FR-30 positive: baris peringkat {$expected[0]} memuat total, persentase, dan jumlah transaksi",
            $row === null ? 'baris tidak ditemukan' : json_encode($row)
        );
    }

    $expectedTop = [
        [$currentDay(5), 'Belanja E2E', 300000.0, 'Belanja bulanan'],
        [$currentDay(3), 'Transport E2E', 250000.0, 'Bensin'],
        [$currentDay(1), 'Makan E2E', 100000.0, 'Makan siang'],
        [$currentDay(2), 'Makan E2E', 50000.0, 'Kopi'],
        [$currentDay(4), 'Hiburan E2E', 40000.0, 'Bioskop'],
    ];
    ok(count($dataA['top_expenses']) === 5, 'FR-31 positive: tepat 5 transaksi pengeluaran terbesar tampil', 'jumlah=' . count($dataA['top_expenses']));
    foreach ($expectedTop as $index => $expected) {
        $row = $dataA['top_expenses'][$index] ?? null;
        ok(
            $row !== null
                && $row['date'] === $expected[0]
                && $row['category'] === $expected[1]
                && approx($expected[2], $row['amount'])
                && $row['note'] === $expected[3],
            "FR-31 positive: urutan transaksi terbesar ke-" . ($index + 1) . " ({$expected[3]})",
            $row === null ? 'baris tidak ditemukan' : json_encode($row)
        );
    }
    $topNotes = array_column($dataA['top_expenses'], 'note');
    ok(
        !in_array('Snack', $topNotes, true) && !in_array('Parkir', $topNotes, true) && !in_array('Gaji', $topNotes, true),
        'FR-31 positive: transaksi kecil dan pemasukan tidak masuk daftar terbesar'
    );

    $expectedComparison = [
        'Belanja E2E' => [320000.0, 0.0, 320000.0, 'Naik', 'naik'],
        'Transport E2E' => [280000.0, 0.0, 280000.0, 'Naik', 'naik'],
        'Makan E2E' => [150000.0, 200000.0, -50000.0, 'Turun', 'turun'],
        'Hiburan E2E' => [40000.0, 40000.0, 0.0, 'Tetap', 'tetap'],
        'Tagihan E2E' => [0.0, 300000.0, -300000.0, 'Turun', 'turun'],
    ];
    ok(count($dataA['comparison']) === 5, 'FR-32 positive: perbandingan memuat gabungan 5 kategori kedua bulan (BR-16)', 'jumlah=' . count($dataA['comparison']));
    foreach ($expectedComparison as $category => $expected) {
        $row = rowByCategory($dataA['comparison'], $category);
        ok(
            $row !== null
                && approx($expected[0], $row['current'])
                && approx($expected[1], $row['previous'])
                && approx($expected[2], $row['difference'])
                && $row['status'] === $expected[3]
                && $row['status_key'] === $expected[4],
            "FR-32 positive: perbandingan kategori $category (naik/turun/tetap)",
            $row === null ? 'baris tidak ditemukan' : json_encode($row)
        );
    }

    // FR-29..FR-32 positive: filter periode eksplisit bulan sebelumnya.
    $r = req('GET', $analyticsUrl . "?month={$previousMonth}&year={$previousYear}", [], $cookieA);
    $dataPrev = parseAnalytics($r['body']);
    ok(
        $r['status'] === 200 && $dataPrev['month'] === $previousMonth && $dataPrev['year'] === $previousYear,
        'FR-29 positive: filter bulan/tahun eksplisit diterapkan',
        "status={$r['status']} month={$dataPrev['month']} year={$dataPrev['year']}"
    );
    ok(
        $dataPrev['composition_total'] !== null && approx(540000.0, parseNumber($dataPrev['composition_total'])),
        'FR-29 positive: total pengeluaran bulan sebelumnya 540.000',
        'total=' . var_export($dataPrev['composition_total'], true)
    );
    $prevNames = array_column($dataPrev['ranking'], 'category');
    ok($prevNames === ['Tagihan E2E', 'Makan E2E', 'Hiburan E2E'], 'FR-30 positive: peringkat bulan sebelumnya terurut benar', 'urutan=' . implode(',', $prevNames));
    $prevTagihan = rowByCategory($dataPrev['composition'], 'Tagihan E2E');
    $prevMakan = rowByCategory($dataPrev['composition'], 'Makan E2E');
    $prevHiburan = rowByCategory($dataPrev['composition'], 'Hiburan E2E');
    ok(
        $prevTagihan !== null && approx(300000.0, $prevTagihan['total']) && approx(55.56, $prevTagihan['percentage'])
            && $prevMakan !== null && approx(200000.0, $prevMakan['total']) && approx(37.04, $prevMakan['percentage'])
            && $prevHiburan !== null && approx(40000.0, $prevHiburan['total']) && approx(7.41, $prevHiburan['percentage']),
        'BR-15 positive: persentase bulan sebelumnya dihitung dari total bulan terpilih'
    );
    ok(count($dataPrev['top_expenses']) === 3, 'FR-31 edge kurang dari 5 transaksi: tampil sesuai jumlah data', 'jumlah=' . count($dataPrev['top_expenses']));
    ok(
        ($dataPrev['top_expenses'][0]['note'] ?? '') === 'Tagihan bulan lalu'
            && ($dataPrev['top_expenses'][1]['note'] ?? '') === 'Makan bulan lalu'
            && ($dataPrev['top_expenses'][2]['note'] ?? '') === 'Hiburan bulan lalu',
        'FR-31 positive: transaksi terbesar bulan sebelumnya terurut benar'
    );
    ok(count($dataPrev['comparison']) === 3, 'FR-32 edge bulan sebelumnya tanpa data: kategori dianggap 0 di sisi sebelumnya (BR-16)', 'jumlah=' . count($dataPrev['comparison']));
    $prevCompareMakan = rowByCategory($dataPrev['comparison'], 'Makan E2E');
    ok(
        $prevCompareMakan !== null
            && approx(200000.0, $prevCompareMakan['current'])
            && approx(0.0, $prevCompareMakan['previous'])
            && approx(200000.0, $prevCompareMakan['difference'])
            && $prevCompareMakan['status'] === 'Naik',
        'FR-32 positive: kategori hanya di bulan terpilih dibandingkan dengan 0',
        $prevCompareMakan === null ? 'baris tidak ditemukan' : json_encode($prevCompareMakan)
    );

    // FR-29..FR-32 edge: input periode invalid fallback ke bulan berjalan tanpa error SQL.
    $r = req('GET', $analyticsUrl . '?month=13&year=abc', [], $cookieA);
    $invalid = parseAnalytics($r['body']);
    ok(
        $r['status'] === 200
            && !str_contains($r['body'], 'Fatal error')
            && !str_contains($r['body'], 'Warning:')
            && $invalid['month'] === $currentMonth
            && $invalid['year'] === $currentYear
            && $invalid['composition_total'] !== null
            && approx(790000.0, parseNumber($invalid['composition_total'])),
        'Edge input periode invalid: fallback ke bulan berjalan tanpa error SQL',
        "status={$r['status']} month={$invalid['month']} year={$invalid['year']}"
    );

    $r = req('GET', $analyticsUrl . '?month[]=1&year[]=2026', [], $cookieA);
    $arrayInput = parseAnalytics($r['body']);
    ok(
        $r['status'] === 200
            && !str_contains($r['body'], 'Fatal error')
            && $arrayInput['month'] === $currentMonth
            && $arrayInput['year'] === $currentYear,
        'Edge input query array: fallback ke bulan berjalan tanpa error',
        "status={$r['status']} month={$arrayInput['month']} year={$arrayInput['year']}"
    );

    // FR-29 BR-15 edge: user dengan pemasukan saja tidak dianggap memiliki pengeluaran.
    $loginC = registerAndLogin($base, $emailC, 'E2E Analisis C', $password, $cookieC);
    ok($loginC, 'Persiapan registrasi dan login user C', $emailC);
    if (!$loginC) {
        throw new RuntimeException('Login user C gagal.');
    }
    $userIdC = findUserId($pdo, $emailC);
    $categoryIncomeC = insertCategory($pdo, $userIdC, 'Gaji E2E C', 'pemasukan');
    insertTransaction($pdo, $userIdC, $categoryIncomeC, 5000000.00, $currentDay(1), 'Pemasukan saja');

    $r = req('GET', $analyticsUrl, [], $cookieC);
    $dataC = parseAnalytics($r['body']);
    ok(
        $r['status'] === 200
            && $dataC['composition_empty'] === 'Data pengeluaran belum tersedia untuk periode ini.'
            && $dataC['composition'] === []
            && $dataC['ranking'] === []
            && $dataC['top_expenses'] === []
            && $dataC['comparison'] === []
            && !$dataC['has_pie_chart'],
        'BR-15 edge pemasukan saja: pengeluaran tetap dianggap belum tersedia',
        'composition_empty=' . var_export($dataC['composition_empty'], true)
    );

    // FR-29/FR-30 edge: hanya satu kategori pengeluaran (100%, diagram lingkaran penuh).
    $loginD = registerAndLogin($base, $emailD, 'E2E Analisis D', $password, $cookieD);
    ok($loginD, 'Persiapan registrasi dan login user D', $emailD);
    if (!$loginD) {
        throw new RuntimeException('Login user D gagal.');
    }
    $userIdD = findUserId($pdo, $emailD);
    $categoryD = insertCategory($pdo, $userIdD, 'Tunggal E2E', 'pengeluaran');
    insertTransaction($pdo, $userIdD, $categoryD, 75000.00, $currentDay(1), 'Satu-satunya pengeluaran');

    $r = req('GET', $analyticsUrl, [], $cookieD);
    $dataD = parseAnalytics($r['body']);
    $singleRow = $dataD['ranking'][0] ?? null;
    ok(
        $r['status'] === 200
            && count($dataD['composition']) === 1
            && approx(75000.0, $dataD['composition'][0]['total'])
            && approx(100.0, $dataD['composition'][0]['percentage'])
            && $singleRow !== null
            && $singleRow['transaction_count'] === 1
            && $dataD['has_pie_chart']
            && $dataD['pie_slice_count'] === 1
            && $dataD['pie_circle_count'] === 1
            && $dataD['pie_path_count'] === 0,
        'FR-29/FR-30 edge satu kategori: persentase 100% dan diagram lingkaran penuh',
        json_encode(['ranking' => $dataD['ranking'], 'circles' => $dataD['pie_circle_count'], 'paths' => $dataD['pie_path_count']])
    );

    // FR-30 edge: total kategori sama tetap terurut stabil (nama kategori ascending).
    $loginE = registerAndLogin($base, $emailE, 'E2E Analisis E', $password, $cookieE);
    ok($loginE, 'Persiapan registrasi dan login user E', $emailE);
    if (!$loginE) {
        throw new RuntimeException('Login user E gagal.');
    }
    $userIdE = findUserId($pdo, $emailE);
    $categoryAlpha = insertCategory($pdo, $userIdE, 'Alpha E2E', 'pengeluaran');
    $categoryBeta = insertCategory($pdo, $userIdE, 'Beta E2E', 'pengeluaran');
    insertTransaction($pdo, $userIdE, $categoryAlpha, 60000.00, $currentDay(1), 'Alpha');
    insertTransaction($pdo, $userIdE, $categoryBeta, 60000.00, $currentDay(2), 'Beta');

    $r = req('GET', $analyticsUrl, [], $cookieE);
    $dataE = parseAnalytics($r['body']);
    ok(
        $r['status'] === 200
            && array_column($dataE['ranking'], 'category') === ['Alpha E2E', 'Beta E2E']
            && approx(50.0, $dataE['ranking'][0]['percentage'] ?? null)
            && approx(50.0, $dataE['ranking'][1]['percentage'] ?? null),
        'FR-30 edge total sama: urutan peringkat tetap stabil dan persentase 50%',
        json_encode($dataE['ranking'])
    );
} catch (Throwable $e) {
    ok(false, 'Test berhenti karena error', $e->getMessage());
} finally {
    cleanup($pdo, $emails, $cookies);
}

exit($fail);
