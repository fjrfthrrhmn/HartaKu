<?php

require_once __DIR__ . '/analytics_repository.php';

/**
 * Menormalkan filter periode bulan/tahun dengan fallback ke bulan berjalan.
 *
 * @param string|null $month Input bulan dari query string.
 * @param string|null $year Input tahun dari query string.
 * @param DateTimeImmutable|null $now Waktu acuan; waktu server dipakai bila null.
 * @return array{month:int, year:int} Periode bulan dan tahun yang valid.
 */
function normalizePeriod(?string $month, ?string $year, ?DateTimeImmutable $now = null): array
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
 * Menyusun komposisi dan peringkat pengeluaran per kategori sesuai BR-15.
 *
 * @param array<int, array{category_id?:int, category_name?:string, total?:float, transaction_count?:int}> $rows Agregasi pengeluaran per kategori.
 * @return array{items:array<int, array{category_id:int, category_name:string, total:float, transaction_count:int, percentage:float}>, total:float, has_data:bool} Komposisi terurut dengan persentase.
 */
function buildComposition(array $rows): array
{
    $items = [];
    $total = 0.0;

    foreach ($rows as $row) {
        $categoryTotal = (float) ($row['total'] ?? 0);
        if ($categoryTotal <= 0.0) {
            continue;
        }

        $total += $categoryTotal;
        $items[] = [
            'category_id' => (int) ($row['category_id'] ?? 0),
            'category_name' => (string) ($row['category_name'] ?? ''),
            'total' => $categoryTotal,
            'transaction_count' => (int) ($row['transaction_count'] ?? 0),
            'percentage' => 0.0,
        ];
    }

    foreach ($items as &$item) {
        // BR-15: tanpa total pengeluaran, persentase ditetapkan 0 agar tidak terjadi pembagian nol.
        $item['percentage'] = $total > 0.0 ? ($item['total'] / $total) * 100 : 0.0;
    }
    unset($item);

    usort($items, static function (array $a, array $b): int {
        $byTotal = $b['total'] <=> $a['total'];
        if ($byTotal !== 0) {
            return $byTotal;
        }

        $byName = strcmp($a['category_name'], $b['category_name']);
        if ($byName !== 0) {
            return $byName;
        }

        return $a['category_id'] <=> $b['category_id'];
    });

    return [
        'items' => $items,
        'total' => round($total, 2),
        'has_data' => $items !== [],
    ];
}

/**
 * Membandingkan pengeluaran per kategori bulan dipilih dengan bulan sebelumnya sesuai BR-16.
 *
 * @param array<int, array{category_id?:int, category_name?:string, total?:float}> $currentRows Pengeluaran per kategori bulan dipilih.
 * @param array<int, array{category_id?:int, category_name?:string, total?:float}> $previousRows Pengeluaran per kategori bulan sebelumnya.
 * @return array<int, array{category_id:int, category_name:string, current_total:float, previous_total:float, difference:float, status:string}> Perbandingan per kategori dengan status naik, turun, atau tetap.
 */
function buildComparison(array $currentRows, array $previousRows): array
{
    $categories = [];

    foreach ($currentRows as $row) {
        $categoryId = (int) ($row['category_id'] ?? 0);
        if (!isset($categories[$categoryId])) {
            $categories[$categoryId] = [
                'category_id' => $categoryId,
                'category_name' => (string) ($row['category_name'] ?? ''),
                'current_total' => 0.0,
                'previous_total' => 0.0,
            ];
        }
        if ((string) ($row['category_name'] ?? '') !== '') {
            $categories[$categoryId]['category_name'] = (string) $row['category_name'];
        }
        $categories[$categoryId]['current_total'] += (float) ($row['total'] ?? 0);
    }

    foreach ($previousRows as $row) {
        $categoryId = (int) ($row['category_id'] ?? 0);
        if (!isset($categories[$categoryId])) {
            $categories[$categoryId] = [
                'category_id' => $categoryId,
                'category_name' => (string) ($row['category_name'] ?? ''),
                'current_total' => 0.0,
                'previous_total' => 0.0,
            ];
        }
        if ((string) ($row['category_name'] ?? '') !== '') {
            $categories[$categoryId]['category_name'] = (string) $row['category_name'];
        }
        $categories[$categoryId]['previous_total'] += (float) ($row['total'] ?? 0);
    }

    $comparison = [];
    foreach ($categories as $category) {
        $currentTotal = round($category['current_total'], 2);
        $previousTotal = round($category['previous_total'], 2);
        if ($currentTotal <= 0.0 && $previousTotal <= 0.0) {
            continue;
        }

        $difference = round($currentTotal - $previousTotal, 2);
        if ($difference > 0.0) {
            $status = 'naik';
        } elseif ($difference < 0.0) {
            $status = 'turun';
        } else {
            $status = 'tetap';
        }

        $comparison[] = [
            'category_id' => $category['category_id'],
            'category_name' => $category['category_name'],
            'current_total' => $currentTotal,
            'previous_total' => $previousTotal,
            'difference' => $difference,
            'status' => $status,
        ];
    }

    usort($comparison, static function (array $a, array $b): int {
        $byCurrent = $b['current_total'] <=> $a['current_total'];
        if ($byCurrent !== 0) {
            return $byCurrent;
        }

        $byPrevious = $b['previous_total'] <=> $a['previous_total'];
        if ($byPrevious !== 0) {
            return $byPrevious;
        }

        $byName = strcmp($a['category_name'], $b['category_name']);
        if ($byName !== 0) {
            return $byName;
        }

        return $a['category_id'] <=> $b['category_id'];
    });

    return $comparison;
}

/**
 * Mengorkestrasi seluruh dataset analisis pengeluaran user untuk periode terpilih.
 *
 * @param PDO $pdo Koneksi database.
 * @param int $userId ID user.
 * @param string|null $month Input bulan dari query string.
 * @param string|null $year Input tahun dari query string.
 * @param DateTimeImmutable|null $now Waktu acuan; waktu server dipakai bila null.
 * @return array{period:array{month:int, year:int}, previous_period:array{month:int, year:int}, composition:array, top_expenses:array, comparison:array} Data analisis siap tampil.
 */
function getAnalyticsData(PDO $pdo, int $userId, ?string $month, ?string $year, ?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable();
    $period = normalizePeriod($month, $year, $now);

    $currentDate = new DateTimeImmutable(sprintf('%04d-%02d-01', $period['year'], $period['month']));
    $previousDate = $currentDate->modify('-1 month');
    $previousPeriod = [
        'month' => (int) $previousDate->format('n'),
        'year' => (int) $previousDate->format('Y'),
    ];

    $currentRows = getExpenseCompositionByCategory($pdo, $userId, $period['month'], $period['year']);
    $previousRows = getExpenseTotalsByCategory($pdo, $userId, $previousPeriod['month'], $previousPeriod['year']);

    return [
        'period' => $period,
        'previous_period' => $previousPeriod,
        'composition' => buildComposition($currentRows),
        'top_expenses' => getTopExpenses($pdo, $userId, $period['month'], $period['year']),
        'comparison' => buildComparison($currentRows, $previousRows),
    ];
}
