<?php

/**
 * Membangun klausa WHERE filter transaksi bersama untuk query daftar dan agregat.
 *
 * @param int $userId ID user pemilik.
 * @param array{type:string, category_id:int, date_from:string, date_to:string, q:string} $filters Filter ternormalisasi.
 * @return array{where:string, params:array<string, mixed>} Klausa WHERE (tanpa kata WHERE) dan parameter bind.
 */
function buildTransactionWhere(int $userId, array $filters): array
{
    $where = ['t.user_id = :user_id'];
    $params = ['user_id' => $userId];

    if ($filters['type'] !== '') {
        $where[] = 'c.tipe = :type';
        $params['type'] = $filters['type'];
    }
    if ($filters['category_id'] > 0) {
        $where[] = 't.category_id = :category_id';
        $params['category_id'] = $filters['category_id'];
    }
    if ($filters['date_from'] !== '') {
        $where[] = 't.tanggal >= :date_from';
        $params['date_from'] = $filters['date_from'];
    }
    if ($filters['date_to'] !== '') {
        $where[] = 't.tanggal <= :date_to';
        $params['date_to'] = $filters['date_to'];
    }
    if ($filters['q'] !== '') {
        // Escape wildcard LIKE agar '%'/'_' dari user dicari sebagai teks literal.
        $pattern = '%' . addcslashes($filters['q'], '%_\\') . '%';
        $where[] = "(t.catatan LIKE :q ESCAPE '\\\\' OR c.nama LIKE :q_category ESCAPE '\\\\')";
        $params['q'] = $pattern;
        $params['q_category'] = $pattern;
    }

    return ['where' => implode(' AND ', $where), 'params' => $params];
}

/**
 * Mengambil daftar transaksi milik user sesuai filter opsional.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param array{type:string, category_id:int, date_from:string, date_to:string, q:string} $filters Filter ternormalisasi.
 * @param int|null $limit Batas baris; null berarti semua baris (dipakai ekspor).
 * @param int $offset Offset baris untuk pagination.
 * @return array<int, array{id:int, user_id:int, category_id:int, jumlah:float, tanggal:string, catatan:?string, category_name:string, category_type:string}> Daftar transaksi terbaru lebih dulu.
 */
function listTransactions(PDO $pdo, int $userId, array $filters, ?int $limit = null, int $offset = 0): array
{
    ['where' => $where, 'params' => $params] = buildTransactionWhere($userId, $filters);

    $sql = 'SELECT t.id, t.user_id, t.category_id, t.jumlah, t.tanggal, t.catatan,
                c.nama AS category_name, c.tipe AS category_type
           FROM transactions t
           JOIN categories c ON c.id = t.category_id
          WHERE ' . $where . '
          ORDER BY t.tanggal DESC, t.id DESC';
    if ($limit !== null) {
        $sql .= ' LIMIT :limit OFFSET :offset';
        $params['limit'] = $limit;
        $params['offset'] = $offset;
    }

    $stmt = $pdo->prepare($sql);
    foreach ($params as $name => $value) {
        $stmt->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = normalizeTransactionRow($row);
    }

    return $rows;
}

/**
 * Menghitung ringkasan seluruh transaksi milik user sesuai filter via query agregat.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param array{type:string, category_id:int, date_from:string, date_to:string, q:string} $filters Filter ternormalisasi.
 * @return array{count:int, total_income:float, total_expense:float} Jumlah transaksi sesuai filter dan total pemasukan/pengeluaran seluruhnya.
 */
function summarizeTransactionsForUser(PDO $pdo, int $userId, array $filters): array
{
    ['where' => $where, 'params' => $params] = buildTransactionWhere($userId, $filters);

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN c.tipe = 'pemasukan' THEN t.jumlah ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN c.tipe = 'pengeluaran' THEN t.jumlah ELSE 0 END), 0) AS total_expense
           FROM transactions t
           JOIN categories c ON c.id = t.category_id
          WHERE $where"
    );
    foreach ($params as $name => $value) {
        $stmt->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $row = $stmt->fetch();

    return [
        'count' => $row === false ? 0 : (int) $row['total'],
        'total_income' => $row === false ? 0.0 : (float) $row['total_income'],
        'total_expense' => $row === false ? 0.0 : (float) $row['total_expense'],
    ];
}

/**
 * Mengambil satu transaksi milik user berdasarkan ID.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID transaksi.
 * @param int $userId ID user pemilik.
 * @return array{id:int, user_id:int, category_id:int, jumlah:float, tanggal:string, catatan:?string, category_name:string, category_type:string}|null Data transaksi atau null jika tidak ditemukan/bukan milik user.
 */
