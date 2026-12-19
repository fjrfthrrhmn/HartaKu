<?php

require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/view.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../modules/dashboard/dashboard_service.php';

requireAuth();
startSession();

$userId = currentUserId();
if ($userId === null) {
    requireAuth();
}

$name = $_SESSION['user_name'] ?? 'Pengguna';
$now = new DateTimeImmutable();
$pdo = getConnection();
$summary = getDashboardSummary($pdo, $userId, $now);
$remainingRatio = calculateRemainingIncomeRatio($summary['income'], $summary['expense']);
$trend = getDashboardTrend($pdo, $userId, $now);
$hasCurrentMonthTransactions = $summary['income'] > 0.0 || $summary['expense'] > 0.0;
$hasTrendTransactions = false;
foreach ($trend as $row) {
    if ($row['income'] > 0.0 || $row['expense'] > 0.0) {
        $hasTrendTransactions = true;
        break;
    }
}

$formatRupiah = static function (float $amount): string {
    return 'Rp ' . number_format($amount, 2, ',', '.');
};
$formatPercentage = static function (float $value): string {
    return number_format($value, 2, ',', '.') . '%';
};
$trendStartPeriod = $trend[0]['period'] ?? $summary['period'];
$trendEndPeriod = $trend[count($trend) - 1]['period'] ?? $summary['period'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dasbor - HartaKu</title>
</head>
<body>
<main>
    <header>
        <h1>Dasbor</h1>
        <p>Halo, <?= e((string) $name) ?>.</p>
    </header>

    <nav aria-label="Navigasi utama">
        <ul>
            <li><a href="<?= e(appUrl('src/app/dashboard/analytics/index.php')) ?>">Analisis</a></li>
            <li><a href="<?= e(appUrl('src/app/dashboard/profile/')) ?>">Profil</a></li>
            <li><a href="<?= e(appUrl('src/app/dashboard/categories/')) ?>">Kategori</a></li>
            <li><a href="<?= e(appUrl('src/app/dashboard/budgets/')) ?>">Budgets</a></li>
            <li><a href="<?= e(appUrl('src/app/dashboard/transactions/')) ?>">Transactions</a></li>
        </ul>
    </nav>

    <section aria-labelledby="monthly-summary-heading">
        <h2 id="monthly-summary-heading">Ringkasan Bulan Berjalan</h2>
        <p>Periode: <time datetime="<?= e($summary['period']) ?>"><?= e($summary['period']) ?></time></p>
        <?php if (!$hasCurrentMonthTransactions): ?>
            <p id="monthly-summary-empty">Belum ada transaksi pada bulan berjalan. Nilai ditampilkan 0.</p>
        <?php endif; ?>
        <dl>
            <dt>Total Pemasukan</dt>
            <dd id="summary-income"><?= e($formatRupiah($summary['income'])) ?></dd>
            <dt>Total Pengeluaran</dt>
            <dd id="summary-expense"><?= e($formatRupiah($summary['expense'])) ?></dd>
            <dt>Arus Kas Bersih</dt>
            <dd id="summary-net-cash-flow"><?= e($formatRupiah($summary['net_cash_flow'])) ?></dd>
        </dl>
    </section>

    <section aria-labelledby="remaining-ratio-heading">
        <h2 id="remaining-ratio-heading">Rasio Sisa Pemasukan</h2>
        <dl>
            <dt>Sisa Pemasukan Bulan Berjalan</dt>
            <dd id="remaining-income-ratio"><?= e($formatPercentage($remainingRatio)) ?></dd>
        </dl>
        <?php if ($summary['income'] <= 0.0): ?>
            <p>Rasio ditampilkan 0% karena belum ada pemasukan pada bulan berjalan.</p>
        <?php endif; ?>
    </section>

    <section aria-labelledby="cashflow-trend-heading">
        <h2 id="cashflow-trend-heading">Tren Arus Kas 6 Bulan</h2>
        <?php if (!$hasTrendTransactions): ?>
            <p id="cashflow-trend-empty">Belum ada transaksi dalam 6 bulan terakhir. Nilai ditampilkan 0.</p>
        <?php endif; ?>
        <table id="cashflow-trend">
            <caption>Tren arus kas bulanan periode <?= e($trendStartPeriod) ?> s.d. <?= e($trendEndPeriod) ?></caption>
            <thead>
                <tr>
                    <th scope="col">Periode</th>
                    <th scope="col">Pemasukan</th>
                    <th scope="col">Pengeluaran</th>
                    <th scope="col">Arus Kas Bersih</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($trend as $row): ?>
                    <tr data-period="<?= e($row['period']) ?>">
                        <th scope="row"><?= e($row['period']) ?></th>
                        <td data-field="income"><?= e($formatRupiah($row['income'])) ?></td>
                        <td data-field="expense"><?= e($formatRupiah($row['expense'])) ?></td>
                        <td data-field="net-cash-flow"><?= e($formatRupiah($row['net_cash_flow'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <form method="post" action="<?= e(appUrl('src/app/(public)/auth/logout/')) ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <button type="submit">Keluar</button>
    </form>
</main>
</body>
</html>
