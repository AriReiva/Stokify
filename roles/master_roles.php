<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../components/master_data_excel.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$excel_config = [
    'table' => 'roles',
    'columns' => ['role' => 'Role'],
    'required' => ['role'],
    'max_lengths' => ['role' => 50],
    'filename' => 'roles',
];
master_data_excel_handle($pdo, $excel_config);

$notice = '';
$notice_type = 'success';
$status_messages = [
    'added' => 'Role berhasil ditambahkan.',
    'updated' => 'Perubahan role berhasil disimpan.',
    'deleted' => 'Role berhasil dihapus.',
];
$status = (string) ($_GET['status'] ?? '');
if (isset($status_messages[$status])) {
    $notice = $status_messages[$status];
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $notice = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
        $notice_type = 'error';
    } else {
        $role_id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($role_id === false || $role_id === null || $role_id < 1) {
            $notice = 'Role yang dipilih tidak valid.';
            $notice_type = 'error';
        } else {
            $usage = $pdo->prepare('SELECT COUNT(*) FROM `user` WHERE role = ?');
            $usage->execute([$role_id]);
            if ((int) $usage->fetchColumn() > 0) {
                $notice = 'Role tidak dapat dihapus karena masih digunakan oleh user.';
                $notice_type = 'error';
            } else {
                try {
                    $delete = $pdo->prepare('DELETE FROM roles WHERE id = ?');
                    $delete->execute([$role_id]);
                    if ($delete->rowCount()) {
                        header('Location: master_roles.php?status=deleted');
                        exit;
                    }
                    $notice = 'Role tidak ditemukan.';
                    $notice_type = 'error';
                } catch (PDOException $exception) {
                    $notice = 'Role tidak dapat dihapus. Periksa user yang terkait.';
                    $notice_type = 'error';
                }
            }
        }
    }
}

$roles = $pdo->query('SELECT r.id, r.role, COUNT(u.id) AS total_user FROM roles r LEFT JOIN `user` u ON u.role = r.id GROUP BY r.id, r.role ORDER BY r.role ASC')->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master Role - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js" defer></script>
    <script src="../assets/master_data_excel.js?v=<?= filemtime(__DIR__ . '/../assets/master_data_excel.js'); ?>" defer></script>
    <script src="../assets/table_tools.js?v=<?= filemtime(__DIR__ . '/../assets/table_tools.js'); ?>" defer></script>
    <link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>">
</head>
<body class="bg-slate-50 text-slate-800 font-sans">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Pengaturan</p>
                        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Master role</h1>
                        <p class="mt-1 text-sm text-slate-500">Kelola daftar role yang dapat dipilih pada data user.</p>
                    </div>
                    <a href="tambah_role.php" class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800"><span class="text-lg leading-none">+</span> Tambah role</a>
                </header>

                <?php if ($notice !== ''): ?>
                    <div class="mb-5 border-l-4 px-4 py-3 text-sm <?= $notice_type === 'success' ? 'border-emerald-600 bg-emerald-50 text-emerald-900' : 'border-red-600 bg-red-50 text-red-800'; ?>" role="status"><?= $escape($notice); ?></div>
                <?php endif; ?>

                <?php master_data_excel_render_tools('master_roles.php', $excel_config['columns'], $excel_config['filename'], $_SESSION['csrf_token']); ?>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5">
                        <h2 class="text-sm font-semibold text-slate-800">Daftar role</h2>
                        <p class="text-xs text-slate-500"><?= number_format(count($roles)); ?> role</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100">
                            <thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Role</th><th class="px-4 py-3">User</th><th class="px-4 py-3 text-right" data-no-sort>Aksi</th></tr></thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if ($roles): ?>
                                    <?php foreach ($roles as $role): ?>
                                        <tr class="transition hover:bg-slate-50/70">
                                            <td class="px-4 py-3.5"><div class="font-semibold text-slate-900"><?= $escape($role['role']); ?></div><div class="mt-1 text-xs text-slate-500">ID <?= (int) $role['id']; ?></div></td>
                                            <td class="px-4 py-3.5 text-slate-600" data-sort-value="<?= (int) $role['total_user']; ?>"><?= number_format((int) $role['total_user']); ?> user</td>
                                            <td class="px-4 py-3.5"><div class="flex justify-end gap-2">
                                                <a href="edit_role.php?id=<?= (int) $role['id']; ?>" class="grid h-8 w-8 place-items-center rounded-md border border-slate-300 text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800" aria-label="Edit <?= $escape($role['role']); ?>" title="Edit role"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="m16 4 4 4L9 19l-5 1 1-5L16 4Z"/><path d="m14 6 4 4"/></svg></a>
                                                <form method="POST" onsubmit="return confirm('Hapus role ini?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $role['id']; ?>"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>"><button type="submit" class="grid h-8 w-8 place-items-center rounded-md border border-red-200 text-red-700 transition hover:border-red-400 hover:bg-red-50" aria-label="Hapus <?= $escape($role['role']); ?>" title="Hapus role"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2m3 0-1 14H6L5 6"/><path d="M10 11v5m4-5v5"/></svg></button></form>
                                            </div></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="3" class="px-4 py-14 text-center"><p class="text-sm font-semibold text-slate-700">Belum ada role.</p><a href="tambah_role.php" class="mt-4 inline-flex rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Tambah role</a></td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>