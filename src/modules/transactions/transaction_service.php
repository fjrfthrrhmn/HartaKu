<?php

require_once __DIR__ . '/transaction_repository.php';
require_once __DIR__ . '/../goals/goal_service.php';

/**
 * Menormalkan dan memvalidasi filter daftar transaksi dari query GET.
 *
 * @param array<string, mixed> $filters Nilai mentah type, category_id, date_from, date_to, q.
 * @return array{errors:string[], filters:array{type:string, category_id:int, date_from:string, date_to:string, q:string}} Error dan filter ternormalisasi; filter invalid dikosongkan.
 */
function normalizeTransactionFilters(array $filters): array
{
    $type = trim((string) ($filters['type'] ?? ''));
    $categoryIdRaw = trim((string) ($filters['category_id'] ?? ''));
    $dateFrom = trim((string) ($filters['date_from'] ?? ''));
    $dateTo = trim((string) ($filters['date_to'] ?? ''));
    $q = trim((string) ($filters['q'] ?? ''));
    $errors = [];

    if ($type !== '' && !in_array($type, ['pemasukan', 'pengeluaran'], true)) {
        $errors[] = 'Tipe transaksi tidak valid.';
        $type = '';
    }
    $categoryId = 0;
    if ($categoryIdRaw !== '') {
        if (ctype_digit($categoryIdRaw) && (int) $categoryIdRaw > 0) {
            $categoryId = (int) $categoryIdRaw;
        } else {
            $errors[] = 'Kategori filter tidak valid.';
        }
    }
    if ($dateFrom !== '' && !isValidYmdDate($dateFrom)) {
        $errors[] = 'Tanggal mulai tidak valid.';
        $dateFrom = '';
    }
    if ($dateTo !== '' && !isValidYmdDate($dateTo)) {
        $errors[] = 'Tanggal akhir tidak valid.';
        $dateTo = '';
    }
    if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
        $errors[] = 'Tanggal mulai harus sebelum atau sama dengan tanggal akhir.';
        $dateFrom = '';
        $dateTo = '';
    }
    if (mb_strlen($q) > 100) {
        $errors[] = 'Kata kunci maksimal 100 karakter.';
        $q = mb_substr($q, 0, 100);
    }

    return [
        'errors' => $errors,
        'filters' => [
            'type' => $type,
            'category_id' => $categoryId,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'q' => $q,
        ],
    ];
}

/**
 * Memvalidasi input transaksi tanpa memeriksa kepemilikan kategori.
 *
 * @param string $categoryId ID kategori terpilih.
 * @param string $amount Jumlah transaksi.
 * @param string $date Tanggal transaksi.
 * @param string $note Catatan transaksi (boleh kosong).
 * @return array{errors:string[], category_id:int, amount:string, date:string, note:?string} Hasil validasi dan nilai ternormalisasi.
 */
function validateTransactionInput(string $categoryId, string $amount, string $date, string $note): array
{
    $categoryId = trim($categoryId);
    $amount = trim($amount);
    $date = trim($date);
    $note = trim($note);
    $errors = [];

    if ($categoryId === '' || !ctype_digit($categoryId) || (int) $categoryId <= 0) {
        $errors[] = 'Kategori wajib dipilih.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0.0) {
        $errors[] = 'Jumlah harus lebih besar dari 0.';
    } elseif ((float) $amount > 9999999999999.99) {
        $errors[] = 'Jumlah terlalu besar.';
    } elseif (abs((float) $amount * 100 - round((float) $amount * 100)) > 0.0000001) {
        $errors[] = 'Jumlah maksimal 2 angka desimal.';
    }
    if ($date === '') {
        $errors[] = 'Tanggal wajib diisi.';
    } elseif (!isValidYmdDate($date)) {
        $errors[] = 'Tanggal tidak valid.';
    }
    if (mb_strlen($note) > 255) {
        $errors[] = 'Catatan maksimal 255 karakter.';
    }

    return [
        'errors' => $errors,
        'category_id' => ctype_digit($categoryId) ? (int) $categoryId : 0,
        'amount' => $amount,
        'date' => $date,
        'note' => $note === '' ? null : $note,
    ];
}

/**
 * Mengambil daftar transaksi milik user sesuai filter (FR-10, FR-14, FR-15).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param array{type:string, category_id:int, date_from:string, date_to:string, q:string} $filters Filter ternormalisasi.
 * @return array<int, array> Daftar transaksi milik user.
 */
function getTransactionsForUser(PDO $pdo, int $userId, array $filters): array
{
    return listTransactions($pdo, $userId, $filters);
}

/**
 * Ukuran halaman daftar transaksi (maksimal 10 baris per halaman).
 *
 * @return int Jumlah baris per halaman.
 */
