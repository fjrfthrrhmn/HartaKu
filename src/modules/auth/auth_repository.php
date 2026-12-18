<?php

/**
 * Mencari user berdasarkan email.
 *
 * @param PDO $pdo Koneksi database.
 * @param string $email Email user.
 * @return array|null Data user atau null jika tidak ditemukan.
 */
function findUserByEmail(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare('SELECT id, nama, email, password FROM users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();

    return $user === false ? null : $user;
}

/**
 * Menyimpan user baru.
 *
 * @param PDO $pdo Koneksi database.
 * @param string $name Nama user.
 * @param string $email Email user.
 * @param string $passwordHash Password yang sudah di-hash.
 * @return int ID user baru.
 */
function createUser(PDO $pdo, string $name, string $email, string $passwordHash): int
{
    $stmt = $pdo->prepare('INSERT INTO users (nama, email, password) VALUES (:nama, :email, :password)');
    $stmt->execute([
        'nama' => $name,
        'email' => $email,
        'password' => $passwordHash,
    ]);

    return (int) $pdo->lastInsertId();
}
