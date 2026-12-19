<?php

/**
 * Menentukan tanggal awal dan akhir satu bulan kalender.
 *
 * @param int $month Bulan (1-12).
 * @param int $year Tahun empat digit.
 * @return array{0:string, 1:string} Tanggal awal dan akhir bulan (YYYY-MM-DD).
 */
function getAnalyticsMonthDateRange(int $month, int $year): array
{
    $startDate = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    $endDate = $startDate->modify('last day of this month');

    return [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')];
}

/**
 * Mengambil komposisi pengeluaran per kategori milik user pada satu bulan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param int $month Bulan (1-12).
 * @param int $year Tahun empat digit.
 * @return array<int, array{category_id:int, category_name:string, total:float, transaction_count:int}> Agregasi pengeluaran per kategori.
 */
function getExpenseCompositionByCategory(PDO $pdo, int $userId, int $month, int $year): array
{
    [$startDate, $endDate] = getAnalyticsMonthDateRange($month, $year);

    $stmt = $pdo->prepare(
        "SELECT
            c.id AS category_id,
            c.nama AS category_name,
            COALESCE(SUM(t.jumlah), 0) AS total,
            COUNT(t.id) AS transaction_count
         FROM transactions t
         INNER JOIN categories c
            ON c.id = t.category_id
           AND c.user_id = t.user_id
         WHERE t.user_id = :user_id
           AND c.tipe = 'pengeluaran'
           AND t.tanggal BETWEEN :start_date AND :end_date
         GROUP BY c.id, c.nama
         ORDER BY total DESC, c.nama ASC"
    );
    $stmt->execute([
        'user_id' => $userId,
        'start_date' => $startDate,
        'end_date' => $endDate,
    ]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'category_id' => (int) $row['category_id'],
            'category_name' => (string) $row['category_name'],
            'total' => (float) $row['total'],
            'transaction_count' => (int) $row['transaction_count'],
        ];
    }

    return $rows;
}

/**
 * Mengambil daftar transaksi pengeluaran terbesar milik user pada satu bulan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param int $month Bulan (1-12).
 * @param int $year Tahun empat digit.
 * @param int $limit Jumlah transaksi maksimal yang diambil.
 * @return array<int, array{id:int, category_name:string, amount:float, date:string, note:?string}> Transaksi pengeluaran terurut dari jumlah terbesar.
 */
function getTopExpenses(PDO $pdo, int $userId, int $month, int $year, int $limit = 5): array
{
    [$startDate, $endDate] = getAnalyticsMonthDateRange($month, $year);
    $limit = max(1, min($limit, 50));

    $stmt = $pdo->prepare(
        "SELECT
            t.id,
            c.nama AS category_name,
            t.jumlah AS amount,
            t.tanggal AS transaction_date,
            t.catatan AS note
         FROM transactions t
         INNER JOIN categories c
            ON c.id = t.category_id
           AND c.user_id = t.user_id
         WHERE t.user_id = :user_id
           AND c.tipe = 'pengeluaran'
           AND t.tanggal BETWEEN :start_date AND :end_date
         ORDER BY t.jumlah DESC, t.tanggal DESC, t.id DESC
         LIMIT :limit"
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':start_date', $startDate);
    $stmt->bindValue(':end_date', $endDate);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'category_name' => (string) $row['category_name'],
            'amount' => (float) $row['amount'],
            'date' => (string) $row['transaction_date'],
            'note' => $row['note'] !== null ? (string) $row['note'] : null,
        ];
    }

    return $rows;
}

/**
 * Mengambil total pengeluaran per kategori milik user pada satu bulan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param int $month Bulan (1-12).
 * @param int $year Tahun empat digit.
 * @return array<int, array{category_id:int, category_name:string, total:float}> Total pengeluaran per kategori.
 */
function getExpenseTotalsByCategory(PDO $pdo, int $userId, int $month, int $year): array
{
    $rows = [];
    foreach (getExpenseCompositionByCategory($pdo, $userId, $month, $year) as $row) {
        $rows[] = [
            'category_id' => $row['category_id'],
            'category_name' => $row['category_name'],
            'total' => $row['total'],
        ];
    }

    return $rows;
}
