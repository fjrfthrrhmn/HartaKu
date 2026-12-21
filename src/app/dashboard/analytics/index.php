<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../shared/layout.php';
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

// Palette aman untuk tema terang dan gelap.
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

// Ringkasan dihitung dari data yang sudah tersedia agar bentuk output service tetap stabil.
$currentTotal = (float) $composition['total'];
$previousTotal = 0.0;
foreach ($comparison as $row) {
    $previousTotal += (float) $row['previous_total'];
}
$previousTotal = round($previousTotal, 2);
$totalDifference = round($currentTotal - $previousTotal, 2);
$totalTrend = $totalDifference > 0.0 ? 'naik' : ($totalDifference < 0.0 ? 'turun' : 'tetap');
if ($totalTrend === 'naik') {
    $totalTrendLabel = 'Naik';
    $totalTrendClass = 'bdg bd-er';
} elseif ($totalTrend === 'turun') {
    $totalTrendLabel = 'Turun';
    $totalTrendClass = 'bdg bd-ok';
} else {
    $totalTrendLabel = 'Tetap';
    $totalTrendClass = 'bdg bd-mu';
}
$categoryCount = count($composition['items']);
$analyticsUrl = appUrl('src/app/dashboard/analytics/index.php');
$periodQuery = '?month=' . $period['month'] . '&year=' . $period['year'];
$periodIso = sprintf('%04d-%02d', $period['year'], $period['month']);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>Analisis Pengeluaran - HartaKu</title>

    <link rel="icon" type="image/png" href="<?= e(appUrl('public/logo.png')) ?>" />
    <link rel="stylesheet" href="../../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../assets/js/auth.js" defer></script>
    <script src="../../../assets/js/sidebar.js" defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
        href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
        rel="stylesheet" />
</head>

