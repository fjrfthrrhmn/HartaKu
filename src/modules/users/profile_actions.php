<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/flash.php';
require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/user_service.php';

/**
 * Memproses aksi profil: ubah profil dan/atau ubah password.
 *
 * @return void
 */
function handleProfileActions(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    requireAuth();
    startSession();

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        return;
    }

    $action = (string) ($_POST['action'] ?? '');
    $userId = currentUserId();
    if ($userId === null) {
        requireAuth();
    }

    $pdo = getConnection();

    if ($action === 'update_profile') {
        $result = updateProfileForUser($pdo, $userId, (string) ($_POST['nama'] ?? ''), (string) ($_POST['email'] ?? ''));
        if ($result['errors'] !== []) {
            setFlash('error', implode(' ', $result['errors']));
            return;
        }
        $_SESSION['user_name'] = $result['name'];

        $oldPassword = (string) ($_POST['old_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $wantsPasswordChange = $oldPassword !== '' || $newPassword !== '';
        if ($wantsPasswordChange) {
            $passwordResult = changePasswordForUser($pdo, $userId, $oldPassword, $newPassword);
            if ($passwordResult['errors'] !== []) {
                setFlash('error', implode(' ', $passwordResult['errors']));
                header('Location: ' . appUrl('src/app/dashboard/profile/?drawer=password'));
                exit;
            }
        }

        setFlash('success', 'Profil berhasil diperbarui.');
        header('Location: ' . appUrl('src/app/dashboard/profile/'));
        exit;
    }

    if ($action === 'change_password') {
        $result = changePasswordForUser($pdo, $userId, (string) ($_POST['old_password'] ?? ''), (string) ($_POST['new_password'] ?? ''));
        if ($result['errors'] !== []) {
            setFlash('error', implode(' ', $result['errors']));
            return;
        }
        setFlash('success', 'Profil berhasil diperbarui.');
        header('Location: ' . appUrl('src/app/dashboard/profile/'));
        exit;
    }

    setFlash('error', 'Aksi tidak dikenali.');
}
