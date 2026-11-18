<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    http_response_code(404);
    exit('Role tidak ditemukan.');
}
$find = $pdo->prepare('SELECT id, role FROM roles WHERE id = ?');
$find->execute([$id]);
$form = $find->fetch(PDO::FETCH_ASSOC);
if (!$form) {
    http_response_code(404);
    exit('Role tidak ditemukan.');
}

$errors = [];
$saved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors['general'] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    } else {
        $form['role'] = trim((string) ($_POST['role'] ?? ''));
        if ($form['role'] === '' || strlen($form['role']) > 50) {
            $errors['role'] = 'Role wajib diisi dan maksimal 50 karakter.';
        }
        if (!$errors) {
            $duplicate = $pdo->prepare('SELECT COUNT(*) FROM roles WHERE role = ? AND id <> ?');
            $duplicate->execute([$form['role'], $id]);
            if ((int) $duplicate->fetchColumn() > 0) {
                $errors['role'] = 'Nama role sudah digunakan.';
            }
        }
        if (!$errors) {
            try {
                $update = $pdo->prepare('UPDATE roles SET role = ? WHERE id = ?');
                $update->execute([$form['role'], $id]);
                header('Location: master_roles.php?status=updated');
                exit;
            } catch (PDOException $exception) {
                $errors['general'] = 'Perubahan belum dapat disimpan. Silakan coba kembali.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Edit Role - Stokify</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>"></head>
<body class="bg-slate-50 text-slate-800 font-sans">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1"><div class="mx-auto max-w-5xl px-4 py-6 md:px-8 md:py-8">
            <header class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"><div><p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Pengaturan</p><h1 class="text-2xl font-bold tracking-tight text-slate-900">Edit role</h1><p class="mt-1 text-sm text-slate-500">Perbarui nama role.</p></div><a href="master_roles.php" class="text-sm font-semibold text-slate-600 underline decoration-slate-300 underline-offset-4 hover:text-emerald-800">Kembali ke master role</a></header>
            <?php if ($saved): ?><div class="mb-5 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900" role="status">Perubahan untuk <strong><?= $escape($form['role']); ?></strong> berhasil disimpan.</div><?php endif; ?>
            <?php if (isset($errors['general'])): ?><p class="mb-5 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"><?= $escape($errors['general']); ?></p><?php endif; ?>
            <form method="POST" class="border-y border-slate-200 bg-white">
                <input type="hidden" name="id" value="<?= (int) $id; ?>"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                <section class="px-4 py-6 sm:px-7"><label for="role" class="mb-1.5 block text-sm font-medium text-slate-700">Nama role <span class="text-red-600">*</span></label><input id="role" name="role" type="text" value="<?= $escape($form['role']); ?>" maxlength="50" required autofocus class="w-full max-w-xl rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"><?php if (isset($errors['role'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['role']); ?></p><?php endif; ?></section>
                <footer class="flex flex-col-reverse gap-3 border-t border-slate-200 bg-slate-50 px-4 py-4 sm:flex-row sm:justify-end sm:px-7"><a href="master_roles.php" class="rounded-lg px-4 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-200">Batal</a><button type="submit" class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800">Simpan perubahan</button></footer>
            </form>
        </div></main>
    </div>
</body>
</html>