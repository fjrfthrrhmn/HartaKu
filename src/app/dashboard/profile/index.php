<?php

require_once __DIR__ . '/../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../shared/csrf.php';
require_once __DIR__ . '/../../../shared/flash.php';
require_once __DIR__ . '/../../../shared/view.php';
require_once __DIR__ . '/../../../shared/url.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../modules/users/profile_actions.php';
require_once __DIR__ . '/../../../modules/users/user_repository.php';

requireAuth();
handleProfileActions();

$user = findUserById(getConnection(), (int) currentUserId());
if ($user === null) {
    setFlash('error', 'Sesi tidak valid. Silakan masuk kembali.');
    header('Location: ' . appUrl('src/app/(public)/auth/login/'));
    exit;
}

$error = getFlash('error');
$success = getFlash('success');
$createdAtRaw = $user['created_at'] ?? null;
$createdAt = $createdAtRaw ? date('d M Y', strtotime((string) $createdAtRaw)) : '-';
$isNewUser = $createdAtRaw ? (strtotime((string) $createdAtRaw) >= strtotime('-7 days')) : false;
$openDrawer = isset($_GET['drawer']) && $_GET['drawer'] === 'password';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil - HartaKu</title>
    <link rel="icon" type="image/png" href="../../../../public/logo.png" />
    <link rel="stylesheet" href="../../../assets/css/globals.css">
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../assets/js/auth.js" defer></script>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap" rel="stylesheet" />
</head>

