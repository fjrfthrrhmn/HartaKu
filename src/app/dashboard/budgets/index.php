<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../config/session.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../modules/budgets/budget_actions.php';

requireAuth();
startSession();

$userId = currentUserId();
if ($userId === null) {
    requireAuth();
}

$pdo = getConnection();
$state = handleBudgetActions($pdo, $userId);
$editing = $state['editing'];
$old = $state['old'];
$filters = $state['filters'];
$categories = getExpenseCategoriesForUser($pdo, $userId);
$budgets = getBudgetsForUser($pdo, $userId, $filters['month'], $filters['year']);
$error = getFlash('error');
$success = getFlash('success');

$formatRupiah = static function (float $amount): string {
    return 'Rp ' . number_format($amount, 2, ',', '.');
};
$monthNames = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$formMonth = $old['bulan'] !== '' ? (int) $old['bulan'] : $filters['month'];
$formYear = $old['tahun'] !== '' ? $old['tahun'] : (string) $filters['year'];

$baseBudgetUrl = appUrl('src/app/dashboard/budgets/index.php');
$periodUrl = $baseBudgetUrl . '?month=' . $filters['month'] . '&year=' . $filters['year'];
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$postedAction = (string) ($_POST['action'] ?? '');
$isCreateRequest = isset($_GET['create']) && $_GET['create'] === '1';
$isBudgetFormPost = $requestMethod === 'POST' && in_array($postedAction, ['create', 'update'], true);
$openBudgetDialog = $editing !== null || $isCreateRequest || $isBudgetFormPost;
$hasBudgetFormErrors = $state['errors'] !== [] && ($isBudgetFormPost || $editing !== null);

$totalLimit = 0.0;
$totalRealisation = 0.0;
$overCount = 0;
foreach ($budgets as $budget) {
    $totalLimit += (float) $budget['batas'];
    $totalRealisation += (float) $budget['realisasi'];
    if ($budget['is_over']) {
        $overCount++;
    }
}
$totalRemaining = $totalLimit - $totalRealisation;

$displayName = trim((string) ($_SESSION['user_name'] ?? ''));
if ($displayName === '') {
    $displayName = 'Pengguna';
}
$displayEmail = trim((string) ($_SESSION['user_email'] ?? ''));
if ($displayEmail === '') {
    $displayEmail = '-';
}
$nameParts = preg_split('/\s+/u', $displayName) ?: [];
$initials = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1));
}
if ($initials === '') {
    $initials = 'P';
}

