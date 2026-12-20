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

    <link rel="icon" type="image/png" href="../../../../public/logo.png" />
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
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <h2 id="categories-heading" class="text-base font-semibold">Daftar Kategori</h2>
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
                    <div class="overflow-x-auto rounded-2xl border border-[var(--border)] bg-[var(--card)]">
                        <table id="categories-list" class="w-full min-w-[40rem] text-sm">
                            <caption class="sr-only">Daftar kategori pemasukan dan pengeluaran</caption>
                            <thead class="bg-[var(--muted)] text-left text-xs text-[var(--muted-foreground)]">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-medium">ID</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Nama</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Tipe</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Penggunaan</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--border)]">
                                <?php $index = 1; ?>
                                <?php foreach ($categories as $category): ?>
                                    <?php
                                    $isIncome = $category['tipe'] === 'pemasukan';
                                    $typeLabel = $isIncome ? 'Pemasukan' : 'Pengeluaran';
                                    $typeClass = $isIncome ? 'bdg bd-ok' : 'bdg bd-er';
                                    $typeIcon = $isIncome ? 'arrow-right-up' : 'arrow-right-down';
                                    $iconClass = $isIncome ? 'text-emerald-500' : 'text-rose-500';
                                    $isUsed = $category['transaction_count'] > 0 || $category['budget_count'] > 0;
                                    $usageText = $category['transaction_count'] . ' transaksi, ' . $category['budget_count'] . ' anggaran';
                                    $deleteLabel = $category['nama'] . ' (' . $typeLabel . ')';
                                    ?>
                                    <tr class="hover:bg-[var(--accent)]" data-category-id="<?= e((string) $category['id']) ?>">
                                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs tabular-nums text-[var(--muted-foreground)]"><?= e((string) $index++) ?></td>
                                        <td data-field="nama" class="px-4 py-3">
                                            <span class="inline-flex items-center gap-3">
                                                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-[var(--muted)] <?= e($iconClass) ?>" aria-hidden="true">
                                                    <re-icon icon="<?= e($typeIcon) ?>" size="16"></re-icon>
                                                </span>
                                                <span class="font-medium"><?= e($category['nama']) ?></span>
                                            </span>
                                        </td>
                                        <td data-field="tipe" class="whitespace-nowrap px-4 py-3">
                                            <span class="<?= e($typeClass) ?>" data-type="<?= e($category['tipe']) ?>"><?= e($typeLabel) ?></span>
                                        </td>
                                        <td data-field="penggunaan" class="whitespace-nowrap px-4 py-3">
                                            <?php if ($isUsed): ?>
                                                <span class="text-[var(--muted-foreground)]"><?= e($usageText) ?></span>
                                            <?php else: ?>
                                                <span class="bdg bd-mu">Belum dipakai</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <div class="inline-flex items-center justify-end gap-1">
                                                <a
                                                    href="<?= e($baseCategoryUrl . '?edit=' . (string) $category['id'] . $editSuffix) ?>"
                                                    class="btn b-gho ico"
                                                    aria-label="Ubah kategori"
                                                    title="Ubah">
                                                    <re-icon icon="pen" size="16" aria-hidden="true"></re-icon>
                                                    <span class="sr-only">Ubah</span>
                                                </a>
                                                <form method="post" action="" class="inline-flex">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="category_id" value="<?= e((string) $category['id']) ?>">
                                                    <input type="hidden" name="filter_type" value="<?= e($filterType) ?>">
                                                    <button
                                                        type="submit"
                                                        class="btn b-gho ico"
                                                        aria-label="Hapus kategori"
                                                        title="<?= e($isUsed ? 'Tidak dapat dihapus: dipakai ' . $usageText . '.' : 'Hapus') ?>"
                                                        <?= $isUsed ? ' disabled' : '' ?>
                                                        data-delete-trigger
                                                        data-category-label="<?= e($deleteLabel) ?>">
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