<body class="min-h-screen bg-[var(--background)] text-[var(--foreground)]">
    <main class="mx-auto max-w-[1040px] px-6 py-10">
        <header class="mb-8 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm text-[var(--muted-foreground)]">Akun</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight">Profil</h1>
                <p class="mt-2 text-sm text-[var(--muted-foreground)]">Kelola informasi akun dan keamanan Anda.</p>
            </div>
            <nav aria-label="Navigasi profil" class="flex items-center gap-2">
                <a href="<?= e(appUrl('src/app/dashboard/')) ?>" class="btn btn-outline"><re-icon icon="chevron-left" class="stroke-2" size="16"></re-icon>Kembali ke Dasbor</a>
            </nav>
        </header>

        <div class="toast-stack" aria-live="polite" aria-atomic="true">
            <?php if ($error): ?>
                <div class="toast toast-error" role="alert">
                    <re-icon icon="alert-circle" class="toast-icon" aria-hidden="true"></re-icon>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="toast toast-success" role="status">
                    <re-icon icon="check-circle" class="toast-icon" aria-hidden="true"></re-icon>
                    <span><?= e($success) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <section class="mb-6 overflow-hidden p-0" aria-label="Profil pengguna">
            <div class="h-32 md:h-56 rounded-2xl bg-[var(--muted)]">
                <img src="<?= e(appUrl('public/banner.jpeg')) ?>" alt="Banner profil" class="h-full w-full object-cover rounded-2xl">
            </div>
            <div class="md:ps-6 pb-6">
                <div class="-mt-6 flex flex-wrap items-end justify-between gap-4">
                    <div class="flex items-end gap-4">
                        <img src="<?= e(appUrl('public/pfp.jpg')) ?>" alt="Foto profil" class="size-20 rounded-full border-4 border-[var(--card)] bg-[var(--muted)] object-cover">
                        <div class="-pb-4">
                            <p class="text-lg font-semibold"><?= e((string) $user['nama']) ?></p>
                            <p class="text-sm text-[var(--muted-foreground)]"><?= e((string) $user['email']) ?></p>
                        </div>
                    </div>
                    <button type="button" class="btn btn-primary" data-open="profileDrawer">
                        <re-icon icon="pen" size="16"></re-icon>Ubah Profil
                    </button>
                </div>
            </div>
        </section>

        <section class="mb-6" aria-labelledby="account-info-heading">
            <div>
                <h2 id="account-info-heading" class="text-lg font-semibold">Informasi Akun</h2>
                <p class="mt-1 text-sm text-[var(--muted-foreground)]">Detail akun yang terdaftar pada HartaKu.</p>
            </div>

            <hr class="dark:border-zinc-800 border-zinc-200 my-6">

            <dl class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-[var(--muted-foreground)]">Nama</dt>
                    <dd class="mt-1 text-sm font-medium text-[var(--foreground)]"><?= e((string) $user['nama']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-[var(--muted-foreground)]">Email</dt>
                    <dd class="mt-1 text-sm font-medium text-[var(--foreground)]"><?= e((string) $user['email']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-[var(--muted-foreground)]">Tanggal Bergabung</dt>
                    <dd class="mt-1 flex flex-wrap items-center gap-2 text-sm font-medium text-[var(--foreground)]">
                        <span><?= e($createdAt) ?></span>
                        <?php if ($isNewUser): ?>
                            <span class="bdg bd-in">Pengguna Baru</span>
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-[var(--muted-foreground)]">Status Akun</dt>
                    <dd class="mt-1"><span class="bdg bd-ok">Aktif</span></dd>
                </div>
            </dl>
        </section>

        <section class="mb-6" aria-labelledby="general-heading">
            <div class="mb-4">
                <h2 id="general-heading" class="text-lg font-semibold">Lainnya</h2>
                <p class="mt-1 text-sm text-[var(--muted-foreground)]">Pengaturan dan bantuan umum untuk akun Anda.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <button type="button" class="card flex items-start gap-4 text-left transition hover:bg-[var(--accent)]" data-soon="Preferensi">
                    <span class="grid size-10 shrink-0 place-items-center rounded-[var(--radius)] bg-[var(--muted)] text-[var(--foreground)]"><re-icon icon="settings" size="18"></re-icon></span>
                    <span>
                        <span class="block text-sm font-medium">Preferensi</span>
                        <span class="mt-1 block text-sm text-[var(--muted-foreground)]">Atur tampilan dan pilihan aplikasi.</span>
                    </span>
                </button>
                <button type="button" class="card flex items-start gap-4 text-left transition hover:bg-[var(--accent)]" data-soon="Notifikasi">
                    <span class="grid size-10 shrink-0 place-items-center rounded-[var(--radius)] bg-[var(--muted)] text-[var(--foreground)]"><re-icon icon="bell" size="18"></re-icon></span>
                    <span>
                        <span class="block text-sm font-medium">Notifikasi</span>
                        <span class="mt-1 block text-sm text-[var(--muted-foreground)]">Kelola pengingat dan pemberitahuan.</span>
                    </span>
                </button>
                <button type="button" class="card flex items-start gap-4 text-left transition hover:bg-[var(--accent)]" data-soon="Keamanan">
                    <span class="grid size-10 shrink-0 place-items-center rounded-[var(--radius)] bg-[var(--muted)] text-[var(--foreground)]"><re-icon icon="shield-check" size="18"></re-icon></span>
                    <span>
                        <span class="block text-sm font-medium">Keamanan</span>
                        <span class="mt-1 block text-sm text-[var(--muted-foreground)]">Lihat pengaturan keamanan akun.</span>
                    </span>
                </button>
                <button type="button" class="card flex items-start gap-4 text-left transition hover:bg-[var(--accent)]" data-soon="Bantuan">
                    <span class="grid size-10 shrink-0 place-items-center rounded-[var(--radius)] bg-[var(--muted)] text-[var(--foreground)]"><re-icon icon="info-circle" size="18"></re-icon></span>
                    <span>
                        <span class="block text-sm font-medium">Bantuan</span>
                        <span class="mt-1 block text-sm text-[var(--muted-foreground)]">Temukan jawaban atas pertanyaan umum.</span>
                    </span>
                </button>
                <button type="button" class="card flex items-start gap-4 text-left transition hover:bg-[var(--accent)]" data-soon="Dukungan">
                    <span class="grid size-10 shrink-0 place-items-center rounded-[var(--radius)] bg-[var(--muted)] text-[var(--foreground)]"><re-icon icon="chat-round" size="18"></re-icon></span>
                    <span>
                        <span class="block text-sm font-medium">Dukungan</span>
                        <span class="mt-1 block text-sm text-[var(--muted-foreground)]">Hubungi tim dukungan HartaKu.</span>
                    </span>
                </button>
                <button type="button" class="card flex items-start gap-4 text-left transition hover:bg-[var(--accent)]" data-soon="Tentang Aplikasi">
                    <span class="grid size-10 shrink-0 place-items-center rounded-[var(--radius)] bg-[var(--muted)] text-[var(--foreground)]"><re-icon icon="document" size="18"></re-icon></span>
                    <span>
                        <span class="block text-sm font-medium">Tentang Aplikasi</span>
                        <span class="mt-1 block text-sm text-[var(--muted-foreground)]">Lihat informasi versi dan aplikasi.</span>
                    </span>
                </button>
                <form method="post" class="btn btn-destructive w-full col-span-full" action="<?= e(appUrl('src/app/(public)/auth/logout/')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <button type="submit">
                        Keluar
                    </button>
                </form>
            </div>
        </section>
    </main>

    <dialog id="profileDrawer" class="drawer" style="max-width:768px;">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-semibold">Ubah Profil</h2>
                <p class="mt-1 text-sm text-[var(--muted-foreground)]">Perbarui informasi akun dan kata sandi Anda.</p>
            </div>
            <button type="button" class="btn btn-outline" data-close="profileDrawer">
                <re-icon icon="x" size="16"></re-icon>
            </button>
        </div>
        <form method="post" action="" class="mt-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="update_profile">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-2">
                    <label for="nama" class="fl">Nama lengkap</label>
                    <input id="nama" name="nama" type="text" required value="<?= e((string) $user['nama']) ?>" class="inp" placeholder="Masukkan nama lengkap" autocomplete="name">
                </div>
                <div class="space-y-2">
                    <label for="email" class="fl">Alamat email</label>
                    <input id="email" name="email" type="email" required value="<?= e((string) $user['email']) ?>" class="inp" placeholder="Masukkan alamat email" autocomplete="email">
                </div>
            </div>
            <div class="space-y-2">
                <label for="old_password" class="fl">Kata sandi lama</label>
                <div class="relative">
                    <input id="old_password" name="old_password" type="password" autocomplete="current-password" class="inp inp-icon" placeholder="Masukkan kata sandi lama" data-password-input>
                    <button type="button" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false" class="input-toggle">
                        <re-icon icon="eye" class="size-5 stroke-2" data-icon-show></re-icon>
                        <re-icon icon="eye-off" class="hidden size-5 stroke-2" data-icon-hide></re-icon>
                    </button>
                </div>
            </div>
            <div class="space-y-2">
                <label for="new_password" class="fl">Kata sandi baru</label>
                <div class="relative">
                    <input id="new_password" name="new_password" type="password" minlength="8" autocomplete="new-password" class="inp inp-icon" placeholder="Minimal 8 karakter" aria-describedby="new-password-hint" data-password-input>
                    <button type="button" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false" class="input-toggle">
                        <re-icon icon="eye" class="size-5 stroke-2" data-icon-show></re-icon>
                        <re-icon icon="eye-off" class="hidden size-5 stroke-2" data-icon-hide></re-icon>
                    </button>
                </div>
                <p id="new-password-hint" class="hint">Kata sandi baru minimal 8 karakter.</p>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" class="btn btn-outline" data-close="profileDrawer">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </dialog>

    <script>
        document.addEventListener('click', function(e) {
            var open = e.target.closest('[data-open]');
            if (open) {
                var d = document.getElementById(open.dataset.open);
                if (d && d.showModal) d.showModal();
            }
            var close = e.target.closest('[data-close]');
            if (close) {
                var dc = document.getElementById(close.dataset.close);
                if (dc) dc.close();
            }
            var soon = e.target.closest('[data-soon]');
            if (soon) {
                var stack = document.querySelector('.toast-stack');
                if (!stack) return;
                var t = document.createElement('div');
                t.className = 'toast';
                t.setAttribute('role', 'status');
                t.innerHTML = '<re-icon icon="info-circle" class="toast-icon" aria-hidden="true"></re-icon><span>Fitur belum tersedia.</span>';
                stack.appendChild(t);
                setTimeout(function() {
                    t.classList.add('is-leaving');
                    setTimeout(function() {
                        t.remove();
                    }, 200);
                }, 2200);
            }
        });
        document.querySelectorAll('dialog.drawer').forEach(function(d) {
            d.addEventListener('click', function(e) {
                if (e.target === d) d.close();
            });
        });
        <?php if ($openDrawer): ?>
            document.getElementById('profileDrawer')?.showModal();
        <?php endif; ?>
    </script>
</body>

</html>