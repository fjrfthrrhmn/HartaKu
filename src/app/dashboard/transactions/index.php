<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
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
$error = getFlash('error');
$success = getFlash('success');

$formatRupiah = static function (float $amount): string {
    return 'Rp ' . number_format($amount, 2, ',', '.');
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaksi - HartaKu</title>
</head>
<body>
<main>
    <header>
        <h1>Transaksi</h1>
        <p>Kelola transaksi pemasukan dan pengeluaran.</p>
    </header>

    <nav aria-label="Navigasi utama">
        <ul>
            <li><a href="/src/app/dashboard/index.php">Dasbor</a></li>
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

    <section aria-labelledby="transaction-filter-heading">
        <h2 id="transaction-filter-heading">Filter dan Pencarian</h2>
        <form method="get" action="" id="transaction-filter">
            <p>
                <label for="type">Tipe</label><br>
                <select id="type" name="type">
                    <option value=""<?= $filters['type'] === '' ? ' selected' : '' ?>>Semua tipe</option>
                    <option value="pemasukan"<?= $filters['type'] === 'pemasukan' ? ' selected' : '' ?>>Pemasukan</option>
                    <option value="pengeluaran"<?= $filters['type'] === 'pengeluaran' ? ' selected' : '' ?>>Pengeluaran</option>
                </select>
            </p>
            <p>
                <label for="filter_category_id">Kategori</label><br>
                <select id="filter_category_id" name="category_id">
                    <option value="">Semua kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e((string) $category['id']) ?>"<?= $filters['category_id'] === $category['id'] ? ' selected' : '' ?>><?= e($category['nama']) ?> (<?= e($category['tipe']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="date_from">Tanggal mulai</label><br>
                <input id="date_from" name="date_from" type="date" value="<?= e($filters['date_from']) ?>">
            </p>
            <p>
                <label for="date_to">Tanggal akhir</label><br>
                <input id="date_to" name="date_to" type="date" value="<?= e($filters['date_to']) ?>">
            </p>
            <p>
                <label for="q">Kata kunci</label><br>
                <input id="q" name="q" type="search" maxlength="100" value="<?= e($filters['q']) ?>">
            </p>
            <button type="submit">Filter</button>
            <a href="/src/app/dashboard/transactions/index.php">Atur Ulang</a>
        </form>
    </section>

    <section aria-labelledby="transaction-form-heading">
        <h2 id="transaction-form-heading"><?= $editing !== null ? 'Ubah Transaksi' : 'Tambah Transaksi' ?></h2>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="<?= $editing !== null ? 'update' : 'create' ?>">
            <?php if ($editing !== null): ?>
                <input type="hidden" name="transaction_id" value="<?= e((string) $editing['id']) ?>">
            <?php endif; ?>
            <p>
                <label for="category_id">Kategori</label><br>
                <select id="category_id" name="category_id" required>
                    <option value="">Pilih kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e((string) $category['id']) ?>"<?= $old['category_id'] === (string) $category['id'] ? ' selected' : '' ?>><?= e($category['nama']) ?> (<?= e($category['tipe']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="jumlah">Jumlah</label><br>
                <input id="jumlah" name="jumlah" type="number" required min="0" step="0.01" value="<?= e($old['jumlah']) ?>">
            </p>
            <p>
                <label for="tanggal">Tanggal</label><br>
                <input id="tanggal" name="tanggal" type="date" required value="<?= e($old['tanggal']) ?>">
            </p>
            <p>
                <label for="catatan">Catatan</label><br>
                <input id="catatan" name="catatan" type="text" maxlength="255" value="<?= e($old['catatan']) ?>">
            </p>
            <button type="submit"><?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Transaksi' ?></button>
            <?php if ($editing !== null): ?>
                <a href="/src/app/dashboard/transactions/index.php">Batal</a>
            <?php endif; ?>
        </form>
    </section>

    <section aria-labelledby="transactions-heading">
        <h2 id="transactions-heading">Daftar Transaksi</h2>
        <?php if ($transactions === []): ?>
            <p id="transactions-empty">Belum ada transaksi.</p>
        <?php else: ?>
            <table id="transactions-list">
                <caption>Daftar transaksi pemasukan dan pengeluaran</caption>
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Tipe</th>
                        <th scope="col">Kategori</th>
                        <th scope="col">Jumlah</th>
                        <th scope="col">Catatan</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $transaction): ?>
                        <tr data-transaction-id="<?= e((string) $transaction['id']) ?>">
                            <td data-field="tanggal"><time datetime="<?= e($transaction['tanggal']) ?>"><?= e($transaction['tanggal']) ?></time></td>
                            <td data-field="tipe"><?= e($transaction['category_type']) ?></td>
                            <td data-field="kategori"><?= e($transaction['category_name']) ?></td>
                            <td data-field="jumlah"><?= e($formatRupiah($transaction['jumlah'])) ?></td>
                            <td data-field="catatan"><?= e($transaction['catatan'] ?? '-') ?></td>
                            <td>
                                <a href="/src/app/dashboard/transactions/index.php?edit=<?= e((string) $transaction['id']) ?>">Ubah</a>
                                <form method="post" action="">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="transaction_id" value="<?= e((string) $transaction['id']) ?>">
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
