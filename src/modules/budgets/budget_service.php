<?php

require_once __DIR__ . '/budget_repository.php';

/**
 * Menormalkan filter periode bulan/tahun dengan fallback ke bulan berjalan.
 *
 * @param string|null $month Input bulan dari query string.
 * @param string|null $year Input tahun dari query string.
 * @param DateTimeImmutable|null $now Waktu acuan; waktu server dipakai bila null.
 * @return array{month:int, year:int} Periode bulan dan tahun yang valid.
 */
function normalizeBudgetPeriod(?string $month, ?string $year, ?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable();
    $monthValue = (int) $now->format('n');
    $yearValue = (int) $now->format('Y');

    if ($month !== null) {
        $monthText = trim($month);
        if (preg_match('/^\d{1,2}$/', $monthText) === 1) {
            $candidate = (int) $monthText;
            if ($candidate >= 1 && $candidate <= 12) {
                $monthValue = $candidate;
            }
        }
    }

    if ($year !== null) {
        $yearText = trim($year);
        if (preg_match('/^\d{4}$/', $yearText) === 1) {
            $candidate = (int) $yearText;
            if ($candidate >= 1900 && $candidate <= 2100) {
                $yearValue = $candidate;
            }
        }
    }

    return ['month' => $monthValue, 'year' => $yearValue];
}

/**
 * Memvalidasi input anggaran tanpa memeriksa kepemilikan/tipe kategori.
 *
 * @param string $categoryId ID kategori terpilih.
 * @param string $month Bulan periode.
 * @param string $year Tahun periode.
 * @param string $limit Batas anggaran.
 * @return array{errors:string[], category_id:int, month:int, year:int, limit:string} Hasil validasi dan nilai ternormalisasi.
 */
function validateBudgetInput(string $categoryId, string $month, string $year, string $limit): array
{
    $categoryId = trim($categoryId);
    $month = trim($month);
    $year = trim($year);
    $limit = trim($limit);
    $errors = [];

    if ($categoryId === '' || !ctype_digit($categoryId) || (int) $categoryId <= 0) {
        $errors[] = 'Kategori wajib dipilih.';
    }
    if ($month === '') {
        $errors[] = 'Bulan wajib diisi.';
    } elseif (!ctype_digit($month) || (int) $month < 1 || (int) $month > 12) {
        $errors[] = 'Bulan tidak valid.';
    }
    if ($year === '') {
        $errors[] = 'Tahun wajib diisi.';
    } elseif (!ctype_digit($year) || (int) $year < 2000 || (int) $year > 2100) {
        $errors[] = 'Tahun tidak valid.';
    }
    if (!is_numeric($limit) || (float) $limit <= 0.0) {
        $errors[] = 'Batas harus lebih besar dari 0.';
    } elseif ((float) $limit > 9999999999999.99) {
        $errors[] = 'Batas terlalu besar.';
    } elseif (abs((float) $limit * 100 - round((float) $limit * 100)) > 0.0000001) {
        $errors[] = 'Batas maksimal 2 angka desimal.';
    }

    return [
        'errors' => $errors,
        'category_id' => ctype_digit($categoryId) ? (int) $categoryId : 0,
        'month' => ctype_digit($month) ? (int) $month : 0,
        'year' => ctype_digit($year) ? (int) $year : 0,
        'limit' => $limit,
    ];
}

/**
 * Mengambil daftar anggaran milik user pada satu periode beserta realisasi (FR-16).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param int $month Bulan periode (1-12).
 * @param int $year Tahun periode.
 * @return array<int, array> Daftar anggaran beserta batas, realisasi, sisa, dan is_over.
 */
function getBudgetsForUser(PDO $pdo, int $userId, int $month, int $year): array
{
    return listBudgetsByPeriod($pdo, $userId, $month, $year);
}

