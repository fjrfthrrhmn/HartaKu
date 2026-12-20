<?php

require_once __DIR__ . '/../../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../../shared/csrf.php';
require_once __DIR__ . '/../../../../shared/flash.php';
require_once __DIR__ . '/../../../../shared/view.php';
require_once __DIR__ . '/../../../../shared/url.php';
require_once __DIR__ . '/../../../../shared/layout.php';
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
    header('Location: ' . appUrl('src/app/dashboard/goals/index.php'));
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

$baseGoalUrl = appUrl('src/app/dashboard/goals/index.php');
$percent = (float) $goal['progres_persen'];
$width = min(100.0, $percent);
$barClass = $goal['tercapai'] ? 'bg-emerald-500' : ($percent >= 80 ? 'bg-amber-500' : 'bg-emerald-500');
$statusClass = $goal['tercapai'] ? 'bdg bd-ok' : 'bdg bd-wa';
$statusLabel = $goal['tercapai'] ? 'Tercapai' : 'Belum tercapai';

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>Riwayat Setoran - HartaKu</title>

    <link rel="icon" type="image/png" href="<?= e(appUrl('public/logo.png')) ?>" />
    <link rel="stylesheet" href="../../../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../../assets/js/auth.js" defer></script>
    <script src="../../../../assets/js/sidebar.js" defer></script>
    <script src="../../../../assets/js/goals.js" defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
      rel="stylesheet"
    />
</head>

