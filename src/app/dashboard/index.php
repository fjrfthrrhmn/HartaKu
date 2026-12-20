<?php

require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/view.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/../../shared/layout.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../modules/dashboard/dashboard_service.php';
require_once __DIR__ . '/../../modules/analytics/analytics_service.php';
require_once __DIR__ . '/../../modules/budgets/budget_service.php';
require_once __DIR__ . '/../../modules/goals/goal_service.php';

requireAuth();
startSession();

$userId = currentUserId();
if ($userId === null) {
    requireAuth();
}

$now = new DateTimeImmutable();
$pdo = getConnection();
$overview = getDashboardOverview($pdo, $userId, $now);
$trend = getDashboardTrend($pdo, $userId, $now);
$composition = buildComposition(getExpenseCompositionByCategory($pdo, $userId, $overview['month'], $overview['year']));
$budgets = getBudgetsForUser($pdo, $userId, $overview['month'], $overview['year']);
$goals = getGoalsForUser($pdo, $userId);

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
$monthShortNames = [
    1 => 'Jan',
    2 => 'Feb',
    3 => 'Mar',
    4 => 'Apr',
    5 => 'Mei',
    6 => 'Jun',
    7 => 'Jul',
    8 => 'Agu',
    9 => 'Sep',
    10 => 'Okt',
    11 => 'Nov',
    12 => 'Des',
];
$periodLabel = $monthNames[$overview['month']] . ' ' . $overview['year'];

$formatRupiah = static function (float $amount): string {
    return 'Rp ' . number_format($amount, 2, ',', '.');
};
$formatPercentage = static function (float $value): string {
    return number_format($value, 2, ',', '.') . '%';
};
$formatChange = static function (?float $change): string {
    if ($change === null) {
        return '-';
    }

    return ($change > 0 ? '+' : '') . number_format($change, 1, ',', '.') . '%';
};
// Pemasukan/tabungan naik = baik; pengeluaran naik = buruk.
$changeClass = static function (?float $change, bool $upIsGood): string {
    if ($change === null || $change == 0.0) {
        return 'bdg bd-mu';
    }
    if ($change > 0) {
        return $upIsGood ? 'bdg bd-ok' : 'bdg bd-er';
    }

    return $upIsGood ? 'bdg bd-wa' : 'bdg bd-ok';
};
$barHeight = static function (float $value, float $max): string {
    if ($max <= 0.0 || $value <= 0.0) {
        return '0';
    }

    return number_format(max(2.0, $value / $max * 100), 2, '.', '');
};

$stats = [
    ['label' => 'Pemasukan', 'value' => $overview['income'], 'change' => $overview['income_change'], 'icon' => 'arrow-right-up', 'up_is_good' => true],
    ['label' => 'Pengeluaran', 'value' => $overview['expense'], 'change' => $overview['expense_change'], 'icon' => 'arrow-right-down', 'up_is_good' => false],
    ['label' => 'Setoran tabungan', 'value' => $overview['savings'], 'change' => $overview['savings_change'], 'icon' => 'target', 'up_is_good' => true],
];

// Tren 6 bulan (FR-22).
$trendMax = 0.0;
$hasTrendTransactions = false;
foreach ($trend as $row) {
    $trendMax = max($trendMax, $row['income'], $row['expense']);
    if ($row['income'] > 0.0 || $row['expense'] > 0.0) {
        $hasTrendTransactions = true;
    }
}

// Perbandingan pemasukan dan pengeluaran bulan berjalan.
$flowTotal = $overview['income'] + $overview['expense'];
$incomePercent = $flowTotal > 0.0 ? round($overview['income'] / $flowTotal * 100) : 0;
$expensePercent = $flowTotal > 0.0 ? 100 - $incomePercent : 0;

// Diagram donat komposisi pengeluaran.
$palette = ['#0ea5e9', '#6366f1', '#8b5cf6', '#ec4899', '#f97316', '#eab308', '#22c55e', '#14b8a6'];
$donutStops = [];
$angle = 0.0;
foreach ($composition['items'] as $index => $item) {
    $start = $angle;
    $angle += $item['percentage'];
    $donutStops[] = $palette[$index % count($palette)]
        . ' ' . number_format($start, 2, '.', '') . '%'
        . ' ' . number_format($angle, 2, '.', '') . '%';
}
$donutGradient = implode(', ', $donutStops);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>Dasbor - HartaKu</title>

    <link rel="icon" type="image/png" href="../../../public/logo.png" />
    <link rel="stylesheet" href="../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../assets/js/sidebar.js" defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
        href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
        rel="stylesheet" />
