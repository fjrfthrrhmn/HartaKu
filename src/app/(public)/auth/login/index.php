<?php

require_once __DIR__ . '/../../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../../shared/csrf.php';
require_once __DIR__ . '/../../../../shared/flash.php';
require_once __DIR__ . '/../../../../shared/view.php';
require_once __DIR__ . '/../../../../modules/auth/login_actions.php';

requireGuest();
handleLogin();

$error = getFlash('error');
$success = getFlash('success');
$old = $_SESSION['old_login'] ?? ['email' => ''];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - HartaKu</title>
</head>
<body>
<main>
    <h1>Masuk</h1>
    <p>Masuk ke akun HartaKu Anda.</p>

    <?php if ($error): ?>
        <p role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <?php if ($success): ?>
        <p><?= e($success) ?></p>
    <?php endif; ?>

    <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <p>
            <label for="email">Email</label><br>
            <input id="email" name="email" type="email" required value="<?= e((string) $old['email']) ?>">
        </p>
        <p>
            <label for="password">Password</label><br>
            <input id="password" name="password" type="password" required>
        </p>
        <button type="submit">Masuk</button>
    </form>

    <p>Belum punya akun? <a href="/src/app/(public)/auth/register/index.php">Daftar</a></p>
</main>
</body>
</html>
