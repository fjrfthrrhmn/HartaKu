<?php

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/url.php';

/**
 * Memproses logout dan mengakhiri session user.
 *
 * @return void
 */
function handleLogout(): void
{
    startSession();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . (isLoggedIn() ? appUrl('src/app/dashboard/') : appUrl('src/app/(public)/auth/login/')));
        exit;
    }

    requireAuth();

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        header('Location: ' . appUrl('src/app/dashboard/'));
        exit;
    }

    $_SESSION = ['flash' => ['success' => 'Anda berhasil keluar.']];
    session_regenerate_id(true);
    header('Location: ' . appUrl('src/app/(public)/auth/login/'));
    exit;
}
