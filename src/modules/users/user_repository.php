<?php

/**
 * Mencari user berdasarkan ID.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID user.
 * @return array|null Data user atau null jika tidak ditemukan.
 */
function findUserById(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, nama, email, password, created_at FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $user = $stmt->fetch();

    return $user === false ? null : $user;
}

/**
 * Mengecek apakah email sudah dipakai user lain.
 *
 * @param PDO $pdo Koneksi database.
 * @param string $email Email yang dicek.
 * @param int $id ID user saat ini.
 * @return array|null Data user lain jika ada.
 */
function findUserByEmailExceptId(PDO $pdo, string $email, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1');
    $stmt->execute(['email' => $email, 'id' => $id]);
    $user = $stmt->fetch();

    return $user === false ? null : $user;
}

/**
 * Memperbarui nama dan email user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID user.
 * @param string $name Nama baru.
 * @param string $email Email baru.
 * @return void
 */
function updateProfile(PDO $pdo, int $id, string $name, string $email): void
{
    $stmt = $pdo->prepare('UPDATE users SET nama = :nama, email = :email WHERE id = :id');
    $stmt->execute(['nama' => $name, 'email' => $email, 'id' => $id]);
}

/**
 * Memperbarui password hash user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID user.
 * @param string $passwordHash Password hash baru.
 * @return void
 */
function updatePassword(PDO $pdo, int $id, string $passwordHash): void
{
    $stmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
    $stmt->execute(['password' => $passwordHash, 'id' => $id]);
}
