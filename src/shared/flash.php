<?php

require_once __DIR__ . '/../config/session.php';

function setFlash(string $key, string $message): void
{
    startSession();
    $_SESSION['flash'][$key] = $message;
}

function getFlash(string $key): ?string
{
    startSession();
    if (!isset($_SESSION['flash'][$key])) {
        return null;
    }

    $message = $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);
    return $message;
}
