<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../config/session.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../modules/categories/category_actions.php';
require_once __DIR__ . '/../../../modules/categories/category_repository.php';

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
$categories = listCategoriesByUser($pdo, $userId);
$error = getFlash('error');
$success = getFlash('success');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kategori - HartaKu</title>
</head>
<body>
<main>
    <header>
        <h1>Kategori</h1>
        <p>Kelola kategori pemasukan dan pengeluaran.</p>
    </header>

    <nav aria-label="Navigasi utama">
        <ul>
            <li><a href="<?= e(appUrl('src/app/dashboard/')) ?>">Dasbor</a></li>
            <li><a href="<?= e(appUrl('src/app/dashboard/profile/')) ?>">Profil</a></li>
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

    <section aria-labelledby="category-form-heading">
        <h2 id="category-form-heading"><?= $editing !== null ? 'Ubah Kategori' : 'Tambah Kategori' ?></h2>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="<?= $editing !== null ? 'update' : 'create' ?>">
            <?php if ($editing !== null): ?>
                <input type="hidden" name="category_id" value="<?= e((string) $editing['id']) ?>">
            <?php endif; ?>
            <p>
                <label for="nama">Nama kategori</label><br>
                <input id="nama" name="nama" type="text" maxlength="50" required value="<?= e($old['nama']) ?>">
            </p>
            <p>
                <label for="tipe">Tipe</label><br>
                <select id="tipe" name="tipe" required>
                    <option value="">Pilih tipe</option>
                    <option value="pemasukan"<?= $old['tipe'] === 'pemasukan' ? ' selected' : '' ?>>Pemasukan</option>
                    <option value="pengeluaran"<?= $old['tipe'] === 'pengeluaran' ? ' selected' : '' ?>>Pengeluaran</option>
                </select>
            </p>
            <button type="submit"><?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Kategori' ?></button>
            <?php if ($editing !== null): ?>
                <a href="<?= e(appUrl('src/app/dashboard/categories/')) ?>">Batal</a>
            <?php endif; ?>
        </form>
    </section>

    <section aria-labelledby="categories-heading">
        <h2 id="categories-heading">Daftar Kategori</h2>
        <?php if ($categories === []): ?>
            <p id="categories-empty">Belum ada kategori.</p>
        <?php else: ?>
            <table id="categories-list">
                <caption>Daftar kategori pemasukan dan pengeluaran</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col">Tipe</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $category): ?>
                        <tr data-category-id="<?= e((string) $category['id']) ?>">
                            <td data-field="nama"><?= e($category['nama']) ?></td>
                            <td data-field="tipe"><?= e($category['tipe']) ?></td>
                            <td>
                                <a href="<?= e(appUrl('src/app/dashboard/categories/?edit=' . $category['id'])) ?>">Ubah</a>
                                <form method="post" action="">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="category_id" value="<?= e((string) $category['id']) ?>">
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