function findTransactionById(PDO $pdo, int $id, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT t.id, t.user_id, t.category_id, t.jumlah, t.tanggal, t.catatan,
                c.nama AS category_name, c.tipe AS category_type
           FROM transactions t
           JOIN categories c ON c.id = t.category_id
          WHERE t.id = :id AND t.user_id = :user_id
          LIMIT 1'
    );
    $stmt->execute(['id' => $id, 'user_id' => $userId]);
    $row = $stmt->fetch();

    return $row === false ? null : normalizeTransactionRow($row);
}

/**
 * Menormalkan baris transaksi dari database.
 *
 * @param array<string, mixed> $row Baris hasil query.
 * @return array{id:int, user_id:int, category_id:int, jumlah:float, tanggal:string, catatan:?string, category_name:string, category_type:string} Baris transaksi ternormalisasi.
 */
function normalizeTransactionRow(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'category_id' => (int) $row['category_id'],
        'jumlah' => (float) $row['jumlah'],
        'tanggal' => (string) $row['tanggal'],
        'catatan' => $row['catatan'] !== null && $row['catatan'] !== '' ? (string) $row['catatan'] : null,
        'category_name' => (string) $row['category_name'],
        'category_type' => (string) $row['category_type'],
    ];
}

/**
 * Menyimpan transaksi baru milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param int $categoryId ID kategori.
 * @param string $amount Jumlah transaksi.
 * @param string $date Tanggal transaksi (Y-m-d).
 * @param string|null $note Catatan transaksi atau null.
 * @return int ID transaksi baru.
 */
function createTransaction(PDO $pdo, int $userId, int $categoryId, string $amount, string $date, ?string $note): int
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

    return (int) $pdo->lastInsertId();
}

/**
 * Memperbarui transaksi milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID transaksi.
 * @param int $userId ID user pemilik.
 * @param int $categoryId ID kategori baru.
 * @param string $amount Jumlah transaksi baru.
 * @param string $date Tanggal transaksi baru (Y-m-d).
 * @param string|null $note Catatan transaksi baru atau null.
 * @return bool True bila query berhasil dijalankan.
 */
function updateTransaction(PDO $pdo, int $id, int $userId, int $categoryId, string $amount, string $date, ?string $note): bool
{
    $stmt = $pdo->prepare(
        'UPDATE transactions
            SET category_id = :category_id, jumlah = :jumlah, tanggal = :tanggal, catatan = :catatan
          WHERE id = :id AND user_id = :user_id'
    );
    $stmt->execute([
        'category_id' => $categoryId,
        'jumlah' => $amount,
        'tanggal' => $date,
        'catatan' => $note,
        'id' => $id,
        'user_id' => $userId,
    ]);

    return true;
}

/**
 * Menghapus transaksi milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID transaksi.
 * @param int $userId ID user pemilik.
 * @return bool True bila ada baris yang terhapus.
 */
function deleteTransaction(PDO $pdo, int $id, int $userId): bool
{
    $stmt = $pdo->prepare('DELETE FROM transactions WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $id, 'user_id' => $userId]);

    return $stmt->rowCount() > 0;
}

/**
 * Mengambil daftar kategori milik user untuk dropdown form dan filter.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @return array<int, array{id:int, user_id:int, nama:string, tipe:string}> Daftar kategori milik user.
 */
function listCategoriesForUser(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, nama, tipe FROM categories
          WHERE user_id = :user_id
          ORDER BY tipe ASC, nama ASC'
    );
    $stmt->execute(['user_id' => $userId]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'nama' => (string) $row['nama'],
            'tipe' => (string) $row['tipe'],
        ];
    }

    return $rows;
}

/**
 * Mengambil satu kategori milik user berdasarkan ID.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $categoryId ID kategori.
 * @param int $userId ID user pemilik.
 * @return array{id:int, user_id:int, nama:string, tipe:string}|null Data kategori atau null jika tidak ditemukan/bukan milik user.
 */
function findCategoryForUser(PDO $pdo, int $categoryId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, nama, tipe FROM categories
          WHERE id = :id AND user_id = :user_id
          LIMIT 1'
    );
    $stmt->execute(['id' => $categoryId, 'user_id' => $userId]);
    $row = $stmt->fetch();

    if ($row === false) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'nama' => (string) $row['nama'],
        'tipe' => (string) $row['tipe'],
    ];
}