</head>

<body class="min-h-screen bg-[var(--background)] text-[var(--foreground)] antialiased">
    <?php renderAppSidebar('dashboard'); ?>

    <main class="px-4 pb-16 pt-6 lg:ml-72 lg:px-10">
        <div class="mx-auto max-w-6xl">
            <header class="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Dasbor</h1>
                    <p class="mt-1 text-sm text-[var(--muted-foreground)]">
                        Ringkasan keuangan
                        <time datetime="<?= e(sprintf('%04d-%02d', $overview['year'], $overview['month'])) ?>"><?= e($periodLabel) ?></time>
                    </p>
                </div>
                <!-- <div class="flex flex-wrap gap-2">
                    <a href="<?= e(appUrl('src/app/dashboard/transactions/index.php?create=1')) ?>" class="btn b-pri">
                        <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                        Tambah Transaksi
                    </a>
                </div> -->
            </header>

            <section aria-labelledby="monthly-summary-heading" class="mb-4">
                <h2 id="monthly-summary-heading" class="sr-only">Ringkasan bulan berjalan</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <?php foreach ($stats as $index => $stat): ?>
                        <?php $isHighlight = $index === 0; ?>
                        <div
                            class="rounded-xl p-5 <?= $isHighlight ? 'text-white shadow-md' : 'card' ?>"
                            <?= $isHighlight ? 'style="background: linear-gradient(to top, #0369a1, #0ea5e9)"' : '' ?>>
                            <div class="flex items-center justify-between text-sm <?= $isHighlight ? 'opacity-90' : 'text-[var(--muted-foreground)]' ?>">
                                <?= e($stat['label']) ?>
                                <span class="grid size-8 place-items-center rounded-full <?= $isHighlight ? 'bg-white/90 text-sky-600' : 'bg-[var(--muted)] text-[var(--foreground)]' ?>" aria-hidden="true">
                                    <re-icon icon="<?= e($stat['icon']) ?>" size="16"></re-icon>
                                </span>
                            </div>
                            <div class="mt-2 flex flex-wrap items-end gap-2">
                                <b class="font-mono text-xl tabular-nums"><?= e($formatRupiah($stat['value'])) ?></b>
                                <span class="<?= $isHighlight ? 'bdg bg-white/25' : e($changeClass($stat['change'], $stat['up_is_good'])) ?>"><?= e($formatChange($stat['change'])) ?></span>
                            </div>
                            <p class="mt-1 text-xs <?= $isHighlight ? 'opacity-80' : 'text-[var(--muted-foreground)]' ?>">vs bulan lalu</p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- <div class="mb-4 grid gap-3 lg:grid-cols-3">
                <section aria-labelledby="cashflow-trend-heading" class="card lg:col-span-2">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <h2 id="cashflow-trend-heading" class="text-sm font-medium">Pemasukan dan pengeluaran per bulan</h2>
                        <div class="flex gap-3 text-xs text-[var(--muted-foreground)]">
                            <span class="flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-emerald-500"></i>Pemasukan</span>
                            <span class="flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-rose-500"></i>Pengeluaran</span>
                        </div>
                    </div>

                    <?php if (!$hasTrendTransactions): ?>
                        <p id="cashflow-trend-empty" class="mt-4 text-sm text-[var(--muted-foreground)]">Belum ada transaksi dalam 6 bulan terakhir.</p>
                    <?php endif; ?>

                    <div class="mt-4 flex h-40 items-end justify-around gap-3" aria-hidden="true">
                        <?php foreach ($trend as $row): ?>
                            <?php $monthLabel = $monthShortNames[(int) substr($row['period'], 5, 2)]; ?>
                            <div class="flex h-full flex-1 flex-col items-center justify-end gap-1.5 text-xs text-[var(--muted-foreground)]">
                                <div class="flex min-h-0 w-full flex-1 items-end justify-center gap-1">
                                    <div
                                        title="<?= e($monthLabel . ' pemasukan ' . $formatRupiah($row['income'])) ?>"
                                        class="w-1/2 max-w-5 rounded-t-md bg-emerald-500"
                                        style="height: <?= e($barHeight($row['income'], $trendMax)) ?>%"></div>
                                    <div
                                        title="<?= e($monthLabel . ' pengeluaran ' . $formatRupiah($row['expense'])) ?>"
                                        class="w-1/2 max-w-5 rounded-t-md bg-rose-500"
                                        style="height: <?= e($barHeight($row['expense'], $trendMax)) ?>%"></div>
                                </div>
                                <?= e($monthLabel) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <table id="cashflow-trend" class="sr-only">
                        <caption>Tren pemasukan dan pengeluaran bulanan 6 bulan terakhir</caption>
                        <thead>
                            <tr>
                                <th scope="col">Periode</th>
                                <th scope="col">Pemasukan</th>
                                <th scope="col">Pengeluaran</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($trend as $row): ?>
                                <tr data-period="<?= e($row['period']) ?>">
                                    <th scope="row"><?= e($row['period']) ?></th>
                                    <td data-field="income"><?= e($formatRupiah($row['income'])) ?></td>
                                    <td data-field="expense"><?= e($formatRupiah($row['expense'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>

                <section aria-labelledby="income-expense-heading" class="card">
                    <h2 id="income-expense-heading" class="text-sm font-medium">Pemasukan vs pengeluaran</h2>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div>
                            <span class="text-sm">Pemasukan</span>
                            <b id="income-percent" class="block text-3xl font-semibold tabular-nums"><?= e((string) $incomePercent) ?>%</b>
                        </div>
                        <div class="text-right">
                            <span class="text-sm">Pengeluaran</span>
                            <b id="expense-percent" class="block text-3xl font-semibold tabular-nums"><?= e((string) $expensePercent) ?>%</b>
                        </div>
                    </div>
                    <div class="mt-4 flex h-3 gap-0.5 overflow-hidden rounded-full bg-[var(--muted)]">
                        <i class="block h-full bg-emerald-500" style="width: <?= e((string) $incomePercent) ?>%"></i>
                        <i class="block h-full bg-rose-500" style="width: <?= e((string) $expensePercent) ?>%"></i>
                    </div>
                    <?php if ($flowTotal <= 0.0): ?>
                        <p id="monthly-summary-empty" class="hint mt-3">Belum ada transaksi pada bulan berjalan.</p>
                    <?php endif; ?>
                </section>
            </div> -->

            <div class="grid gap-3 lg:grid-cols-3">
                <section aria-labelledby="composition-heading" class="card min-h-max max-h-[350px]">
                    <h2 id="composition-heading" class="text-sm font-medium">Komposisi pengeluaran</h2>
                    <?php if (!$composition['has_data']): ?>
                        <p id="composition-empty" class="mt-4 text-sm text-[var(--muted-foreground)]">Data pengeluaran belum tersedia untuk bulan ini.</p>
                    <?php else: ?>
                        <div
                            class="relative mx-auto mt-4 size-36 rounded-full"
                            style="background: conic-gradient(<?= e($donutGradient) ?>)"
                            role="img"
                            aria-label="Diagram donat komposisi pengeluaran <?= e($periodLabel) ?>">
                            <div class="absolute inset-6 grid place-items-center rounded-full bg-[var(--card)] text-center text-xs">
                                <span>
                                    <b class="block font-mono">Rp <?= e(number_format($composition['total'], 0, ',', '.')) ?></b>
                                    <span class="text-[var(--muted-foreground)]">Total</span>
                                </span>
                            </div>
                        </div>
                        <ul class="mt-4 space-y-1.5 text-xs" aria-label="Legenda kategori pengeluaran">
                            <?php foreach ($composition['items'] as $index => $item): ?>
                                <li class="flex items-center justify-between gap-3">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <i class="size-2.5 shrink-0 rounded-full" style="background-color: <?= e($palette[$index % count($palette)]) ?>"></i>
                                        <span class="truncate"><?= e($item['category_name']) ?></span>
                                    </span>
                                    <span class="font-mono tabular-nums text-[var(--muted-foreground)]"><?= e($formatPercentage($item['percentage'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section aria-labelledby="goals-heading" class="card min-h-max max-h-[350px]">
                    <div class="flex items-start justify-between gap-2">
                        <h2 id="goals-heading" class="text-sm font-medium">Target tabungan</h2>
                        <a href="<?= e(appUrl('src/app/dashboard/goals/index.php')) ?>" class="text-xs text-[var(--primary)] hover:underline">Lihat semua</a>
                    </div>
                    <?php if ($goals === []): ?>
                        <p id="goals-empty" class="mt-4 text-sm text-[var(--muted-foreground)]">Belum ada target tabungan.</p>
                    <?php else: ?>
                        <div class="mt-4 space-y-4">
                            <?php foreach ($goals as $goal): ?>
                                <div data-goal-id="<?= e((string) $goal['id']) ?>">
                                    <div class="mb-1.5 flex items-center justify-between gap-2 text-sm">
                                        <span class="truncate font-medium"><?= e($goal['nama']) ?></span>
                                        <span class="<?= $goal['tercapai'] ? 'bdg bd-ok' : 'bdg bd-in' ?>"><?= e($goal['tercapai'] ? 'Tercapai' : (string) (int) round($goal['progres_persen']) . '%') ?></span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-[var(--muted)]" role="progressbar" aria-valuenow="<?= e((string) (int) round($goal['progres_persen'])) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progres <?= e($goal['nama']) ?>">
                                        <i class="block h-full rounded-full bg-sky-500" style="width: <?= e(number_format($goal['progres_persen'], 2, '.', '')) ?>%"></i>
                                    </div>
                                    <p class="hint font-mono mt-2"><?= e($formatRupiah($goal['terkumpul'])) ?> / <?= e($formatRupiah($goal['target_nominal'])) ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section aria-labelledby="budgets-heading" class="card">
                    <div class="flex items-start justify-between gap-2">
                        <h2 id="budgets-heading" class="text-sm font-medium">Anggaran <?= e($monthNames[$overview['month']]) ?></h2>
                        <a href="<?= e(appUrl('src/app/dashboard/budgets/index.php')) ?>" class="text-xs text-[var(--primary)] hover:underline">Lihat semua</a>
                    </div>
                    <?php if ($budgets === []): ?>
                        <p id="budgets-empty" class="mt-4 text-sm text-[var(--muted-foreground)]">Belum ada anggaran pada bulan ini.</p>
                    <?php else: ?>
                        <div class="mt-4 space-y-4">
                            <?php foreach ($budgets as $budget): ?>
                                <?php
                                $percent = $budget['batas'] > 0 ? $budget['realisasi'] / $budget['batas'] * 100 : 0.0;
                                $width = min(100.0, $percent);
                                $barClass = $budget['is_over'] ? 'bg-rose-500' : ($percent >= 80 ? 'bg-amber-500' : 'bg-emerald-500');
                                $badgeClass = $budget['is_over'] ? 'bdg bd-er' : ($percent >= 80 ? 'bdg bd-wa' : 'bdg bd-ok');
                                ?>
                                <div data-budget-id="<?= e((string) $budget['id']) ?>">
                                    <div class="mb-1.5 flex items-center justify-between gap-2 text-sm">
                                        <span class="truncate font-medium"><?= e($budget['category_name']) ?></span>
                                        <span class="<?= e($badgeClass) ?>"><?= e($budget['is_over'] ? 'Melebihi anggaran' : (string) (int) round($percent) . '%') ?></span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-[var(--muted)]" role="progressbar" aria-valuenow="<?= e((string) (int) round($width)) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Realisasi anggaran <?= e($budget['category_name']) ?>">
                                        <i class="block h-full rounded-full <?= e($barClass) ?>" style="width: <?= e(number_format($width, 2, '.', '')) ?>%"></i>
                                    </div>
                                    <p class="hint font-mono mt-2"><?= e($formatRupiah($budget['realisasi'])) ?> / <?= e($formatRupiah($budget['batas'])) ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>


            </div>
        </div>
    </main>
</body>

</html>