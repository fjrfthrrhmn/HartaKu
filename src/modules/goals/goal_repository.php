<?php

/**
 * Mengambil daftar target tabungan milik user beserta total setoran tiap target.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @return array<int, array{id:int, user_id:int, nama:string, target_nominal:float, tanggal_target:?string, terkumpul:float}> Daftar target milik user.
 */
function listGoalsByUser(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT g.id, g.user_id, g.nama, g.target_nominal, g.tanggal_target,
                COALESCE(SUM(gs.jumlah), 0) AS terkumpul
           FROM goals g
           LEFT JOIN goal_savings gs ON gs.goal_id = g.id
          WHERE g.user_id = :user_id
          GROUP BY g.id, g.user_id, g.nama, g.target_nominal, g.tanggal_target
          ORDER BY g.tanggal_target IS NULL, g.tanggal_target ASC, g.id ASC'
    );
    $stmt->execute(['user_id' => $userId]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = normalizeGoalRow($row);
    }

    return $rows;
}

/**
 * Mengambil satu target tabungan milik user berdasarkan ID.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param int $userId ID user pemilik.
 * @return array{id:int, user_id:int, nama:string, target_nominal:float, tanggal_target:?string, terkumpul:float}|null Data target atau null jika tidak ditemukan/bukan milik user.
 */
function findGoalById(PDO $pdo, int $goalId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT g.id, g.user_id, g.nama, g.target_nominal, g.tanggal_target,
                COALESCE(SUM(gs.jumlah), 0) AS terkumpul
           FROM goals g
           LEFT JOIN goal_savings gs ON gs.goal_id = g.id
          WHERE g.id = :id AND g.user_id = :user_id
          GROUP BY g.id, g.user_id, g.nama, g.target_nominal, g.tanggal_target
          LIMIT 1'
    );
    $stmt->execute(['id' => $goalId, 'user_id' => $userId]);
    $row = $stmt->fetch();

    return $row === false ? null : normalizeGoalRow($row);
}

/**
 * Menormalkan baris target tabungan dari database.
 *
 * @param array<string, mixed> $row Baris hasil query.
 * @return array{id:int, user_id:int, nama:string, target_nominal:float, tanggal_target:?string, terkumpul:float} Baris target ternormalisasi.
 */
function normalizeGoalRow(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'nama' => (string) $row['nama'],
        'target_nominal' => (float) $row['target_nominal'],
        'tanggal_target' => $row['tanggal_target'] !== null && $row['tanggal_target'] !== '' ? (string) $row['tanggal_target'] : null,
        'terkumpul' => (float) ($row['terkumpul'] ?? 0),
    ];
}

/**
 * Menyimpan target tabungan baru milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user pemilik.
 * @param string $name Nama target.
 * @param string $targetAmount Nominal target.
 * @param string|null $targetDate Tanggal target (Y-m-d) atau null.
 * @return int ID target baru.
 */
function createGoal(PDO $pdo, int $userId, string $name, string $targetAmount, ?string $targetDate): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO goals (user_id, nama, target_nominal, tanggal_target)
         VALUES (:user_id, :nama, :target_nominal, :tanggal_target)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'nama' => $name,
        'target_nominal' => $targetAmount,
        'tanggal_target' => $targetDate,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Memperbarui target tabungan milik user.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param int $userId ID user pemilik.
 * @param string $name Nama target baru.
 * @param string $targetAmount Nominal target baru.
 * @param string|null $targetDate Tanggal target baru (Y-m-d) atau null.
 * @return bool True bila query berhasil dijalankan.
 */
function updateGoal(PDO $pdo, int $goalId, int $userId, string $name, string $targetAmount, ?string $targetDate): bool
{
    $stmt = $pdo->prepare(
        'UPDATE goals
            SET nama = :nama, target_nominal = :target_nominal, tanggal_target = :tanggal_target
          WHERE id = :id AND user_id = :user_id'
    );
    $stmt->execute([
        'nama' => $name,
        'target_nominal' => $targetAmount,
        'tanggal_target' => $targetDate,
        'id' => $goalId,
        'user_id' => $userId,
    ]);

    return true;
}

/**
 * Menghapus target tabungan milik user beserta seluruh setorannya (CASCADE).
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param int $userId ID user pemilik.
 * @return bool True bila ada baris yang terhapus.
 */
function deleteGoal(PDO $pdo, int $goalId, int $userId): bool
{
    $stmt = $pdo->prepare('DELETE FROM goals WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $goalId, 'user_id' => $userId]);

    return $stmt->rowCount() > 0;
}

/**
 * Mengambil riwayat setoran sebuah target, terbaru lebih dulu.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @return array<int, array{id:int, jumlah:float, tanggal:string, catatan:?string}> Daftar setoran target.
 */
function listGoalSavings(PDO $pdo, int $goalId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, jumlah, tanggal, catatan FROM goal_savings
          WHERE goal_id = :goal_id
          ORDER BY tanggal DESC, id DESC'
    );
    $stmt->execute(['goal_id' => $goalId]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'jumlah' => (float) $row['jumlah'],
            'tanggal' => (string) $row['tanggal'],
            'catatan' => $row['catatan'] !== null && $row['catatan'] !== '' ? (string) $row['catatan'] : null,
        ];
    }

    return $rows;
}

/**
 * Mengambil total setoran sebuah target.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @return float Total seluruh setoran target.
 */
function getGoalSavingsTotal(PDO $pdo, int $goalId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(jumlah), 0) FROM goal_savings WHERE goal_id = :goal_id');
    $stmt->execute(['goal_id' => $goalId]);

    return (float) $stmt->fetchColumn();
}

/**
 * Menambahkan setoran ke sebuah target tabungan.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $goalId ID target tabungan.
 * @param string $amount Jumlah setoran.
 * @param string $date Tanggal setoran (Y-m-d).
 * @param string|null $note Catatan setoran atau null.
 * @return int ID setoran baru.
 */
function createGoalSaving(PDO $pdo, int $goalId, string $amount, string $date, ?string $note): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO goal_savings (goal_id, jumlah, tanggal, catatan)
         VALUES (:goal_id, :jumlah, :tanggal, :catatan)'
    );
    $stmt->execute([
        'goal_id' => $goalId,
        'jumlah' => $amount,
        'tanggal' => $date,
        'catatan' => $note,
    ]);

    return (int) $pdo->lastInsertId();
}
