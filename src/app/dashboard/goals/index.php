<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../shared/layout.php';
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

$baseGoalUrl = appUrl('src/app/dashboard/goals/index.php');
$baseSavingsUrl = appUrl('src/app/dashboard/goals/savings/index.php');
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$postedAction = (string) ($_POST['action'] ?? '');
$isCreateRequest = isset($_GET['create']) && $_GET['create'] === '1';
$isGoalFormPost = $requestMethod === 'POST' && in_array($postedAction, ['create', 'update'], true);
$openGoalDialog = $editing !== null || $isCreateRequest || (isset($_GET['edit']) && $editing !== null) || $isGoalFormPost;
$hasGoalFormErrors = $state['errors'] !== [] && $isGoalFormPost;

$totalTarget = 0.0;
$totalTerkumpul = 0.0;
$totalSisa = 0.0;
$achievedCount = 0;
foreach ($goals as $goal) {
    $totalTarget += (float) $goal['target_nominal'];
    $totalTerkumpul += (float) $goal['terkumpul'];
    $totalSisa += (float) $goal['sisa'];
    if ($goal['tercapai']) {
        $achievedCount++;
    }
}

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>Target Tabungan - HartaKu</title>

    <link rel="icon" type="image/png" href="<?= e(appUrl('public/logo.png')) ?>" />
    <link rel="stylesheet" href="../../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../assets/js/auth.js" defer></script>
    <script src="../../../assets/js/sidebar.js" defer></script>
    <script src="../../../assets/js/goals.js" defer></script>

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
                    <h1 class="text-2xl font-semibold tracking-tight">Target Tabungan</h1>
                    <p class="mt-1 text-sm text-[var(--muted-foreground)]">Kelola target tabungan dan progresnya.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        href="<?= e($baseGoalUrl . '?create=1') ?>"
                        class="btn b-pri"
                        data-open-dialog="goal-dialog"
                    >
                        <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                        Tambah Target
                    </a>
                </div>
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

            <section aria-labelledby="goal-summary-heading" class="mb-4">
                <h2 id="goal-summary-heading" class="sr-only">Ringkasan target tabungan</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-indigo-700 to-indigo-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Total target</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="target" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="goal-summary-target" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e($formatRupiah($totalTarget)) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Total nominal seluruh target tabungan yang sedang dikejar.</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-emerald-700 to-emerald-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Total terkumpul</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="arrow-right-up" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="goal-summary-saved" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e($formatRupiah($totalTerkumpul)) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Total dana yang sudah berhasil terkumpul dari semua target.</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-xl bg-gradient-to-br from-sky-700 to-sky-400 p-4 shadow-md">
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-medium text-white/90">Total sisa</span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/20 text-white" aria-hidden="true">
                                <re-icon icon="wallet" size="18"></re-icon>
                            </span>
                        </div>
                        <div>
                            <b id="goal-summary-remaining" class="block font-mono text-2xl font-semibold tracking-tight tabular-nums text-white"><?= e($formatRupiah($totalSisa)) ?></b>
                            <p class="mt-2 text-xs text-[var(--primary-foreground)]">Sisa nominal yang masih perlu dikumpulkan untuk mencapai target.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section aria-labelledby="goals-heading">
                <h2 id="goals-heading" class="mb-3 text-base font-semibold">Daftar Target Tabungan</h2>
                <p class="mb-3 text-sm text-[var(--muted-foreground)]">Menghapus target juga menghapus seluruh riwayat setorannya.</p>
                <?php if ($goals === []): ?>
                    <div
                        id="goals-empty"
                        class="grid place-items-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--card)] p-10 text-center"
                        role="status"
                    >
                        <span class="grid size-11 place-items-center rounded-full bg-[var(--muted)]" aria-hidden="true">
                            <re-icon icon="target" size="22"></re-icon>
                        </span>
                        <p class="mt-3 font-semibold">Belum ada target tabungan.</p>
                        <a
                            href="<?= e($baseGoalUrl . '?create=1') ?>"
                            class="btn b-pri mt-4"
                            data-open-dialog="goal-dialog"
                        >
                            <re-icon icon="plus" size="16" aria-hidden="true"></re-icon>
                            Tambah Target
                        </a>
                    </div>
                <?php else: ?>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <?php foreach ($goals as $goal): ?>
                            <?php
                            $percent = (float) $goal['progres_persen'];
                            $width = min(100.0, $percent);
                            $barClass = $goal['tercapai'] ? 'bg-emerald-500' : ($percent >= 80 ? 'bg-amber-500' : 'bg-emerald-500');
                            $statusClass = $goal['tercapai'] ? 'bdg bd-ok' : 'bdg bd-wa';
                            $statusLabel = $goal['tercapai'] ? 'Tercapai' : 'Belum tercapai';
                            $deleteLabel = $goal['nama'] . ' (' . $formatRupiah((float) $goal['target_nominal']) . ')';
                            ?>
                            <article class="card flex flex-col p-5" data-goal-id="<?= e((string) $goal['id']) ?>">
                                <div class="flex items-start justify-between gap-3">
                                    <h3 data-field="nama" class="text-base font-semibold"><?= e($goal['nama']) ?></h3>
                                    <span data-field="status" class="<?= e($statusClass) ?>"><?= e($statusLabel) ?></span>
                                </div>

                                <dl class="mt-4 space-y-2 text-sm">
                                    <div class="flex items-center justify-between gap-3">
                                        <dt class="text-[var(--muted-foreground)]">Nominal target</dt>
                                        <dd data-field="target_nominal" class="font-mono tabular-nums"><?= e($formatRupiah((float) $goal['target_nominal'])) ?></dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt class="text-[var(--muted-foreground)]">Tanggal target</dt>
                                        <dd data-field="tanggal_target"><?php if ($goal['tanggal_target'] !== null): ?><time datetime="<?= e($goal['tanggal_target']) ?>"><?= e($goal['tanggal_target']) ?></time><?php else: ?>-<?php endif; ?></dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt class="text-[var(--muted-foreground)]">Terkumpul</dt>
                                        <dd data-field="terkumpul" class="font-mono tabular-nums text-emerald-500"><?= e($formatRupiah((float) $goal['terkumpul'])) ?></dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt class="text-[var(--muted-foreground)]">Sisa</dt>
                                        <dd data-field="sisa" class="font-mono tabular-nums"><?= e($formatRupiah((float) $goal['sisa'])) ?></dd>
                                    </div>
                                </dl>

                                <div data-field="progres" class="mt-4">
                                    <div class="h-2 overflow-hidden rounded-full bg-[var(--muted)]" role="progressbar" aria-valuenow="<?= e((string) (int) round($percent)) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progres <?= e($goal['nama']) ?>">
                                        <i class="block h-full rounded-full <?= e($barClass) ?>" style="width: <?= e(number_format($width, 2, '.', '')) ?>%"></i>
                                    </div>
                                    <p class="hint mt-1 font-mono tabular-nums"><?= e($formatPercentage($percent)) ?></p>
                                </div>

                                <div class="mt-5 flex flex-wrap items-center gap-2 pt-1 mt-auto">
                                    <a href="<?= e($baseGoalUrl . '?edit=' . (string) $goal['id']) ?>" class="btn b-out border border-[var(--border)]">
                                        <re-icon icon="pen" size="16" aria-hidden="true"></re-icon>
                                        Ubah
                                    </a>
                                    <a href="<?= e($baseSavingsUrl . '?goal_id=' . (string) $goal['id']) ?>" class="btn b-gho">
                                        <re-icon icon="receipt-text" size="16" aria-hidden="true"></re-icon>
                                        Lihat Setoran
                                    </a>
                                    <form method="post" action="" class="inline-flex">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="goal_id" value="<?= e((string) $goal['id']) ?>">
                                        <button
                                            type="submit"
                                            class="btn b-gho text-[var(--destructive)]"
                                            data-delete-trigger
                                            data-goal-label="<?= e($deleteLabel) ?>"
                                        >
                                            <re-icon icon="trash" size="16" aria-hidden="true"></re-icon>
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <dialog
        id="goal-dialog"
        class="max-h-[90vh] overflow-y-auto"
        aria-labelledby="goal-form-heading"
        <?= $openGoalDialog ? ' open data-auto-open="true"' : '' ?>
    >
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="goal-form-heading" class="text-lg font-semibold">
                    <?= $editing !== null ? 'Ubah Target Tabungan' : 'Tambah Target Tabungan' ?>
                </h2>
                <p class="mt-1 text-sm text-[var(--muted-foreground)]">
                    <?= $editing !== null ? 'Perbarui target tabungan yang tersimpan.' : 'Tetapkan target tabungan baru.' ?>
                </p>
            </div>
            <button
                type="button"
                class="btn b-gho ico"
                data-close-dialog="goal-dialog"
                aria-label="Tutup dialog"
                title="Tutup"
            >
                <re-icon icon="close" size="16" aria-hidden="true"></re-icon>
            </button>
        </div>

        <?php if ($hasGoalFormErrors): ?>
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
                <input type="hidden" name="goal_id" value="<?= e((string) $editing['id']) ?>">
            <?php endif; ?>

            <div>
                <label for="nama" class="fl mb-1.5">Nama target</label>
                <input id="nama" name="nama" type="text" required maxlength="100" value="<?= e($old['nama']) ?>" class="inp">
            </div>

            <div>
                <label for="target_nominal" class="fl mb-1.5">Nominal target</label>
                <input
                    id="target_nominal"
                    name="target_nominal"
                    type="number"
                    required
                    min="0"
                    step="0.01"
                    value="<?= e($old['target_nominal']) ?>"
                    placeholder="0"
                    class="inp"
                    aria-describedby="target_nominal-hint"
                >
                <p id="target_nominal-hint" class="hint mt-1.5">Harus lebih besar dari 0.</p>
            </div>

            <div>
                <label for="tanggal_target" class="fl mb-1.5">Tanggal target (opsional)</label>
                <input id="tanggal_target" name="tanggal_target" type="date" value="<?= e($old['tanggal_target']) ?>" class="inp">
            </div>

            <div class="flex flex-wrap justify-end gap-2 pt-1">
                <a href="<?= e($baseGoalUrl) ?>" class="btn b-gho">Batal</a>
                <button type="submit" class="btn b-pri">
                    <?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Target' ?>
                </button>
            </div>
        </form>
    </dialog>

    <dialog
        id="delete-dialog"
        class="max-h-[90vh] overflow-y-auto"
        aria-labelledby="delete-dialog-title"
        aria-describedby="delete-dialog-description"
    >
        <div class="flex items-start gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-[var(--muted)] text-[var(--destructive)]" aria-hidden="true">
                <re-icon icon="trash" size="20"></re-icon>
            </span>
            <div>
                <h2 id="delete-dialog-title" class="text-lg font-semibold">Hapus Target Tabungan?</h2>
                <p id="delete-dialog-description" class="mt-1 text-sm text-[var(--muted-foreground)]">
                    Target yang dipilih beserta seluruh riwayat setorannya akan dihapus dan tidak dapat dikembalikan.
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
