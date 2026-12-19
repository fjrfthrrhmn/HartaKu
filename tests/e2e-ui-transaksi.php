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
    $res = [
        'status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'body' => $body,
        'url' => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
        'err' => $err,
    ];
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

function registerAndLoginUi(string $base, string $email, string $name, string $password, string $cookie): bool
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

    return str_contains($r['url'], '/dashboard') && str_contains($r['body'], 'Dasbor');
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

function findTransactionByNote(PDO $pdo, int $userId, string $note): ?array
{
    $stmt = $pdo->prepare('SELECT id, category_id, jumlah, tanggal, catatan FROM transactions WHERE user_id = :user_id AND catatan = :catatan ORDER BY id DESC LIMIT 1');
    $stmt->execute(['user_id' => $userId, 'catatan' => $note]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function findTransactionByAmountDate(PDO $pdo, int $userId, float $amount, string $date): ?array
{
    $stmt = $pdo->prepare('SELECT id, category_id, jumlah, tanggal, catatan FROM transactions WHERE user_id = :user_id AND jumlah = :jumlah AND tanggal = :tanggal ORDER BY id DESC LIMIT 1');
    $stmt->execute(['user_id' => $userId, 'jumlah' => $amount, 'tanggal' => $date]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function dialogHtml(string $html, string $id): string
{
    $pattern = '/<dialog\b[^>]*\bid="' . preg_quote($id, '/') . '"[^>]*>.*?<\/dialog>/s';
    return preg_match($pattern, $html, $m) ? $m[0] : '';
}

function tagHtml(string $html, string $tag, string $id): string
{
    $pattern = '/<' . preg_quote($tag, '/') . '\b[^>]*\bid="' . preg_quote($id, '/') . '"[^>]*>/s';
    return preg_match($pattern, $html, $m) ? $m[0] : '';
}

function tagIsOpen(string $tag): bool
{
    return preg_match('/\sopen(?:\s|=|>)/', $tag) === 1;
}

function summaryValue(string $html, string $id): string
{
    if (preg_match('/id="' . preg_quote($id, '/') . '"[^>]*>\s*(.*?)\s*<\/b>/s', $html, $m)) {
        return trim($m[1]);
    }
    return '';
}

function cleanup(PDO $pdo, array $emails, array $cookies): void
{
    foreach ($emails as $email) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $userId = $stmt->fetchColumn();
        if ($userId !== false) {
            $pdo->prepare('DELETE FROM transactions WHERE user_id = :user_id')->execute(['user_id' => (int) $userId]);
        }
        $pdo->prepare('DELETE FROM users WHERE email = :email')->execute(['email' => $email]);
    }
    foreach ($cookies as $cookie) {
        @unlink($cookie);
    }
}

$txPath = '/src/app/dashboard/transactions/index.php';

try {
    $suffix = time() . '-' . bin2hex(random_bytes(3));
    $emailA = "e2e-ui-tx-a-$suffix@example.com";
    $emailB = "e2e-ui-tx-b-$suffix@example.com";
    $emails = [$emailA, $emailB];
    $password = 'password123';

    $anonCookie = tempnam(sys_get_temp_dir(), 'hkui');
    $cookieA = tempnam(sys_get_temp_dir(), 'hkui');
    $cookieB = tempnam(sys_get_temp_dir(), 'hkui');
    $cookies = [$anonCookie, $cookieA, $cookieB];

    ok(registerAndLoginUi($base, $emailA, 'E2E UI Transaksi A', $password, $cookieA), 'Persiapan registrasi dan login user A', $emailA);
    ok(registerAndLoginUi($base, $emailB, 'E2E UI Transaksi B', $password, $cookieB), 'Persiapan registrasi dan login user B', $emailB);
    $userIdA = findUserId($pdo, $emailA);
    $userIdB = findUserId($pdo, $emailB);

    $catIncomeA = createCategory($pdo, $userIdA, 'GajiTransaksiE2E', 'pemasukan');
    $catExpenseA = createCategory($pdo, $userIdA, 'MakanTransaksiE2E', 'pengeluaran');
    $catB = createCategory($pdo, $userIdB, 'KategoriBE2E', 'pengeluaran');

    // A5: tanpa login diarahkan ke login.
    $r = req('GET', $base . $txPath, [], $anonCookie);
    ok(str_contains($r['url'], '/auth/login/') && !str_contains($r['url'], '/transactions/'), 'A5 FR-10 tanpa login diarahkan ke halaman login', $r['url']);

    // A8: daftar kosong user B sebelum data dibuat.
    $r = req('GET', $base . $txPath, [], $cookieB);
    ok(
        $r['status'] === 200 && str_contains($r['body'], 'id="transactions-empty"')
        && str_contains($r['body'], 'Belum ada transaksi.')
        && !str_contains($r['body'], 'id="transactions-list"')
        && summaryValue($r['body'], 'transaction-summary-count') === '0'
        && summaryValue($r['body'], 'transaction-summary-income') === 'Rp 0,00'
        && summaryValue($r['body'], 'transaction-summary-expense') === 'Rp 0,00',
        'A8 FR-10 edge daftar kosong menampilkan empty state dan ringkasan nol',
        'status=' . $r['status']
    );

    // A10: kontrak komponen dan accordion/dialog tertutup pada halaman dasar.
    $r = req('GET', $base . $txPath, [], $cookieA);
    $detailsTag = tagHtml($r['body'], 'details', 'transaction-advanced-filter');
    $txDialogTagClosed = tagHtml($r['body'], 'dialog', 'transaction-dialog');
    $deleteDialogTagClosed = tagHtml($r['body'], 'dialog', 'delete-dialog');
    ok(
        $detailsTag !== '' && !tagIsOpen($detailsTag) && str_contains($detailsTag, '<summary') === false
        && str_contains($r['body'], 'Semua filter')
        && $txDialogTagClosed !== '' && !tagIsOpen($txDialogTagClosed)
        && $deleteDialogTagClosed !== ''
        && str_contains($r['body'], 'class="card')
        && str_contains($r['body'], 'class="inp')
        && str_contains($r['body'], 'class="btn'),
        'A10 FR-10 markup komponen, accordion, dan dialog tertutup tersedia'
    );

    // B2/B3: tambah pemasukan, pengeluaran desimal, dan tanpa catatan.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catIncomeA, 'jumlah' => '5000000', 'tanggal' => '2026-12-01', 'catatan' => 'Gaji Desember E2E',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Transaksi berhasil ditambahkan.')
        && str_contains($r['body'], 'Gaji Desember E2E')
        && str_contains($r['body'], 'Rp 5.000.000,00')
        && str_contains($r['body'], 'data-type="pemasukan"')
        && str_contains($r['body'], '2026-12-01')
        && !tagIsOpen(tagHtml($r['body'], 'dialog', 'transaction-dialog')),
        'B2 FR-11 tambah pemasukan valid dan dialog tertutup setelah redirect'
    );
    $incomeTx = findTransactionByNote($pdo, $userIdA, 'Gaji Desember E2E');
    ok($incomeTx !== null, 'B2 FR-11 transaksi pemasukan tersimpan di database');
    if ($incomeTx === null) {
        throw new RuntimeException('Transaksi pemasukan user A tidak ditemukan.');
    }
    $incomeId = (int) $incomeTx['id'];

    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'jumlah' => '15000.50', 'tanggal' => '2026-12-02', 'catatan' => 'Belanja Desember E2E',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Transaksi berhasil ditambahkan.') && str_contains($r['body'], 'Rp 15.000,50')
        && str_contains($r['body'], 'data-type="pengeluaran"'),
        'B3 FR-11 tambah pengeluaran desimal valid'
    );
    $expenseTx = findTransactionByNote($pdo, $userIdA, 'Belanja Desember E2E');
    ok($expenseTx !== null, 'B3 FR-11 transaksi pengeluaran tersimpan di database');
    if ($expenseTx === null) {
        throw new RuntimeException('Transaksi pengeluaran user A tidak ditemukan.');
    }
    $expenseId = (int) $expenseTx['id'];

    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'jumlah' => '75000', 'tanggal' => '2026-12-03', 'catatan' => '',
    ], $cookieA);
    $emptyNoteTx = findTransactionByAmountDate($pdo, $userIdA, 75000.0, '2026-12-03');
    ok(
        str_contains($r['body'], 'Transaksi berhasil ditambahkan.') && $emptyNoteTx !== null
        && str_contains($r['body'], '>-</td>'),
        'B3 FR-11 tambah transaksi tanpa catatan menampilkan tanda -'
    );
    if ($emptyNoteTx === null) {
        throw new RuntimeException('Transaksi tanpa catatan user A tidak ditemukan.');
    }
    $emptyNoteId = (int) $emptyNoteTx['id'];

    // A1/A2/A4/A7: daftar, badge, ringkasan, urutan, format.
    $r = req('GET', $base . $txPath, [], $cookieA);
    $bodyA = $r['body'];
    ok(
        $r['status'] === 200
        && str_contains($bodyA, 'id="transactions-list"')
        && str_contains($bodyA, 'data-transaction-id="' . $incomeId . '"')
        && str_contains($bodyA, 'data-field="tanggal"')
        && str_contains($bodyA, 'data-field="tipe"')
        && str_contains($bodyA, 'data-field="kategori"')
        && str_contains($bodyA, 'data-field="jumlah"')
        && str_contains($bodyA, 'data-field="catatan"')
        && str_contains($bodyA, 'bdg bd-ok')
        && str_contains($bodyA, 'bdg bd-er')
        && str_contains($bodyA, 'GajiTransaksiE2E')
        && str_contains($bodyA, 'MakanTransaksiE2E')
        && !str_contains($bodyA, 'SQLSTATE'),
        'A1 FR-10 daftar transaksi tampil dengan tabel, badge, dan detail'
    );
    ok(
        summaryValue($bodyA, 'transaction-summary-count') === '3'
        && summaryValue($bodyA, 'transaction-summary-income') === 'Rp 5.000.000,00'
        && summaryValue($bodyA, 'transaction-summary-expense') === 'Rp 90.000,50'
        && str_contains($bodyA, 'text-emerald-500')
        && str_contains($bodyA, 'text-rose-500')
        && strpos($bodyA, 'id="transaction-summary-count"') !== false
        && strpos($bodyA, 'id="transaction-filter"') !== false
        && strpos($bodyA, 'id="transaction-summary-count"') < strpos($bodyA, 'id="transaction-filter"'),
        'A2 FR-10 kartu ringkasan di atas kartu filter dengan nilai benar'
    );
    ok(
        strpos($bodyA, '2026-12-03') !== false && strpos($bodyA, '2026-12-02') !== false
        && strpos($bodyA, '2026-12-01') !== false
        && strpos($bodyA, '2026-12-03') < strpos($bodyA, '2026-12-02')
        && strpos($bodyA, '2026-12-02') < strpos($bodyA, '2026-12-01')
        && str_contains($bodyA, 'Rp 5.000.000,00') && str_contains($bodyA, 'Rp 15.000,50'),
        'A4/A7 FR-10 urutan terbaru lebih dulu dan format Rupiah/tanggal dipertahankan'
    );

    // A3: escaping catatan berisi HTML.
    $xssNote = '<script>alert(1)</script> E2E';
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'jumlah' => '5000', 'tanggal' => '2026-12-04', 'catatan' => $xssNote,
    ], $cookieA);
    $xssTx = findTransactionByNote($pdo, $userIdA, $xssNote);
    ok(
        $xssTx !== null && str_contains($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;')
        && !str_contains($r['body'], '<script>alert(1)</script>')
        && !str_contains($r['body'], 'SQLSTATE'),
        'A3 FR-10 catatan berisi HTML ter-escape di tabel dan atribut'
    );
    if ($xssTx !== null) {
        req('POST', $base . $txPath, [
            'csrf_token' => csrf($r['body']), 'action' => 'delete', 'transaction_id' => (string) $xssTx['id'],
        ], $cookieA);
    }

    // A9/F6: pencarian tanpa hasil.
    $r = req('GET', $base . $txPath . '?q=TidakAdaSamaSekali', [], $cookieA);
    ok(
        str_contains($r['body'], 'Belum ada transaksi.')
        && !str_contains($r['body'], 'id="transactions-list"')
        && summaryValue($r['body'], 'transaction-summary-count') === '0'
        && summaryValue($r['body'], 'transaction-summary-income') === 'Rp 0,00'
        && summaryValue($r['body'], 'transaction-summary-expense') === 'Rp 0,00',
        'A9/F6 FR-10/FR-15 hasil pencarian kosong menampilkan empty state dan ringkasan nol'
    );

    // Data user B untuk isolasi.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieB), 'action' => 'create',
        'category_id' => (string) $catB, 'jumlah' => '123000', 'tanggal' => '2026-12-06', 'catatan' => 'Transaksi Milik B E2E',
    ], $cookieB);
    ok(str_contains($r['body'], 'Transaksi berhasil ditambahkan.'), 'Persiapan transaksi milik user B');
    $r = req('GET', $base . $txPath, [], $cookieA);
    ok(
        !str_contains($r['body'], 'Transaksi Milik B E2E')
        && !str_contains($r['body'], 'KategoriBE2E')
        && summaryValue($r['body'], 'transaction-summary-count') === '3',
        'A6/BR-01 daftar user A tidak memuat transaksi/kategori user B'
    );

    // B1: markup dialog tambah/ubah.
    $txDialogClosed = dialogHtml($bodyA, 'transaction-dialog');
    $rCreate = req('GET', $base . $txPath . '?create=1', [], $cookieA);
    $txDialogOpenTag = tagHtml($rCreate['body'], 'dialog', 'transaction-dialog');
    ok(
        $txDialogClosed !== ''
        && str_contains($txDialogClosed, 'name="csrf_token" value="')
        && str_contains($txDialogClosed, 'name="action" value="create"')
        && str_contains($txDialogClosed, 'id="category_id"')
        && str_contains($txDialogClosed, 'name="category_id"')
        && str_contains($txDialogClosed, 'required')
        && str_contains($txDialogClosed, 'id="jumlah"')
        && str_contains($txDialogClosed, 'type="number"')
        && str_contains($txDialogClosed, 'min="0"')
        && str_contains($txDialogClosed, 'step="0.01"')
        && str_contains($txDialogClosed, 'id="tanggal"')
        && str_contains($txDialogClosed, 'type="date"')
        && str_contains($txDialogClosed, 'id="catatan"')
        && str_contains($txDialogClosed, 'maxlength="255"')
        && str_contains($txDialogClosed, 'Tambah Transaksi')
        && str_contains($txDialogClosed, 'Batal')
        && tagIsOpen($txDialogOpenTag)
        && str_contains($txDialogOpenTag, 'data-auto-open="true"'),
        'B1 FR-11 dialog tambah memiliki field lengkap dan fallback ?create=1 membuka dialog'
    );

    // B4: validasi negatif create.
    $negatives = [
        ['jumlah nol', ['category_id' => (string) $catIncomeA, 'jumlah' => '0', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Nol UI'], 'Jumlah harus lebih besar dari 0.'],
        ['jumlah negatif', ['category_id' => (string) $catIncomeA, 'jumlah' => '-1000', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Minus UI'], 'Jumlah harus lebih besar dari 0.'],
        ['jumlah 3 desimal', ['category_id' => (string) $catIncomeA, 'jumlah' => '10.005', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Desimal UI'], 'Jumlah maksimal 2 angka desimal.'],
        ['tanggal invalid', ['category_id' => (string) $catIncomeA, 'jumlah' => '1000', 'tanggal' => '2026-02-30', 'catatan' => 'Negatif Tanggal UI'], 'Tanggal tidak valid.'],
        ['tanggal kosong', ['category_id' => (string) $catIncomeA, 'jumlah' => '1000', 'tanggal' => '', 'catatan' => 'Negatif Tanggal Kosong UI'], 'Tanggal wajib diisi.'],
        ['kategori kosong', ['category_id' => '', 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Kategori UI'], 'Kategori wajib dipilih.'],
        ['kategori milik user lain', ['category_id' => (string) $catB, 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Kategori Lain UI'], 'Kategori tidak ditemukan.'],
        ['kategori tidak ada', ['category_id' => '999999999', 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Kategori Hilang UI'], 'Kategori tidak ditemukan.'],
        ['catatan terlalu panjang', ['category_id' => (string) $catIncomeA, 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => str_repeat('a', 256)], 'Catatan maksimal 255 karakter.'],
    ];
    foreach ($negatives as [$label, $data, $message]) {
        $r = req('POST', $base . $txPath, [
            'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        ] + $data, $cookieA);
        $dialogTag = tagHtml($r['body'], 'dialog', 'transaction-dialog');
        ok(
            str_contains($r['body'], $message)
            && findTransactionByNote($pdo, $userIdA, $data['catatan']) === null
            && tagIsOpen($dialogTag)
            && str_contains($dialogTag, 'data-auto-open="true"')
            && str_contains($r['body'], 'value="' . htmlspecialchars($data['catatan'], ENT_QUOTES, 'UTF-8') . '"'),
            "B4 FR-11 negative: $label ditolak, dialog tetap terbuka, nilai lama dipertahankan"
        );
    }

    // B5: CSRF invalid create.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => 'invalid', 'action' => 'create',
        'category_id' => (string) $catIncomeA, 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => 'CSRF UI',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Permintaan tidak valid')
        && findTransactionByNote($pdo, $userIdA, 'CSRF UI') === null
        && tagIsOpen(tagHtml($r['body'], 'dialog', 'transaction-dialog')),
        'B5 FR-11 negative: CSRF invalid ditolak dan dialog tetap terbuka'
    );

    // B6: opsi kategori dialog hanya milik user A.
    $r = req('GET', $base . $txPath . '?create=1', [], $cookieA);
    $txDialogHtml = dialogHtml($r['body'], 'transaction-dialog');
    ok(
        str_contains($txDialogHtml, 'GajiTransaksiE2E')
        && str_contains($txDialogHtml, 'Pilih kategori')
        && !str_contains($txDialogHtml, 'KategoriBE2E'),
        'B6 FR-11/BR-01 opsi kategori dialog hanya milik user A'
    );

    // E1: markup filter dan accordion.
    $filterStart = strpos($bodyA, 'id="transaction-filter"');
    $detailsStart = strpos($bodyA, 'id="transaction-advanced-filter"');
    $detailsEnd = $detailsStart !== false ? strpos($bodyA, '</details>', $detailsStart) : false;
    $detailsBody = ($detailsStart !== false && $detailsEnd !== false) ? substr($bodyA, $detailsStart, $detailsEnd - $detailsStart) : '';
    $filterCardStart = strpos($bodyA, 'aria-labelledby="transaction-filter-heading"');
    ok(
        $filterCardStart !== false && strpos($bodyA, 'id="transaction-summary-count"') < $filterCardStart
        && $detailsStart !== false && !tagIsOpen($detailsTag)
        && str_contains($detailsBody, 'Semua filter')
        && str_contains($detailsBody, 'id="type"')
        && str_contains($detailsBody, 'name="type"')
        && str_contains($detailsBody, 'id="filter_category_id"')
        && str_contains($detailsBody, 'name="category_id"')
        && str_contains($detailsBody, 'id="date_from"')
        && str_contains($detailsBody, 'name="date_from"')
        && str_contains($detailsBody, 'id="date_to"')
        && str_contains($detailsBody, 'name="date_to"')
        && str_contains($detailsBody, 'Semua tipe')
        && str_contains($detailsBody, 'Semua kategori')
        && str_contains($bodyA, 'for="type"')
        && str_contains($bodyA, 'for="filter_category_id"')
        && str_contains($bodyA, 'for="date_from"')
        && str_contains($bodyA, 'for="date_to"')
        && str_contains($bodyA, '>Filter</button>')
        && str_contains($bodyA, 'Atur Ulang'),
        'E1 FR-14 kartu filter di bawah ringkasan dengan accordion Semua filter'
    );

    // E2: filter tipe.
    $r = req('GET', $base . $txPath . '?type=pemasukan', [], $cookieA);
    ok(
        str_contains($r['body'], 'Gaji Desember E2E') && !str_contains($r['body'], 'Belanja Desember E2E')
        && str_contains($r['body'], '<option value="pemasukan" selected')
        && tagIsOpen(tagHtml($r['body'], 'details', 'transaction-advanced-filter'))
        && summaryValue($r['body'], 'transaction-summary-income') === 'Rp 5.000.000,00'
        && summaryValue($r['body'], 'transaction-summary-expense') === 'Rp 0,00',
        'E2 FR-14 filter tipe pemasukan beserta ringkasan'
    );
    $r = req('GET', $base . $txPath . '?type=pengeluaran', [], $cookieA);
    ok(
        str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E')
        && str_contains($r['body'], '<option value="pengeluaran" selected')
        && tagIsOpen(tagHtml($r['body'], 'details', 'transaction-advanced-filter'))
        && summaryValue($r['body'], 'transaction-summary-count') === '2',
        'E2 FR-14 filter tipe pengeluaran beserta ringkasan'
    );

    // E3: filter kategori.
    $r = req('GET', $base . $txPath . '?category_id=' . $catExpenseA, [], $cookieA);
    ok(
        str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E')
        && str_contains($r['body'], '<option value="' . $catExpenseA . '" selected')
        && tagIsOpen(tagHtml($r['body'], 'details', 'transaction-advanced-filter')),
        'E3 FR-14 filter kategori'
    );

    // E4: filter rentang tanggal inklusif & satu sisi.
    $r = req('GET', $base . $txPath . '?date_from=2026-12-01&date_to=2026-12-01', [], $cookieA);
    ok(
        str_contains($r['body'], 'Gaji Desember E2E') && !str_contains($r['body'], 'Belanja Desember E2E')
        && str_contains($r['body'], 'name="date_from" type="date" value="2026-12-01"')
        && str_contains($r['body'], 'name="date_to" type="date" value="2026-12-01"'),
        'E4 FR-14 filter rentang tanggal inklusif dan nilai dipertahankan'
    );
    $r = req('GET', $base . $txPath . '?date_from=2026-12-02', [], $cookieA);
    ok(str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E'), 'E4 FR-14 filter date_from saja');
    $r = req('GET', $base . $txPath . '?date_to=2026-12-02', [], $cookieA);
    ok(
        str_contains($r['body'], 'Gaji Desember E2E') && str_contains($r['body'], 'Belanja Desember E2E')
        && summaryValue($r['body'], 'transaction-summary-count') === '2'
        && str_contains($r['body'], 'name="date_to" type="date" value="2026-12-02"'),
        'E4 FR-14 filter date_to saja'
    );

    // E5: kombinasi filter + pencarian.
    $r = req('GET', $base . $txPath . '?type=pengeluaran&category_id=' . $catExpenseA . '&date_from=2026-12-02&date_to=2026-12-02&q=Makan', [], $cookieA);
    ok(
        str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E')
        && str_contains($r['body'], 'value="Makan"')
        && str_contains($r['body'], '<option value="pengeluaran" selected')
        && tagIsOpen(tagHtml($r['body'], 'details', 'transaction-advanced-filter')),
        'E5 FR-14/FR-15 kombinasi filter dan pencarian'
    );

    // E6: filter invalid.
    $invalidFilters = [
        ['?type=invalid', 'Tipe transaksi tidak valid.'],
        ['?date_from=2026-02-30', 'Tanggal mulai tidak valid.'],
        ['?date_to=2026-13-01', 'Tanggal akhir tidak valid.'],
        ['?date_from=2026-12-10&date_to=2026-12-01', 'Tanggal mulai harus sebelum atau sama dengan tanggal akhir.'],
        ['?category_id=abc', 'Kategori filter tidak valid.'],
    ];
    foreach ($invalidFilters as [$query, $message]) {
        $r = req('GET', $base . $txPath . $query, [], $cookieA);
        ok(
            str_contains($r['body'], $message) && !str_contains($r['body'], 'SQLSTATE')
            && !tagIsOpen(tagHtml($r['body'], 'dialog', 'transaction-dialog')),
            "E6 FR-14 negative: $query menampilkan pesan validasi tanpa membuka dialog"
        );
    }

    // E7: filter tanpa hasil.
    $r = req('GET', $base . $txPath . '?type=pemasukan&q=tidakada12345', [], $cookieA);
    ok(
        str_contains($r['body'], 'Belum ada transaksi.')
        && !str_contains($r['body'], 'id="transactions-list"')
        && summaryValue($r['body'], 'transaction-summary-count') === '0'
        && tagIsOpen(tagHtml($r['body'], 'details', 'transaction-advanced-filter')),
        'E7 FR-14 edge: filter tanpa hasil tetap membuka accordion dan menampilkan empty state'
    );

    // E8: hanya q tidak membuka accordion; reset mengembalikan semua.
    $r = req('GET', $base . $txPath . '?q=Gaji', [], $cookieA);
    ok(
        str_contains($r['body'], 'Gaji Desember E2E') && !str_contains($r['body'], 'Belanja Desember E2E')
        && !tagIsOpen(tagHtml($r['body'], 'details', 'transaction-advanced-filter'))
        && summaryValue($r['body'], 'transaction-summary-count') === '1',
        'E8 FR-14 edge: pencarian saja tidak membuka accordion filter lanjutan'
    );
    $r = req('GET', $base . $txPath, [], $cookieA);
    ok(
        str_contains($r['body'], 'Gaji Desember E2E') && str_contains($r['body'], 'Belanja Desember E2E')
        && !tagIsOpen(tagHtml($r['body'], 'details', 'transaction-advanced-filter'))
        && str_contains($r['body'], '<option value="" selected>Semua tipe</option>'),
        'E8 FR-14 edge: reset filter mengembalikan seluruh daftar dan kontrol default'
    );

    // E9: isolasi kategori filter (BR-01).
    $r = req('GET', $base . $txPath . '?category_id=' . $catB, [], $cookieA);
    ok(
        str_contains($r['body'], 'Belum ada transaksi.') && !str_contains($r['body'], 'Transaksi Milik B E2E')
        && !str_contains($r['body'], 'SQLSTATE'),
        'E9 FR-14/BR-01 filter kategori milik user lain tidak membocorkan data'
    );

    // F3: elemen pencarian & posisi di luar accordion.
    ok(
        str_contains($bodyA, 'for="q" class="fl mb-1.5">Kata kunci</label>')
        && preg_match('/<input\b[^>]*id="q"[^>]*name="q"[^>]*type="search"[^>]*maxlength="100"[^>]*class="inp[^"]*"/s', $bodyA) === 1
        && str_contains($bodyA, 'placeholder="Cari catatan atau nama kategori"')
        && str_contains($bodyA, 'icon="search"')
        && strpos($bodyA, 'id="q"') !== false
        && strpos($bodyA, 'id="q"') < strpos($bodyA, 'id="transaction-advanced-filter"')
        && str_contains($bodyA, '>Filter</button>'),
        'F3 FR-15 input pencarian selalu terlihat di luar accordion'
    );

    // F1: cari catatan.
    $r = req('GET', $base . $txPath . '?q=' . urlencode('Belanja'), [], $cookieA);
    ok(
        str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E')
        && preg_match('/<input\b[^>]*id="q"[^>]*value="Belanja"/s', $r['body']) === 1
        && summaryValue($r['body'], 'transaction-summary-count') === '1'
        && summaryValue($r['body'], 'transaction-summary-expense') === 'Rp 15.000,50'
        && summaryValue($r['body'], 'transaction-summary-income') === 'Rp 0,00',
        'F1 FR-15 cari kata kunci pada catatan beserta ringkasan hasil'
    );

    // F2: cari nama kategori.
    $r = req('GET', $base . $txPath . '?q=' . urlencode('MakanTransaksiE2E'), [], $cookieA);
    ok(
        str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E')
        && summaryValue($r['body'], 'transaction-summary-count') === '2'
        && summaryValue($r['body'], 'transaction-summary-expense') === 'Rp 90.000,50',
        'F2 FR-15 cari kata kunci pada nama kategori'
    );

    // F4: case-insensitive.
    $lower = req('GET', $base . $txPath . '?q=gaji', [], $cookieA);
    $upper = req('GET', $base . $txPath . '?q=GAJI', [], $cookieA);
    ok(
        str_contains($lower['body'], 'Gaji Desember E2E') && str_contains($upper['body'], 'Gaji Desember E2E')
        && !str_contains($lower['body'], 'Belanja Desember E2E') && !str_contains($upper['body'], 'Belanja Desember E2E'),
        'F4 FR-15 pencarian tidak membedakan huruf besar/kecil'
    );

    // F5: kata kunci > 100 karakter.
    $r = req('GET', $base . $txPath . '?q=' . str_repeat('a', 101), [], $cookieA);
    ok(
        str_contains($r['body'], 'Kata kunci maksimal 100 karakter.')
        && !str_contains($r['body'], 'SQLSTATE')
        && str_contains($r['body'], 'value="' . str_repeat('a', 100) . '"')
        && $r['status'] === 200,
        'F5 FR-15 negative: kata kunci lebih dari 100 karakter dipotong dan menampilkan error'
    );

    // F7: wildcard literal.
    $r = req('GET', $base . $txPath . '?q=' . urlencode('%'), [], $cookieA);
    ok(
        str_contains($r['body'], 'Belum ada transaksi.') && !str_contains($r['body'], 'Gaji Desember E2E'),
        'F7 FR-15 edge: karakter % dicari literal, bukan wildcard'
    );

    // F8: kata kunci hanya spasi.
    $r = req('GET', $base . $txPath . '?q=' . urlencode('   '), [], $cookieA);
    ok(
        str_contains($r['body'], 'Gaji Desember E2E') && str_contains($r['body'], 'Belanja Desember E2E')
        && preg_match('/<input\b[^>]*id="q"[^>]*value=""/s', $r['body']) === 1,
        'F8 FR-15 edge: kata kunci hanya spasi diperlakukan kosong'
    );

    // F9: karakter khusus HTML/SQL.
    $r = req('GET', $base . $txPath . '?q=' . urlencode('<script>alert(1)</script>'), [], $cookieA);
    ok(
        $r['status'] === 200 && !str_contains($r['body'], '<script>alert(1)</script>')
        && str_contains($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;')
        && !str_contains($r['body'], 'SQLSTATE'),
        'F9 FR-15 edge: kata kunci berisi HTML ter-escape dan aman'
    );

    // F10/F11: tepat 100 karakter dan kosong.
    $hundred = str_repeat('b', 100);
    $r = req('GET', $base . $txPath . '?q=' . $hundred, [], $cookieA);
    ok(
        $r['status'] === 200 && !str_contains($r['body'], 'Kata kunci maksimal 100 karakter.')
        && str_contains($r['body'], 'value="' . $hundred . '"'),
        'F10 FR-15 edge: kata kunci tepat 100 karakter diterima'
    );
    $r = req('GET', $base . $txPath . '?q=', [], $cookieA);
    ok(
        str_contains($r['body'], 'Gaji Desember E2E') && str_contains($r['body'], 'Belanja Desember E2E')
        && preg_match('/<input\b[^>]*id="q"[^>]*value=""/s', $r['body']) === 1,
        'F11 FR-15 edge: kata kunci kosong tidak memfilter'
    );

    // C1: mode edit prefill dan dialog terbuka.
    $r = req('GET', $base . $txPath . '?edit=' . $incomeId, [], $cookieA);
    $editDialog = dialogHtml($r['body'], 'transaction-dialog');
    $editDialogTag = tagHtml($r['body'], 'dialog', 'transaction-dialog');
    ok(
        str_contains($r['body'], 'Ubah Transaksi')
        && str_contains($r['body'], 'value="Gaji Desember E2E"')
        && str_contains($r['body'], 'value="5000000"')
        && str_contains($r['body'], '2026-12-01')
        && str_contains($r['body'], 'name="transaction_id" value="' . $incomeId . '"')
        && str_contains($editDialog, 'name="action" value="update"')
        && str_contains($editDialog, 'Simpan Perubahan')
        && str_contains($editDialog, 'Batal')
        && str_contains($editDialog, 'href="' . $txPath . '"')
        && str_contains($editDialog, '<option value="' . $catIncomeA . '" selected')
        && tagIsOpen($editDialogTag)
        && str_contains($editDialogTag, 'data-auto-open="true"'),
        'C1 FR-12 mode ubah prefill, dialog terbuka, action update, dan tautan Batal'
    );

    // C2: update valid.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'update', 'transaction_id' => (string) $incomeId,
        'category_id' => (string) $catExpenseA, 'jumlah' => '6000000', 'tanggal' => '2026-12-05', 'catatan' => 'Gaji Diubah E2E',
    ], $cookieA);
    $updated = findTransactionByNote($pdo, $userIdA, 'Gaji Diubah E2E');
    ok(
        str_contains($r['body'], 'Transaksi berhasil diperbarui.')
        && str_contains($r['body'], 'Rp 6.000.000,00')
        && $updated !== null && (int) $updated['category_id'] === $catExpenseA && $updated['tanggal'] === '2026-12-05'
        && !tagIsOpen(tagHtml($r['body'], 'dialog', 'transaction-dialog')),
        'C2 FR-12 ubah transaksi valid dan dialog tertutup setelah redirect'
    );

    // C3: update invalid mempertahankan data & old values.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'update', 'transaction_id' => (string) $incomeId,
        'category_id' => (string) $catExpenseA, 'jumlah' => '0', 'tanggal' => '2026-12-05', 'catatan' => 'Gaji Diubah E2E',
    ], $cookieA);
    $afterInvalid = findTransactionByNote($pdo, $userIdA, 'Gaji Diubah E2E');
    $invalidDialog = dialogHtml($r['body'], 'transaction-dialog');
    ok(
        str_contains($r['body'], 'Jumlah harus lebih besar dari 0.')
        && $afterInvalid !== null && abs((float) $afterInvalid['jumlah'] - 6000000.0) < 0.01
        && tagIsOpen(tagHtml($r['body'], 'dialog', 'transaction-dialog'))
        && str_contains($invalidDialog, 'Ubah Transaksi')
        && str_contains($invalidDialog, 'value="0"')
        && str_contains($invalidDialog, 'value="Gaji Diubah E2E"'),
        'C3 FR-12 negative: jumlah invalid ditolak, data tetap, dialog terbuka dengan nilai lama'
    );

    // C4: update transaksi milik user lain (BR-01).
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieB), 'action' => 'update', 'transaction_id' => (string) $incomeId,
        'category_id' => (string) $catB, 'jumlah' => '1', 'tanggal' => '2026-12-05', 'catatan' => 'Hacked E2E',
    ], $cookieB);
    $afterOther = findTransactionByNote($pdo, $userIdA, 'Gaji Diubah E2E');
    ok(
        str_contains($r['body'], 'Transaksi tidak ditemukan.')
        && $afterOther !== null
        && findTransactionByNote($pdo, $userIdA, 'Hacked E2E') === null,
        'C4 FR-12 negative: ubah transaksi milik user lain ditolak (BR-01)'
    );

    // C5: GET edit transaksi milik user lain.
    $r = req('GET', $base . $txPath . '?edit=' . $incomeId, [], $cookieB);
    ok(
        str_contains($r['url'], '/dashboard/transactions/index.php')
        && str_contains($r['body'], 'Transaksi tidak ditemukan.')
        && !str_contains($r['body'], 'Gaji Diubah E2E'),
        'C5 FR-12 negative: edit transaksi milik user lain ditolak (BR-01)'
    );

    // C6: CSRF invalid update.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => 'invalid', 'action' => 'update', 'transaction_id' => (string) $incomeId,
        'category_id' => (string) $catExpenseA, 'jumlah' => '1', 'tanggal' => '2026-12-05', 'catatan' => 'CSRF Update UI',
    ], $cookieA);
    $afterCsrf = findTransactionByNote($pdo, $userIdA, 'Gaji Diubah E2E');
    ok(
        str_contains($r['body'], 'Permintaan tidak valid')
        && $afterCsrf !== null && abs((float) $afterCsrf['jumlah'] - 6000000.0) < 0.01,
        'C6 FR-12 negative: CSRF invalid pada update ditolak'
    );

    // D1: markup aksi hapus & dialog konfirmasi.
    $r = req('GET', $base . $txPath, [], $cookieA);
    $deleteDialog = dialogHtml($r['body'], 'delete-dialog');
    ok(
        str_contains($r['body'], 'data-delete-trigger')
        && str_contains($r['body'], 'name="action" value="delete"')
        && str_contains($r['body'], 'name="transaction_id" value="' . $expenseId . '"')
        && str_contains($r['body'], 'data-transaction-label="Belanja Desember E2E (Rp 15.000,50)"')
        && str_contains($deleteDialog, 'Hapus Transaksi?')
        && str_contains($deleteDialog, 'Transaksi yang dipilih akan dihapus dan tidak dapat dikembalikan.')
        && str_contains($deleteDialog, 'btn b-des')
        && str_contains($deleteDialog, 'Batal')
        && str_contains($deleteDialog, 'data-confirm-delete')
        && !str_contains($deleteDialog, '<form'),
        'D1 FR-13 markup form hapus baris dan dialog konfirmasi Hapus Transaksi?'
    );

    // D3: CSRF invalid delete memakai transaksi tanpa catatan.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => 'invalid', 'action' => 'delete', 'transaction_id' => (string) $emptyNoteId,
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Permintaan tidak valid')
        && findTransactionByAmountDate($pdo, $userIdA, 75000.0, '2026-12-03') !== null
        && !str_contains($r['body'], 'SQLSTATE'),
        'D3 FR-13 negative: CSRF invalid ditolak, data tetap'
    );

    // D4: hapus transaksi milik user lain (BR-01).
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieB), 'action' => 'delete', 'transaction_id' => (string) $incomeId,
    ], $cookieB);
    ok(
        str_contains($r['body'], 'Transaksi tidak ditemukan.')
        && findTransactionByNote($pdo, $userIdA, 'Gaji Diubah E2E') !== null,
        'D4 FR-13 negative: hapus transaksi milik user lain ditolak (BR-01)'
    );

    // D5: hapus ID tidak ada.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'delete', 'transaction_id' => '999999999',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Transaksi tidak ditemukan.') && !str_contains($r['body'], 'SQLSTATE'),
        'D5 FR-13 negative: hapus ID tidak ada tanpa error SQL mentah'
    );

    // D2: hapus transaksi milik sendiri.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'delete', 'transaction_id' => (string) $expenseId,
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Transaksi berhasil dihapus.')
        && !str_contains($r['body'], 'Belanja Desember E2E')
        && findTransactionByNote($pdo, $userIdA, 'Belanja Desember E2E') === null
        && summaryValue($r['body'], 'transaction-summary-count') === '2',
        'D2 FR-13 hapus transaksi milik sendiri dan ringkasan berkurang'
    );

    // D6: label target ter-escape & fallback submit form langsung (tanpa JS).
    $htmlLabelNote = 'Belanja <b>tebal</b>';
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'jumlah' => '5000', 'tanggal' => '2026-12-06', 'catatan' => $htmlLabelNote,
    ], $cookieA);
    $htmlLabelTx = findTransactionByNote($pdo, $userIdA, $htmlLabelNote);
    $labelEscaped = 'Belanja &lt;b&gt;tebal&lt;/b&gt; (Rp 5.000,00)';
    ok(
        $htmlLabelTx !== null
        && str_contains($r['body'], 'data-transaction-label="' . $labelEscaped . '"')
        && !str_contains($r['body'], 'data-transaction-label="Belanja <b>tebal</b>'),
        'D6 FR-13 atribut label target dialog hapus ter-escape aman'
    );
    if ($htmlLabelTx !== null) {
        $r = req('POST', $base . $txPath, [
            'csrf_token' => csrf($r['body']), 'action' => 'delete', 'transaction_id' => (string) $htmlLabelTx['id'],
        ], $cookieA);
        ok(
            str_contains($r['body'], 'Transaksi berhasil dihapus.')
            && findTransactionByNote($pdo, $userIdA, $htmlLabelNote) === null
            && !str_contains($r['body'], 'Belanja &lt;b&gt;tebal&lt;/b&gt;'),
            'D6 FR-13 fallback submit form POST langsung (tanpa JS) tetap menghapus transaksi'
        );
    }
} catch (Throwable $e) {
    ok(false, 'Test berhenti karena error', $e->getMessage());
} finally {
    cleanup($pdo, $emails, $cookies);
}

exit($fail);
