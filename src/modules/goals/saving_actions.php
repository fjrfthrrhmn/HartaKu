<?php

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/flash.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/goal_service.php';

/**
 * Memproses aksi tambah setoran dan menyiapkan state form halaman riwayat.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user login.
 * @param int $goalId ID target tabungan tujuan setoran.
 * @return array{errors:string[], old:array{jumlah:string, tanggal:string, catatan:string}} State form tambah setoran.
 */
function handleSavingActions(PDO $pdo, int $userId, int $goalId): array
{
    $state = [
        'errors' => [],
        'old' => ['jumlah' => '', 'tanggal' => date('Y-m-d'), 'catatan' => ''],
    ];

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return $state;
    }

    $state['old'] = [
        'jumlah' => (string) ($_POST['jumlah'] ?? ''),
        'tanggal' => (string) ($_POST['tanggal'] ?? ''),
        'catatan' => (string) ($_POST['catatan'] ?? ''),
    ];

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $state['errors'] = ['Permintaan tidak valid. Silakan coba lagi.'];
        return $state;
    }

    if ((string) ($_POST['action'] ?? '') !== 'create_saving') {
        $state['errors'] = ['Aksi tidak dikenali.'];
        return $state;
    }

    $result = addSavingForUser($pdo, $goalId, $userId, $state['old']['jumlah'], $state['old']['tanggal'], $state['old']['catatan']);
    if ($result['errors'] !== []) {
        $state['errors'] = $result['errors'];
        return $state;
    }

    setFlash('success', 'Setoran berhasil ditambahkan.');
    header('Location: ' . appUrl('src/app/dashboard/goals/savings/index.php') . '?goal_id=' . $goalId);
    exit;
}

