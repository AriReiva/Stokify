<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$form = ['nama' => '', 'tanggal' => date('Y-m-d'), 'role' => '', 'alamat' => '', 'password' => ''];
$errors = [];
$saved = false;
$roles = $pdo->query('SELECT id, role FROM roles ORDER BY role ASC')->fetchAll(PDO::FETCH_ASSOC);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors['general'] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    } else {
        foreach (['nama', 'tanggal', 'role', 'alamat'] as $field) {
            $form[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        $form['password'] = (string) ($_POST['password'] ?? '');
        if ($form['nama'] === '' || strlen($form['nama']) > 100) {
            $errors['nama'] = 'Nama wajib diisi dan maksimal 100 karakter.';
        }
        $date = DateTime::createFromFormat('!Y-m-d', $form['tanggal']);
        if (!$date || $date->format('Y-m-d') !== $form['tanggal']) {
            $errors['tanggal'] = 'Tanggal wajib diisi dengan format yang valid.';
        }
        if ($form['password'] === '') {
            $errors['password'] = 'Password wajib diisi.';
        }
        $role_id = filter_var($form['role'], FILTER_VALIDATE_INT);
        if ($role_id === false || $role_id === null || !in_array($role_id, array_map('intval', array_column($roles, 'id')), true)) {
            $errors['role'] = 'Pilih role yang valid.';
        }
        if (!$errors) {
            try {
                $insert = $pdo->prepare('INSERT INTO `user` (nama, `password`, tanggal, role, alamat) VALUES (?, ?, ?, ?, ?)');
                $insert->execute([$form['nama'], password_hash($form['password'], PASSWORD_DEFAULT), $form['tanggal'], $role_id, $form['alamat'] !== '' ? $form['alamat'] : null]);
                header('Location: master_user.php?status=added');
                exit;
            } catch (PDOException $exception) {
                $errors['general'] = 'User belum dapat disimpan. Silakan coba kembali.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Tambah User - Stokify</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>"></head>
<body class="bg-slate-50 text-slate-800 font-sans">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1"><div class="mx-auto max-w-5xl px-4 py-6 md:px-8 md:py-8">
            <header class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"><div><p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Pengaturan</p><h1 class="text-2xl font-bold tracking-tight text-slate-900">Tambah user</h1><p class="mt-1 text-sm text-slate-500">Catat identitas dan role user.</p></div><a href="master_user.php" class="text-sm font-semibold text-slate-600 underline decoration-slate-300 underline-offset-4 hover:text-emerald-800">Kembali ke master user</a></header>
            <?php if ($saved): ?><div class="mb-5 flex flex-col gap-3 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between" role="status"><p class="text-sm font-medium text-emerald-900">User <strong><?= $escape($form['nama']); ?></strong> berhasil ditambahkan.</p><a href="tambah_user.php" class="text-sm font-semibold text-emerald-800 underline underline-offset-4">Tambah user lain</a></div><?php endif; ?>
            <?php if (isset($errors['general'])): ?><p class="mb-5 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"><?= $escape($errors['general']); ?></p><?php endif; ?>
            <?php if (!$roles): ?><div class="mb-5 border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">Tambahkan role terlebih dahulu sebelum membuat user. <a href="../roles/tambah_role.php" class="font-semibold underline underline-offset-2">Buat role</a></div><?php endif; ?>
            <form method="POST" class="border-y border-slate-200 bg-white">
                <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                <section class="border-b border-slate-200 px-4 py-6 sm:px-7"><h2 class="mb-5 text-base font-semibold text-slate-900">Identitas user</h2><div class="grid gap-5 sm:grid-cols-2">
                    <div><label for="nama" class="mb-1.5 block text-sm font-medium text-slate-700">Nama <span class="text-red-600">*</span></label><input id="nama" name="nama" type="text" value="<?= $escape($form['nama']); ?>" maxlength="100" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"><?php if (isset($errors['nama'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['nama']); ?></p><?php endif; ?></div>
                    <div><label for="tanggal" class="mb-1.5 block text-sm font-medium text-slate-700">Tanggal <span class="text-red-600">*</span></label><input id="tanggal" name="tanggal" type="date" value="<?= $escape($form['tanggal']); ?>" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"><?php if (isset($errors['tanggal'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['tanggal']); ?></p><?php endif; ?></div>
                    <div><label for="role" class="mb-1.5 block text-sm font-medium text-slate-700">Role <span class="text-red-600">*</span></label><select id="role" name="role" required <?= !$roles ? 'disabled' : ''; ?> class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"><option value="">Pilih role</option><?php foreach ($roles as $role): ?><option value="<?= (int) $role['id']; ?>" <?= (string) $form['role'] === (string) $role['id'] ? 'selected' : ''; ?>><?= $escape($role['role']); ?></option><?php endforeach; ?></select><?php if (isset($errors['role'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['role']); ?></p><?php endif; ?></div>
                    <div><label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">Password <span class="text-red-600">*</span></label><input id="password" name="password" type="password" autocomplete="new-password" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"><p class="mt-1.5 text-xs text-slate-500">Password disimpan dalam bentuk hash.</p><?php if (isset($errors['password'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['password']); ?></p><?php endif; ?></div>
                    <div class="sm:col-span-2"><label for="alamat" class="mb-1.5 block text-sm font-medium text-slate-700">Alamat</label><textarea id="alamat" name="alamat" rows="3" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"><?= $escape($form['alamat']); ?></textarea></div>
                </div></section>
                <footer class="flex flex-col-reverse gap-3 border-t border-slate-200 bg-slate-50 px-4 py-4 sm:flex-row sm:justify-end sm:px-7"><a href="master_user.php" class="rounded-lg px-4 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-200">Batal</a><button type="submit" <?= !$roles ? 'disabled' : ''; ?> class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">Simpan user</button></footer>
            </form>
        </div></main>
    </div>
</body>
</html>