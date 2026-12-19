<?php

require_once __DIR__ . '/../../../config/session.php';
require_once __DIR__ . '/../../../shared/url.php';

startSession();

if (isset($_SESSION['user_id'])) {
    header('Location: ' . appUrl('src/app/dashboard/'));
    exit;
}

header('Location: ' . appUrl('src/app/(public)/auth/login/'));
exit;
