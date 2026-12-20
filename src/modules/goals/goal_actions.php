<?php

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/flash.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/goal_service.php';

/**
 * Memproses aksi daftar/form target tabungan dan menyiapkan state halaman.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user login.
 * @return array{errors:string[], old:array{nama:string, target_nominal:string, tanggal_target:string}, editing:array|null} State form: error, nilai terakhir, dan target yang sedang diubah.
 */
function handleGoalActions(PDO $pdo, int $userId): array
{
    $state = [
        'errors' => [],
        'old' => ['nama' => '', 'target_nominal' => '', 'tanggal_target' => ''],
        'editing' => null,
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $state['old'] = [
            'nama' => (string) ($_POST['nama'] ?? ''),
            'target_nominal' => (string) ($_POST['target_nominal'] ?? ''),
            'tanggal_target' => (string) ($_POST['tanggal_target'] ?? ''),
        ];

        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $state['errors'] = ['Permintaan tidak valid. Silakan coba lagi.'];
            return $state;
        }

        $action = (string) ($_POST['action'] ?? '');
        $goalId = (int) ($_POST['goal_id'] ?? 0);

        if ($action === 'create') {
            $result = createGoalForUser($pdo, $userId, $state['old']['nama'], $state['old']['target_nominal'], $state['old']['tanggal_target']);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Target tabungan berhasil ditambahkan.');
            header('Location: ' . appUrl('src/app/dashboard/goals/index.php'));
            exit;
        }

        if ($action === 'update') {
            $state['editing'] = findGoalById($pdo, $goalId, $userId);
            $result = updateGoalForUser($pdo, $goalId, $userId, $state['old']['nama'], $state['old']['target_nominal'], $state['old']['tanggal_target']);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Target tabungan berhasil diperbarui.');
            header('Location: ' . appUrl('src/app/dashboard/goals/index.php'));
            exit;
        }

        if ($action === 'delete') {
            $result = deleteGoalForUser($pdo, $goalId, $userId);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Target tabungan berhasil dihapus.');
            header('Location: ' . appUrl('src/app/dashboard/goals/index.php'));
            exit;
        }

        $state['errors'] = ['Aksi tidak dikenali.'];
        return $state;
    }

    if (isset($_GET['edit'])) {
        $goal = findGoalById($pdo, (int) $_GET['edit'], $userId);
        if ($goal === null) {
            setFlash('error', 'Target tabungan tidak ditemukan.');
            header('Location: ' . appUrl('src/app/dashboard/goals/index.php'));
            exit;
        }
        $state['editing'] = $goal;
        $state['old'] = [
            'nama' => $goal['nama'],
            'target_nominal' => (string) $goal['target_nominal'],
            'tanggal_target' => $goal['tanggal_target'] ?? '',
        ];
    }

    return $state;
}

