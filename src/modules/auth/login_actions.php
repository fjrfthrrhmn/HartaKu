<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/flash.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/auth_service.php';

/**
 * Memproses submit form login.
 *
 * @return void
 */
function handleLogin(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    startSession();

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        $_SESSION['old_login'] = ['email' => trim((string) ($_POST['email'] ?? ''))];
        return;
    }

    $email = (string) ($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $user = authenticateUser(getConnection(), $email, $password);

    if ($user === null) {
        setFlash('error', 'Alamat email atau kata sandi salah.');
        $_SESSION['old_login'] = ['email' => normalizeEmail($email)];
        return;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_name'] = $user['nama'];
    unset($_SESSION['old_login']);
    header('Location: ' . appUrl('src/app/dashboard/index.php'));
    exit;
}
