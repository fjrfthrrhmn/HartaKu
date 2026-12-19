<?php

require_once __DIR__ . '/../../shared/auth_guard.php';
require_once __DIR__ . '/../../shared/csrf.php';
require_once __DIR__ . '/../../shared/view.php';
require_once __DIR__ . '/../../shared/url.php';
require_once __DIR__ . '/../../config/session.php';

requireAuth();
startSession();

$name = $_SESSION['user_name'] ?? 'Pengguna';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dasbor - HartaKu</title>
</head>
<body>
<main>
    <h1>Dasbor</h1>
    <p>Halo, <?= e((string) $name) ?>.</p>

    <nav>
        <ul>
            <li><a href="<?= e(appUrl('src/app/dashboard/profile/')) ?>">Profil</a></li>
        </ul>
    </nav>

    <form method="post" action="<?= e(appUrl('src/app/(public)/auth/logout/')) ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <button type="submit">Keluar</button>
    </form>
</main>
</body>
</html>
