<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../modules/users/profile_actions.php';
require_once __DIR__ . '/../../../modules/users/user_repository.php';

requireAuth();
handleProfileActions();

$user = findUserById(getConnection(), (int) currentUserId());
if ($user === null) {
    setFlash('error', 'Sesi tidak valid. Silakan masuk kembali.');
    header('Location: ' . appUrl('src/app/(public)/auth/login/'));
    exit;
}

$error = getFlash('error');
$success = getFlash('success');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil - HartaKu</title>
</head>
<body>
<main>
    <h1>Profil</h1>
    <p>Kelola data akun Anda.</p>

    <?php if ($error): ?>
        <p role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <?php if ($success): ?>
        <p><?= e($success) ?></p>
    <?php endif; ?>

    <section>
        <h2>Ubah Profil</h2>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="update_profile">
            <p>
                <label for="nama">Nama</label><br>
                <input id="nama" name="nama" type="text" required value="<?= e($user['nama']) ?>">
            </p>
            <p>
                <label for="email">Email</label><br>
                <input id="email" name="email" type="email" required value="<?= e($user['email']) ?>">
            </p>
            <button type="submit">Simpan Profil</button>
        </form>
    </section>

    <section>
        <h2>Ubah Password</h2>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="change_password">
            <p>
                <label for="old_password">Password Lama</label><br>
                <input id="old_password" name="old_password" type="password" required>
            </p>
            <p>
                <label for="new_password">Password Baru</label><br>
                <input id="new_password" name="new_password" type="password" required minlength="8">
            </p>
            <button type="submit">Simpan Password</button>
        </form>
    </section>

    <nav>
        <p><a href="<?= e(appUrl('src/app/dashboard/')) ?>">Kembali ke Dasbor</a></p>
    </nav>
</main>
</body>
</html>
