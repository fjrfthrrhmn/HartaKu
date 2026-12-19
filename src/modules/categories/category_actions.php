<?php

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/flash.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/category_service.php';

/**
 * Memproses aksi kategori dan menyiapkan state halaman.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user login.
 * @return array{errors:string[],old:array{nama:string,tipe:string},editing:array|null} State form: error, nilai terakhir, dan kategori yang sedang diubah.
 */
function handleCategoryActions(PDO $pdo, int $userId): array
{
    $state = [
        'errors' => [],
        'old' => ['nama' => '', 'tipe' => ''],
        'editing' => null,
    ];

    $redirect = static function (): void {
        header('Location: ' . appUrl('src/app/dashboard/categories/index.php'));
        exit;
    };

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $state['old'] = [
            'nama' => (string) ($_POST['nama'] ?? ''),
            'tipe' => (string) ($_POST['tipe'] ?? ''),
        ];

        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            setFlash('error', 'Permintaan tidak valid. Silakan coba lagi.');
            $redirect();
        }

        $action = (string) ($_POST['action'] ?? '');
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $old = $state['old'];

        if ($action === 'create') {
            $result = createCategoryForUser($pdo, $userId, $old['nama'], $old['tipe']);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Kategori berhasil ditambahkan.');
            $redirect();
        }

        if ($action === 'update') {
            $state['editing'] = findCategoryById($pdo, $categoryId, $userId);
            $result = updateCategoryForUser($pdo, $categoryId, $userId, $old['nama'], $old['tipe']);
            if ($result['errors'] !== []) {
                $state['errors'] = $result['errors'];
                return $state;
            }
            setFlash('success', 'Kategori berhasil diperbarui.');
            $redirect();
        }

        if ($action === 'delete') {
            $result = deleteCategoryForUser($pdo, $categoryId, $userId);
            if ($result['errors'] !== []) {
                setFlash('error', implode(' ', $result['errors']));
                $redirect();
            }
            setFlash('success', 'Kategori berhasil dihapus.');
            $redirect();
        }

        setFlash('error', 'Aksi tidak dikenali.');
        $redirect();
    }

    if (isset($_GET['edit'])) {
        $category = findCategoryById($pdo, (int) $_GET['edit'], $userId);
        if ($category === null) {
            setFlash('error', 'Kategori tidak ditemukan.');
            $redirect();
        }
        $state['editing'] = $category;
        $state['old'] = ['nama' => $category['nama'], 'tipe' => $category['tipe']];
    }

    return $state;
}
