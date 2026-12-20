<?php

require_once __DIR__ . '/../../../../shared/auth_guard.php';
require_once __DIR__ . '/../../../../shared/csrf.php';
require_once __DIR__ . '/../../../../shared/flash.php';
require_once __DIR__ . '/../../../../shared/view.php';
require_once __DIR__ . '/../../../../shared/url.php';
require_once __DIR__ . '/../../../../modules/auth/register_actions.php';

requireGuest();
handleRegister();

$error = getFlash('error');
$success = getFlash('success');
$old = $_SESSION['old_register'] ?? ['nama' => '', 'email' => ''];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun - HartaKu</title>

    <link rel="icon" type="image/png" href="<?= e(appUrl('public/logo.png')) ?>" />
    <link rel="stylesheet" href="../../../../assets/css/globals.css">

    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js" defer></script>
    <script src="../../../../assets/js/auth.js" defer></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
      rel="stylesheet"
    />

</head>

<body class="min-h-screen bg-[var(--background)] text-[var(--foreground)]">
    <main>
        <section class="mx-auto flex min-h-screen max-w-6xl items-center justify-center px-6 py-12 md:py-16 lg:py-20" aria-labelledby="register-title">
            <form method="post" action="" class="flex w-full max-w-md flex-col">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <div class="mb-8 inline-flex w-fit items-center rounded-3xl">
                    <img src="<?= e(appUrl('public/logo.png')) ?>" alt="Logo HartaKu" class="size-16 md:size-20 w-auto object-contain shadow-md rounded-3xl border-4">
                </div>

                <div class="mb-8">
                    <h1 id="register-title" class="text-3xl font-normal tracking-tight md:text-4xl">Buat akun di <span class="font-semibold">HartaKu.</span></h1>
                    <p class="mt-3 text-sm leading-6 text-[var(--muted-foreground)] md:text-base">Buat akun HartaKu untuk mengelola anggaran, transaksi, dan target tabungan Anda.</p>
                </div>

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

                <div class="space-y-2">
                    <label for="nama" class="fl">Nama lengkap</label>
                    <input id="nama" name="nama" type="text" placeholder="Nama lengkap Anda" autocomplete="name" required value="<?= e((string) $old['nama']) ?>" class="inp">
                </div>

                <div class="mt-4 space-y-2">
                    <label for="email" class="fl">Alamat email</label>
                    <input id="email" name="email" type="email" placeholder="jhondoe@hartaku.id" autocomplete="email" required value="<?= e((string) $old['email']) ?>" class="inp">
                </div>

                <div class="mt-4 space-y-2">
                    <label for="password" class="fl">Kata sandi</label>
                    <div class="relative">
                        <input id="password" name="password" type="password" placeholder="Minimal 8 karakter" autocomplete="new-password" minlength="8" required aria-describedby="password-hint" data-password-input class="inp inp-icon">
                        <button type="button" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false" class="input-toggle">
                            <re-icon icon="eye" class="size-5 stroke-2" data-icon-show></re-icon>
                            <re-icon icon="eye-off" class="hidden size-5 stroke-2" data-icon-hide></re-icon>
                        </button>
                    </div>
                    <p id="password-hint" class="hint">Kata sandi minimal 8 karakter.</p>
                </div>

                <div class="mt-6 flex flex-col gap-2">
                    <button type="submit" class="btn btn-primary btn-block">Daftar</button>
                </div>

                <p class="mt-6 text-center text-sm text-[var(--muted-foreground)]">Sudah punya akun? <a href="<?= e(appUrl('src/app/(public)/auth/login/')) ?>" class="link">Masuk</a></p>
            </form>
        </section>
    </main>
</body>

</html>