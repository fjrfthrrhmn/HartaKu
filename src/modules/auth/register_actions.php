<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/flash.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/auth_service.php';

/**
 * Memproses submit form registrasi.
 *
 * @return void
 */
function handleRegister(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    startSession();

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        $_SESSION['old_register'] = ['nama' => trim((string) ($_POST['nama'] ?? '')), 'email' => trim((string) ($_POST['email'] ?? ''))];
        return;
    }

    $name = (string) ($_POST['nama'] ?? '');
    $email = (string) ($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    $result = registerUser(getConnection(), $name, $email, $password);
    if ($result['errors'] !== []) {
        setFlash('error', implode(' ', $result['errors']));
        $_SESSION['old_register'] = ['nama' => $result['name'], 'email' => $result['email']];
        return;
    }

    unset($_SESSION['old_register']);
    setFlash('success', 'Registrasi berhasil. Silakan masuk.');
    header('Location: ' . appUrl('src/app/(public)/auth/login/'));
    exit;
}
