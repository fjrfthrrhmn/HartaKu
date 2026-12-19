<?php

require_once __DIR__ . '/goal_repository.php';

/**
 * Memeriksa format tanggal Y-m-d yang valid secara kalender.
 *
 * @param string $date Tanggal yang diperiksa.
 * @return bool True bila format dan tanggal valid.
 */
function isValidYmdDate(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

/**
 * Menambahkan sisa, progres, dan status tercapai pada data target.
 *
 * @param array{id:int, user_id:int, nama:string, target_nominal:float, tanggal_target:?string, terkumpul:float} $goal Data target mentah.
 * @return array{id:int, user_id:int, nama:string, target_nominal:float, tanggal_target:?string, terkumpul:float, sisa:float, progres_persen:float, tercapai:bool} Data target lengkap siap tampil.
 */
function enrichGoal(array $goal): array
{
    $target = (float) $goal['target_nominal'];
    $terkumpul = (float) $goal['terkumpul'];

    // BR-12: progres ditampilkan maksimal 100%; BR-13: tercapai bila terkumpul >= target.
    $goal['sisa'] = max(0.0, $target - $terkumpul);
    $goal['progres_persen'] = $target > 0.0 ? min(100.0, ($terkumpul / $target) * 100) : 0.0;
    $goal['tercapai'] = $terkumpul >= $target;

    return $goal;
}

/**
 * Memvalidasi input target tabungan.
 *
 * @param string $name Nama target.
 * @param string $targetAmount Nominal target.
 * @param string $targetDate Tanggal target (boleh kosong).
 * @return array{errors:string[], name:string, target_amount:string, target_date:?string} Hasil validasi dan nilai ternormalisasi.
 */
function validateGoalInput(string $name, string $targetAmount, string $targetDate): array
{
    $name = trim($name);
    $targetAmount = trim($targetAmount);
    $targetDate = trim($targetDate);
    $errors = [];

    if ($name === '') {
        $errors[] = 'Nama target wajib diisi.';
    } elseif (mb_strlen($name) > 100) {
        $errors[] = 'Nama target maksimal 100 karakter.';
    }
    if (!is_numeric($targetAmount) || (float) $targetAmount <= 0.0) {
        $errors[] = 'Nominal target harus lebih besar dari 0.';
    }
    if ($targetDate !== '' && !isValidYmdDate($targetDate)) {
        $errors[] = 'Tanggal target tidak valid.';
    }

    return [
        'errors' => $errors,
        'name' => $name,
        'target_amount' => $targetAmount,
        'target_date' => $targetDate === '' ? null : $targetDate,
    ];
}

/**
 * Memvalidasi input setoran tabungan.
 *
 * @param string $amount Jumlah setoran.
 * @param string $date Tanggal setoran.
 * @param string $note Catatan setoran (boleh kosong).
 * @return array{errors:string[], amount:string, date:string, note:?string} Hasil validasi dan nilai ternormalisasi.
 */
function validateSavingInput(string $amount, string $date, string $note): array
{
    $amount = trim($amount);
    $date = trim($date);
    $note = trim($note);
    $errors = [];

    if (!is_numeric($amount) || (float) $amount <= 0.0) {
        $errors[] = 'Jumlah setoran harus lebih besar dari 0.';
    }
    if ($date === '') {
        $errors[] = 'Tanggal setoran wajib diisi.';
    } elseif (!isValidYmdDate($date)) {
        $errors[] = 'Tanggal setoran tidak valid.';
    }
    if (mb_strlen($note) > 255) {
        $errors[] = 'Catatan maksimal 255 karakter.';
    }

    return [
        'errors' => $errors,
        'amount' => $amount,
        'date' => $date,
        'note' => $note === '' ? null : $note,
    ];
}

/**
 * Mengambil daftar target milik user beserta progresnya (FR-23).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @return array<int, array> Daftar target lengkap siap tampil.
 */
function getGoalsForUser(PDO $pdo, int $userId): array
{
    return array_map('enrichGoal', listGoalsByUser($pdo, $userId));
}

/**
 * Mengambil satu target milik user beserta progresnya.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param int $userId ID user pemilik.
 * @return array|null Data target lengkap atau null jika tidak ditemukan/bukan milik user.
 */
function getGoalForUser(PDO $pdo, int $goalId, int $userId): ?array
{
    $goal = findGoalById($pdo, $goalId, $userId);

    return $goal === null ? null : enrichGoal($goal);
}

/**
 * Membuat target tabungan baru untuk user setelah validasi (FR-24).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param string $name Nama target.
 * @param string $targetAmount Nominal target.
 * @param string $targetDate Tanggal target (boleh kosong).
 * @return array{errors:string[]} Daftar error validasi; kosong bila berhasil.
 */
function createGoalForUser(PDO $pdo, int $userId, string $name, string $targetAmount, string $targetDate): array
{
    $input = validateGoalInput($name, $targetAmount, $targetDate);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }

    createGoal($pdo, $userId, $input['name'], $input['target_amount'], $input['target_date']);

    return ['errors' => []];
}

