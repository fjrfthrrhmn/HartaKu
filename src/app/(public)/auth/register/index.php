<?php

require_once __DIR__ . '/../../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../../shared/csrf.php';
require_once __DIR__ . '/../../../../shared/flash.php';
require_once __DIR__ . '/../../../../shared/view.php';
require_once __DIR__ . '/../../../../modules/auth/register_actions.php';

requireGuest();
handleRegister();

$error = getFlash('error');
$success = getFlash('success');
$old = $_SESSION['old_register'] ?? ['nama' => '', 'email' => ''];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar - HartaKu</title>
</head>
<body>
<main>
    <h1>Daftar Akun</h1>
    <p>Buat akun HartaKu baru.</p>

    <?php if ($error): ?>
        <p role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <?php if ($success): ?>
        <p><?= e($success) ?></p>
    <?php endif; ?>

    <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <p>
            <label for="nama">Nama</label><br>
            <input id="nama" name="nama" type="text" required value="<?= e((string) $old['nama']) ?>">
        </p>
        <p>
            <label for="email">Email</label><br>
            <input id="email" name="email" type="email" required value="<?= e((string) $old['email']) ?>">
        </p>
        <p>
            <label for="password">Password</label><br>
            <input id="password" name="password" type="password" required minlength="8">
        </p>
        <button type="submit">Daftar</button>
    </form>

    <p>Sudah punya akun? <a href="/src/app/(public)/auth/login/index.php">Masuk</a></p>
</main>
</body>
</html>