function getTransactionPageSize(): int
{
    return 10;
}

/**
 * Menormalisasi parameter halaman dari query string menjadi integer positif.
 *
 * @param mixed $raw Nilai mentah dari $_GET['page'].
 * @return int Halaman minimal 1; nilai 0, negatif, dan non-numerik menjadi 1.
 */
function normalizeTransactionPage(mixed $raw): int
{
    if (is_int($raw)) {
        return $raw >= 1 ? $raw : 1;
    }
    $page = trim((string) $raw);

    return ctype_digit($page) && (int) $page >= 1 ? (int) $page : 1;
}

/**
 * Mengambil satu halaman transaksi milik user beserta ringkasan seluruh hasil filter (FR-10).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param array{type:string, category_id:int, date_from:string, date_to:string, q:string} $filters Filter ternormalisasi.
 * @param mixed $rawPage Halaman mentah; di-clamp ke rentang valid [1, total_pages].
 * @return array{items:array, summary:array{count:int, total_income:float, total_expense:float}, pagination:array{page:int, per_page:int, total:int, total_pages:int, offset:int}} Item halaman aktif, ringkasan seluruh filter, dan metadata pagination.
 */
function getTransactionPageForUser(PDO $pdo, int $userId, array $filters, mixed $rawPage): array
{
    $summary = summarizeTransactionsForUser($pdo, $userId, $filters);
    $perPage = getTransactionPageSize();
    $total = $summary['count'];
    $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
    $page = min(normalizeTransactionPage($rawPage), $totalPages);
    $offset = ($page - 1) * $perPage;

    return [
        'items' => listTransactions($pdo, $userId, $filters, $perPage, $offset),
        'summary' => $summary,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
            'offset' => $offset,
        ],
    ];
}

/**
 * Mengambil daftar kategori milik user untuk form dan filter.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @return array<int, array{id:int, user_id:int, nama:string, tipe:string}> Daftar kategori milik user.
 */
function getCategoriesForUser(PDO $pdo, int $userId): array
{
    return listCategoriesForUser($pdo, $userId);
}

/**
 * Membuat transaksi baru untuk user setelah validasi kepemilikan kategori (FR-11).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param string $categoryId ID kategori terpilih.
 * @param string $amount Jumlah transaksi.
 * @param string $date Tanggal transaksi.
 * @param string $note Catatan transaksi (boleh kosong).
 * @return array{errors:string[]} Daftar error validasi; kosong bila berhasil.
 */
function createTransactionForUser(PDO $pdo, int $userId, string $categoryId, string $amount, string $date, string $note): array
{
    $input = validateTransactionInput($categoryId, $amount, $date, $note);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }
    if (findCategoryForUser($pdo, $input['category_id'], $userId) === null) {
        return ['errors' => ['Kategori tidak ditemukan.']];
    }

    try {
        createTransaction($pdo, $userId, $input['category_id'], $input['amount'], $input['date'], $input['note']);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['errors' => ['Kategori tidak valid. Silakan pilih kategori yang tersedia.']];
        }
        throw $e;
    }

    return ['errors' => []];
}

/**
 * Mengubah transaksi milik user setelah validasi (FR-12).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID transaksi.
 * @param int $userId ID user pemilik.
 * @param string $categoryId ID kategori baru.
 * @param string $amount Jumlah transaksi baru.
 * @param string $date Tanggal transaksi baru.
 * @param string $note Catatan transaksi baru (boleh kosong).
 * @return array{errors:string[]} Daftar error validasi; kosong bila berhasil.
 */
function updateTransactionForUser(PDO $pdo, int $id, int $userId, string $categoryId, string $amount, string $date, string $note): array
{
    $input = validateTransactionInput($categoryId, $amount, $date, $note);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }
    if (findCategoryForUser($pdo, $input['category_id'], $userId) === null) {
        return ['errors' => ['Kategori tidak ditemukan.']];
    }
    if (findTransactionById($pdo, $id, $userId) === null) {
        return ['errors' => ['Transaksi tidak ditemukan.']];
    }

    try {
        updateTransaction($pdo, $id, $userId, $input['category_id'], $input['amount'], $input['date'], $input['note']);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['errors' => ['Kategori tidak valid. Silakan pilih kategori yang tersedia.']];
        }
        throw $e;
    }

    return ['errors' => []];
}

/**
 * Menghapus transaksi milik user (FR-13).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $id ID transaksi.
 * @param int $userId ID user pemilik.
 * @return array{errors:string[]} Daftar error; kosong bila berhasil.
 */
function deleteTransactionForUser(PDO $pdo, int $id, int $userId): array
{
    if (!deleteTransaction($pdo, $id, $userId)) {
        return ['errors' => ['Transaksi tidak ditemukan.']];
    }

    return ['errors' => []];
}
