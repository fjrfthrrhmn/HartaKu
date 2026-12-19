<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../config/session.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../modules/transactions/transaction_actions.php';

requireAuth();
startSession();

$userId = currentUserId();
if ($userId === null) {
    requireAuth();
}

$pdo = getConnection();
$state = handleTransactionActions($pdo, $userId);
$editing = $state['editing'];
$old = $state['old'];
$filters = $state['filters'];
$categories = getCategoriesForUser($pdo, $userId);
$transactions = getTransactionsForUser($pdo, $userId, $filters);
$summary = summarizeTransactions($transactions);
$error = getFlash('error');
$success = getFlash('success');

$formatRupiah = static function (float $amount): string {
    return 'Rp ' . number_format($amount, 2, ',', '.');
};

$baseTransactionUrl = appUrl('src/app/dashboard/transactions/index.php');
$hasAdvancedFilters = $filters['type'] !== ''
    || $filters['category_id'] > 0
    || $filters['date_from'] !== ''
    || $filters['date_to'] !== '';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$postedAction = (string) ($_POST['action'] ?? '');
$isCreateRequest = isset($_GET['create']) && $_GET['create'] === '1';
$isTransactionFormPost = $requestMethod === 'POST' && in_array($postedAction, ['create', 'update'], true);
$openTransactionDialog = $editing !== null || $isCreateRequest || $isTransactionFormPost;
$hasTransactionFormErrors = $state['errors'] !== [] && ($isTransactionFormPost || $editing !== null);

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
    ['label' => 'Transaksi', 'path' => 'src/app/dashboard/transactions/index.php', 'icon' => 'receipt-text', 'current' => true],
    ['label' => 'Kategori', 'path' => 'src/app/dashboard/categories/index.php', 'icon' => 'layers', 'current' => false],
    ['label' => 'Anggaran', 'path' => 'src/app/dashboard/budgets/index.php', 'icon' => 'wallet', 'current' => false],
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
    <title>Transaksi - HartaKu</title>

    <link rel="icon" type="image/png" href="../../../../public/logo.png" />
    <link rel="stylesheet" href="../../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../assets/js/auth.js" defer></script>
    <script src="../../../assets/js/transactions.js" defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
        href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
        rel="stylesheet" />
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
            data-sidebar-toggle>
            <re-icon icon="menu" size="18" aria-hidden="true"></re-icon>
        </button>
    </header>

    <div
        class="fixed inset-0 z-40 hidden bg-black/40 lg:hidden"
        data-sidebar-overlay
        aria-hidden="true"></div>

    <aside
        id="app-sidebar"
        class="fixed inset-y-3 left-3 z-50 flex w-64 -translate-x-[115%] flex-col gap-2 overflow-y-auto rounded-2xl border border-[var(--sidebar-border)] bg-[var(--sidebar)] p-4 text-[var(--sidebar-foreground)] shadow-lg transition-transform duration-300 data-[open=true]:translate-x-0 lg:translate-x-0"
        aria-label="Navigasi samping">
        <div class="flex items-center justify-between">
            <a href="<?= e(appUrl('src/app/dashboard/index.php')) ?>" class="flex items-center gap-2.5 text-base font-semibold no-underline">
                <span class="b-pri grid size-8 place-items-center rounded-lg">
                    <img src="../../../../public/logo.png" alt="Logo" class="">
                </span>
                <div class="flex flex-col">
                    HartaKu
                    <small class="text-[var(--muted-foreground)]">Lorem Ipsum Dolor</small>
                </div>
            </a>
        </div>

        <hr class="dark:border-zinc-800 border-zinc-200 mt-3">

        <nav class="nav flex flex-col gap-0.5" aria-label="Navigasi utama">
            <?php foreach ($navItems as $navItem): ?>
                <a
                    href="<?= e(appUrl($navItem['path'])) ?>"
                    <?php if ($navItem['current']): ?>
                    aria-current="page"
                    class="rounded-full bg-[var(--sidebar-accent)] font-medium text-[var(--sidebar-primary)]"
                    <?php endif; ?>>
                    <re-icon icon="<?= e($navItem['icon']) ?>" size="16" aria-hidden="true"></re-icon>
                    <?= e($navItem['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <main class="px-4 pb-16 pt-6 lg:ml-72 lg:px-10">
        <div class="mx-auto max-w-6xl">
            <header class="mb-0 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Transaksi</h1>
                    <p class="mt-1 text-sm text-[var(--muted-foreground)]">Kelola transaksi pemasukan dan pengeluaran.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        href="<?= e($baseTransactionUrl . '?create=1') ?>"
                        class="btn b-pri"
                        data-open-dialog="transaction-dialog">
                        <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                        Tambah Transaksi
                    </a>
                </div>
            </header>

            <?php if ($state['errors'] !== []): ?>
                <div class="alert mt-4" role="alert">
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



            <section aria-labelledby="transaction-summary-heading" class="mb-5">
                <h2 id="transaction-summary-heading" class="sr-only">
                    Ringkasan transaksi
                </h2>

                <div class="grid gap-3 sm:grid-cols-3 py-5">

                    <!-- Total Transaksi -->
                    <div class="group relative overflow-hidden rounded-xl border border-[var(--border)] bg-gradient-to-tr from-sky-300 via-sky-200 to-white p-4 shadow-md transition-all duration-300 hover:-translate-y-1 hover:shadow-md dark:from-sky-800 dark:via-sky-900 dark:to-black">

                        <div class="relative flex items-center justify-between gap-3">
                            <span class="text-sm font-medium text-sky-800 dark:text-sky-300">
                                Transaksi Ditampilkan
                            </span>

                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-sky-500/15 text-sky-700 dark:bg-sky-400/15 dark:text-sky-300">
                                <re-icon icon="receipt" size="18"></re-icon>
                            </span>
                        </div>

                        <b id="transaction-summary-count"
                            class="relative mt-2 block font-mono text-2xl font-semibold tracking-tight tabular-nums text-sky-950 dark:text-sky-100">
                            <?= e((string) $summary['count']) ?>
                        </b>

                        <p class="relative mt-1 text-xs text-sky-800/70 dark:text-sky-300/70">
                            Total transaksi
                        </p>
                    </div>

                    <!-- Total Pemasukan -->
                    <div class="group relative overflow-hidden rounded-xl border border-[var(--border)] bg-gradient-to-tr from-emerald-300 via-emerald-200 to-white p-4 shadow-md transition-all duration-300 hover:-translate-y-1 hover:shadow-md dark:from-emerald-800 dark:via-emerald-900 dark:to-black">

                        <div class="relative flex items-center justify-between gap-3">
                            <span class="text-sm font-medium text-emerald-800 dark:text-emerald-300">
                                Total Pemasukan
                            </span>

                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                                <re-icon icon="course-up" size="18"></re-icon>
                            </span>
                        </div>

                        <b id="transaction-summary-income"
                            class="relative mt-2 block font-mono text-2xl font-semibold tracking-tight tabular-nums text-emerald-950 dark:text-emerald-100">
                            <?= e($formatRupiah($summary['total_income'])) ?>
                        </b>

                        <p class="relative mt-1 text-xs text-emerald-800/70 dark:text-emerald-300/70">
                            Total uang masuk
                        </p>
                    </div>

                    <!-- Total Pengeluaran -->
                    <div class="group relative overflow-hidden rounded-xl border border-[var(--border)] dark:border-none bg-gradient-to-tr from-rose-300 via-rose-200 to-white p-4 shadow-md transition-all duration-300 hover:-translate-y-1 hover:shadow-md dark:from-rose-800 dark:via-rose-900 dark:to-black">

                        <div class="relative flex items-center justify-between gap-3">
                            <span class="text-sm font-medium text-rose-800 dark:text-rose-300">
                                Total Pengeluaran
                            </span>

                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-rose-500/15 text-rose-700 dark:bg-rose-400/15 dark:text-rose-300">
                                <re-icon icon="course-down" size="18"></re-icon>
                            </span>
                        </div>

                        <b id="transaction-summary-expense"
                            class="relative mt-2 block font-mono text-2xl font-semibold tracking-tight tabular-nums text-rose-950 dark:text-rose-100">
                            <?= e($formatRupiah($summary['total_expense'])) ?>
                        </b>

                        <p class="relative mt-1 text-xs text-rose-800/70 dark:text-rose-300/70">
                            Total uang keluar
                        </p>
                    </div>

                </div>
            </section>



            <section aria-labelledby="transaction-filter-heading" class="mb-4">
                <!-- <h2 id="transaction-filter-heading" class="text-base font-semibold">Filter dan Pencarian</h2> -->
                <form method="get" action="" id="transaction-filter" class="space-y-4">
                    <div class="grid gap-3 lg:grid-cols-6">
                        <div class="lg:col-span-4">
                            <label for="q" class="fl mb-1.5">Kata kunci</label>
                            <div class="relative">
                                <input
                                    id="q"
                                    name="q"
                                    type="search"
                                    maxlength="100"
                                    value="<?= e($filters['q']) ?>"
                                    placeholder="Cari catatan atau nama kategori"
                                    class="inp pl-9"
                                    aria-describedby="q-hint">
                            </div>
                            <p id="q-hint" class="hint mt-1.5">Cari berdasarkan catatan atau nama kategori.</p>
                        </div>
                        <div class="flex flex- items-center gap-2 lg:col-span-2">
                            <button type="submit" class="btn b-pri w-full">
                                <re-icon icon="search" size="16" aria-hidden="true"></re-icon>
                                Cari
                            </button>
                            <a href="<?= e($baseTransactionUrl) ?>" class="btn b-out border border-[var(--border)] w-full">Atur Ulang</a>
                        </div>
                    </div>

                    <details
                        id="transaction-advanced-filter"
                        class="rounded-xl border border-[var(--border)] p-3 card"
                        <?= $hasAdvancedFilters ? ' open' : '' ?>>
                        <summary class="cursor-pointer text-sm font-medium">Semua filter</summary>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <label for="type" class="fl mb-1.5">Tipe</label>
                                <select id="type" name="type" class="inp">
                                    <option value="" <?= $filters['type'] === '' ? ' selected' : '' ?>>Semua tipe</option>
                                    <option value="pemasukan" <?= $filters['type'] === 'pemasukan' ? ' selected' : '' ?>>Pemasukan</option>
                                    <option value="pengeluaran" <?= $filters['type'] === 'pengeluaran' ? ' selected' : '' ?>>Pengeluaran</option>
                                </select>
                            </div>
                            <div>
                                <label for="filter_category_id" class="fl mb-1.5">Kategori</label>
                                <select id="filter_category_id" name="category_id" class="inp">
                                    <option value="">Semua kategori</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= e((string) $category['id']) ?>" <?= $filters['category_id'] === $category['id'] ? ' selected' : '' ?>><?= e($category['nama']) ?> (<?= e($category['tipe']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="date_from" class="fl mb-1.5">Tanggal mulai</label>
                                <input id="date_from" name="date_from" type="date" value="<?= e($filters['date_from']) ?>" class="inp">
                            </div>
                            <div>
                                <label for="date_to" class="fl mb-1.5">Tanggal akhir</label>
                                <input id="date_to" name="date_to" type="date" value="<?= e($filters['date_to']) ?>" class="inp">
                            </div>
                        </div>
                    </details>
                </form>
            </section>

            <section aria-labelledby="transactions-heading">
                <h2 id="transactions-heading" class="mb-3 text-base font-semibold">Daftar Transaksi</h2>
                <?php if ($transactions === []): ?>
                    <div
                        id="transactions-empty"
                        class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--card)] p-10 text-center"
                        role="status">
                        <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                            <re-icon icon="empty-wallet" size="22"></re-icon>
                        </span>
                        <p class="mt-3 font-semibold">Belum ada transaksi.</p>
                        <p class="mt-1 text-sm text-[var(--muted-foreground)]">Ubah filter atau catat transaksi pertama Anda.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto rounded-2xl border border-[var(--border)] bg-[var(--card)]">
                        <table id="transactions-list" class="w-full min-w-[44rem] text-sm">
                            <caption class="sr-only">Daftar transaksi pemasukan dan pengeluaran</caption>
                            <thead class="bg-[var(--muted)] text-left text-xs text-[var(--muted-foreground)]">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-medium">ID</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Tanggal</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Tipe</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Kategori</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">Jumlah</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Catatan</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--border)]">
                                <?php $index = 1; ?>
                                <?php foreach ($transactions as $transaction): ?>
                                    <?php
                                    $isIncome = $transaction['category_type'] === 'pemasukan';
                                    $typeLabel = $isIncome ? 'Pemasukan' : 'Pengeluaran';
                                    $typeClass = $isIncome ? 'bdg bd-ok' : 'bdg bd-er';
                                    $typeAttribute = $isIncome ? 'pemasukan' : 'pengeluaran';
                                    $amountClass = $isIncome ? 'text-emerald-500' : 'text-rose-500';
                                    $noteText = $transaction['catatan'] ?? '-';
                                    $labelBase = trim((string) ($transaction['catatan'] ?? ''));
                                    if ($labelBase === '') {
                                        $labelBase = (string) $transaction['category_name'];
                                    }
                                    $deleteLabel = $labelBase . ' (' . $formatRupiah((float) $transaction['jumlah']) . ')';
                                    ?>
                                    <tr class="hover:bg-[var(--accent)]" data-transaction-id="<?= e((string) $transaction['id']) ?>">
                                        <td data-field="tipe" class="whitespace-nowrap px-4 py-3">
                                            <span><?= e($index++) ?></span>
                                        </td>
                                        <td data-field="tanggal" class="whitespace-nowrap px-4 py-3 text-[var(--muted-foreground)]">
                                            <time datetime="<?= e($transaction['tanggal']) ?>"><?= e($transaction['tanggal']) ?></time>
                                        </td>
                                        <td data-field="tipe" class="whitespace-nowrap px-4 py-3">
                                            <span class="<?= e($typeClass) ?>" data-type="<?= e($typeAttribute) ?>"><?= e($typeLabel) ?></span>
                                        </td>
                                        <td data-field="kategori" class="px-4 py-3"><?= e($transaction['category_name']) ?></td>
                                        <td data-field="jumlah" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums <?= e($amountClass) ?>">
                                            <?= e($formatRupiah((float) $transaction['jumlah'])) ?>
                                        </td>
                                        <td data-field="catatan" class="px-4 py-3 text-[var(--muted-foreground)]"><?= e($noteText) ?></td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <div class="inline-flex items-center justify-end gap-1">
                                                <a
                                                    href="<?= e($baseTransactionUrl . '?edit=' . (string) $transaction['id']) ?>"
                                                    class="btn b-gho ico"
                                                    aria-label="Ubah transaksi"
                                                    title="Ubah">
                                                    <re-icon icon="pen" size="16" aria-hidden="true"></re-icon>
                                                    <span class="sr-only">Ubah</span>
                                                </a>
                                                <form method="post" action="" class="inline-flex">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="transaction_id" value="<?= e((string) $transaction['id']) ?>">
                                                    <button
                                                        type="submit"
                                                        class="btn b-gho ico"
                                                        aria-label="Hapus transaksi"
                                                        title="Hapus"
                                                        data-delete-trigger
                                                        data-transaction-label="<?= e($deleteLabel) ?>">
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
        id="transaction-dialog"
        class="max-h-[90vh] overflow-y-auto"
        aria-labelledby="transaction-dialog-title"
        aria-describedby="transaction-dialog-description"
        <?= $openTransactionDialog ? ' open data-auto-open="true"' : '' ?>>
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="transaction-dialog-title" class="text-lg font-semibold">
                    <?= $editing !== null ? 'Ubah Transaksi' : 'Tambah Transaksi' ?>
                </h2>
                <p id="transaction-dialog-description" class="mt-1 text-sm text-[var(--muted-foreground)]">
                    <?= $editing !== null ? 'Perbarui data transaksi yang tersimpan.' : 'Catat pemasukan atau pengeluaran.' ?>
                </p>
            </div>
            <button
                type="button"
                class="btn b-gho ico"
                data-close-dialog="transaction-dialog"
                aria-label="Tutup dialog"
                title="Tutup">
                <re-icon icon="x" size="16" aria-hidden="true"></re-icon>
            </button>
        </div>

        <?php if ($hasTransactionFormErrors): ?>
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
                <input type="hidden" name="transaction_id" value="<?= e((string) $editing['id']) ?>">
            <?php endif; ?>

            <div>
                <label for="category_id" class="fl mb-1.5">Kategori</label>
                <select id="category_id" name="category_id" class="inp" required>
                    <option value="">Pilih kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e((string) $category['id']) ?>" <?= $old['category_id'] === (string) $category['id'] ? ' selected' : '' ?>><?= e($category['nama']) ?> (<?= e($category['tipe']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="jumlah" class="fl mb-1.5">Jumlah</label>
                <input
                    id="jumlah"
                    name="jumlah"
                    type="number"
                    required
                    min="0"
                    step="0.01"
                    value="<?= e($old['jumlah']) ?>"
                    placeholder="0"
                    class="inp"
                    aria-describedby="jumlah-hint">
                <p id="jumlah-hint" class="hint mt-1.5">Harus lebih besar dari 0.</p>
            </div>

            <div>
                <label for="tanggal" class="fl mb-1.5">Tanggal</label>
                <input id="tanggal" name="tanggal" type="date" required value="<?= e($old['tanggal']) ?>" class="inp">
            </div>

            <div>
                <label for="catatan" class="fl mb-1.5">Catatan</label>
                <input
                    id="catatan"
                    name="catatan"
                    type="text"
                    maxlength="255"
                    value="<?= e($old['catatan']) ?>"
                    placeholder="Opsional"
                    class="inp">
            </div>

            <div class="flex flex-wrap justify-end gap-2 pt-1">
                <a href="<?= e($baseTransactionUrl) ?>" class="btn b-gho">Batal</a>
                <button type="submit" class="btn b-pri">
                    <?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Transaksi' ?>
                </button>
            </div>
        </form>
    </dialog>

    <dialog
        id="delete-dialog"
        class="max-h-[90vh] overflow-y-auto"
        aria-labelledby="delete-dialog-title"
        aria-describedby="delete-dialog-description">
        <div class="flex items-start gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-[var(--muted)] text-[var(--destructive)]" aria-hidden="true">
                <re-icon icon="trash" size="20"></re-icon>
            </span>
            <div>
                <h2 id="delete-dialog-title" class="text-lg font-semibold">Hapus Transaksi?</h2>
                <p id="delete-dialog-description" class="mt-1 text-sm text-[var(--muted-foreground)]">
                    Transaksi yang dipilih akan dihapus dan tidak dapat dikembalikan.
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