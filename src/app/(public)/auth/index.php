<?php

require_once __DIR__ . '/../../config/session.php';

startSession();

if (isset($_SESSION['user_id'])) {
    header('Location: /src/app/dashboard/index.php');
    exit;
}

header('Location: /src/app/(public)/auth/login/index.php');
exit;
