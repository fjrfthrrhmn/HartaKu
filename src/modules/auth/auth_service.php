<?php

require_once __DIR__ . '/auth_repository.php';

/**
 * Menormalkan email menjadi huruf kecil tanpa spasi.
 *
 * @param string $email Email input.
 * @return string Email ternormalisasi.
 */
function normalizeEmail(string $email): string
{
    return strtolower(trim($email));
}

/**
 * Memvalidasi input registrasi.
 *
 * @param string $name Nama user.
 * @param string $email Email user.
 * @param string $password Password user.
 * @return array{errors:string[],name:string,email:string} Hasil validasi.
 */
function validateRegistrationInput(string $name, string $email, string $password): array
{
    $errors = [];
    $name = trim($name);
    $email = normalizeEmail($email);

    if ($name === '') {
        $errors[] = 'Nama wajib diisi.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Alamat email tidak valid.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Kata sandi minimal 8 karakter.';
    }

    return ['errors' => $errors, 'name' => $name, 'email' => $email];
}

/**
 * Mendaftarkan user baru dengan validasi dan hash password.
 *
 * @param PDO $pdo Koneksi database.
 * @param string $name Nama user.
 * @param string $email Email user.
 * @param string $password Password plain text.
 * @return array{errors:string[],name:string,email:string} Hasil proses registrasi.
 */
function registerUser(PDO $pdo, string $name, string $email, string $password): array
{
    $validated = validateRegistrationInput($name, $email, $password);
    if ($validated['errors'] !== []) {
        return $validated;
    }

    if (findUserByEmail($pdo, $validated['email']) !== null) {
        $validated['errors'][] = 'Alamat email sudah terdaftar.';
        return $validated;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        createUser($pdo, $validated['name'], $validated['email'], $hash);
    } catch (PDOException $e) {
        // Menangani bentrok unik jika dua submit terjadi bersamaan.
        if ($e->getCode() === '23000') {
            $validated['errors'][] = 'Alamat email sudah terdaftar.';
            return $validated;
        }
        throw $e;
    }

    $validated['errors'] = [];
    return $validated;
}

/**
 * Memverifikasi kredensial login user.
 *
 * @param PDO $pdo Koneksi database.
 * @param string $email Email user.
 * @param string $password Password plain text.
 * @return array|null Data user jika valid, null jika gagal.
 */
function authenticateUser(PDO $pdo, string $email, string $password): ?array
{
    $email = normalizeEmail($email);
    if ($email === '' || $password === '') {
        return null;
    }

    $user = findUserByEmail($pdo, $email);
    if ($user === null || !password_verify($password, $user['password'])) {
        return null;
    }

    return $user;
}
