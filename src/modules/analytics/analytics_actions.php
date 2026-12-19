<?php

require_once __DIR__ . '/analytics_service.php';

/**
 * Menyiapkan state periode dan data analisis pengeluaran dari query GET.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user login.
 * @param array<string, mixed> $query Parameter query string (mis. $_GET).
 * @param DateTimeImmutable|null $now Waktu acuan; waktu server dipakai bila null.
 * @return array{period:array{month:int, year:int}, previous_period:array{month:int, year:int}, composition:array, top_expenses:array, comparison:array} State dan dataset halaman analisis.
 */
function handleAnalyticsPage(PDO $pdo, int $userId, array $query, ?DateTimeImmutable $now = null): array
{
    $month = isset($query['month']) && is_string($query['month']) ? $query['month'] : null;
    $year = isset($query['year']) && is_string($query['year']) ? $query['year'] : null;

    return getAnalyticsData($pdo, $userId, $month, $year, $now);
}