/**
 * Mengambil daftar kategori pengeluaran milik user untuk form anggaran.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @return array<int, array{id:int, user_id:int, nama:string, tipe:string}> Daftar kategori pengeluaran milik user.
 */
function getExpenseCategoriesForUser(PDO $pdo, int $userId): array
{
    return listExpenseCategoriesByUser($pdo, $userId);
}

/**
 * Membuat anggaran baru untuk user setelah validasi kepemilikan dan tipe kategori (FR-17).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param string $categoryId ID kategori terpilih.
 * @param string $month Bulan periode.
 * @param string $year Tahun periode.
 * @param string $limit Batas anggaran.
 * @return array{errors:string[]} Daftar error validasi; kosong bila berhasil.
 */
function createBudgetForUser(PDO $pdo, int $userId, string $categoryId, string $month, string $year, string $limit): array
{
    $input = validateBudgetInput($categoryId, $month, $year, $limit);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }
    if (findExpenseCategoryForUser($pdo, $input['category_id'], $userId) === null) {
        return ['errors' => ['Kategori pengeluaran tidak ditemukan.']];
    }
    if (findBudgetByCategoryPeriod($pdo, $userId, $input['category_id'], $input['month'], $input['year']) !== null) {
        return ['errors' => ['Kategori sudah memiliki anggaran pada bulan dan tahun tersebut.']];
    }

    try {
        createBudget($pdo, $userId, $input['category_id'], $input['month'], $input['year'], $input['limit']);
    } catch (PDOException $e) {
        // Fallback constraint UNIQUE/FK bila pemeriksaan di atas terlewati karena race condition.
        if ((string) $e->getCode() === '23000') {
            return ['errors' => ['Kategori sudah memiliki anggaran pada bulan dan tahun tersebut.']];
        }
        throw $e;
    }

    return ['errors' => []];
}

/**
 * Mengubah anggaran milik user setelah validasi (FR-18).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID anggaran.
 * @param int $userId ID user pemilik.
 * @param string $categoryId ID kategori pengeluaran baru.
 * @param string $month Bulan periode baru.
 * @param string $year Tahun periode baru.
 * @param string $limit Batas anggaran baru.
 * @return array{errors:string[]} Daftar error validasi; kosong bila berhasil.
 */
function updateBudgetForUser(PDO $pdo, int $id, int $userId, string $categoryId, string $month, string $year, string $limit): array
{
    $input = validateBudgetInput($categoryId, $month, $year, $limit);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }
    if (findExpenseCategoryForUser($pdo, $input['category_id'], $userId) === null) {
        return ['errors' => ['Kategori pengeluaran tidak ditemukan.']];
    }
    if (findBudgetById($pdo, $id, $userId) === null) {
        return ['errors' => ['Anggaran tidak ditemukan.']];
    }
    if (findBudgetByCategoryPeriod($pdo, $userId, $input['category_id'], $input['month'], $input['year'], $id) !== null) {
        return ['errors' => ['Kategori sudah memiliki anggaran pada bulan dan tahun tersebut.']];
    }

    try {
        updateBudget($pdo, $id, $userId, $input['category_id'], $input['month'], $input['year'], $input['limit']);
    } catch (PDOException $e) {
        // Fallback constraint UNIQUE/FK bila pemeriksaan di atas terlewati karena race condition.
        if ((string) $e->getCode() === '23000') {
            return ['errors' => ['Kategori sudah memiliki anggaran pada bulan dan tahun tersebut.']];
        }
        throw $e;
    }

    return ['errors' => []];
}

/**
 * Menghapus anggaran milik user (FR-19).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID anggaran.
 * @param int $userId ID user pemilik.
 * @return array{errors:string[]} Daftar error; kosong bila berhasil.
 */
function deleteBudgetForUser(PDO $pdo, int $id, int $userId): array
{
    if (!deleteBudget($pdo, $id, $userId)) {
        return ['errors' => ['Anggaran tidak ditemukan.']];
    }

    return ['errors' => []];
}