/**
 * Mengubah target tabungan milik user setelah validasi (FR-25).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param int $userId ID user pemilik.
 * @param string $name Nama target baru.
 * @param string $targetAmount Nominal target baru.
 * @param string $targetDate Tanggal target baru (boleh kosong).
 * @return array{errors:string[]} Daftar error validasi; kosong bila berhasil.
 */
function updateGoalForUser(PDO $pdo, int $goalId, int $userId, string $name, string $targetAmount, string $targetDate): array
{
    $input = validateGoalInput($name, $targetAmount, $targetDate);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }
    if (findGoalById($pdo, $goalId, $userId) === null) {
        return ['errors' => ['Target tabungan tidak ditemukan.']];
    }

    updateGoal($pdo, $goalId, $userId, $input['name'], $input['target_amount'], $input['target_date']);

    return ['errors' => []];
}

/**
 * Menghapus target tabungan milik user beserta seluruh setorannya (FR-26).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param int $userId ID user pemilik.
 * @return array{errors:string[]} Daftar error; kosong bila berhasil.
 */
function deleteGoalForUser(PDO $pdo, int $goalId, int $userId): array
{
    if (!deleteGoal($pdo, $goalId, $userId)) {
        return ['errors' => ['Target tabungan tidak ditemukan.']];
    }

    return ['errors' => []];
}

/**
 * Menambahkan setoran ke target milik user setelah validasi (FR-27).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param int $userId ID user pemilik.
 * @param string $amount Jumlah setoran.
 * @param string $date Tanggal setoran.
 * @param string $note Catatan setoran (boleh kosong).
 * @return array{errors:string[]} Daftar error validasi; kosong bila berhasil.
 */
function addSavingForUser(PDO $pdo, int $goalId, int $userId, string $amount, string $date, string $note): array
{
    $input = validateSavingInput($amount, $date, $note);
    if ($input['errors'] !== []) {
        return ['errors' => $input['errors']];
    }

    // goal_savings tanpa user_id: kepemilikan diverifikasi lewat goals.user_id (BR-01).
    if (findGoalById($pdo, $goalId, $userId) === null) {
        return ['errors' => ['Target tabungan tidak ditemukan.']];
    }

    createGoalSaving($pdo, $goalId, $input['amount'], $input['date'], $input['note']);

    return ['errors' => []];
}

/**
 * Mengambil detail target, riwayat setoran, dan total terkumpul milik user (FR-28).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param int $userId ID user pemilik.
 * @return array{goal:array, savings:array, total:float}|null Data halaman riwayat atau null jika target tidak ditemukan/bukan milik user.
 */
function getGoalSavingsForUser(PDO $pdo, int $goalId, int $userId): ?array
{
    $goal = getGoalForUser($pdo, $goalId, $userId);
    if ($goal === null) {
        return null;
    }

    return [
        'goal' => $goal,
        'savings' => listGoalSavings($pdo, $goalId),
        'total' => getGoalSavingsTotal($pdo, $goalId),
    ];
}