<body class="min-h-screen bg-[var(--background)] text-[var(--foreground)] antialiased">
    <?php renderAppSidebar('analytics'); ?>

    <main class="px-4 pb-16 pt-6 lg:ml-72 lg:px-10">
        <div class="mx-auto max-w-6xl">
            <header class="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Analisis Pengeluaran</h1>
                    <p class="mt-1 text-sm text-[var(--muted-foreground)]">
                        Periode terpilih:
                        <time datetime="<?= e($periodIso) ?>" class="font-medium text-[var(--foreground)]"><?= e($periodLabel) ?></time>
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span class="grid size-10 place-items-center rounded-xl bg-[var(--muted)]" aria-hidden="true">
                        <re-icon icon="chart-pie" size="20"></re-icon>
                    </span>
                </div>
            </header>

            <section aria-labelledby="analytics-summary-heading" class="mb-4">
                <h2 id="analytics-summary-heading" class="sr-only">Ringkasan analisis pengeluaran</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-rose-700 to-rose-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Total pengeluaran periode</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="arrow-right-down" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="composition-total" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e($formatRupiah($currentTotal)) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Total pengeluaran pada periode <?= e($periodLabel) ?> yang dipilih.</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-slate-700 to-slate-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Total bulan sebelumnya</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="receipt" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="previous-period-total" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e($formatRupiah($previousTotal)) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Total pengeluaran <?= e($previousPeriodLabel) ?> sebagai pembanding.</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-amber-600 to-amber-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Selisih total</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="<?= $totalTrend === 'turun' ? 'arrow-right-down' : 'arrow-right-up' ?>" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="total-difference" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e($formatRupiah($totalDifference)) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Selisih pengeluaran periode ini dibanding bulan sebelumnya.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section aria-labelledby="filter-period-heading" class="card mb-4">
                <h2 id="filter-period-heading" class="text-base font-semibold">Pilih Periode</h2>
                <form method="get" action="" id="analytics-filter" class="mt-4">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto] lg:items-end">
                        <div>
                            <label for="month" class="fl mb-1.5">Bulan</label>
                            <select id="month" name="month" class="inp">
                                <?php foreach ($monthNames as $value => $label): ?>
                                    <option value="<?= e((string) $value) ?>" <?= $value === $period['month'] ? ' selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="year" class="fl mb-1.5">Tahun</label>
                            <input id="year" name="year" type="number" min="1900" max="2100" step="1" value="<?= e((string) $period['year']) ?>" class="inp">
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="submit" class="btn b-pri">Tampilkan</button>
                            <a href="<?= e($analyticsUrl) ?>" class="btn b-out border border-[var(--border)]">Atur Ulang</a>
                        </div>
                    </div>
                </form>
            </section>

            <div class="grid grid-cols-12 gap-4 mb-4">

                <section aria-labelledby="composition-heading" class="col-span-4 h-full">
                    <div class="card">
                        <div class="mb-4 flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h2 id="composition-heading" class="text-base font-semibold">Komposisi Pengeluaran per Kategori</h2>
                                <p class="mt-1 text-sm text-[var(--muted-foreground)]">Proporsi pengeluaran setiap kategori pada <?= e($periodLabel) ?>.</p>
                            </div>
                        </div>

                        <?php if (!$composition['has_data']): ?>
                            <div
                                class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--background)] p-10 text-center"
                                role="status">
                                <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                                    <re-icon icon="chart-pie" size="22"></re-icon>
                                </span>
                                <p id="composition-empty" class="mt-3 font-semibold">Data pengeluaran belum tersedia untuk periode ini.</p>
                                <p class="mt-1 text-sm text-[var(--muted-foreground)]">Catat transaksi pengeluaran atau pilih periode lain.</p>
                            </div>
                        <?php else: ?>
                            <div class="grid gap-6 lg:grid-cols-[minmax(0,18rem)_minmax(0,1fr)] lg:items-start">
                                <div>
                                    <figure id="expense-pie-chart" class="m-0">
                                        <svg viewBox="0 0 200 200" role="img" aria-labelledby="pie-chart-title pie-chart-desc" class="mx-auto block size-56 max-w-full">
                                            <title id="pie-chart-title">Diagram lingkaran komposisi pengeluaran <?= e($periodLabel) ?></title>
                                            <desc id="pie-chart-desc">Komposisi pengeluaran per kategori juga ditampilkan pada tabel di bawah dan legenda di sampingnya.</desc>
                                            <?php foreach ($pieSlices as $slice): ?>
                                                <?php if ($slice['full_circle']): ?>
                                                    <circle
                                                        cx="100"
                                                        cy="100"
                                                        r="80"
                                                        fill="<?= e($slice['color']) ?>"
                                                        data-category-id="<?= e((string) $slice['category_id']) ?>"
                                                        data-percentage="<?= e((string) $slice['percentage']) ?>">
                                                        <title><?= e($slice['category_name']) ?>: <?= e($formatPercentage($slice['percentage'])) ?></title>
                                                    </circle>
                                                <?php else: ?>
                                                    <path
                                                        d="<?= e($slice['path']) ?>"
                                                        fill="<?= e($slice['color']) ?>"
                                                        data-category-id="<?= e((string) $slice['category_id']) ?>"
                                                        data-percentage="<?= e((string) $slice['percentage']) ?>">
                                                        <title><?= e($slice['category_name']) ?>: <?= e($formatPercentage($slice['percentage'])) ?></title>
                                                    </path>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </svg>
                                        <figcaption class="sr-only">Diagram lingkaran komposisi pengeluaran periode <?= e($periodLabel) ?>.</figcaption>
                                    </figure>

                                    <ul class="mt-4 grid gap-2" aria-label="Legenda kategori pengeluaran">
                                        <?php foreach ($pieSlices as $slice): ?>
                                            <li class="flex items-center justify-between gap-3 text-sm">
                                                <span class="flex min-w-0 items-center gap-2">
                                                    <span class="size-2.5 shrink-0 rounded-full" style="background-color: <?= e($slice['color']) ?>" aria-hidden="true"></span>
                                                    <span class="truncate"><?= e($slice['category_name']) ?></span>
                                                </span>
                                                <span class="whitespace-nowrap font-mono text-xs tabular-nums text-[var(--muted-foreground)]"><?= e($formatPercentage($slice['percentage'])) ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>

                                <!-- <div class="overflow-x-auto rounded-2xl border border-[var(--border)]">
                                <table id="expense-composition" class="w-full min-w-[24rem] text-sm" aria-describedby="composition-heading">
                                    <caption class="sr-only">Komposisi pengeluaran per kategori periode <?= e($periodLabel) ?></caption>
                                    <thead class="bg-[var(--muted)] text-left text-xs text-[var(--muted-foreground)]">
                                        <tr>
                                            <th scope="col" class="px-4 py-3 font-medium">ID</th>
                                            <th scope="col" class="px-4 py-3 font-medium">Kategori</th>
                                            <th scope="col" class="px-4 py-3 text-right font-medium">Total</th>
                                            <th scope="col" class="px-4 py-3 text-right font-medium">Persentase</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[var(--border)]">
                                        <?php $index = 1; ?>
                                        <?php foreach ($composition['items'] as $item): ?>
                                            <tr class="hover:bg-[var(--accent)]" data-category-id="<?= e((string) $item['category_id']) ?>">
                                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs tabular-nums text-[var(--muted-foreground)]"><?= e((string) $index++) ?></td>
                                                <th scope="row" class="px-4 py-3 font-medium"><?= e($item['category_name']) ?></th>
                                                <td data-field="total" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e($formatRupiah($item['total'])) ?></td>
                                                <td data-field="percentage" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e($formatPercentage($item['percentage'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div> -->
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <section aria-labelledby="ranking-heading" class="col-span-8 h-full">
                    <div class="card h-full">
                        <div class="mb-4">
                            <h2 id="ranking-heading" class="text-base font-semibold">Peringkat Pengeluaran per Kategori</h2>
                            <p class="mt-1 text-sm text-[var(--muted-foreground)]">Urutan kategori dari total pengeluaran terbesar pada <?= e($periodLabel) ?>.</p>
                        </div>

                        <?php if (!$composition['has_data']): ?>
                            <div
                                class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--background)] p-10 text-center"
                                role="status">
                                <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                                    <re-icon icon="layers" size="22"></re-icon>
                                </span>
                                <p id="ranking-empty" class="mt-3 font-semibold">Data pengeluaran belum tersedia untuk periode ini.</p>
                                <p class="mt-1 text-sm text-[var(--muted-foreground)]">Peringkat akan muncul setelah ada pengeluaran tercatat.</p>
                            </div>
                        <?php else: ?>
                            <div class="overflow-x-auto rounded-2xl border border-[var(--border)]">
                                <table id="expense-ranking" class="w-full min-w-[42rem] text-sm" aria-describedby="ranking-heading">
                                    <caption class="sr-only">Peringkat kategori pengeluaran periode <?= e($periodLabel) ?></caption>
                                    <thead class="bg-[var(--muted)] text-left text-xs text-[var(--muted-foreground)]">
                                        <tr>
                                            <th scope="col" class="px-4 py-3 font-medium">ID</th>
                                            <th scope="col" class="px-4 py-3 font-medium">Kategori</th>
                                            <th scope="col" class="px-4 py-3 text-right font-medium">Total</th>
                                            <th scope="col" class="px-4 py-3 text-right font-medium">Persentase</th>
                                            <th scope="col" class="min-w-32 px-4 py-3 font-medium">Proporsi</th>
                                            <th scope="col" class="px-4 py-3 text-right font-medium">Jumlah Transaksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[var(--border)]">
                                        <?php foreach ($composition['items'] as $index => $item): ?>
                                            <?php
                                            $rank = $index + 1;
                                            $barWidth = max(0.0, min(100.0, (float) $item['percentage']));
                                            ?>
                                            <tr class="hover:bg-[var(--accent)]" data-category-id="<?= e((string) $item['category_id']) ?>">
                                                <td data-field="rank" class="px-4 py-3 font-mono tabular-nums text-[var(--muted-foreground)]"><?= e((string) $rank) ?></td>
                                                <th scope="row" class="px-4 py-3 font-medium">
                                                    <span class="inline-flex items-center gap-2">
                                                        <span class="size-2.5 shrink-0 rounded-full" style="background-color: <?= e($palette[$index % count($palette)]) ?>" aria-hidden="true"></span>
                                                        <?= e($item['category_name']) ?>
                                                    </span>
                                                </th>
                                                <td data-field="total" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e($formatRupiah($item['total'])) ?></td>
                                                <td data-field="percentage" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e($formatPercentage($item['percentage'])) ?></td>
                                                <td class="min-w-32 px-4 py-3">
                                                    <div
                                                        class="h-2 overflow-hidden rounded-full bg-[var(--muted)]"
                                                        role="progressbar"
                                                        aria-valuenow="<?= e((string) (int) round($item['percentage'])) ?>"
                                                        aria-valuemin="0"
                                                        aria-valuemax="100"
                                                        aria-label="Proporsi pengeluaran <?= e($item['category_name']) ?>">
                                                        <i class="block h-full rounded-full bg-[var(--primary)]" style="width: <?= e(number_format($barWidth, 2, '.', '')) ?>%"></i>
                                                    </div>
                                                </td>
                                                <td data-field="transaction-count" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e((string) $item['transaction_count']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

            </div>

            <!-- <section aria-labelledby="top-expenses-heading" class="mb-4">
                <div class="card">
                    <div class="mb-4">
                        <h2 id="top-expenses-heading" class="text-base font-semibold">5 Transaksi Pengeluaran Terbesar</h2>
                        <p class="mt-1 text-sm text-[var(--muted-foreground)]">Transaksi pengeluaran dengan jumlah terbesar pada <?= e($periodLabel) ?>.</p>
                    </div>

                    <?php if ($topExpenses === []): ?>
                        <div
                            class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--background)] p-10 text-center"
                            role="status"
                        >
                            <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                                <re-icon icon="receipt" size="22"></re-icon>
                            </span>
                            <p id="top-expenses-empty" class="mt-3 font-semibold">Belum ada transaksi pengeluaran pada periode ini.</p>
                            <p class="mt-1 text-sm text-[var(--muted-foreground)]">Daftar transaksi terbesar akan muncul di sini.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto rounded-2xl border border-[var(--border)]">
                            <table id="top-expenses" class="w-full min-w-[38rem] text-sm" aria-describedby="top-expenses-heading">
                                <caption class="sr-only">5 transaksi pengeluaran terbesar periode <?= e($periodLabel) ?></caption>
                                <thead class="bg-[var(--muted)] text-left text-xs text-[var(--muted-foreground)]">
                                    <tr>
                                        <th scope="col" class="px-4 py-3 font-medium">ID</th>
                                        <th scope="col" class="px-4 py-3 font-medium">Tanggal</th>
                                        <th scope="col" class="px-4 py-3 font-medium">Kategori</th>
                                        <th scope="col" class="px-4 py-3 text-right font-medium">Jumlah</th>
                                        <th scope="col" class="px-4 py-3 font-medium">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[var(--border)]">
                                    <?php $index = 1; ?>
                                    <?php foreach ($topExpenses as $expense): ?>
                                        <tr class="hover:bg-[var(--accent)]" data-transaction-id="<?= e((string) $expense['id']) ?>">
                                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs tabular-nums text-[var(--muted-foreground)]"><?= e((string) $index++) ?></td>
                                            <td data-field="date" class="whitespace-nowrap px-4 py-3 font-mono text-xs tabular-nums text-[var(--muted-foreground)]">
                                                <time datetime="<?= e($expense['date']) ?>"><?= e($expense['date']) ?></time>
                                            </td>
                                            <td data-field="category" class="px-4 py-3 font-medium"><?= e($expense['category_name']) ?></td>
                                            <td data-field="amount" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-rose-500"><?= e($formatRupiah($expense['amount'])) ?></td>
                                            <td data-field="note" class="px-4 py-3 text-[var(--muted-foreground)]"><?= e($expense['note'] !== null && $expense['note'] !== '' ? $expense['note'] : '-') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section> -->

            <section aria-labelledby="comparison-heading">
                <div class="card">
                    <div class="mb-4">
                        <h2 id="comparison-heading" class="text-base font-semibold">Perbandingan dengan Bulan Sebelumnya</h2>
                        <p class="mt-1 text-sm text-[var(--muted-foreground)]">Perbandingan periode <?= e($periodLabel) ?> terhadap <?= e($previousPeriodLabel) ?>.</p>
                    </div>

                    <?php if ($comparison === []): ?>
                        <div
                            class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--background)] p-10 text-center"
                            role="status">
                            <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                                <re-icon icon="course-up" size="22"></re-icon>
                            </span>
                            <p id="comparison-empty" class="mt-3 font-semibold">Belum ada data pengeluaran untuk dibandingkan.</p>
                            <p class="mt-1 text-sm text-[var(--muted-foreground)]">Pilih periode lain atau catat pengeluaran terlebih dahulu.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto rounded-2xl border border-[var(--border)]">
                            <table id="expense-comparison" class="w-full min-w-[44rem] text-sm" aria-describedby="comparison-heading">
                                <caption class="sr-only">Perbandingan pengeluaran per kategori periode <?= e($periodLabel) ?> terhadap <?= e($previousPeriodLabel) ?></caption>
                                <thead class="bg-[var(--muted)] text-left text-xs text-[var(--muted-foreground)]">
                                    <tr>
                                        <th scope="col" class="px-4 py-3 font-medium">ID</th>
                                        <th scope="col" class="px-4 py-3 font-medium">Kategori</th>
                                        <th scope="col" class="px-4 py-3 text-right font-medium">Pengeluaran <?= e($periodLabel) ?></th>
                                        <th scope="col" class="px-4 py-3 text-right font-medium">Pengeluaran <?= e($previousPeriodLabel) ?></th>
                                        <th scope="col" class="px-4 py-3 text-right font-medium">Selisih</th>
                                        <th scope="col" class="px-4 py-3 font-medium">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[var(--border)]">
                                    <?php $index = 1; ?>
                                    <?php foreach ($comparison as $row): ?>
                                        <?php
                                        if ($row['status'] === 'naik') {
                                            $statusLabel = 'Naik';
                                            $statusClass = 'bdg bd-er';
                                            $statusDotClass = 'bg-rose-500';
                                            $differenceClass = 'text-rose-500';
                                        } elseif ($row['status'] === 'turun') {
                                            $statusLabel = 'Turun';
                                            $statusClass = 'bdg bd-ok';
                                            $statusDotClass = 'bg-emerald-500';
                                            $differenceClass = 'text-emerald-500';
                                        } else {
                                            $statusLabel = 'Tetap';
                                            $statusClass = 'bdg bd-mu';
                                            $statusDotClass = 'bg-[var(--muted-foreground)]';
                                            $differenceClass = 'text-[var(--muted-foreground)]';
                                        }
                                        ?>
                                        <tr class="hover:bg-[var(--accent)]" data-category-id="<?= e((string) $row['category_id']) ?>" data-status="<?= e($row['status']) ?>">
                                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs tabular-nums text-[var(--muted-foreground)]"><?= e((string) $index++) ?></td>
                                            <th scope="row" class="px-4 py-3 font-medium"><?= e($row['category_name']) ?></th>
                                            <td data-field="current" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e($formatRupiah($row['current_total'])) ?></td>
                                            <td data-field="previous" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-[var(--muted-foreground)]"><?= e($formatRupiah($row['previous_total'])) ?></td>
                                            <td data-field="difference" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums <?= e($differenceClass) ?>"><?= e($formatRupiah($row['difference'])) ?></td>
                                            <td data-field="status" class="whitespace-nowrap px-4 py-3">
                                                <span class="<?= e($statusClass) ?>">
                                                    <span class="size-1.5 rounded-full <?= e($statusDotClass) ?>" aria-hidden="true"></span>
                                                    <?= e($statusLabel) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </main>
</body>

</html>