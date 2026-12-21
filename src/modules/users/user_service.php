<?php

require_once __DIR__ . '/user_repository.php';
require_once __DIR__ . '/../auth/auth_service.php';

/**
 * Mengambil data profil user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @return array|null Data profil user.
 */
function getProfile(PDO $pdo, int $userId): ?array
{
    return findUserById($pdo, $userId);
}

/**
 * Memvalidasi dan memperbarui profil user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param string $name Nama baru.
 * @param string $email Email baru.
 * @return array{errors:string[],name:string,email:string} Hasil proses update profil.
 */
function updateProfileForUser(PDO $pdo, int $userId, string $name, string $email): array
{
    $name = trim($name);
    $email = normalizeEmail($email);
    $errors = [];

    if ($name === '') {
        $errors[] = 'Nama wajib diisi.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email tidak valid.';
    }
    if ($errors !== []) {
        return ['errors' => $errors, 'name' => $name, 'email' => $email];
    }

    if (findUserByEmailExceptId($pdo, $email, $userId) !== null) {
        return ['errors' => ['Email sudah digunakan.'], 'name' => $name, 'email' => $email];
    }

    try {
        updateProfile($pdo, $userId, $name, $email);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return ['errors' => ['Email sudah digunakan.'], 'name' => $name, 'email' => $email];
        }
        throw $e;
    }

    return ['errors' => [], 'name' => $name, 'email' => $email];
}

/**
 * Memvalidasi password lama lalu mengganti password user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param string $oldPassword Password lama.
 * @param string $newPassword Password baru.
 * @return array{errors:string[]} Hasil proses ubah password.
 */
function changePasswordForUser(PDO $pdo, int $userId, string $oldPassword, string $newPassword): array
{
    $errors = [];
    $user = findUserById($pdo, $userId);
    if ($user === null) {
        return ['errors' => ['Pengguna tidak ditemukan.']];
    }

    if (!password_verify($oldPassword, $user['password'])) {
        $errors[] = 'Password lama tidak benar.';
    }
    if (password_verify($newPassword, $user['password'])) {
        $errors[] = 'Password baru tidak boleh sama dengan password saat ini.';
    }
    if (strlen($newPassword) < 8) {
        $errors[] = 'Password baru minimal 8 karakter.';
    }
    if ($errors !== []) {
        return ['errors' => $errors];
    }

    updatePassword($pdo, $userId, password_hash($newPassword, PASSWORD_DEFAULT));
    return ['errors' => []];
}
