<?php

/**
 * Mengambil daftar anggaran milik user pada satu periode beserta realisasi (FR-16).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param int $month Bulan periode (1-12).
 * @param int $year Tahun periode.
 * @return array<int, array> Daftar anggaran beserta batas, realisasi, sisa, dan is_over.
 */
function listBudgetsByPeriod(PDO $pdo, int $userId, int $month, int $year): array
{
    $stmt = $pdo->prepare(
        'SELECT b.id, b.user_id, b.category_id, b.bulan, b.tahun, b.batas,
                c.nama AS category_name,
                COALESCE(SUM(t.jumlah), 0) AS realisasi
           FROM budgets b
           JOIN categories c ON c.id = b.category_id
           LEFT JOIN transactions t
             ON t.category_id = b.category_id
            AND t.user_id = b.user_id
            AND MONTH(t.tanggal) = b.bulan
            AND YEAR(t.tanggal) = b.tahun
            AND c.tipe = \'pengeluaran\'
          WHERE b.user_id = :user_id AND b.bulan = :bulan AND b.tahun = :tahun
          GROUP BY b.id, b.user_id, b.category_id, b.bulan, b.tahun, b.batas, c.nama
          ORDER BY c.nama ASC'
    );
    $stmt->execute(['user_id' => $userId, 'bulan' => $month, 'tahun' => $year]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = normalizeBudgetRow($row);
    }

    return $rows;
}

/**
 * Mengambil satu anggaran milik user berdasarkan ID.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID anggaran.
 * @param int $userId ID user pemilik.
 * @return array|null Data anggaran atau null jika tidak ditemukan/bukan milik user.
 */
function findBudgetById(PDO $pdo, int $id, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT b.id, b.user_id, b.category_id, b.bulan, b.tahun, b.batas,
                c.nama AS category_name,
                COALESCE(SUM(t.jumlah), 0) AS realisasi
           FROM budgets b
           JOIN categories c ON c.id = b.category_id
           LEFT JOIN transactions t
             ON t.category_id = b.category_id
            AND t.user_id = b.user_id
            AND MONTH(t.tanggal) = b.bulan
            AND YEAR(t.tanggal) = b.tahun
            AND c.tipe = \'pengeluaran\'
          WHERE b.id = :id AND b.user_id = :user_id
          GROUP BY b.id, b.user_id, b.category_id, b.bulan, b.tahun, b.batas, c.nama
          LIMIT 1'
    );
    $stmt->execute(['id' => $id, 'user_id' => $userId]);
    $row = $stmt->fetch();

    return $row === false ? null : normalizeBudgetRow($row);
}

/**
 * Menormalkan baris anggaran dari database dan menghitung sisa/penanda melebihi anggaran (BR-10).
 *
 * @param array<string, mixed> $row Baris hasil query.
 * @return array{id:int, user_id:int, category_id:int, bulan:int, tahun:int, batas:float, category_name:string, realisasi:float, sisa:float, is_over:bool} Baris anggaran ternormalisasi.
 */
function normalizeBudgetRow(array $row): array
{
    $batas = (float) $row['batas'];
    $realisasi = (float) $row['realisasi'];

    return [
        'id' => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'category_id' => (int) $row['category_id'],
        'bulan' => (int) $row['bulan'],
        'tahun' => (int) $row['tahun'],
        'batas' => $batas,
        'category_name' => (string) $row['category_name'],
        'realisasi' => $realisasi,
        // Sisa boleh negatif saat melebihi anggaran; penanda over tetap ditampilkan terpisah.
        'sisa' => $batas - $realisasi,
        'is_over' => $realisasi > $batas,
    ];
}

/**
 * Mengambil anggaran milik user untuk kombinasi kategori dan periode.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param int $categoryId ID kategori.
 * @param int $month Bulan periode (1-12).
 * @param int $year Tahun periode.
 * @param int|null $excludeId ID anggaran yang dikecualikan (untuk pemeriksaan saat ubah).
 * @return array|null Data anggaran atau null jika belum ada pada kombinasi tersebut.
 */
