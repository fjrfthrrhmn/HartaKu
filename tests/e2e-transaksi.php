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

function findTransactionByNote(PDO $pdo, int $userId, string $note): ?array
{
    $stmt = $pdo->prepare('SELECT id, category_id, jumlah, tanggal, catatan FROM transactions WHERE user_id = :user_id AND catatan = :catatan ORDER BY id DESC LIMIT 1');
    $stmt->execute(['user_id' => $userId, 'catatan' => $note]);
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
            // FK kategori RESTRICT: transaksi wajib dihapus sebelum kategori ikut CASCADE dari user.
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
    $emailA = "e2e-tx-a-$suffix@example.com";
    $emailB = "e2e-tx-b-$suffix@example.com";
    $emails = [$emailA, $emailB];
    $password = 'password123';

    $anonCookie = tempnam(sys_get_temp_dir(), 'hktx');
    $cookieA = tempnam(sys_get_temp_dir(), 'hktx');
    $cookieB = tempnam(sys_get_temp_dir(), 'hktx');
    $cookies = [$anonCookie, $cookieA, $cookieB];

    // FR-10 negative: tanpa login diarahkan ke login.
    $r = req('GET', $base . $txPath, [], $anonCookie);
    ok(str_contains($r['url'], '/auth/login/index.php'), 'FR-10 tanpa login diarahkan ke halaman login', $r['url']);

    ok(registerAndLogin($base, $emailA, 'E2E Transaksi A', $password, $cookieA), 'Persiapan registrasi dan login user A', $emailA);
    ok(registerAndLogin($base, $emailB, 'E2E Transaksi B', $password, $cookieB), 'Persiapan registrasi dan login user B', $emailB);
    $userIdA = findUserId($pdo, $emailA);
    $userIdB = findUserId($pdo, $emailB);

    // Setup kategori langsung via DB: domain kategori belum punya halaman.
    $catIncomeA = createCategory($pdo, $userIdA, 'GajiTransaksiE2E', 'pemasukan');
    $catExpenseA = createCategory($pdo, $userIdA, 'MakanTransaksiE2E', 'pengeluaran');
    $catB = createCategory($pdo, $userIdB, 'KategoriBE2E', 'pengeluaran');

    $r = req('GET', $base . '/src/app/dashboard/index.php', [], $cookieA);
    ok(str_contains($r['body'], '/src/app/dashboard/transactions/index.php'), 'Navigasi dasbor memuat tautan Transaksi');

    $r = req('GET', $base . $txPath, [], $cookieA);
    ok($r['status'] === 200 && str_contains($r['body'], 'Belum ada transaksi.'), 'FR-10 edge daftar kosong', "status={$r['status']}");

    // FR-11 positive: pemasukan, pengeluaran desimal, dan tanpa catatan.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catIncomeA, 'jumlah' => '5000000', 'tanggal' => '2026-12-01', 'catatan' => 'Gaji Desember E2E',
    ], $cookieA);
    ok(str_contains($r['body'], 'Transaksi berhasil ditambahkan.'), 'FR-11 tambah pemasukan valid', $r['err'] ?: $r['url']);
    ok(
        str_contains($r['body'], 'Gaji Desember E2E') && str_contains($r['body'], 'Rp 5.000.000,00')
        && str_contains($r['body'], 'pemasukan') && str_contains($r['body'], '2026-12-01'),
        'FR-10 transaksi baru tampil dengan tipe, jumlah, tanggal'
    );
    $incomeTx = findTransactionByNote($pdo, $userIdA, 'Gaji Desember E2E');
    ok($incomeTx !== null, 'FR-11 transaksi pemasukan tersimpan di database');
    if ($incomeTx === null) {
        throw new RuntimeException('Transaksi pemasukan user A tidak ditemukan.');
    }
    $incomeId = (int) $incomeTx['id'];

    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'jumlah' => '15000.50', 'tanggal' => '2026-12-02', 'catatan' => 'Belanja Desember E2E',
    ], $cookieA);
    ok(str_contains($r['body'], 'Transaksi berhasil ditambahkan.') && str_contains($r['body'], 'Rp 15.000,50'), 'FR-11 tambah pengeluaran desimal valid');
    $expenseTx = findTransactionByNote($pdo, $userIdA, 'Belanja Desember E2E');
    ok($expenseTx !== null, 'FR-11 transaksi pengeluaran tersimpan di database');

    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        'category_id' => (string) $catExpenseA, 'jumlah' => '75000', 'tanggal' => '2026-12-03', 'catatan' => '',
    ], $cookieA);
    ok(str_contains($r['body'], 'Transaksi berhasil ditambahkan.'), 'FR-11 tambah transaksi tanpa catatan');

    // FR-11 negative.
    $negatives = [
        ['jumlah nol', ['category_id' => (string) $catIncomeA, 'jumlah' => '0', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Nol E2E'], 'Jumlah harus lebih besar dari 0.'],
        ['jumlah negatif', ['category_id' => (string) $catIncomeA, 'jumlah' => '-1000', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Minus E2E'], 'Jumlah harus lebih besar dari 0.'],
        ['jumlah 3 desimal', ['category_id' => (string) $catIncomeA, 'jumlah' => '10.005', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Desimal E2E'], 'Jumlah maksimal 2 angka desimal.'],
        ['tanggal invalid', ['category_id' => (string) $catIncomeA, 'jumlah' => '1000', 'tanggal' => '2026-02-30', 'catatan' => 'Negatif Tanggal E2E'], 'Tanggal tidak valid.'],
        ['tanggal kosong', ['category_id' => (string) $catIncomeA, 'jumlah' => '1000', 'tanggal' => '', 'catatan' => 'Negatif Tanggal Kosong E2E'], 'Tanggal wajib diisi.'],
        ['kategori kosong', ['category_id' => '', 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Kategori E2E'], 'Kategori wajib dipilih.'],
        ['kategori milik user lain', ['category_id' => (string) $catB, 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Kategori Lain E2E'], 'Kategori tidak ditemukan.'],
        ['kategori tidak ada', ['category_id' => '999999999', 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => 'Negatif Kategori Hilang E2E'], 'Kategori tidak ditemukan.'],
        ['catatan terlalu panjang', ['category_id' => (string) $catIncomeA, 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => str_repeat('a', 256)], 'Catatan maksimal 255 karakter.'],
    ];
    foreach ($negatives as [$label, $data, $message]) {
        $r = req('POST', $base . $txPath, [
            'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'create',
        ] + $data, $cookieA);
        ok(
            str_contains($r['body'], $message) && findTransactionByNote($pdo, $userIdA, $data['catatan']) === null,
            "FR-11 negative: $label ditolak dan tidak tersimpan"
        );
    }
    $r = req('POST', $base . $txPath, [
        'csrf_token' => 'invalid', 'action' => 'create',
        'category_id' => (string) $catIncomeA, 'jumlah' => '1000', 'tanggal' => '2026-12-04', 'catatan' => 'CSRF E2E',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Permintaan tidak valid') && findTransactionByNote($pdo, $userIdA, 'CSRF E2E') === null,
        'FR-11 negative: CSRF invalid ditolak dan tidak tersimpan'
    );

    // FR-14 filter: tipe, kategori, rentang tanggal, kombinasi, tanpa hasil, invalid.
    $r = req('GET', $base . $txPath . '?type=pemasukan', [], $cookieA);
    ok(str_contains($r['body'], 'Gaji Desember E2E') && !str_contains($r['body'], 'Belanja Desember E2E'), 'FR-14 filter tipe pemasukan');
    $r = req('GET', $base . $txPath . '?type=pengeluaran', [], $cookieA);
    ok(str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E'), 'FR-14 filter tipe pengeluaran');
    $r = req('GET', $base . $txPath . '?category_id=' . $catExpenseA, [], $cookieA);
    ok(str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E'), 'FR-14 filter kategori');
    $r = req('GET', $base . $txPath . '?date_from=2026-12-01&date_to=2026-12-01', [], $cookieA);
    ok(str_contains($r['body'], 'Gaji Desember E2E') && !str_contains($r['body'], 'Belanja Desember E2E'), 'FR-14 filter rentang tanggal inklusif');
    $r = req('GET', $base . $txPath . '?date_from=2026-12-02', [], $cookieA);
    ok(str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E'), 'FR-14 filter date_from saja');
    $r = req('GET', $base . $txPath . '?type=pengeluaran&category_id=' . $catExpenseA . '&date_from=2026-12-02&date_to=2026-12-02', [], $cookieA);
    ok(str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E'), 'FR-14 filter kombinasi');
    $r = req('GET', $base . $txPath . '?type=invalid', [], $cookieA);
    ok(str_contains($r['body'], 'Tipe transaksi tidak valid.') && !str_contains($r['body'], 'SQLSTATE'), 'FR-14 negative: tipe invalid tanpa error SQL');
    $r = req('GET', $base . $txPath . '?date_from=2026-02-30', [], $cookieA);
    ok(str_contains($r['body'], 'Tanggal mulai tidak valid.') && !str_contains($r['body'], 'SQLSTATE'), 'FR-14 negative: tanggal filter invalid tanpa error SQL');
    $r = req('GET', $base . $txPath . '?date_from=2026-12-10&date_to=2026-12-01', [], $cookieA);
    ok(str_contains($r['body'], 'Tanggal mulai harus sebelum atau sama dengan tanggal akhir.') && !str_contains($r['body'], 'SQLSTATE'), 'FR-14 negative: rentang tanggal terbalik ditolak');
    $r = req('GET', $base . $txPath . '?q=tidakada12345', [], $cookieA);
    ok(str_contains($r['body'], 'Belum ada transaksi.') && !str_contains($r['body'], 'Gaji Desember E2E'), 'FR-14 edge: filter tanpa hasil menampilkan pesan kosong');

    // FR-15 pencarian: catatan, nama kategori, wildcard literal, kata kunci kosong/panjang.
    $r = req('GET', $base . $txPath . '?q=' . urlencode('Belanja'), [], $cookieA);
    ok(str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E'), 'FR-15 cari kata kunci pada catatan');
    $r = req('GET', $base . $txPath . '?q=' . urlencode('MakanTransaksiE2E'), [], $cookieA);
    ok(str_contains($r['body'], 'Belanja Desember E2E') && !str_contains($r['body'], 'Gaji Desember E2E'), 'FR-15 cari kata kunci pada nama kategori');
    $r = req('GET', $base . $txPath . '?q=' . urlencode('%'), [], $cookieA);
    ok(str_contains($r['body'], 'Belum ada transaksi.') && !str_contains($r['body'], 'Gaji Desember E2E'), 'FR-15 edge: karakter % dicari literal, bukan wildcard');
    $r = req('GET', $base . $txPath . '?q=', [], $cookieA);
    ok(str_contains($r['body'], 'Gaji Desember E2E') && str_contains($r['body'], 'Belanja Desember E2E'), 'FR-15 edge: kata kunci kosong tidak memfilter');
    $r = req('GET', $base . $txPath . '?q=' . str_repeat('a', 101), [], $cookieA);
    ok(str_contains($r['body'], 'Kata kunci maksimal 100 karakter.') && !str_contains($r['body'], 'SQLSTATE'), 'FR-15 negative: kata kunci terlalu panjang ditolak tanpa error SQL');

    // FR-12 ubah: prefill, valid, invalid, milik user lain.
    $r = req('GET', $base . $txPath . '?edit=' . $incomeId, [], $cookieA);
    ok(
        str_contains($r['body'], 'Ubah Transaksi') && str_contains($r['body'], 'value="Gaji Desember E2E"')
        && str_contains($r['body'], 'value="5000000"') && str_contains($r['body'], '2026-12-01')
        && str_contains($r['body'], 'name="transaction_id" value="' . $incomeId . '"'),
        'FR-12 mode ubah terisi data tersimpan (prefill)'
    );

    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'update', 'transaction_id' => (string) $incomeId,
        'category_id' => (string) $catExpenseA, 'jumlah' => '6000000', 'tanggal' => '2026-12-05', 'catatan' => 'Gaji Diubah E2E',
    ], $cookieA);
    $updated = findTransactionByNote($pdo, $userIdA, 'Gaji Diubah E2E');
    ok(
        str_contains($r['body'], 'Transaksi berhasil diperbarui.') && str_contains($r['body'], 'Rp 6.000.000,00')
        && $updated !== null && (int) $updated['category_id'] === $catExpenseA && $updated['tanggal'] === '2026-12-05',
        'FR-12 ubah transaksi valid'
    );

    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'update', 'transaction_id' => (string) $incomeId,
        'category_id' => (string) $catExpenseA, 'jumlah' => '0', 'tanggal' => '2026-12-05', 'catatan' => 'Gaji Diubah E2E',
    ], $cookieA);
    $afterInvalid = findTransactionByNote($pdo, $userIdA, 'Gaji Diubah E2E');
    ok(
        str_contains($r['body'], 'Jumlah harus lebih besar dari 0.') && $afterInvalid !== null && abs((float) $afterInvalid['jumlah'] - 6000000.0) < 0.01,
        'FR-12 negative: jumlah invalid ditolak, data tetap'
    );

    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieB), 'action' => 'update', 'transaction_id' => (string) $incomeId,
        'category_id' => (string) $catB, 'jumlah' => '1', 'tanggal' => '2026-12-05', 'catatan' => 'Hacked E2E',
    ], $cookieB);
    $afterOther = findTransactionByNote($pdo, $userIdA, 'Gaji Diubah E2E');
    ok(
        str_contains($r['body'], 'Transaksi tidak ditemukan.') && $afterOther !== null
        && findTransactionByNote($pdo, $userIdA, 'Hacked E2E') === null,
        'FR-12 negative: ubah transaksi milik user lain ditolak (BR-01)'
    );

    $r = req('GET', $base . $txPath . '?edit=' . $incomeId, [], $cookieB);
    ok(
        str_contains($r['url'], '/dashboard/transactions/index.php') && str_contains($r['body'], 'Transaksi tidak ditemukan.')
        && !str_contains($r['body'], 'Gaji Diubah E2E'),
        'FR-12 negative: edit transaksi milik user lain ditolak (BR-01)',
        $r['url']
    );

    // Isolasi user: transaksi B tidak tampil untuk A.
    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieB), 'action' => 'create',
        'category_id' => (string) $catB, 'jumlah' => '123000', 'tanggal' => '2026-12-06', 'catatan' => 'Transaksi Milik B E2E',
    ], $cookieB);
    ok(str_contains($r['body'], 'Transaksi berhasil ditambahkan.'), 'Persiapan transaksi milik user B');
    $r = req('GET', $base . $txPath, [], $cookieA);
    ok(!str_contains($r['body'], 'Transaksi Milik B E2E') && !str_contains($r['body'], 'KategoriBE2E'), 'BR-01: daftar A tidak memuat transaksi/kategori B');

    // FR-13 hapus: CSRF invalid, milik user lain, ID tidak ada, valid.
    if ($expenseTx !== null) {
        $expenseId = (int) $expenseTx['id'];
        $r = req('POST', $base . $txPath, [
            'csrf_token' => 'invalid', 'action' => 'delete', 'transaction_id' => (string) $expenseId,
        ], $cookieA);
        ok(
            str_contains($r['body'], 'Permintaan tidak valid') && findTransactionByNote($pdo, $userIdA, 'Belanja Desember E2E') !== null,
            'FR-13 negative: CSRF invalid ditolak, data tetap'
        );

        $r = req('POST', $base . $txPath, [
            'csrf_token' => freshToken($base, $txPath, $cookieB), 'action' => 'delete', 'transaction_id' => (string) $expenseId,
        ], $cookieB);
        ok(
            str_contains($r['body'], 'Transaksi tidak ditemukan.') && findTransactionByNote($pdo, $userIdA, 'Belanja Desember E2E') !== null,
            'FR-13 negative: hapus transaksi milik user lain ditolak (BR-01)'
        );
    }

    $r = req('POST', $base . $txPath, [
        'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'delete', 'transaction_id' => '999999999',
    ], $cookieA);
    ok(
        str_contains($r['body'], 'Transaksi tidak ditemukan.') && !str_contains($r['body'], 'SQLSTATE'),
        'FR-13 negative: hapus ID tidak ada tanpa error SQL mentah'
    );

    if ($expenseTx !== null) {
        $r = req('POST', $base . $txPath, [
            'csrf_token' => freshToken($base, $txPath, $cookieA), 'action' => 'delete', 'transaction_id' => (string) $expenseId,
        ], $cookieA);
        ok(
            str_contains($r['body'], 'Transaksi berhasil dihapus.') && !str_contains($r['body'], 'Belanja Desember E2E')
            && findTransactionByNote($pdo, $userIdA, 'Belanja Desember E2E') === null,
            'FR-13 hapus transaksi milik sendiri'
        );
    }

    // FR-10 pagination: user khusus dengan 12 pengeluaran langsung via DB agar total pasti 12.
    $emailC = "e2e-tx-page-$suffix@example.com";
    $cookieC = tempnam(sys_get_temp_dir(), 'hktx');
    $emails[] = $emailC;
    $cookies[] = $cookieC;
    ok(registerAndLogin($base, $emailC, 'E2E Pagination C', $password, $cookieC), 'Persiapan registrasi dan login user pagination', $emailC);
    $userIdC = findUserId($pdo, $emailC);
    $catExpenseC = createCategory($pdo, $userIdC, 'MakanPaginationE2E', 'pengeluaran');
    $insertTx = $pdo->prepare('INSERT INTO transactions (user_id, category_id, jumlah, tanggal, catatan) VALUES (:user_id, :category_id, :jumlah, :tanggal, :catatan)');
    for ($i = 1; $i <= 12; $i++) {
        $insertTx->execute([
            'user_id' => $userIdC,
            'category_id' => $catExpenseC,
            'jumlah' => (string) ($i * 1000),
            'tanggal' => '2026-12-01',
            'catatan' => sprintf('PaginationE2E %02d', $i),
        ]);
    }

    $r = req('GET', $base . $txPath, [], $cookieC);
    ok(
        $r['status'] === 200 && substr_count($r['body'], 'data-transaction-id=') === 10
        && str_contains($r['body'], 'Menampilkan 1–10 dari 12'),
        'FR-10 pagination halaman 1 tampil 10 baris dan rentang 1–10 dari 12'
    );
    ok(
        str_contains($r['body'], '>12</b>') && str_contains($r['body'], 'Rp 78.000,00'),
        'FR-10 pagination ringkasan = seluruh 12 transaksi (count 12, total Rp 78.000,00)'
    );
    ok(
        str_contains($r['body'], 'aria-label="Navigasi halaman transaksi"')
        && str_contains($r['body'], 'aria-current="page"') && str_contains($r['body'], 'page=2'),
        'FR-10 pagination halaman 1 punya navigasi, halaman aktif, dan tautan halaman 2'
    );

    $r = req('GET', $base . $txPath . '?page=2', [], $cookieC);
    ok(
        $r['status'] === 200 && substr_count($r['body'], 'data-transaction-id=') === 2
        && str_contains($r['body'], 'Menampilkan 11–12 dari 12'),
        'FR-10 pagination halaman 2 tampil 2 baris dan rentang 11–12 dari 12'
    );

    $r = req('GET', $base . $txPath . '?type=pengeluaran&q=PaginationE2E', [], $cookieC);
    ok(
        $r['status'] === 200 && substr_count($r['body'], 'data-transaction-id=') === 10
        && str_contains($r['body'], 'Menampilkan 1–10 dari 12')
        && str_contains($r['body'], 'type=pengeluaran') && str_contains($r['body'], 'q=PaginationE2E')
        && str_contains($r['body'], 'page=2'),
        'FR-14/FR-15 pagination mempertahankan filter type+q pada tautan halaman'
    );

    foreach ([['0', 10, 'Menampilkan 1–10 dari 12'], ['abc', 10, 'Menampilkan 1–10 dari 12'], ['999', 2, 'Menampilkan 11–12 dari 12']] as [$rawPage, $expectedRows, $expectedRange]) {
        $r = req('GET', $base . $txPath . '?page=' . $rawPage, [], $cookieC);
        ok(
            $r['status'] === 200 && substr_count($r['body'], 'data-transaction-id=') === $expectedRows
            && str_contains($r['body'], $expectedRange) && !str_contains($r['body'], 'SQLSTATE'),
            "FR-10 pagination page=$rawPage aman dan di-clamp ke halaman valid"
        );
    }
} catch (Throwable $e) {
    ok(false, 'Test berhenti karena error', $e->getMessage());
} finally {
    cleanup($pdo, $emails, $cookies);
}

exit($fail);
