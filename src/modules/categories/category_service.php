<?php

require_once __DIR__ . '/category_repository.php';

/**
 * Menormalkan filter tipe kategori dari input pengguna.
 *
 * @param string|null $type Nilai tipe mentah.
 * @return string 'pemasukan', 'pengeluaran', atau string kosong bila tidak valid.
 */
function normalizeCategoryTypeFilter(?string $type): string
{
    $type = trim((string) $type);

    return in_array($type, ['pemasukan', 'pengeluaran'], true) ? $type : '';
}

/**
 * Mengambil daftar kategori milik user beserta pemakaian dan ringkasan jumlahnya (FR-06).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param string $type Filter tipe ('pemasukan', 'pengeluaran', atau kosong untuk semua).
 * @param int|null $month Bulan untuk total transaksi (default: bulan berjalan).
 * @param int|null $year Tahun untuk total transaksi (default: tahun berjalan).
 * @return array{items:array<int, array{id:int, user_id:int, nama:string, tipe:string, transaction_count:int, budget_count:int, total_bulan:float}>, summary:array{total:int, pemasukan:int, pengeluaran:int}} Daftar terfilter dan ringkasan seluruh kategori.
 */
function getCategoryListForUser(PDO $pdo, int $userId, string $type = '', ?int $month = null, ?int $year = null): array
{
    $now = new DateTimeImmutable();
    $month = $month ?? (int) $now->format('n');
    $year = $year ?? (int) $now->format('Y');
    $all = listCategoriesWithUsage($pdo, $userId, $month, $year);
    $summary = ['total' => count($all), 'pemasukan' => 0, 'pengeluaran' => 0];
    $items = [];

    foreach ($all as $category) {
        $summary[$category['tipe']]++;
        if ($type === '' || $category['tipe'] === $type) {
            $items[] = $category;
        }
    }

    return ['items' => $items, 'summary' => $summary];
}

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
 * Mengubah kategori milik user setelah validasi kepemilikan dan duplikat nama (FR-08).
 * Kategori yang sudah memiliki anggaran tidak boleh diubah menjadi pemasukan (BR-05).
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

    $existing = findCategoryById($pdo, $id, $userId);
    if ($existing === null) {
        return ['errors' => ['Kategori tidak ditemukan.']];
    }
    if (findCategoryByName($pdo, $input['nama'], $userId, $id) !== null) {
        return ['errors' => ['Nama kategori sudah digunakan.']];
    }
    if ($existing['tipe'] !== $input['tipe'] && $input['tipe'] === 'pemasukan') {
        $usage = countCategoryUsage($pdo, $id, $userId);
        if ($usage['budgets'] > 0) {
            return ['errors' => ['Tipe tidak dapat diubah menjadi pemasukan karena kategori sudah memiliki anggaran.']];
        }
    }

    try {
        if (!updateCategory($pdo, $id, $userId, $input['nama'], $input['tipe'])) {
            // rowCount 0 juga terjadi bila data tidak berubah; kategori sudah dipastikan ada di atas.
            return ['errors' => []];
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
 * Menghapus kategori milik user bila tidak dipakai transaksi atau anggaran (FR-09, BR-04).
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
        return ['errors' => [sprintf(
            'Kategori tidak dapat dihapus karena sudah digunakan (%d transaksi, %d anggaran).',
            $usage['transactions'],
            $usage['budgets']
        )]];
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