function findBudgetByCategoryPeriod(PDO $pdo, int $userId, int $categoryId, int $month, int $year, ?int $excludeId = null): ?array
{
    $sql = 'SELECT id, user_id, category_id, bulan, tahun, batas
              FROM budgets
             WHERE user_id = :user_id AND category_id = :category_id AND bulan = :bulan AND tahun = :tahun';
    $params = ['user_id' => $userId, 'category_id' => $categoryId, 'bulan' => $month, 'tahun' => $year];
    if ($excludeId !== null) {
        $sql .= ' AND id <> :exclude_id';
        $params['exclude_id'] = $excludeId;
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();

    return $row === false ? null : normalizeBudgetRow($row + ['category_name' => '', 'realisasi' => 0]);
}

/**
 * Mengambil daftar kategori pengeluaran milik user untuk dropdown form.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @return array<int, array{id:int, user_id:int, nama:string, tipe:string}> Daftar kategori pengeluaran milik user.
 */
function listExpenseCategoriesByUser(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, nama, tipe FROM categories
          WHERE user_id = :user_id AND tipe = :tipe
          ORDER BY nama ASC'
    );
    $stmt->execute(['user_id' => $userId, 'tipe' => 'pengeluaran']);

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
 * Mengambil satu kategori pengeluaran milik user berdasarkan ID.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $categoryId ID kategori.
 * @param int $userId ID user pemilik.
 * @return array{id:int, user_id:int, nama:string, tipe:string}|null Data kategori atau null jika tidak ditemukan/bukan milik user/bukan pengeluaran.
 */
function findExpenseCategoryForUser(PDO $pdo, int $categoryId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, user_id, nama, tipe FROM categories
          WHERE id = :id AND user_id = :user_id AND tipe = :tipe
          LIMIT 1'
    );
    $stmt->execute(['id' => $categoryId, 'user_id' => $userId, 'tipe' => 'pengeluaran']);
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

/**
 * Menyimpan anggaran baru milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param int $categoryId ID kategori pengeluaran.
 * @param int $month Bulan periode (1-12).
 * @param int $year Tahun periode.
 * @param string $limit Batas anggaran.
 * @return int ID anggaran baru.
 */
function createBudget(PDO $pdo, int $userId, int $categoryId, int $month, int $year, string $limit): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO budgets (user_id, category_id, bulan, tahun, batas)
         VALUES (:user_id, :category_id, :bulan, :tahun, :batas)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'category_id' => $categoryId,
        'bulan' => $month,
        'tahun' => $year,
        'batas' => $limit,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Memperbarui anggaran milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID anggaran.
 * @param int $userId ID user pemilik.
 * @param int $categoryId ID kategori pengeluaran baru.
 * @param int $month Bulan periode baru (1-12).
 * @param int $year Tahun periode baru.
 * @param string $limit Batas anggaran baru.
 * @return bool True bila query berhasil dijalankan.
 */
function updateBudget(PDO $pdo, int $id, int $userId, int $categoryId, int $month, int $year, string $limit): bool
{
    $stmt = $pdo->prepare(
        'UPDATE budgets
            SET category_id = :category_id, bulan = :bulan, tahun = :tahun, batas = :batas
          WHERE id = :id AND user_id = :user_id'
    );
    $stmt->execute([
        'category_id' => $categoryId,
        'bulan' => $month,
        'tahun' => $year,
        'batas' => $limit,
        'id' => $id,
        'user_id' => $userId,
    ]);

    return true;
}

/**
 * Menghapus anggaran milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID anggaran.
 * @param int $userId ID user pemilik.
 * @return bool True bila ada baris yang terhapus.
 */
function deleteBudget(PDO $pdo, int $id, int $userId): bool
{
    $stmt = $pdo->prepare('DELETE FROM budgets WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $id, 'user_id' => $userId]);

    return $stmt->rowCount() > 0;
}
