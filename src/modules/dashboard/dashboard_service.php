<?php

require_once __DIR__ . '/dashboard_repository.php';

/**
 * Menghitung ringkasan keuangan user untuk bulan berjalan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param DateTimeImmutable|null $now Waktu acuan; waktu server dipakai bila null.
 * @return array{period: string, income: float, expense: float, net_cash_flow: float} Ringkasan bulan berjalan.
 */
function getDashboardSummary(PDO $pdo, int $userId, ?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable();
    $totals = getMonthlySummary($pdo, $userId, (int) $now->format('n'), (int) $now->format('Y'));

    return [
        'period' => $now->format('Y-m'),
        'income' => $totals['income'],
        'expense' => $totals['expense'],
        'net_cash_flow' => $totals['income'] - $totals['expense'],
    ];
}

/**
 * Menghitung persentase sisa pemasukan setelah dikurangi pengeluaran.
 *
 * @param float $income Total pemasukan.
 * @param float $expense Total pengeluaran.
 * @return float Persentase sisa pemasukan.
 */
function calculateRemainingIncomeRatio(float $income, float $expense): float
{
    // BR-09: saat belum ada pemasukan, rasio ditampilkan 0% agar tidak terjadi pembagian nol.
    if ($income <= 0.0) {
        return 0.0;
    }

    return (($income - $expense) / $income) * 100;
}

/**
 * Membangun tren arus kas enam bulan kalender terakhir termasuk bulan berjalan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param DateTimeImmutable|null $now Waktu acuan; waktu server dipakai bila null.
 * @return array<int, array{period: string, income: float, expense: float, net_cash_flow: float}> Tren bulanan berurutan.
 */
function getDashboardTrend(PDO $pdo, int $userId, ?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable();
    $currentMonth = $now->modify('first day of this month');
    $startMonth = $currentMonth->modify('-5 months');
    $endDate = $currentMonth->modify('last day of this month')->format('Y-m-d');

    $aggregates = getCashflowTrend($pdo, $userId, $startMonth->format('Y-m-d'), $endDate);
    $byPeriod = [];
    foreach ($aggregates as $aggregate) {
        $byPeriod[$aggregate['period']] = $aggregate;
    }

    $trend = [];
    for ($offset = 0; $offset < 6; $offset++) {
        $month = $startMonth->modify("+{$offset} months");
        $period = $month->format('Y-m');
        $income = $byPeriod[$period]['income'] ?? 0.0;
        $expense = $byPeriod[$period]['expense'] ?? 0.0;

        $trend[] = [
            'period' => $period,
            'income' => $income,
            'expense' => $expense,
            'net_cash_flow' => $income - $expense,
        ];
    }

    return $trend;
}


/**
 * Menghitung persentase perubahan nilai bulan ini terhadap bulan lalu.
 *
 * @param float $current Nilai bulan ini.
 * @param float $previous Nilai bulan lalu.
 * @return float|null Persentase perubahan, atau null jika nilai bulan lalu 0.
 */
function calculateChangePercent(float $current, float $previous): ?float
{
    if ($previous <= 0.0) {
        return null;
    }

    return (($current - $previous) / $previous) * 100;
}

/**
 * Menyusun kartu ringkasan bulan berjalan beserta perubahannya dari bulan lalu.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param DateTimeImmutable|null $now Waktu acuan; waktu server dipakai bila null.
 * @return array{month: int, year: int, income: float, expense: float, savings: float, income_change: ?float, expense_change: ?float, savings_change: ?float} Ringkasan bulan berjalan.
 */
function getDashboardOverview(PDO $pdo, int $userId, ?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable();
    $previous = $now->modify('first day of last month');

    $month = (int) $now->format('n');
    $year = (int) $now->format('Y');
    $previousMonth = (int) $previous->format('n');
    $previousYear = (int) $previous->format('Y');

    $current = getMonthlySummary($pdo, $userId, $month, $year);
    $before = getMonthlySummary($pdo, $userId, $previousMonth, $previousYear);
    $savings = getMonthlySavingsTotal($pdo, $userId, $month, $year);
    $previousSavings = getMonthlySavingsTotal($pdo, $userId, $previousMonth, $previousYear);

    return [
        'month' => $month,
        'year' => $year,
        'income' => $current['income'],
        'expense' => $current['expense'],
        'savings' => $savings,
        'income_change' => calculateChangePercent($current['income'], $before['income']),
        'expense_change' => calculateChangePercent($current['expense'], $before['expense']),
        'savings_change' => calculateChangePercent($savings, $previousSavings),
    ];
}