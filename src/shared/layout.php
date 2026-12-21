<?php

require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/url.php';
require_once __DIR__ . '/view.php';

/**
 * Daftar item navigasi utama dashboard.
 *
 * @param string $current Kunci halaman aktif ('dashboard', 'transactions', dst).
 * @return array<int, array{key:string, label:string, path:string, icon:string, current:bool}>
 */
function appNavItems(string $current): array
{
    $items = [
        ['key' => 'dashboard', 'label' => 'Dasbor', 'path' => 'src/app/dashboard/index.php', 'icon' => 'home'],
        ['key' => 'categories', 'label' => 'Kategori', 'path' => 'src/app/dashboard/categories/index.php', 'icon' => 'layers'],
        ['key' => 'transactions', 'label' => 'Transaksi', 'path' => 'src/app/dashboard/transactions/index.php', 'icon' => 'receipt-text'],
        ['key' => 'budgets', 'label' => 'Anggaran', 'path' => 'src/app/dashboard/budgets/index.php', 'icon' => 'wallet'],
        ['key' => 'goals', 'label' => 'Target Tabungan', 'path' => 'src/app/dashboard/goals/index.php', 'icon' => 'target'],
        ['key' => 'analytics', 'label' => 'Analisis', 'path' => 'src/app/dashboard/analytics/index.php', 'icon' => 'chart-pie'],
        ['key' => 'profile', 'label' => 'Profil', 'path' => 'src/app/dashboard/profile/index.php', 'icon' => 'user'],
    ];

    foreach ($items as &$item) {
        $item['current'] = $item['key'] === $current;
    }
    unset($item);

    return $items;
}

/**
 * Data tampilan user login dari session untuk footer sidebar.
 *
 * @return array{name:string, email:string, initials:string}
 */
function appUserDisplay(): array
{
    $name = trim((string) ($_SESSION['user_name'] ?? ''));
    if ($name === '') {
        $name = 'Pengguna';
    }
    $email = trim((string) ($_SESSION['user_email'] ?? ''));
    if ($email === '') {
        $email = '-';
    }

    $initials = '';
    foreach (array_slice(preg_split('/\s+/u', $name) ?: [], 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    if ($initials === '') {
        $initials = 'P';
    }

    return ['name' => $name, 'email' => $email, 'initials' => $initials];
}

/**
 * Merender header mobile, overlay, dan sidebar dashboard.
 * Dipakai bersama semua halaman dashboard lewat satu sumber ini.
 *
 * @param string $current Kunci halaman aktif untuk status navigasi.
 */
function renderAppSidebar(string $current): void
{
    $user = appUserDisplay();
?>
    <header class="sticky top-0 z-40 flex items-center justify-between border-b border-[var(--border)] bg-[var(--background)] px-4 py-3 backdrop-blur lg:hidden">
        <a href="<?= e(appUrl('src/app/dashboard/index.php')) ?>" class="flex items-center gap-2.5 text-base font-semibold">
            <span class="b-pri grid size-8 place-items-center rounded-lg">
                <re-icon icon="wallet" size="16" aria-hidden="true"></re-icon>
            </span>
            HartaKu
        </a>
        <button
            type="button"
            class="btn b-out ico border border-[var(--border)]"
            aria-label="Buka navigasi"
            aria-controls="app-sidebar"
            aria-expanded="false"
            data-sidebar-toggle>
            <re-icon icon="menu" size="18" aria-hidden="true"></re-icon>
        </button>
    </header>

    <div
        class="fixed inset-0 z-40 hidden bg-black/40 lg:hidden"
        data-sidebar-overlay
        aria-hidden="true"></div>

    <aside
        id="app-sidebar"
        class="fixed inset-y-3 left-3 z-50 flex w-64 -translate-x-[115%] flex-col gap-2 overflow-y-auto rounded-2xl border border-[var(--sidebar-border)] bg-[var(--sidebar)] p-4 text-[var(--sidebar-foreground)] shadow-lg transition-transform duration-300 data-[open=true]:translate-x-0 lg:translate-x-0"
        aria-label="Navigasi samping">
        <div class="flex items-center justify-between">
            <a href="<?= e(appUrl('src/app/dashboard/index.php')) ?>" class="flex items-center gap-2.5 text-base font-semibold no-underline">
                <span class="b-pri grid size-8 place-items-center rounded-lg">
                    <img src="<?= e(appUrl('public/logo.png')) ?>" alt="Logo HartaKu" class="">
                </span>
                <div class="flex flex-col">
                    HartaKu
                    <small class="text-[var(--muted-foreground)] font-normal">Financial Management System</small>
                </div>
            </a>
        </div>

        <hr class="dark:border-zinc-800 border-zinc-200 my-4">


        <nav class="nav flex flex-col gap-0.5" aria-label="Navigasi utama">
            <?php foreach (appNavItems($current) as $navItem): ?>
                <a
                    href="<?= e(appUrl($navItem['path'])) ?>"
                    <?php if ($navItem['current']): ?>
                    aria-current="page"
                    class="rounded-full bg-[var(--primary)]/10 font-medium !text-[var(--primary)]"
                    <?php endif; ?>>
                    <re-icon icon="<?= e($navItem['icon']) ?>" size="16" aria-hidden="true"></re-icon>
                    <?= e($navItem['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="mt-auto space-y-3">
            <div>
                <p class="px-3 pb-1 text-xs font-medium text-[var(--muted-foreground)]">Lainnya</p>
                <div class="flex flex-col gap-0.5">
                    <button type="button" class="flex w-full cursor-pointer items-center gap-2.5 rounded-full px-3.5 py-2 text-left text-sm text-[var(--muted-foreground)] transition hover:bg-[var(--accent)] hover:text-[var(--accent-foreground)]" data-soon="Bantuan">
                        <re-icon icon="info-circle" size="16" aria-hidden="true"></re-icon>
                        Bantuan
                    </button>
                    <button type="button" class="flex w-full cursor-pointer items-center gap-2.5 rounded-full px-3.5 py-2 text-left text-sm text-[var(--muted-foreground)] transition hover:bg-[var(--accent)] hover:text-[var(--accent-foreground)]" data-soon="Dukungan">
                        <re-icon icon="chat-round" size="16" aria-hidden="true"></re-icon>
                        Dukungan
                    </button>
                </div>
            </div>

            <form method="post" action="<?= e(appUrl('src/app/(public)/auth/logout/')) ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <button type="submit" class="btn btn-destructive flex w-full cursor-pointer items-center gap-2.5 rounded-full px-3.5 py-2 text-left text-sm text-[var(--muted-foreground)] transition hover:bg-[var(--accent)] hover:text-[var(--accent-foreground)]">
                    <re-icon icon="logout2" size="16" class="stroke-2" aria-hidden="true"></re-icon>
                    Keluar
                </button>
            </form>
        </div>
    </aside>
<?php
}
