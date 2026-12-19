<?php

require_once __DIR__ . '/../../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../../shared/csrf.php';
require_once __DIR__ . '/../../../../shared/flash.php';
require_once __DIR__ . '/../../../../shared/view.php';
require_once __DIR__ . '/../../../../config/session.php';
require_once __DIR__ . '/../../../../config/database.php';
require_once __DIR__ . '/../../../../modules/goals/saving_actions.php';
require_once __DIR__ . '/../../../../modules/goals/goal_service.php';

requireAuth();
startSession();

$userId = currentUserId();
if ($userId === null) {
    requireAuth();
}

$goalIdRaw = $_GET['goal_id'] ?? $_POST['goal_id'] ?? '';
$goalId = is_string($goalIdRaw) && ctype_digit($goalIdRaw) ? (int) $goalIdRaw : 0;

$pdo = getConnection();
$data = $goalId > 0 ? getGoalSavingsForUser($pdo, $goalId, $userId) : null;
if ($data === null) {
    setFlash('error', 'Target tabungan tidak ditemukan.');
    header('Location: /src/app/dashboard/goals/index.php');
    exit;
}

$state = handleSavingActions($pdo, $userId, $goalId);
$goal = $data['goal'];
$savings = $data['savings'];
$total = $data['total'];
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
    <title>Riwayat Setoran - HartaKu</title>
</head>
<body>
<main>
    <header>
        <h1>Riwayat Setoran</h1>
        <p>Target: <?= e($goal['nama']) ?></p>
    </header>

    <nav aria-label="Navigasi utama">
        <ul>
            <li><a href="/src/app/dashboard/goals/index.php">Target Tabungan</a></li>
            <li><a href="/src/app/dashboard/index.php">Dasbor</a></li>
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

    <section aria-labelledby="goal-detail-heading">
        <h2 id="goal-detail-heading">Detail Target</h2>
        <dl>
            <dt>Nama Target</dt>
            <dd id="goal-name"><?= e($goal['nama']) ?></dd>
            <dt>Nominal Target</dt>
            <dd id="goal-target"><?= e($formatRupiah($goal['target_nominal'])) ?></dd>
            <dt>Tanggal Target</dt>
            <dd id="goal-target-date"><?php if ($goal['tanggal_target'] !== null): ?><time datetime="<?= e($goal['tanggal_target']) ?>"><?= e($goal['tanggal_target']) ?></time><?php else: ?>-<?php endif; ?></dd>
            <dt>Terkumpul</dt>
            <dd id="goal-total"><?= e($formatRupiah($total)) ?></dd>
            <dt>Sisa</dt>
            <dd id="goal-remaining"><?= e($formatRupiah($goal['sisa'])) ?></dd>
            <dt>Progres</dt>
            <dd id="goal-progress"><?= e($formatPercentage($goal['progres_persen'])) ?></dd>
            <dt>Status</dt>
            <dd id="goal-status"><?= e($goal['tercapai'] ? 'Tercapai' : 'Belum tercapai') ?></dd>
        </dl>
    </section>

    <section aria-labelledby="saving-form-heading">
        <h2 id="saving-form-heading">Tambah Setoran</h2>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="create_saving">
            <input type="hidden" name="goal_id" value="<?= e((string) $goalId) ?>">
            <p>
                <label for="jumlah">Jumlah setoran</label><br>
                <input id="jumlah" name="jumlah" type="number" required min="0" step="0.01" value="<?= e($old['jumlah']) ?>">
            </p>
            <p>
                <label for="tanggal">Tanggal setoran</label><br>
                <input id="tanggal" name="tanggal" type="date" required value="<?= e($old['tanggal']) ?>">
            </p>
            <p>
                <label for="catatan">Catatan (opsional)</label><br>
                <input id="catatan" name="catatan" type="text" maxlength="255" value="<?= e($old['catatan']) ?>">
            </p>
            <button type="submit">Tambah Setoran</button>
        </form>
    </section>

    <section aria-labelledby="savings-heading">
        <h2 id="savings-heading">Riwayat Setoran</h2>
        <p>Total terkumpul: <strong id="savings-total"><?= e($formatRupiah($total)) ?></strong></p>
        <?php if ($savings === []): ?>
            <p id="savings-empty">Belum ada setoran untuk target ini.</p>
        <?php else: ?>
            <table id="savings-history">
                <caption>Riwayat setoran <?= e($goal['nama']) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Jumlah</th>
                        <th scope="col">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($savings as $saving): ?>
                        <tr data-saving-id="<?= e((string) $saving['id']) ?>">
                            <td data-field="tanggal"><time datetime="<?= e($saving['tanggal']) ?>"><?= e($saving['tanggal']) ?></time></td>
                            <td data-field="jumlah"><?= e($formatRupiah($saving['jumlah'])) ?></td>
                            <td data-field="catatan"><?= e($saving['catatan'] !== null && $saving['catatan'] !== '' ? $saving['catatan'] : '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
