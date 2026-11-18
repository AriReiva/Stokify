<?php
require_once __DIR__ . '/components/session.php';
require_once __DIR__ . '/config/database.php';

if (!empty($_SESSION['auth_user']['id'])) {
    header('Location: index.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$name = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['nama'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($name === '' || $password === '') {
        $error = 'Nama dan password wajib diisi.';
    } else {
        $find = $pdo->prepare('SELECT u.id, u.nama, u.`password`, r.role FROM `user` u INNER JOIN roles r ON r.id = u.role WHERE u.nama = ? ORDER BY u.id ASC');
        $find->execute([$name]);
        while ($user = $find->fetch(PDO::FETCH_ASSOC)) {
            if (password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['auth_user'] = [
                    'id' => (int) $user['id'],
                    'name' => $user['nama'],
                    'role' => $user['role'],
                ];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: index.php');
                exit;
            }
        }
        $error = 'Nama atau password tidak sesuai.';
    }
}

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css'); ?>">
</head>
<body class="login-page min-h-screen bg-slate-50 text-slate-800">
    <main class="grid min-h-screen md:grid-cols-[minmax(0,1fr)_minmax(360px,0.8fr)]">
        <section class="hidden flex-col justify-between bg-emerald-800 p-10 text-white md:flex lg:p-14">
            <a href="login.php" class="flex items-center gap-3 text-lg font-bold">
                <span class="grid h-11 w-11 place-items-center rounded-xl bg-white/10">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6" aria-hidden="true"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z"/><path d="m3.5 7.8 8.5 4.4 8.5-4.4M12 12.2V21"/></svg>
                </span>
                Stokify
            </a>
            <div class="max-w-lg">
                <p class="text-sm font-semibold uppercase text-emerald-200">Manajemen inventaris</p>
                <h1 class="mt-3 text-4xl font-semibold leading-tight">Masuk untuk mengelola stok.</h1>
            </div>
            <p class="text-sm text-emerald-100">Akses aplikasi gudang Stokify</p>
        </section>
        <section class="flex items-center justify-center px-5 py-10 sm:px-10">
            <div class="w-full max-w-sm">
                <div class="mb-8 md:hidden">
                    <p class="text-lg font-bold text-emerald-800">Stokify</p>
                    <h1 class="mt-2 text-2xl font-semibold text-slate-900">Login</h1>
                </div>
                <div class="mb-7 hidden md:block">
                    <h2 class="text-2xl font-semibold text-slate-900">Selamat datang</h2>
                    <p class="mt-1 text-sm text-slate-500">Masuk dengan akun yang sudah terdaftar.</p>
                </div>
                <?php if ($error !== ''): ?>
                    <p class="mb-5 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"><?= $escape($error); ?></p>
                <?php endif; ?>
                <form method="POST" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                    <div>
                        <label for="nama" class="mb-1.5 block text-sm font-medium text-slate-700">Nama</label>
                        <input id="nama" name="nama" type="text" value="<?= $escape($name); ?>" autocomplete="username" required autofocus class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                    </div>
                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">Password</label>
                        <input id="password" name="password" type="password" autocomplete="current-password" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800">Masuk</button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>