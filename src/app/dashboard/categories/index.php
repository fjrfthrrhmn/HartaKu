<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../shared/layout.php';
require_once __DIR__ . '/../../../config/session.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../modules/categories/category_actions.php';

requireAuth();
startSession();

$userId = currentUserId();
if ($userId === null) {
    requireAuth();
}

$pdo = getConnection();
$state = handleCategoryActions($pdo, $userId);
$editing = $state['editing'];
$old = $state['old'];
$filterType = $state['filter_type'];
$data = getCategoryListForUser($pdo, $userId, $filterType);
$categories = $data['items'];
$summary = $data['summary'];
$error = getFlash('error');
$success = getFlash('success');

$now = new DateTimeImmutable();
$periodLabel = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
][(int) $now->format('n')] . ' ' . $now->format('Y');
$categoryGradients = [
    ['#1d4ed8', '#22d3ee'],
    ['#6d28d9', '#e879f9'],
    ['#047857', '#4ade80'],
    ['#b45309', '#fbbf24'],
    ['#be123c', '#fb7185'],
    ['#0369a1', '#7dd3fc'],
    ['#a21caf', '#f0abfc'],
];
$formatRupiah = static function (float $amount): string {
    $formatted = 'Rp ' . number_format($amount, 2, ',', '.');
    $pos = strrpos($formatted, ',');
    if ($pos === false) {
        return $formatted;
    }
    return substr($formatted, 0, $pos) . '<span class="text-white/40">' . substr($formatted, $pos) . '</span>';
};

$baseCategoryUrl = appUrl('src/app/dashboard/categories/index.php');
$filterQuery = $filterType !== '' ? '?type=' . $filterType : '';
$listUrl = $baseCategoryUrl . $filterQuery;
$createUrl = $baseCategoryUrl . ($filterType !== '' ? '?type=' . $filterType . '&create=1' : '?create=1');
$editSuffix = $filterType !== '' ? '&type=' . $filterType : '';

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$postedAction = (string) ($_POST['action'] ?? '');
$isCreateRequest = isset($_GET['create']) && $_GET['create'] === '1';
$isCategoryFormPost = $requestMethod === 'POST' && in_array($postedAction, ['create', 'update'], true);
$openCategoryDialog = $editing !== null || $isCreateRequest || $isCategoryFormPost;
$hasCategoryFormErrors = $state['errors'] !== [] && $isCategoryFormPost;
$formType = $old['tipe'] !== '' ? $old['tipe'] : $filterType;

$typeTabs = [
    '' => ['label' => 'Semua', 'count' => $summary['total']],
    'pemasukan' => ['label' => 'Pemasukan', 'count' => $summary['pemasukan']],
    'pengeluaran' => ['label' => 'Pengeluaran', 'count' => $summary['pengeluaran']],
];

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>Kategori - HartaKu</title>

    <link rel="icon" type="image/png" href="<?= e(appUrl('public/logo.png')) ?>" />
    <link rel="stylesheet" href="../../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../assets/js/auth.js" defer></script>
    <script src="../../../assets/js/sidebar.js" defer></script>
    <script src="../../../assets/js/categories.js" defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
      rel="stylesheet" />
</head>

