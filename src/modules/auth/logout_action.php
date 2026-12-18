<?php

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';

/**
 * Memproses logout dan mengakhiri session user.
 *
 * @return void
 */
function handleLogout(): void
{
    startSession();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: /src/app/(public)/auth/login/index.php');
        exit;
    }

    requireAuth();

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        header('Location: /src/app/dashboard/index.php');
        exit;
    }

    $_SESSION = ['flash' => ['success' => 'Anda berhasil keluar.']];
    session_regenerate_id(true);
    header('Location: /src/app/(public)/auth/login/index.php');
    exit;
}
