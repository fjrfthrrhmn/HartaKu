<?php

require_once __DIR__ . '/category_repository.php';

/**
 * Memvalidasi dan menormalkan input nama serta tipe kategori.
 *
 * @param string $name Nama kategori mentah.
 * @param string $type Tipe kategori mentah.
 * @return array{errors:string[],nama:string,tipe:string} Error dan nilai ternormalisasi.
 */
function validateCategoryInput(string $name, string $type): array
{
    $name = trim($name);
    $type = trim($type);
    $errors = [];

    if ($name === '') {
        $errors[] = 'Nama kategori wajib diisi.';
    } elseif (mb_strlen($name) > 50) {
        $errors[] = 'Nama kategori maksimal 50 karakter.';
    }
    if (!in_array($type, ['pemasukan', 'pengeluaran'], true)) {
        $errors[] = 'Tipe kategori tidak valid.';
    }

    return ['errors' => $errors, 'nama' => $name, 'tipe' => $type];
}

/**
 * Membuat kategori baru untuk user setelah validasi dan cek duplikat nama.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param string $name Nama kategori mentah.
 * @param string $type Tipe kategori mentah.
 * @return array{errors:string[]} Daftar error; kosong bila berhasil.
 */
function createCategoryForUser(PDO $pdo, int $userId, string $name, string $type): array
{
    $input = validateCategoryInput($name, $type);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }
    if (findCategoryByName($pdo, $input['nama'], $userId) !== null) {
        return ['errors' => ['Nama kategori sudah digunakan.']];
    }

    try {
        createCategory($pdo, $userId, $input['nama'], $input['tipe']);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['errors' => ['Nama kategori sudah digunakan.']];
        }
        throw $e;
    }

    return ['errors' => []];
}

/**
 * Mengubah kategori milik user setelah validasi kepemilikan dan duplikat nama.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID kategori.
 * @param int $userId ID user pemilik.
 * @param string $name Nama kategori baru.
 * @param string $type Tipe kategori baru.
 * @return array{errors:string[]} Daftar error; kosong bila berhasil.
 */
function updateCategoryForUser(PDO $pdo, int $id, int $userId, string $name, string $type): array
{
    $input = validateCategoryInput($name, $type);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }
    if (findCategoryById($pdo, $id, $userId) === null) {
        return ['errors' => ['Kategori tidak ditemukan.']];
    }
    if (findCategoryByName($pdo, $input['nama'], $userId, $id) !== null) {
        return ['errors' => ['Nama kategori sudah digunakan.']];
    }

    try {
        if (!updateCategory($pdo, $id, $userId, $input['nama'], $input['tipe'])) {
            return ['errors' => ['Kategori tidak ditemukan.']];
        }
    } catch (PDOException $e) {
        // Fallback constraint UNIQUE bila pemeriksaan duplikat terlewati karena race condition.
        if ((string) $e->getCode() === '23000') {
            return ['errors' => ['Nama kategori sudah digunakan.']];
        }
        throw $e;
    }

    return ['errors' => []];
}

/**
 * Menghapus kategori milik user bila tidak dipakai transaksi atau anggaran (FR-09).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID kategori.
 * @param int $userId ID user pemilik.
 * @return array{errors:string[]} Daftar error; kosong bila berhasil.
 */
function deleteCategoryForUser(PDO $pdo, int $id, int $userId): array
{
    if (findCategoryById($pdo, $id, $userId) === null) {
        return ['errors' => ['Kategori tidak ditemukan.']];
    }

    $usage = countCategoryUsage($pdo, $id, $userId);
    if ($usage['transactions'] > 0 || $usage['budgets'] > 0) {
        return ['errors' => ['Kategori tidak dapat dihapus karena sudah digunakan.']];
    }

    try {
        if (!deleteCategory($pdo, $id, $userId)) {
            return ['errors' => ['Kategori tidak ditemukan.']];
        }
    } catch (PDOException $e) {
        // Fallback FK RESTRICT bila pemakaian muncul di antara pengecekan dan penghapusan.
        if ((string) $e->getCode() === '23000') {
            return ['errors' => ['Kategori tidak dapat dihapus karena sudah digunakan.']];
        }
        throw $e;
    }

    return ['errors' => []];
}