<body class="min-h-screen bg-[var(--background)] text-[var(--foreground)] antialiased">
    <?php renderAppSidebar('categories'); ?>

    <main class="px-4 pb-16 pt-6 lg:ml-72 lg:px-10">
        <div class="mx-auto max-w-6xl">
            <header class="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Kategori</h1>
                    <p class="mt-1 text-sm text-[var(--muted-foreground)]">Kelola kategori pemasukan dan pengeluaran.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        href="<?= e($createUrl) ?>"
                        class="btn b-pri"
                        data-open-dialog="category-dialog">
                        <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                        Tambah Kategori
                    </a>
                </div>
            </header>

            <?php if ($state['errors'] !== [] && !$hasCategoryFormErrors): ?>
                <div class="alert mb-4" role="alert">
                    <re-icon icon="alert-circle" size="18" class="mt-0.5 shrink-0 text-[var(--destructive)]" aria-hidden="true"></re-icon>
                    <ul class="list-inside list-disc space-y-1">
                        <?php foreach ($state['errors'] as $message): ?>
                            <li><?= e($message) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <section aria-labelledby="category-summary-heading" class="mb-4">
                <h2 id="category-summary-heading" class="sr-only">Ringkasan kategori</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-violet-700 to-violet-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Total kategori</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="layers" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="category-summary-total" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e((string) $summary['total']) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Jumlah seluruh kategori pemasukan dan pengeluaran yang tersedia.</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-emerald-700 to-emerald-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Kategori pemasukan</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="arrow-right-up" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="category-summary-income" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e((string) $summary['pemasukan']) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Jumlah kategori yang digunakan untuk mengelompokkan pemasukan.</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-rose-700 to-rose-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Kategori pengeluaran</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="arrow-right-down" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="category-summary-expense" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e((string) $summary['pengeluaran']) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Jumlah kategori yang digunakan untuk mengelompokkan pengeluaran.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section aria-labelledby="categories-heading">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 id="categories-heading" class="text-base font-semibold">Daftar Kategori</h2>
                    <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                        <nav class="inline-flex flex-wrap gap-1 rounded-full bg-[var(--muted)] p-1" aria-label="Filter tipe kategori" id="category-filter">
                            <?php foreach ($typeTabs as $value => $tab): ?>
                                <?php $isActive = $filterType === $value; ?>
                                <a
                                    href="<?= e($baseCategoryUrl . ($value !== '' ? '?type=' . $value : '')) ?>"
                                    class="tab"
                                    aria-selected="<?= $isActive ? 'true' : 'false' ?>"
                                    <?= $isActive ? ' aria-current="page"' : '' ?>>
                                    <?= e($tab['label']) ?>
                                    <span class="ml-1 font-mono text-xs tabular-nums opacity-70"><?= e((string) $tab['count']) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                        <div class="relative w-full sm:w-56">
                            <input id="category-search" type="search" class="inp pl-9" placeholder="Cari kategori" aria-label="Cari kategori" autocomplete="off">
                        </div>
                    </div>
                </div>

                <?php if ($categories === []): ?>
                    <div
                        id="categories-empty"
                        class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--card)] p-10 text-center"
                        role="status">
                        <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                            <re-icon icon="layers" size="22"></re-icon>
                        </span>
                        <?php if ($summary['total'] === 0): ?>
                            <p class="mt-3 font-semibold">Belum ada kategori.</p>
                            <p class="mt-1 text-sm text-[var(--muted-foreground)]">Tambahkan kategori pertama untuk mulai mencatat transaksi.</p>
                        <?php else: ?>
                            <p class="mt-3 font-semibold">Tidak ada kategori pada filter ini.</p>
                            <p class="mt-1 text-sm text-[var(--muted-foreground)]">Pilih tipe lain atau tambahkan kategori baru.</p>
                        <?php endif; ?>
                        <a
                            href="<?= e($createUrl) ?>"
                            class="btn b-pri mt-4"
                            data-open-dialog="category-dialog">
                            <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                            Tambah Kategori
                        </a>
                    </div>
                <?php else: ?>
                    <div id="categories-grid" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <?php foreach ($categories as $index => $category): ?>
                            <?php
                            $isIncome = $category['tipe'] === 'pemasukan';
                            $typeLabel = $isIncome ? 'Pemasukan' : 'Pengeluaran';
                            $txCount = (int) $category['transaction_count'];
                            $budgetCount = (int) $category['budget_count'];
                            $isUsed = $txCount > 0 || $budgetCount > 0;
                            $usageText = $txCount . ' transaksi, ' . $budgetCount . ' anggaran';
                            $countLabel = $txCount > 0 ? $txCount . ' transaksi' : 'belum ada transaksi';
                            $deleteLabel = $category['nama'] . ' (' . $typeLabel . ')';
                            $gradient = $categoryGradients[$index % count($categoryGradients)];
                            $transactionsUrl = appUrl('src/app/dashboard/transactions/index.php') . '?category_id=' . (int) $category['id'];
                            $editUrl = $baseCategoryUrl . '?edit=' . (int) $category['id'] . $editSuffix;
                            ?>
                            <article
                                class="rounded-[26px] bg-white dark:bg-zinc-950 p-2.5 text-white shadow-lg ring-2 ring-white/10 border border-[var(--border)]"
                                data-category-id="<?= e((string) $category['id']) ?>"
                                data-name="<?= e(mb_strtolower($category['nama'])) ?>">
                                <div class="flex items-start justify-between gap-3 px-3.5 pb-3.5 pt-3">
                                    <div class="min-w-0">
                                        <h3 class="truncate text-xl font-medium text-[var(--foreground)]" data-field="nama"><?= e($category['nama']) ?></h3>
                                        <p class="mt-0.5 text-sm text-[var(--foreground)]">
                                            <span data-field="tipe" data-type="<?= e($category['tipe']) ?>"><?= e($typeLabel) ?></span>
                                            — <?= e($countLabel) ?>
                                        </p>
                                        <p class="mt-1 text-xs text-zinc-500" data-field="penggunaan"><?= e($isUsed ? 'Dipakai di ' . $usageText . '.' : 'Belum dipakai di transaksi atau anggaran.') ?></p>
                                    </div>
                                    <div class="relative shrink-0">
                                        <button
                                            type="button"
                                            class="grid size-9 place-items-center rounded-full bg-white/10 transition hover:bg-white/20"
                                            data-menu-toggle
                                            aria-haspopup="menu"
                                            aria-expanded="false"
                                            aria-label="Aksi <?= e($category['nama']) ?>">
                                            <re-icon icon="menu" size="16" aria-hidden="true"></re-icon>
                                        </button>
                                        <div class="menu" role="menu">
                                            <a role="menuitem" href="<?= e($transactionsUrl) ?>">
                                                <re-icon icon="receipt-text" size="16" aria-hidden="true"></re-icon>
                                                Lihat transaksi
                                            </a>
                                            <a role="menuitem" href="<?= e($editUrl) ?>">
                                                <re-icon icon="pen" size="16" aria-hidden="true"></re-icon>
                                                Ubah
                                            </a>
                                            <form method="post" action="" class="m-0">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="category_id" value="<?= e((string) $category['id']) ?>">
                                                <input type="hidden" name="filter_type" value="<?= e($filterType) ?>">
                                                <button
                                                    type="submit"
                                                    role="menuitem"
                                                    class="text-[var(--destructive)]"
                                                    <?= $isUsed ? ' disabled title="Tidak dapat dihapus: dipakai ' . e($usageText) . '."' : '' ?>
                                                    data-delete-trigger
                                                    data-category-label="<?= e($deleteLabel) ?>">
                                                    <re-icon icon="trash" size="16" aria-hidden="true"></re-icon>
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <div class="grain relative h-44 overflow-hidden rounded-[20px] p-5" style="background: radial-gradient(70% 90% at 88% 15%, <?= e($gradient[1]) ?>, transparent 70%), radial-gradient(60% 80% at 8% 100%, <?= e($gradient[1]) ?>99, transparent 70%), linear-gradient(135deg, <?= e($gradient[0]) ?>, color-mix(in oklab, <?= e($gradient[0]) ?> 55%, black));">
                                    <div class="flex items-center justify-between">
                                        <div class="flex" aria-hidden="true">
                                            <span class="size-7 rounded-full bg-white/90"></span>
                                            <span class="-ml-3 size-7 rounded-full bg-white/25 ring-1 ring-white/50 backdrop-blur"></span>
                                        </div>
                                        <?php if ($isUsed): ?>
                                            <span class="inline-flex items-center gap-1 rounded-full bg-white/20 px-2.5 py-0.5 text-xs font-medium text-white">Dipakai</span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 rounded-full bg-white/20 px-2.5 py-0.5 text-xs font-medium text-white">Belum dipakai</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="absolute inset-x-5 bottom-5">
                                        <p class="text-3xl font-light tracking-tight"><?= $formatRupiah((float) $category['total_bulan']) ?></p>
                                        <p class="mt-0.5 text-sm text-white/80">Total <?= e($periodLabel) ?></p>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>

                        <a
                            href="<?= e($createUrl) ?>"
                            class="flex min-h-[18rem] flex-col items-center justify-center gap-2 rounded-[26px] text-sm text-[var(--muted-foreground)] transition hover:bg-[var(--accent)]"
                            style="border: 1px dashed var(--input);"
                            data-open-dialog="category-dialog">
                            <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)] text-[var(--foreground)]" aria-hidden="true">
                                <re-icon icon="plus" size="20"></re-icon>
                            </span>
                            Tambah kategori
                        </a>
                    </div>
                    <p id="category-search-empty" class="mt-3 hidden text-sm text-[var(--muted-foreground)]" role="status">Tidak ada kategori yang cocok dengan pencarian.</p>
                    <p class="hint mt-2">Kategori yang sudah dipakai transaksi atau anggaran tidak dapat dihapus.</p>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <dialog
        id="category-dialog"
        class="max-h-[90vh] overflow-y-auto"
        aria-labelledby="category-dialog-title"
        aria-describedby="category-dialog-description"
        <?= $openCategoryDialog ? ' data-auto-open="true" data-reset-url="' . e($listUrl) . '"' : '' ?>>
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="category-dialog-title" class="text-lg font-semibold">
                    <?= $editing !== null ? 'Ubah Kategori' : 'Tambah Kategori' ?>
                </h2>
                <p id="category-dialog-description" class="mt-1 text-sm text-[var(--muted-foreground)]">
                    <?= $editing !== null ? 'Perbarui nama atau tipe kategori.' : 'Buat kategori pemasukan atau pengeluaran.' ?>
                </p>
            </div>
            <button
                type="button"
                class="btn b-gho ico"
                data-close-dialog="category-dialog"
                aria-label="Tutup dialog"
                title="Tutup">
                <re-icon icon="x" size="16" aria-hidden="true"></re-icon>
            </button>
        </div>

        <?php if ($hasCategoryFormErrors): ?>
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
            <input type="hidden" name="filter_type" value="<?= e($filterType) ?>">
            <?php if ($editing !== null): ?>
                <input type="hidden" name="category_id" value="<?= e((string) $editing['id']) ?>">
            <?php endif; ?>

            <div>
                <label for="nama" class="fl mb-1.5">Nama kategori</label>
                <input
                    id="nama"
                    name="nama"
                    type="text"
                    required
                    maxlength="50"
                    autofocus
                    value="<?= e($old['nama']) ?>"
                    placeholder="Contoh: Makan &amp; Minum"
                    class="inp">
            </div>

            <div>
                <label for="tipe" class="fl mb-1.5">Tipe</label>
                <select id="tipe" name="tipe" class="inp" required>
                    <option value="">Pilih tipe</option>
                    <option value="pemasukan" <?= $formType === 'pemasukan' ? ' selected' : '' ?>>Pemasukan</option>
                    <option value="pengeluaran" <?= $formType === 'pengeluaran' ? ' selected' : '' ?>>Pengeluaran</option>
                </select>
            </div>

            <div class="flex flex-wrap justify-end gap-2 pt-1">
                <a href="<?= e($listUrl) ?>" class="btn b-gho">Batal</a>
                <button type="submit" class="btn b-pri">
                    <?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Kategori' ?>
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
                <h2 id="delete-dialog-title" class="text-lg font-semibold">Hapus Kategori?</h2>
                <p id="delete-dialog-description" class="mt-1 text-sm text-[var(--muted-foreground)]">
                    Kategori yang dipilih akan dihapus dan tidak dapat dikembalikan.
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
