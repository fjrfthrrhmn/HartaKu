<?php

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/flash.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/transaction_service.php';

/**
 * Memproses aksi daftar/form transaksi dan menyiapkan state halaman.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user login.
 * @return array{errors:string[], old:array{category_id:string, jumlah:string, tanggal:string, catatan:string}, editing:array|null, filters:array{type:string, category_id:int, date_from:string, date_to:string, q:string}} State form: error, nilai terakhir, transaksi yang sedang diubah, dan filter aktif.
 */
function handleTransactionActions(PDO $pdo, int $userId): array
{
    $normalized = normalizeTransactionFilters($_GET);
    $state = [
        'errors' => $normalized['errors'],
        'old' => ['category_id' => '', 'jumlah' => '', 'tanggal' => '', 'catatan' => ''],
        'editing' => null,
        'filters' => $normalized['filters'],
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $state['old'] = [
            'category_id' => (string) ($_POST['category_id'] ?? ''),
            'jumlah' => (string) ($_POST['jumlah'] ?? ''),
            'tanggal' => (string) ($_POST['tanggal'] ?? ''),
            'catatan' => (string) ($_POST['catatan'] ?? ''),
        ];

        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $state['errors'] = ['Permintaan tidak valid. Silakan coba lagi.'];
            return $state;
        }

        $action = (string) ($_POST['action'] ?? '');
        $transactionId = (int) ($_POST['transaction_id'] ?? 0);
        $old = $state['old'];

        if ($action === 'create') {
            $result = createTransactionForUser($pdo, $userId, $old['category_id'], $old['jumlah'], $old['tanggal'], $old['catatan']);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Transaksi berhasil ditambahkan.');
            header('Location: ' . appUrl('src/app/dashboard/transactions/index.php'));
            exit;
        }

        if ($action === 'update') {
            $state['editing'] = findTransactionById($pdo, $transactionId, $userId);
            $result = updateTransactionForUser($pdo, $transactionId, $userId, $old['category_id'], $old['jumlah'], $old['tanggal'], $old['catatan']);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Transaksi berhasil diperbarui.');
            header('Location: ' . appUrl('src/app/dashboard/transactions/index.php'));
            exit;
        }

        if ($action === 'delete') {
            $result = deleteTransactionForUser($pdo, $transactionId, $userId);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Transaksi berhasil dihapus.');
            header('Location: ' . appUrl('src/app/dashboard/transactions/index.php'));
            exit;
        }

        $state['errors'] = ['Aksi tidak dikenali.'];
        return $state;
    }

    if (isset($_GET['edit'])) {
        $transaction = findTransactionById($pdo, (int) $_GET['edit'], $userId);
        if ($transaction === null) {
            setFlash('error', 'Transaksi tidak ditemukan.');
            header('Location: ' . appUrl('src/app/dashboard/transactions/index.php'));
            exit;
        }
        $state['editing'] = $transaction;
        $state['old'] = [
            'category_id' => (string) $transaction['category_id'],
            'jumlah' => (string) $transaction['jumlah'],
            'tanggal' => $transaction['tanggal'],
            'catatan' => $transaction['catatan'] ?? '',
        ];
    }

    return $state;
}

