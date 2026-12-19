<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Anggaran - HartaKu</title>
</head>
<body>
<main>
    <header>
        <h1>Anggaran</h1>
        <p>Kelola batas anggaran per kategori pengeluaran.</p>
    </header>

    <nav aria-label="Navigasi utama">
        <ul>
            <li><a href="/src/app/dashboard/index.php">Dasbor</a></li>
            <li><a href="/src/app/dashboard/transactions/index.php">Transaksi</a></li>
            <li><a href="/src/app/dashboard/profile/index.php">Profil</a></li>
        </ul>
    </nav>

    <?php if ($error): ?>
        <p role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <?php if ($success): ?>
        <p><?= e($success) ?></p>
    <?php endif; ?>
    <?php foreach ($state['errors'] as $message): ?>
        <p role="alert"><?= e($message) ?></p>
    <?php endforeach; ?>

    <section aria-labelledby="budget-filter-heading">
        <h2 id="budget-filter-heading">Filter Periode</h2>
        <form method="get" action="" id="budget-filter">
            <p>
                <label for="month">Bulan</label><br>
                <select id="month" name="month">
                    <?php foreach ($monthNames as $number => $name): ?>
                        <option value="<?= e((string) $number) ?>"<?= $filters['month'] === $number ? ' selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="year">Tahun</label><br>
                <input id="year" name="year" type="number" min="1900" max="2100" value="<?= e((string) $filters['year']) ?>">
            </p>
            <button type="submit">Filter</button>
            <a href="/src/app/dashboard/budgets/index.php">Atur Ulang</a>
        </form>
    </section>

    <section aria-labelledby="budget-form-heading">
        <h2 id="budget-form-heading"><?= $editing !== null ? 'Ubah Anggaran' : 'Tambah Anggaran' ?></h2>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="<?= $editing !== null ? 'update' : 'create' ?>">
            <?php if ($editing !== null): ?>
                <input type="hidden" name="budget_id" value="<?= e((string) $editing['id']) ?>">
            <?php endif; ?>
            <p>
                <label for="category_id">Kategori</label><br>
                <select id="category_id" name="category_id" required>
                    <option value="">Pilih kategori pengeluaran</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e((string) $category['id']) ?>"<?= $old['category_id'] === (string) $category['id'] ? ' selected' : '' ?>><?= e($category['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="bulan">Bulan</label><br>
                <select id="bulan" name="bulan" required>
                    <?php foreach ($monthNames as $number => $name): ?>
                        <option value="<?= e((string) $number) ?>"<?= $formMonth === $number ? ' selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="tahun">Tahun</label><br>
                <input id="tahun" name="tahun" type="number" required min="2000" max="2100" value="<?= e($formYear) ?>">
            </p>
            <p>
                <label for="batas">Batas anggaran</label><br>
                <input id="batas" name="batas" type="number" required min="0" step="0.01" value="<?= e($old['batas']) ?>">
            </p>
            <button type="submit"><?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Anggaran' ?></button>
            <?php if ($editing !== null): ?>
                <a href="/src/app/dashboard/budgets/index.php?month=<?= e((string) $filters['month']) ?>&year=<?= e((string) $filters['year']) ?>">Batal</a>
            <?php endif; ?>
        </form>
    </section>

    <section aria-labelledby="budgets-heading">
        <h2 id="budgets-heading">Daftar Anggaran</h2>
        <?php if ($budgets === []): ?>
            <p id="budgets-empty">Belum ada anggaran.</p>
        <?php else: ?>
            <table id="budgets-list">
                <caption>Daftar anggaran bulan <?= e($monthNames[$filters['month']]) ?> tahun <?= e((string) $filters['year']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Kategori</th>
                        <th scope="col">Bulan</th>
                        <th scope="col">Tahun</th>
                        <th scope="col">Batas</th>
                        <th scope="col">Realisasi</th>
                        <th scope="col">Sisa</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($budgets as $budget): ?>
                        <tr data-budget-id="<?= e((string) $budget['id']) ?>">
                            <td data-field="kategori"><?= e($budget['category_name']) ?></td>
                            <td data-field="bulan"><?= e((string) $budget['bulan']) ?></td>
                            <td data-field="tahun"><?= e((string) $budget['tahun']) ?></td>
                            <td data-field="batas"><?= e($formatRupiah($budget['batas'])) ?></td>
                            <td data-field="realisasi"><?= e($formatRupiah($budget['realisasi'])) ?></td>
                            <td data-field="sisa"><?= e($formatRupiah($budget['sisa'])) ?></td>
                            <td data-field="status"><?= e($budget['is_over'] ? 'Melebihi anggaran' : 'Dalam batas') ?></td>
                            <td>
                                <a href="/src/app/dashboard/budgets/index.php?edit=<?= e((string) $budget['id']) ?>&month=<?= e((string) $filters['month']) ?>&year=<?= e((string) $filters['year']) ?>">Ubah</a>
                                <form method="post" action="">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="budget_id" value="<?= e((string) $budget['id']) ?>">
                                    <input type="hidden" name="month" value="<?= e((string) $filters['month']) ?>">
                                    <input type="hidden" name="year" value="<?= e((string) $filters['year']) ?>">
                                    <button type="submit">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