<body class="min-h-screen bg-[var(--background)] text-[var(--foreground)] antialiased">
    <?php renderAppSidebar('goals'); ?>

    <main class="px-4 pb-16 pt-6 lg:ml-72 lg:px-10">
        <div class="mx-auto max-w-6xl">
            <header class="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Riwayat Setoran</h1>
                    <p class="mt-1 text-sm text-[var(--muted-foreground)]">Target: <?= e($goal['nama']) ?></p>
                </div>
                <a href="<?= e($baseGoalUrl) ?>" class="btn b-out border border-[var(--border)]">
                    <re-icon icon="arrow-left" size="16" aria-hidden="true"></re-icon>
                    Kembali ke Target Tabungan
                </a>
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

            <section aria-labelledby="goal-detail-heading" class="card mb-4 p-5">
                <h2 id="goal-detail-heading" class="text-base font-semibold">Detail Target</h2>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt class="text-sm text-[var(--muted-foreground)]">Nama Target</dt>
                        <dd id="goal-name" class="mt-1 font-medium"><?= e($goal['nama']) ?></dd>
                    </div>
                    <div>
                        <dt class="text-sm text-[var(--muted-foreground)]">Nominal Target</dt>
                        <dd id="goal-target" class="mt-1 font-mono tabular-nums"><?= e($formatRupiah((float) $goal['target_nominal'])) ?></dd>
                    </div>
                    <div>
                        <dt class="text-sm text-[var(--muted-foreground)]">Tanggal Target</dt>
                        <dd id="goal-target-date" class="mt-1"><?php if ($goal['tanggal_target'] !== null): ?><time datetime="<?= e($goal['tanggal_target']) ?>"><?= e($goal['tanggal_target']) ?></time><?php else: ?>-<?php endif; ?></dd>
                    </div>
                    <div>
                        <dt class="text-sm text-[var(--muted-foreground)]">Terkumpul</dt>
                        <dd id="goal-total" class="mt-1 font-mono tabular-nums text-emerald-500"><?= e($formatRupiah((float) $total)) ?></dd>
                    </div>
                    <div>
                        <dt class="text-sm text-[var(--muted-foreground)]">Sisa</dt>
                        <dd id="goal-remaining" class="mt-1 font-mono tabular-nums"><?= e($formatRupiah((float) $goal['sisa'])) ?></dd>
                    </div>
                    <div>
                        <dt class="text-sm text-[var(--muted-foreground)]">Status</dt>
                        <dd id="goal-status" class="mt-1"><span class="<?= e($statusClass) ?>"><?= e($statusLabel) ?></span></dd>
                    </div>
                </dl>
                <div class="mt-4">
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span class="text-[var(--muted-foreground)]">Progres</span>
                        <span id="goal-progress" class="font-mono tabular-nums"><?= e($formatPercentage($percent)) ?></span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-[var(--muted)]" role="progressbar" aria-valuenow="<?= e((string) (int) round($percent)) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progres <?= e($goal['nama']) ?>">
                        <i class="block h-full rounded-full <?= e($barClass) ?>" style="width: <?= e(number_format($width, 2, '.', '')) ?>%"></i>
                    </div>
                </div>
            </section>

            <section aria-labelledby="saving-form-heading" class="card mb-4 p-5">
                <h2 id="saving-form-heading" class="text-base font-semibold">Tambah Setoran</h2>
                <form method="post" action="" class="mt-4 space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="create_saving">
                    <input type="hidden" name="goal_id" value="<?= e((string) $goalId) ?>">

                    <div>
                        <label for="jumlah" class="fl mb-1.5">Jumlah setoran</label>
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
                            aria-describedby="jumlah-hint"
                        >
                        <p id="jumlah-hint" class="hint mt-1.5">Harus lebih besar dari 0.</p>
                    </div>

                    <div>
                        <label for="tanggal" class="fl mb-1.5">Tanggal setoran</label>
                        <input id="tanggal" name="tanggal" type="date" required value="<?= e($old['tanggal']) ?>" class="inp">
                    </div>

                    <div>
                        <label for="catatan" class="fl mb-1.5">Catatan (opsional)</label>
                        <input id="catatan" name="catatan" type="text" maxlength="255" value="<?= e($old['catatan']) ?>" placeholder="Opsional" class="inp">
                    </div>

                    <div class="flex flex-wrap justify-end gap-2 pt-1">
                        <button type="submit" class="btn b-pri">
                            <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                            Tambah Setoran
                        </button>
                    </div>
                </form>
            </section>

            <section aria-labelledby="savings-heading">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <h2 id="savings-heading" class="text-base font-semibold">Riwayat Setoran</h2>
                    <p class="text-sm text-[var(--muted-foreground)]">Total terkumpul: <strong id="savings-total" class="font-mono tabular-nums text-[var(--foreground)]"><?= e($formatRupiah((float) $total)) ?></strong></p>
                </div>
                <?php if ($savings === []): ?>
                    <div
                        id="savings-empty"
                        class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--card)] p-10 text-center"
                        role="status"
                    >
                        <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                            <re-icon icon="receipt-text" size="22"></re-icon>
                        </span>
                        <p class="mt-3 font-semibold">Belum ada setoran untuk target ini.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto rounded-2xl border border-[var(--border)] bg-[var(--card)]">
                        <table id="savings-history" class="w-full min-w-[36rem] text-sm">
                            <caption class="sr-only">Riwayat setoran <?= e($goal['nama']) ?></caption>
                            <thead class="bg-[var(--muted)] text-left text-xs text-[var(--muted-foreground)]">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-medium">Tanggal</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">Jumlah</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Catatan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--border)]">
                                <?php foreach ($savings as $saving): ?>
                                    <tr class="hover:bg-[var(--accent)]" data-saving-id="<?= e((string) $saving['id']) ?>">
                                        <td data-field="tanggal" class="whitespace-nowrap px-4 py-3 text-[var(--muted-foreground)]"><time datetime="<?= e($saving['tanggal']) ?>"><?= e($saving['tanggal']) ?></time></td>
                                        <td data-field="jumlah" class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums"><?= e($formatRupiah((float) $saving['jumlah'])) ?></td>
                                        <td data-field="catatan" class="px-4 py-3 text-[var(--muted-foreground)]"><?= e($saving['catatan'] !== null && $saving['catatan'] !== '' ? $saving['catatan'] : '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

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


