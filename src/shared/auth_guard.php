<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/url.php';

function isLoggedIn(): bool
{
    startSession();
    return isset($_SESSION['user_id']) && is_int($_SESSION['user_id']);
}

function currentUserId(): ?int
{
    startSession();
    return isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
}

function requireAuth(): void
{
    if (!isLoggedIn()) {
        header('Location: ' . appUrl('src/app/(public)/auth/login/index.php'));
        exit;
    }
}

function requireGuest(): void
{
    if (isLoggedIn()) {
        header('Location: ' . appUrl('src/app/dashboard/'));
        exit;
    }
}