$navItems = [
    ['label' => 'Dasbor', 'path' => 'src/app/dashboard/index.php', 'icon' => 'home', 'current' => false],
    ['label' => 'Transaksi', 'path' => 'src/app/dashboard/transactions/index.php', 'icon' => 'receipt-text', 'current' => false],
    ['label' => 'Kategori', 'path' => 'src/app/dashboard/categories/index.php', 'icon' => 'layers', 'current' => false],
    ['label' => 'Anggaran', 'path' => 'src/app/dashboard/budgets/index.php', 'icon' => 'wallet', 'current' => true],
    ['label' => 'Target Tabungan', 'path' => 'src/app/dashboard/goals/index.php', 'icon' => 'target', 'current' => false],
    ['label' => 'Analisis', 'path' => 'src/app/dashboard/analytics/index.php', 'icon' => 'chart-pie', 'current' => false],
    ['label' => 'Profil', 'path' => 'src/app/dashboard/profile/index.php', 'icon' => 'user', 'current' => false],
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>Anggaran - HartaKu</title>

    <link rel="icon" type="image/png" href="../../../../public/logo.png" />
    <link rel="stylesheet" href="../../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../assets/js/auth.js" defer></script>
    <script src="../../../assets/js/budgets.js" defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
      rel="stylesheet"
    />
</head>

<body class="min-h-screen bg-[var(--background)] text-[var(--foreground)] antialiased">
    <header class="sticky top-0 z-40 flex items-center justify-between border-b border-[var(--border)] bg-[var(--background)] px-4 py-3 backdrop-blur lg:hidden">
        <a href="<?= e(appUrl('src/app/dashboard/index.php')) ?>" class="flex items-center gap-2.5 text-base font-semibold">
            <span class="b-pri grid size-8 place-items-center rounded-lg">
                <re-icon icon="wallet" size="16" aria-hidden="true"></re-icon>
            </span>
            HartaKu
        </a>
        <button
            type="button"
            class="btn b-out ico border border-[var(--border)]"
            aria-label="Buka navigasi"
            aria-controls="app-sidebar"
            aria-expanded="false"
            data-sidebar-toggle
        >
            <re-icon icon="menu" size="18" aria-hidden="true"></re-icon>
        </button>
    </header>

    <div
        class="fixed inset-0 z-40 hidden bg-black/40 lg:hidden"
        data-sidebar-overlay
        aria-hidden="true"
    ></div>

    <aside
        id="app-sidebar"
        class="fixed inset-y-3 left-3 z-50 flex w-64 -translate-x-[115%] flex-col gap-2 overflow-y-auto rounded-2xl border border-[var(--sidebar-border)] bg-[var(--sidebar)] p-4 text-[var(--sidebar-foreground)] shadow-lg transition-transform duration-300 data-[open=true]:translate-x-0 lg:translate-x-0"
        aria-label="Navigasi samping"
    >
        <div class="flex items-center justify-between">
            <a href="<?= e(appUrl('src/app/dashboard/index.php')) ?>" class="flex items-center gap-2.5 text-base font-semibold no-underline">
                <span class="b-pri grid size-8 place-items-center rounded-lg">
                    <re-icon icon="wallet" size="16" aria-hidden="true"></re-icon>
                </span>
                HartaKu
            </a>
        </div>

        <nav class="nav mt-3 flex flex-col gap-0.5" aria-label="Navigasi utama">
            <?php foreach ($navItems as $navItem): ?>
                <a
                    href="<?= e(appUrl($navItem['path'])) ?>"
                    <?php if ($navItem['current']): ?>
                        aria-current="page"
                        class="rounded-full bg-[var(--accent)] font-medium text-[var(--accent-foreground)]"
                    <?php endif; ?>
                >
                    <re-icon icon="<?= e($navItem['icon']) ?>" size="16" aria-hidden="true"></re-icon>
                    <?= e($navItem['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="mt-auto flex items-center gap-3 rounded-xl border border-[var(--border)] p-2">
            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-[var(--muted)] text-sm font-semibold" aria-hidden="true">
                <?= e($initials) ?>
            </span>
            <div class="min-w-0 flex-1 text-sm">
                <b class="block truncate"><?= e($displayName) ?></b>
                <span class="block truncate text-xs text-[var(--muted-foreground)]"><?= e($displayEmail) ?></span>
            </div>
            <form method="post" action="<?= e(appUrl('src/app/(public)/auth/logout/')) ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <button type="submit" class="btn b-gho ico" aria-label="Keluar" title="Keluar">
                    <re-icon icon="arrow-right-up" size="16" aria-hidden="true"></re-icon>
                </button>
            </form>
        </div>
    </aside>

    <main class="px-4 pb-16 pt-6 lg:ml-72 lg:px-10">
        <div class="mx-auto max-w-6xl">
            <header class="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Anggaran</h1>
                    <p class="mt-1 text-sm text-[var(--muted-foreground)]">Kelola batas anggaran per kategori pengeluaran.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        href="<?= e($periodUrl . '&create=1') ?>"
                        class="btn b-pri"
                        data-open-dialog="budget-dialog"
                    >
                        <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                        Tambah Anggaran
                    </a>
                </div>
            </header>

            <?php if ($state['errors'] !== []): ?>
                <div class="alert mb-4" role="alert">
                    <re-icon icon="alert-circle" size="18" class="mt-0.5 shrink-0 text-[var(--destructive)]" aria-hidden="true"></re-icon>
                    <div>
                        <p class="font-medium">Periksa kembali data berikut.</p>
                        <ul class="mt-1 list-inside list-disc space-y-1">
                            <?php foreach ($state['errors'] as $message): ?>
                                <li><?= e($message) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <section aria-labelledby="budget-summary-heading" class="mb-4">
                <h2 id="budget-summary-heading" class="sr-only">Ringkasan anggaran</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="card p-4">
                        <span class="text-sm text-[var(--muted-foreground)]">Total batas anggaran</span>
                        <b id="budget-summary-limit" class="mt-1 block font-mono text-xl tabular-nums"><?= e($formatRupiah($totalLimit)) ?></b>
                    </div>
                    <div class="card p-4">
                        <span class="text-sm text-[var(--muted-foreground)]">Total realisasi</span>
                        <b id="budget-summary-realisation" class="mt-1 block font-mono text-xl tabular-nums text-rose-500"><?= e($formatRupiah($totalRealisation)) ?></b>
                    </div>
                    <div class="card p-4">
                        <span class="text-sm text-[var(--muted-foreground)]">Total sisa</span>
                        <b id="budget-summary-remaining" class="mt-1 block font-mono text-xl tabular-nums<?= $totalRemaining < 0 ? ' text-rose-500' : ' text-emerald-500' ?>"><?= e($formatRupiah($totalRemaining)) ?></b>
                    </div>
                    <div class="card p-4">
                        <span class="text-sm text-[var(--muted-foreground)]">Kategori melebihi anggaran</span>
                        <b id="budget-summary-over" class="mt-1 block font-mono text-xl tabular-nums"><?= e((string) $overCount) ?></b>
                    </div>
                </div>
            </section>

            <section aria-labelledby="budget-filter-heading" class="card mb-4">
                <h2 id="budget-filter-heading" class="text-base font-semibold">Filter Periode</h2>
                <form method="get" action="" id="budget-filter" class="mt-4">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto] lg:items-end">
                        <div>
                            <label for="month" class="fl mb-1.5">Bulan</label>
                            <select id="month" name="month" class="inp">
                                <?php foreach ($monthNames as $number => $name): ?>
                                    <option value="<?= e((string) $number) ?>"<?= $filters['month'] === $number ? ' selected' : '' ?>><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="year" class="fl mb-1.5">Tahun</label>
                            <input id="year" name="year" type="number" min="1900" max="2100" value="<?= e((string) $filters['year']) ?>" class="inp">
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="submit" class="btn b-pri">Filter</button>
                            <a href="<?= e($baseBudgetUrl) ?>" class="btn b-out border border-[var(--border)]">Atur Ulang</a>
                        </div>
                    </div>
                </form>
            </section>

            <section aria-labelledby="budgets-heading">
                <h2 id="budgets-heading" class="mb-3 text-base font-semibold">Daftar Anggaran</h2>
                <?php if ($budgets === []): ?>
                    <div
                        id="budgets-empty"
                        class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--card)] p-10 text-center"
                        role="status"
                    >
                        <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                            <re-icon icon="wallet" size="22"></re-icon>
                        </span>
                        <p class="mt-3 font-semibold">Belum ada anggaran.</p>
                        <p class="mt-1 text-sm text-[var(--muted-foreground)]">Tetapkan batas untuk kategori pengeluaran pada periode ini.</p>
                        <a
                            href="<?= e($periodUrl . '&create=1') ?>"
                            class="btn b-pri mt-4"
                            data-open-dialog="budget-dialog"
                        >
                            <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                            Tambah Anggaran
                        </a>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto rounded-2xl border border-[var(--border)] bg-[var(--card)]">
                        <table id="budgets-list" class="w-full min-w-[52rem] text-sm">
                            <caption class="sr-only">Daftar anggaran bulan <?= e($monthNames[$filters['month']]) ?> tahun <?= e((string) $filters['year']) ?></caption>
                            <thead class="bg-[var(--muted)] text-left text-xs text-[var(--muted-foreground)]">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-medium">Kategori</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Bulan</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Tahun</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">Batas</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">Realisasi</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">Sisa</th>
                                    <th scope="col" class="min-w-40 px-4 py-3 font-medium">Progres</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--border)]">
                                <?php foreach ($budgets as $budget): ?>
                                    <?php
                                    $percent = $budget['batas'] > 0 ? $budget['realisasi'] / $budget['batas'] * 100 : 0.0;
                                    $width = min(100.0, $percent);
                                    $barClass = $budget['is_over'] ? 'bg-rose-500' : ($percent >= 80 ? 'bg-amber-500' : 'bg-emerald-500');
                                    $statusClass = $budget['is_over'] ? 'bdg bd-er' : 'bdg bd-ok';
                                    $remainingClass = $budget['sisa'] < 0 ? 'text-rose-500' : '';
                                    $deleteLabel = $budget['category_name'] . ' (' . $formatRupiah((float) $budget['batas']) . ')';
                                    ?>
                                    <tr class="hover:bg-[var(--accent)]" data-budget-id="<?= e((string) $budget['id']) ?>">
                                        <td data-field="kategori" class="px-4 py-3 font-medium"><?= e($budget['category_name']) ?></td>
                                        <td data-field="bulan" class="whitespace-nowrap px-4 py-3 text-[var(--muted-foreground)]"><?= e((string) $budget['bulan']) ?></td>
                                        <td data-field="tahun" class="whitespace-nowrap px-4 py-3 text-[var(--muted-foreground)]"><?= e((string) $budget['tahun']) ?></td>
                                        <td data-field="batas" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e($formatRupiah((float) $budget['batas'])) ?></td>
                                        <td data-field="realisasi" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e($formatRupiah((float) $budget['realisasi'])) ?></td>
                                        <td data-field="sisa" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums <?= e($remainingClass) ?>"><?= e($formatRupiah((float) $budget['sisa'])) ?></td>
                                        <td data-field="progres" class="min-w-40 px-4 py-3">
                                            <div class="h-2 overflow-hidden rounded-full bg-[var(--muted)]" role="progressbar" aria-valuenow="<?= e((string) (int) round($percent)) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progres realisasi <?= e($budget['category_name']) ?>">
                                                <i class="block h-full rounded-full <?= e($barClass) ?>" style="width: <?= e(number_format($width, 2, '.', '')) ?>%"></i>
                                            </div>
                                            <span class="hint mt-1 block font-mono tabular-nums"><?= e((string) (int) round($percent)) ?>%</span>
                                        </td>
                                        <td data-field="status" class="whitespace-nowrap px-4 py-3">
                                            <span class="<?= e($statusClass) ?>"><?= e($budget['is_over'] ? 'Melebihi anggaran' : 'Dalam batas') ?></span>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <div class="inline-flex items-center justify-end gap-1">
                                                <a
                                                    href="<?= e($periodUrl . '&edit=' . (string) $budget['id']) ?>"
                                                    class="btn b-gho ico"
                                                    aria-label="Ubah anggaran"
                                                    title="Ubah"
                                                >
                                                    <re-icon icon="pen" size="16" aria-hidden="true"></re-icon>
                                                    <span class="sr-only">Ubah</span>
                                                </a>
                                                <form method="post" action="" class="inline-flex">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="budget_id" value="<?= e((string) $budget['id']) ?>">
                                                    <input type="hidden" name="month" value="<?= e((string) $filters['month']) ?>">
                                                    <input type="hidden" name="year" value="<?= e((string) $filters['year']) ?>">
                                                    <button
                                                        type="submit"
                                                        class="btn b-gho ico"
                                                        aria-label="Hapus anggaran"
                                                        title="Hapus"
                                                        data-delete-trigger
                                                        data-budget-label="<?= e($deleteLabel) ?>"
                                                    >
                                                        <re-icon icon="trash" size="16" aria-hidden="true"></re-icon>
                                                        <span class="sr-only">Hapus</span>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <dialog
        id="budget-dialog"
        class="max-h-[90vh] overflow-y-auto"
        aria-labelledby="budget-dialog-title"
        aria-describedby="budget-dialog-description"
        <?= $openBudgetDialog ? ' open data-auto-open="true"' : '' ?>
    >
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="budget-dialog-title" class="text-lg font-semibold">
                    <?= $editing !== null ? 'Ubah Anggaran' : 'Tambah Anggaran' ?>
                </h2>
                <p id="budget-dialog-description" class="mt-1 text-sm text-[var(--muted-foreground)]">
                    <?= $editing !== null ? 'Perbarui batas anggaran yang tersimpan.' : 'Tetapkan batas untuk kategori pengeluaran.' ?>
                </p>
            </div>
            <button
                type="button"
                class="btn b-gho ico"
                data-close-dialog="budget-dialog"
                aria-label="Tutup dialog"
                title="Tutup"
            >
                <re-icon icon="close" size="16" aria-hidden="true"></re-icon>
            </button>
        </div>

        <?php if ($hasBudgetFormErrors): ?>
            <div class="alert mt-4" role="alert">
                <re-icon icon="alert-circle" size="18" class="mt-0.5 shrink-0 text-[var(--destructive)]" aria-hidden="true"></re-icon>
                <ul class="list-inside list-disc space-y-1">
                    <?php foreach ($state['errors'] as $message): ?>
                        <li><?= e($message) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="" class="mt-4 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="<?= $editing !== null ? 'update' : 'create' ?>">
            <?php if ($editing !== null): ?>
                <input type="hidden" name="budget_id" value="<?= e((string) $editing['id']) ?>">
            <?php endif; ?>

            <div>
                <label for="category_id" class="fl mb-1.5">Kategori</label>
                <select id="category_id" name="category_id" class="inp" required>
                    <option value="">Pilih kategori pengeluaran</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e((string) $category['id']) ?>"<?= $old['category_id'] === (string) $category['id'] ? ' selected' : '' ?>><?= e($category['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="bulan" class="fl mb-1.5">Bulan</label>
                    <select id="bulan" name="bulan" class="inp" required>
                        <?php foreach ($monthNames as $number => $name): ?>
                            <option value="<?= e((string) $number) ?>"<?= $formMonth === $number ? ' selected' : '' ?>><?= e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="tahun" class="fl mb-1.5">Tahun</label>
                    <input id="tahun" name="tahun" type="number" required min="2000" max="2100" value="<?= e($formYear) ?>" class="inp">
                </div>
            </div>

            <div>
                <label for="batas" class="fl mb-1.5">Batas anggaran</label>
                <input
                    id="batas"
                    name="batas"
                    type="number"
                    required
                    min="0"
                    step="0.01"
                    value="<?= e($old['batas']) ?>"
                    placeholder="0"
                    class="inp"
                    aria-describedby="batas-hint"
                >
                <p id="batas-hint" class="hint mt-1.5">Harus lebih besar dari 0.</p>
            </div>

            <div class="flex flex-wrap justify-end gap-2 pt-1">
                <a href="<?= e($periodUrl) ?>" class="btn b-gho">Batal</a>
                <button type="submit" class="btn b-pri">
                    <?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Anggaran' ?>
                </button>
            </div>
        </form>
    </dialog>

    <dialog
        id="delete-dialog"
        class="max-h-[90vh] overflow-y-auto"
        aria-labelledby="delete-dialog-title"
        aria-describedby="delete-dialog-description"
    >
        <div class="flex items-start gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-[var(--muted)] text-[var(--destructive)]" aria-hidden="true">
                <re-icon icon="trash" size="20"></re-icon>
            </span>
            <div>
                <h2 id="delete-dialog-title" class="text-lg font-semibold">Hapus Anggaran?</h2>
                <p id="delete-dialog-description" class="mt-1 text-sm text-[var(--muted-foreground)]">
                    Anggaran yang dipilih akan dihapus dan tidak dapat dikembalikan.
                </p>
            </div>
        </div>
        <p class="mt-3 rounded-lg border border-[var(--border)] bg-[var(--muted)] px-3 py-2 text-sm font-medium" data-delete-target></p>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" class="btn b-out border border-[var(--border)]" data-close-dialog="delete-dialog">Batal</button>
            <button type="button" class="btn b-des" data-confirm-delete>Hapus</button>
        </div>
    </dialog>

    <div class="toast-stack" aria-live="polite" aria-atomic="true">
        <?php if ($error): ?>
            <div class="toast toast-error" role="alert">
                <re-icon icon="alert-circle" class="toast-icon" aria-hidden="true"></re-icon>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="toast toast-success" role="status">
                <re-icon icon="check-circle" class="toast-icon" aria-hidden="true"></re-icon>
                <span><?= e($success) ?></span>
            </div>
        <?php endif; ?>
    </div>
</body>

</html>
