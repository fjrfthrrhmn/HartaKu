<?php

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/flash.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/budget_service.php';

/**
 * Memproses aksi daftar/form anggaran dan menyiapkan state halaman.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user login.
 * @return array{errors:string[], old:array{category_id:string, bulan:string, tahun:string, batas:string}, editing:array|null, filters:array{month:int, year:int}} State form: error, nilai terakhir, anggaran yang sedang diubah, dan filter periode.
 */
function handleBudgetActions(PDO $pdo, int $userId): array
{
    $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : null;
    $year = isset($_GET['year']) && is_string($_GET['year']) ? $_GET['year'] : null;
    $state = [
        'errors' => [],
        'old' => ['category_id' => '', 'bulan' => '', 'tahun' => '', 'batas' => ''],
        'editing' => null,
        'filters' => normalizeBudgetPeriod($month, $year),
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $state['old'] = [
            'category_id' => (string) ($_POST['category_id'] ?? ''),
            'bulan' => (string) ($_POST['bulan'] ?? ''),
            'tahun' => (string) ($_POST['tahun'] ?? ''),
            'batas' => (string) ($_POST['batas'] ?? ''),
        ];
        if (isset($_POST['bulan'], $_POST['tahun'])) {
            $state['filters'] = normalizeBudgetPeriod((string) $_POST['bulan'], (string) $_POST['tahun']);
        }

        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $state['errors'] = ['Permintaan tidak valid. Silakan coba lagi.'];
            return $state;
        }

        $action = (string) ($_POST['action'] ?? '');
        $budgetId = (int) ($_POST['budget_id'] ?? 0);
        $old = $state['old'];
        $periodQuery = '?month=' . $state['filters']['month'] . '&year=' . $state['filters']['year'];

        if ($action === 'create') {
            $result = createBudgetForUser($pdo, $userId, $old['category_id'], $old['bulan'], $old['tahun'], $old['batas']);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Anggaran berhasil ditambahkan.');
            header('Location: ' . appUrl('src/app/dashboard/budgets/index.php') . $periodQuery);
            exit;
        }

        if ($action === 'update') {
            $state['editing'] = findBudgetById($pdo, $budgetId, $userId);
            $result = updateBudgetForUser($pdo, $budgetId, $userId, $old['category_id'], $old['bulan'], $old['tahun'], $old['batas']);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Anggaran berhasil diperbarui.');
            header('Location: ' . appUrl('src/app/dashboard/budgets/index.php') . $periodQuery);
            exit;
        }

        if ($action === 'delete') {
            $budget = findBudgetById($pdo, $budgetId, $userId);
            if (isset($_POST['month'], $_POST['year'])) {
                $deletePeriod = normalizeBudgetPeriod((string) $_POST['month'], (string) $_POST['year']);
            } elseif ($budget !== null) {
                $deletePeriod = ['month' => $budget['bulan'], 'year' => $budget['tahun']];
            } else {
                $deletePeriod = $state['filters'];
            }
            $result = deleteBudgetForUser($pdo, $budgetId, $userId);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                $state['filters'] = $deletePeriod;
                return $state;
            }
            setFlash('success', 'Anggaran berhasil dihapus.');
            header('Location: ' . appUrl('src/app/dashboard/budgets/index.php') . '?month=' . $deletePeriod['month'] . '&year=' . $deletePeriod['year']);
            exit;
        }

        $state['errors'] = ['Aksi tidak dikenali.'];
        return $state;
    }

    if (isset($_GET['edit'])) {
        $budget = findBudgetById($pdo, (int) $_GET['edit'], $userId);
        if ($budget === null) {
            setFlash('error', 'Anggaran tidak ditemukan.');
            header('Location: ' . appUrl('src/app/dashboard/budgets/index.php') . '?month=' . $state['filters']['month'] . '&year=' . $state['filters']['year']);
            exit;
        }
        $state['editing'] = $budget;
        $state['old'] = [
            'category_id' => (string) $budget['category_id'],
            'bulan' => (string) $budget['bulan'],
            'tahun' => (string) $budget['tahun'],
            'batas' => (string) $budget['batas'],
        ];
    }

    return $state;
}

