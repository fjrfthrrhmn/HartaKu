<?php

/**
 * Mengambil daftar kategori milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @return array<int, array{id:int, user_id:int, nama:string, tipe:string}> Daftar kategori milik user.
 */
function listCategoriesByUser(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, nama, tipe FROM categories
          WHERE user_id = :user_id
          ORDER BY tipe ASC, nama ASC'
    );
    $stmt->execute(['user_id' => $userId]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = normalizeCategoryRow($row);
    }

    return $rows;
}

/**
 * Mengambil daftar kategori milik user beserta jumlah pemakaannya dan total transaksi bulan berjalan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param int $month Bulan (1-12) untuk total transaksi.
 * @param int $year Tahun untuk total transaksi.
 * @return array<int, array{id:int, user_id:int, nama:string, tipe:string, transaction_count:int, budget_count:int, total_bulan:float}> Daftar kategori beserta pemakaian.
 */
function listCategoriesWithUsage(PDO $pdo, int $userId, int $month, int $year): array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.user_id, c.nama, c.tipe,
                (SELECT COUNT(*) FROM transactions t
                  WHERE t.category_id = c.id AND t.user_id = c.user_id) AS transaction_count,
                (SELECT COALESCE(SUM(t2.jumlah), 0) FROM transactions t2
                  WHERE t2.category_id = c.id AND t2.user_id = c.user_id
                    AND MONTH(t2.tanggal) = :month AND YEAR(t2.tanggal) = :year) AS total_bulan,
                (SELECT COUNT(*) FROM budgets b
                  WHERE b.category_id = c.id AND b.user_id = c.user_id) AS budget_count
           FROM categories c
          WHERE c.user_id = :user_id
          ORDER BY c.tipe ASC, c.nama ASC'
    );
    $stmt->execute(['user_id' => $userId, 'month' => $month, 'year' => $year]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = normalizeCategoryRow($row) + [
            'transaction_count' => (int) $row['transaction_count'],
            'budget_count' => (int) $row['budget_count'],
            'total_bulan' => (float) $row['total_bulan'],
        ];
    }

    return $rows;
}

/**
 * Mengambil satu kategori milik user berdasarkan ID.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID kategori.
 * @param int $userId ID user pemilik.
 * @return array{id:int, user_id:int, nama:string, tipe:string}|null Data kategori atau null jika tidak ditemukan/bukan milik user.
 */
function findCategoryById(PDO $pdo, int $id, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, nama, tipe FROM categories
          WHERE id = :id AND user_id = :user_id
          LIMIT 1'
    );
    $stmt->execute(['id' => $id, 'user_id' => $userId]);
    $row = $stmt->fetch();

    return $row === false ? null : normalizeCategoryRow($row);
}

/**
 * Mencari kategori berdasarkan nama milik user, kecuali ID tertentu.
 *
 * @param PDO $pdo Koneksi database.
 * @param string $name Nama kategori.
 * @param int $userId ID user pemilik.
 * @param int|null $excludeId ID kategori yang dikecualikan saat ubah.
 * @return array{id:int, user_id:int, nama:string, tipe:string}|null Data kategori jika nama sudah dipakai.
 */
function findCategoryByName(PDO $pdo, string $name, int $userId, ?int $excludeId = null): ?array
{
    $sql = 'SELECT id, user_id, nama, tipe FROM categories
             WHERE user_id = :user_id AND nama = :nama';
    $params = ['user_id' => $userId, 'nama' => $name];
    if ($excludeId !== null) {
        $sql .= ' AND id <> :exclude_id';
        $params['exclude_id'] = $excludeId;
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();

    return $row === false ? null : normalizeCategoryRow($row);
}

/**
 * Menyimpan kategori baru milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param string $name Nama kategori.
 * @param string $type Tipe kategori.
 * @return int ID kategori baru.
 */
function createCategory(PDO $pdo, int $userId, string $name, string $type): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO categories (user_id, nama, tipe) VALUES (:user_id, :nama, :tipe)'
    );
    $stmt->execute(['user_id' => $userId, 'nama' => $name, 'tipe' => $type]);

    return (int) $pdo->lastInsertId();
}

/**
 * Memperbarui kategori milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID kategori.
 * @param int $userId ID user pemilik.
 * @param string $name Nama kategori baru.
 * @param string $type Tipe kategori baru.
 * @return bool True bila ada baris yang diperbarui.
 */
function updateCategory(PDO $pdo, int $id, int $userId, string $name, string $type): bool
{
    $stmt = $pdo->prepare(
        'UPDATE categories SET nama = :nama, tipe = :tipe
          WHERE id = :id AND user_id = :user_id'
    );
    $stmt->execute(['nama' => $name, 'tipe' => $type, 'id' => $id, 'user_id' => $userId]);

    return $stmt->rowCount() > 0;
}

/**
 * Menghitung pemakaian kategori pada transaksi dan anggaran milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $categoryId ID kategori.
 * @param int $userId ID user pemilik.
 * @return array{transactions:int,budgets:int} Jumlah baris transaksi dan anggaran yang memakai kategori.
 */
function countCategoryUsage(PDO $pdo, int $categoryId, int $userId): array
{
    $tx = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE category_id = :category_id AND user_id = :user_id');
    $tx->execute(['category_id' => $categoryId, 'user_id' => $userId]);

    $budget = $pdo->prepare('SELECT COUNT(*) FROM budgets WHERE category_id = :category_id AND user_id = :user_id');
    $budget->execute(['category_id' => $categoryId, 'user_id' => $userId]);

    return [
        'transactions' => (int) $tx->fetchColumn(),
        'budgets' => (int) $budget->fetchColumn(),
    ];
}

/**
 * Menghapus kategori milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID kategori.
 * @param int $userId ID user pemilik.
 * @return bool True bila ada baris yang terhapus.
 */
function deleteCategory(PDO $pdo, int $id, int $userId): bool
{
    $stmt = $pdo->prepare('DELETE FROM categories WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $id, 'user_id' => $userId]);

    return $stmt->rowCount() > 0;
}

/**
 * Menormalkan baris kategori dari database.
 *
 * @param array<string, mixed> $row Baris hasil query.
 * @return array{id:int, user_id:int, nama:string, tipe:string} Baris kategori ternormalisasi.
 */
function normalizeCategoryRow(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'nama' => (string) $row['nama'],
        'tipe' => (string) $row['tipe'],
    ];
}