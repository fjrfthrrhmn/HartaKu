<?php

/**
 * Mengambil total pemasukan dan pengeluaran user pada satu bulan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param int $month Bulan (1-12).
 * @param int $year Tahun empat digit.
 * @return array{income: float, expense: float} Total pemasukan dan pengeluaran.
 */
function getMonthlySummary(PDO $pdo, int $userId, int $month, int $year): array
{
    $startDate = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    $endDate = $startDate->modify('last day of this month');

    $stmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN c.tipe = 'pemasukan' THEN t.jumlah ELSE 0 END), 0) AS income,
            COALESCE(SUM(CASE WHEN c.tipe = 'pengeluaran' THEN t.jumlah ELSE 0 END), 0) AS expense
         FROM transactions t
         INNER JOIN categories c
            ON c.id = t.category_id
           AND c.user_id = t.user_id
         WHERE t.user_id = :user_id
           AND t.tanggal BETWEEN :start_date AND :end_date"
    );
    $stmt->execute([
        'user_id' => $userId,
        'start_date' => $startDate->format('Y-m-d'),
        'end_date' => $endDate->format('Y-m-d'),
    ]);

    $row = $stmt->fetch();

    return [
        'income' => (float) ($row['income'] ?? 0),
        'expense' => (float) ($row['expense'] ?? 0),
    ];
}

/**
 * Mengambil total pemasukan dan pengeluaran user per bulan pada rentang tanggal.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param string $startDate Tanggal awal rentang (YYYY-MM-DD).
 * @param string $endDate Tanggal akhir rentang (YYYY-MM-DD).
 * @return array<int, array{period: string, income: float, expense: float}> Agregasi bulanan urut kronologis.
 */
function getCashflowTrend(PDO $pdo, int $userId, string $startDate, string $endDate): array
{
    $stmt = $pdo->prepare(
        "SELECT
            DATE_FORMAT(t.tanggal, '%Y-%m') AS period,
            COALESCE(SUM(CASE WHEN c.tipe = 'pemasukan' THEN t.jumlah ELSE 0 END), 0) AS income,
            COALESCE(SUM(CASE WHEN c.tipe = 'pengeluaran' THEN t.jumlah ELSE 0 END), 0) AS expense
         FROM transactions t
         INNER JOIN categories c
            ON c.id = t.category_id
           AND c.user_id = t.user_id
         WHERE t.user_id = :user_id
           AND t.tanggal BETWEEN :start_date AND :end_date
         GROUP BY DATE_FORMAT(t.tanggal, '%Y-%m')
         ORDER BY period ASC"
    );
    $stmt->execute([
        'user_id' => $userId,
        'start_date' => $startDate,
        'end_date' => $endDate,
    ]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'period' => (string) $row['period'],
            'income' => (float) $row['income'],
            'expense' => (float) $row['expense'],
        ];
    }

    return $rows;
}


/**
 * Mengambil total setoran tabungan user pada satu bulan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param int $month Bulan (1-12).
 * @param int $year Tahun empat digit.
 * @return float Total setoran tabungan pada bulan tersebut.
 */
function getMonthlySavingsTotal(PDO $pdo, int $userId, int $month, int $year): float
{
    $startDate = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    $endDate = $startDate->modify('last day of this month');

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(gs.jumlah), 0)
           FROM goal_savings gs
           INNER JOIN goals g ON g.id = gs.goal_id
          WHERE g.user_id = :user_id
            AND gs.tanggal BETWEEN :start_date AND :end_date'
    );
    $stmt->execute([
        'user_id' => $userId,
        'start_date' => $startDate->format('Y-m-d'),
        'end_date' => $endDate->format('Y-m-d'),
    ]);

    return (float) $stmt->fetchColumn();
}