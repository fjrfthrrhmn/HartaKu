<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../config/session.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../modules/analytics/analytics_actions.php';

requireAuth();
startSession();

$userId = currentUserId();
if ($userId === null) {
    requireAuth();
}

$pdo = getConnection();
$data = handleAnalyticsPage($pdo, $userId, $_GET);

$monthNames = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember',
];
$period = $data['period'];
$previousPeriod = $data['previous_period'];
$periodLabel = $monthNames[$period['month']] . ' ' . $period['year'];
$previousPeriodLabel = $monthNames[$previousPeriod['month']] . ' ' . $previousPeriod['year'];
$composition = $data['composition'];
$topExpenses = $data['top_expenses'];
$comparison = $data['comparison'];

$formatRupiah = static function (float $amount): string {
    $sign = $amount < 0 ? '-' : '';
    return $sign . 'Rp ' . number_format(abs($amount), 2, ',', '.');
};
$formatPercentage = static function (float $value): string {
    return number_format($value, 2, ',', '.') . '%';
};

$palette = ['#0ea5e9', '#6366f1', '#8b5cf6', '#ec4899', '#f97316', '#eab308', '#22c55e', '#14b8a6'];
$pieSlices = [];
$currentAngle = -90.0;
foreach ($composition['items'] as $index => $item) {
    $fraction = $composition['total'] > 0.0 ? $item['total'] / $composition['total'] : 0.0;
    $sweep = $fraction * 360.0;
    $endAngle = $currentAngle + $sweep;
    $path = '';
    if ($sweep < 359.999) {
        $startX = 100 + 80 * cos(deg2rad($currentAngle));
        $startY = 100 + 80 * sin(deg2rad($currentAngle));
        $endX = 100 + 80 * cos(deg2rad($endAngle));
        $endY = 100 + 80 * sin(deg2rad($endAngle));
        $largeArc = $sweep > 180.0 ? 1 : 0;
        $path = sprintf(
            'M 100 100 L %.2f %.2f A 80 80 0 %d 1 %.2f %.2f Z',
            $startX,
            $startY,
            $largeArc,
            $endX,
            $endY
        );
    }
    $pieSlices[] = [
        'category_id' => $item['category_id'],
        'category_name' => $item['category_name'],
        'percentage' => $item['percentage'],
        'color' => $palette[$index % count($palette)],
        'full_circle' => $sweep >= 359.999,
        'path' => $path,
    ];
    $currentAngle = $endAngle;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analisis Pengeluaran - HartaKu</title>
</head>
<body>
<main>
    <header>
        <h1>Analisis Pengeluaran</h1>
        <p>Periode terpilih: <time datetime="<?= e(sprintf('%04d-%02d', $period['year'], $period['month'])) ?>"><?= e($periodLabel) ?></time></p>
    </header>

    <nav aria-label="Navigasi utama">
        <ul>
            <li><a href="/src/app/dashboard/index.php">Dasbor</a></li>
            <li><a href="/src/app/dashboard/profile/index.php">Profil</a></li>
        </ul>
    </nav>

    <section aria-labelledby="filter-period-heading">
        <h2 id="filter-period-heading">Pilih Periode</h2>
        <form method="get" action="">
            <p>
                <label for="month">Bulan</label>
                <select id="month" name="month">
                    <?php foreach ($monthNames as $value => $label): ?>
                        <option value="<?= e((string) $value) ?>"<?= $value === $period['month'] ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="year">Tahun</label>
                <input id="year" name="year" type="number" min="1900" max="2100" step="1" value="<?= e((string) $period['year']) ?>">
            </p>
            <button type="submit">Tampilkan</button>
        </form>
    </section>

    <section aria-labelledby="composition-heading">
        <h2 id="composition-heading">Komposisi Pengeluaran per Kategori</h2>
        <?php if (!$composition['has_data']): ?>
            <p id="composition-empty">Data pengeluaran belum tersedia untuk periode ini.</p>
        <?php else: ?>
            <p>Total pengeluaran: <strong id="composition-total"><?= e($formatRupiah($composition['total'])) ?></strong></p>
            <figure id="expense-pie-chart">
                <svg viewBox="0 0 200 200" width="200" height="200" role="img" aria-labelledby="pie-chart-title pie-chart-desc">
                    <title id="pie-chart-title">Diagram lingkaran komposisi pengeluaran <?= e($periodLabel) ?></title>
                    <desc id="pie-chart-desc">Komposisi pengeluaran per kategori juga ditampilkan pada tabel di bawah.</desc>
                    <?php foreach ($pieSlices as $slice): ?>
                        <?php if ($slice['full_circle']): ?>
                            <circle cx="100" cy="100" r="80" fill="<?= e($slice['color']) ?>" data-category-id="<?= e((string) $slice['category_id']) ?>" data-percentage="<?= e((string) $slice['percentage']) ?>">
                                <title><?= e($slice['category_name']) ?>: <?= e($formatPercentage($slice['percentage'])) ?></title>
                            </circle>
                        <?php else: ?>
                            <path d="<?= e($slice['path']) ?>" fill="<?= e($slice['color']) ?>" data-category-id="<?= e((string) $slice['category_id']) ?>" data-percentage="<?= e((string) $slice['percentage']) ?>">
                                <title><?= e($slice['category_name']) ?>: <?= e($formatPercentage($slice['percentage'])) ?></title>
                            </path>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </svg>
                <figcaption>Diagram lingkaran komposisi pengeluaran periode <?= e($periodLabel) ?>.</figcaption>
            </figure>
            <table id="expense-composition">
                <caption>Komposisi pengeluaran per kategori periode <?= e($periodLabel) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Kategori</th>
                        <th scope="col">Total</th>
                        <th scope="col">Persentase</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($composition['items'] as $item): ?>
                        <tr data-category-id="<?= e((string) $item['category_id']) ?>">
                            <th scope="row"><?= e($item['category_name']) ?></th>
                            <td data-field="total"><?= e($formatRupiah($item['total'])) ?></td>
                            <td data-field="percentage"><?= e($formatPercentage($item['percentage'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section aria-labelledby="ranking-heading">
        <h2 id="ranking-heading">Peringkat Pengeluaran per Kategori</h2>
        <?php if (!$composition['has_data']): ?>
            <p id="ranking-empty">Data pengeluaran belum tersedia untuk periode ini.</p>
        <?php else: ?>
            <table id="expense-ranking">
                <caption>Peringkat kategori pengeluaran periode <?= e($periodLabel) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Peringkat</th>
                        <th scope="col">Kategori</th>
                        <th scope="col">Total</th>
                        <th scope="col">Persentase</th>
                        <th scope="col">Jumlah Transaksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($composition['items'] as $index => $item): ?>
                        <tr data-category-id="<?= e((string) $item['category_id']) ?>">
                            <td data-field="rank"><?= e((string) ($index + 1)) ?></td>
                            <th scope="row"><?= e($item['category_name']) ?></th>
                            <td data-field="total"><?= e($formatRupiah($item['total'])) ?></td>
                            <td data-field="percentage"><?= e($formatPercentage($item['percentage'])) ?></td>
                            <td data-field="transaction-count"><?= e((string) $item['transaction_count']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section aria-labelledby="top-expenses-heading">
        <h2 id="top-expenses-heading">5 Transaksi Pengeluaran Terbesar</h2>
        <?php if ($topExpenses === []): ?>
            <p id="top-expenses-empty">Belum ada transaksi pengeluaran pada periode ini.</p>
        <?php else: ?>
            <table id="top-expenses">
                <caption>5 transaksi pengeluaran terbesar periode <?= e($periodLabel) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Kategori</th>
                        <th scope="col">Jumlah</th>
                        <th scope="col">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topExpenses as $expense): ?>
                        <tr data-transaction-id="<?= e((string) $expense['id']) ?>">
                            <td data-field="date"><time datetime="<?= e($expense['date']) ?>"><?= e($expense['date']) ?></time></td>
                            <td data-field="category"><?= e($expense['category_name']) ?></td>
                            <td data-field="amount"><?= e($formatRupiah($expense['amount'])) ?></td>
                            <td data-field="note"><?= e($expense['note'] !== null && $expense['note'] !== '' ? $expense['note'] : '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section aria-labelledby="comparison-heading">
        <h2 id="comparison-heading">Perbandingan dengan Bulan Sebelumnya</h2>
        <p>Perbandingan periode <?= e($periodLabel) ?> terhadap <?= e($previousPeriodLabel) ?>.</p>
        <?php if ($comparison === []): ?>
            <p id="comparison-empty">Belum ada data pengeluaran untuk dibandingkan.</p>
        <?php else: ?>
            <table id="expense-comparison">
                <caption>Perbandingan pengeluaran per kategori periode <?= e($periodLabel) ?> terhadap <?= e($previousPeriodLabel) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Kategori</th>
                        <th scope="col">Pengeluaran <?= e($periodLabel) ?></th>
                        <th scope="col">Pengeluaran <?= e($previousPeriodLabel) ?></th>
                        <th scope="col">Selisih</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($comparison as $row): ?>
                        <?php
                        $statusLabel = $row['status'] === 'naik'
                            ? 'Naik'
                            : ($row['status'] === 'turun' ? 'Turun' : 'Tetap');
                        ?>
                        <tr data-category-id="<?= e((string) $row['category_id']) ?>" data-status="<?= e($row['status']) ?>">
                            <th scope="row"><?= e($row['category_name']) ?></th>
                            <td data-field="current"><?= e($formatRupiah($row['current_total'])) ?></td>
                            <td data-field="previous"><?= e($formatRupiah($row['previous_total'])) ?></td>
                            <td data-field="difference"><?= e($formatRupiah($row['difference'])) ?></td>
                            <td data-field="status"><?= e($statusLabel) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
