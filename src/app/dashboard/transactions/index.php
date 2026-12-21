<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../shared/layout.php';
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
$pageResult = getTransactionPageForUser($pdo, $userId, $filters, $_GET['page'] ?? '1');
$transactions = $pageResult['items'];
$summary = $pageResult['summary'];
$pagination = $pageResult['pagination'];
$error = getFlash('error');
$success = getFlash('success');

$formatRupiah = static function (float $amount): string {
    return 'Rp ' . number_format($amount, 2, ',', '.');
};

$baseTransactionUrl = appUrl('src/app/dashboard/transactions/index.php');
$buildPageUrl = static function (int $page) use ($filters, $baseTransactionUrl): string {
    $params = [];
    if ($filters['type'] !== '') {
        $params['type'] = $filters['type'];
    }
    if ($filters['category_id'] > 0) {
        $params['category_id'] = $filters['category_id'];
    }
    if ($filters['date_from'] !== '') {
        $params['date_from'] = $filters['date_from'];
    }
    if ($filters['date_to'] !== '') {
        $params['date_to'] = $filters['date_to'];
    }
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    $params['page'] = $page;

    return $baseTransactionUrl . '?' . http_build_query($params);
};
$paginationInfo = $pagination['total'] === 0
    ? 'Menampilkan 0 dari 0'
    : 'Menampilkan ' . ($pagination['offset'] + 1) . '–' . ($pagination['offset'] + count($transactions)) . ' dari ' . $pagination['total'];
$pageNumbers = [];
if ($pagination['total_pages'] > 1) {
    $pageNumbers = array_values(array_unique(array_filter(
        [1, $pagination['total_pages'], $pagination['page'] - 1, $pagination['page'], $pagination['page'] + 1],
        static fn (int $number): bool => $number >= 1 && $number <= $pagination['total_pages']
    )));
    sort($pageNumbers);
}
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

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>Transaksi - HartaKu</title>

    <link rel="icon" type="image/png" href="<?= e(appUrl('public/logo.png')) ?>" />
    <link rel="stylesheet" href="../../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../assets/js/auth.js" defer></script>
    <script src="../../../assets/js/sidebar.js" defer></script>
    <script src="../../../assets/js/transactions.js" defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
        href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
        rel="stylesheet" />
</head>

<body class="min-h-screen bg-[var(--background)] text-[var(--foreground)] antialiased">
    <?php renderAppSidebar('transactions'); ?>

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
                <h2 id="transaction-summary-heading" class="sr-only">Ringkasan transaksi</h2>
                <div class="grid gap-3 py-5 sm:grid-cols-3">
                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-sky-700 to-sky-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Transaksi Ditampilkan</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="receipt" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="transaction-summary-count" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e((string) $summary['count']) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Jumlah seluruh transaksi sesuai filter dan pencarian saat ini.</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-emerald-700 to-emerald-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Total Pemasukan</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="arrow-right-up" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="transaction-summary-income" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e($formatRupiah($summary['total_income'])) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Total nominal uang masuk dari seluruh transaksi sesuai filter.</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-rose-700 to-rose-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Total Pengeluaran</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="arrow-right-down" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="transaction-summary-expense" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e($formatRupiah($summary['total_expense'])) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Total nominal uang keluar dari seluruh transaksi sesuai filter.</p>
                        </div>
                    </div>
                </div>
            </section>



            <section aria-labelledby="transaction-filter-heading" class="card mb-4">
                <h2 id="transaction-filter-heading" class="text-base font-semibold">Filter &amp; Pencarian</h2>
                <form method="get" action="" id="transaction-filter" class="mt-4 space-y-4">
                    <div class="grid gap-3 lg:grid-cols-6">
                        <div class="lg:col-span-4">
                            <label for="q" class="fl mb-1.5">Kata kunci</label>
                            <input
                                id="q"
                                name="q"
                                type="search"
                                maxlength="100"
                                value="<?= e($filters['q']) ?>"
                                placeholder="Cari catatan atau nama kategori"
                                class="inp"
                                aria-describedby="q-hint">
                            <p id="q-hint" class="hint mt-1.5">Cari berdasarkan catatan atau nama kategori.</p>
                        </div>
                        <div class="flex items-center gap-2 lg:col-span-2">
                            <button type="submit" class="btn b-pri w-full">
                                <re-icon icon="search" size="16" aria-hidden="true"></re-icon>
                                Cari
                            </button>
                            <a href="<?= e($baseTransactionUrl) ?>" class="btn b-out w-full border border-[var(--border)]">Atur Ulang</a>
                        </div>
                    </div>

                    <details
                        id="transaction-advanced-filter"
                        class="rounded-xl border border-[var(--border)] p-3"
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
                <p id="transaction-pagination-info" class="mb-3 text-sm text-[var(--muted-foreground)]"><?= e($paginationInfo) ?></p>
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
                                <?php $index = $pagination['offset'] + 1; ?>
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

                <?php if ($pagination['total_pages'] > 1): ?>
                    <nav aria-label="Navigasi halaman transaksi" class="mt-4 flex flex-wrap items-center gap-2">
                        <?php if ($pagination['page'] > 1): ?>
                            <a href="<?= e($buildPageUrl($pagination['page'] - 1)) ?>" class="btn b-out border border-[var(--border)]">Sebelumnya</a>
                        <?php else: ?>
                            <span class="btn b-out border border-[var(--border)] opacity-50" aria-disabled="true">Sebelumnya</span>
                        <?php endif; ?>

                        <?php $previousNumber = null; ?>
                        <?php foreach ($pageNumbers as $number): ?>
                            <?php if ($previousNumber !== null && $number > $previousNumber + 1): ?>
                                <span aria-hidden="true">…</span>
                            <?php endif; ?>
                            <?php if ($number === $pagination['page']): ?>
                                <a href="<?= e($buildPageUrl($number)) ?>" class="btn b-pri" aria-current="page"><?= e((string) $number) ?></a>
                            <?php else: ?>
                                <a href="<?= e($buildPageUrl($number)) ?>" class="btn b-out border border-[var(--border)]"><?= e((string) $number) ?></a>
                            <?php endif; ?>
                            <?php $previousNumber = $number; ?>
                        <?php endforeach; ?>

                        <?php if ($pagination['page'] < $pagination['total_pages']): ?>
                            <a href="<?= e($buildPageUrl($pagination['page'] + 1)) ?>" class="btn b-out border border-[var(--border)]">Berikutnya</a>
                        <?php else: ?>
                            <span class="btn b-out border border-[var(--border)] opacity-50" aria-disabled="true">Berikutnya</span>
                        <?php endif; ?>
                    </nav>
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