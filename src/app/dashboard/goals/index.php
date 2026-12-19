<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../config/session.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../modules/goals/goal_actions.php';

requireAuth();
startSession();

$userId = currentUserId();
if ($userId === null) {
    requireAuth();
}

$pdo = getConnection();
$state = handleGoalActions($pdo, $userId);
$goals = getGoalsForUser($pdo, $userId);
$editing = $state['editing'];
$old = $state['old'];
$error = getFlash('error');
$success = getFlash('success');

$formatRupiah = static function (float $amount): string {
    return 'Rp ' . number_format($amount, 2, ',', '.');
};
$formatPercentage = static function (float $value): string {
    return number_format($value, 2, ',', '.') . '%';
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Target Tabungan - HartaKu</title>
</head>
<body>
<main>
    <header>
        <h1>Target Tabungan</h1>
        <p>Kelola target tabungan dan progresnya.</p>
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

    <section aria-labelledby="goal-form-heading">
        <h2 id="goal-form-heading"><?= $editing !== null ? 'Ubah Target Tabungan' : 'Tambah Target Tabungan' ?></h2>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="<?= $editing !== null ? 'update' : 'create' ?>">
            <?php if ($editing !== null): ?>
                <input type="hidden" name="goal_id" value="<?= e((string) $editing['id']) ?>">
            <?php endif; ?>
            <p>
                <label for="nama">Nama target</label><br>
                <input id="nama" name="nama" type="text" required maxlength="100" value="<?= e($old['nama']) ?>">
            </p>
            <p>
                <label for="target_nominal">Nominal target</label><br>
                <input id="target_nominal" name="target_nominal" type="number" required min="0" step="0.01" value="<?= e($old['target_nominal']) ?>">
            </p>
            <p>
                <label for="tanggal_target">Tanggal target (opsional)</label><br>
                <input id="tanggal_target" name="tanggal_target" type="date" value="<?= e($old['tanggal_target']) ?>">
            </p>
            <button type="submit"><?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Target' ?></button>
            <?php if ($editing !== null): ?>
                <a href="/src/app/dashboard/goals/index.php">Batal</a>
            <?php endif; ?>
        </form>
    </section>

    <section aria-labelledby="goals-heading">
        <h2 id="goals-heading">Daftar Target Tabungan</h2>
        <p>Menghapus target juga menghapus seluruh riwayat setorannya.</p>
        <?php if ($goals === []): ?>
            <p id="goals-empty">Belum ada target tabungan.</p>
        <?php else: ?>
            <table id="goals-list">
                <caption>Daftar target tabungan beserta progres</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col">Nominal Target</th>
                        <th scope="col">Tanggal Target</th>
                        <th scope="col">Terkumpul</th>
                        <th scope="col">Sisa</th>
                        <th scope="col">Progres</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($goals as $goal): ?>
                        <tr data-goal-id="<?= e((string) $goal['id']) ?>">
                            <th scope="row" data-field="nama"><?= e($goal['nama']) ?></th>
                            <td data-field="target_nominal"><?= e($formatRupiah($goal['target_nominal'])) ?></td>
                            <td data-field="tanggal_target"><?php if ($goal['tanggal_target'] !== null): ?><time datetime="<?= e($goal['tanggal_target']) ?>"><?= e($goal['tanggal_target']) ?></time><?php else: ?>-<?php endif; ?></td>
                            <td data-field="terkumpul"><?= e($formatRupiah($goal['terkumpul'])) ?></td>
                            <td data-field="sisa"><?= e($formatRupiah($goal['sisa'])) ?></td>
                            <td data-field="progres"><?= e($formatPercentage($goal['progres_persen'])) ?></td>
                            <td data-field="status"><?= e($goal['tercapai'] ? 'Tercapai' : 'Belum tercapai') ?></td>
                            <td>
                                <a href="/src/app/dashboard/goals/index.php?edit=<?= e((string) $goal['id']) ?>">Ubah</a>
                                <a href="/src/app/dashboard/goals/savings/index.php?goal_id=<?= e((string) $goal['id']) ?>">Lihat Setoran</a>
                                <form method="post" action="">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="goal_id" value="<?= e((string) $goal['id']) ?>">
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
