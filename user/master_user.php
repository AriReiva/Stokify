<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../components/master_data_excel.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$find_role = $pdo->prepare('SELECT id FROM roles WHERE role = ?');
$excel_config = [
    'table' => 'user',
    'columns' => [
        'nama' => 'Nama',
        'role_name' => 'Role',
        'alamat' => 'Alamat',
        'password_plain' => 'Password',
    ],
    'required' => ['nama', 'role_name', 'password_plain'],
    'max_lengths' => ['nama' => 100, 'role_name' => 50],
    'insert_columns' => ['nama', 'password', 'role', 'alamat'],
    'transform_row' => static function (array $row) use ($find_role) {
        $find_role->execute([$row['role_name']]);
        $role_id = $find_role->fetchColumn();
        if ($role_id === false) {
            return 'Role "' . $row['role_name'] . '" tidak ditemukan di master role.';
        }

        return [
            'nama' => $row['nama'],
            'password' => password_hash($row['password_plain'], PASSWORD_DEFAULT),
            'role' => (int) $role_id,
            'alamat' => $row['alamat'] !== '' ? $row['alamat'] : null,
        ];
    },
    'export_query' => "SELECT u.nama, r.role, COALESCE(u.alamat, ''), u.tanggal FROM `user` u INNER JOIN roles r ON r.id = u.role ORDER BY u.id DESC",
    'export_headers' => ['Nama', 'Role', 'Alamat', 'Tanggal'],
    'filename' => 'users',
];
master_data_excel_handle($pdo, $excel_config);

$notice = '';
$notice_type = 'success';
$status_messages = [
    'added' => 'User berhasil ditambahkan.',
    'updated' => 'Perubahan user berhasil disimpan.',
    'deleted' => 'User berhasil dihapus.',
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
        $user_id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($user_id === false || $user_id === null || $user_id < 1) {
            $notice = 'User yang dipilih tidak valid.';
            $notice_type = 'error';
        } else {
            $delete = $pdo->prepare('DELETE FROM `user` WHERE id = ?');
            $delete->execute([$user_id]);
            if ($delete->rowCount()) {
                header('Location: master_user.php?status=deleted');
                exit;
            }
            $notice = 'User tidak ditemukan.';
            $notice_type = 'error';
        }
    }
}

$users = $pdo->query('SELECT u.id, u.nama, u.tanggal, u.alamat, r.role AS nama_role FROM `user` u INNER JOIN roles r ON r.id = u.role ORDER BY u.id DESC')->fetchAll(PDO::FETCH_ASSOC);
$total_users = (int) $pdo->query('SELECT COUNT(*) FROM `user`')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Master User - Stokify</title><script src="https://cdn.tailwindcss.com"></script><script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js" defer></script><script src="../assets/master_data_excel.js?v=<?= filemtime(__DIR__ . '/../assets/master_data_excel.js'); ?>" defer></script><script src="../assets/table_tools.js?v=<?= filemtime(__DIR__ . '/../assets/table_tools.js'); ?>" defer></script><link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>"></head>
<body class="bg-slate-50 text-slate-800 font-sans">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1"><div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
            <header class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"><div><p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Pengaturan</p><h1 class="text-2xl font-bold tracking-tight text-slate-900">Master user</h1><p class="mt-1 text-sm text-slate-500">Kelola data user dan role yang digunakan.</p></div><a href="tambah_user.php" class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800"><span class="text-lg leading-none">+</span> Tambah user</a></header>
            <?php if ($notice !== ''): ?><div class="mb-5 border-l-4 px-4 py-3 text-sm <?= $notice_type === 'success' ? 'border-emerald-600 bg-emerald-50 text-emerald-900' : 'border-red-600 bg-red-50 text-red-800'; ?>" role="status"><?= $escape($notice); ?></div><?php endif; ?>
            <?php master_data_excel_render_tools('master_user.php', $excel_config['columns'], $excel_config['filename'], $_SESSION['csrf_token']); ?>
            <p class="mb-5 text-xs text-slate-500">Isi password untuk setiap user baru. Password tidak disertakan dalam file ekspor.</p>
            <section class="mb-7 border-y border-slate-200 bg-white px-4 py-4 sm:px-5"><p class="text-xs font-medium text-slate-500">Total user</p><p class="mt-1 text-xl font-semibold tabular-nums text-slate-900"><?= number_format($total_users); ?></p></section>
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-4 py-3 sm:px-5"><h2 class="text-sm font-semibold text-slate-800">Daftar user</h2></div>
                <div class="overflow-x-auto"><table class="w-full min-w-[820px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100">
                    <thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">User</th><th class="px-4 py-3">Role</th><th class="px-4 py-3">Alamat</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3 text-right" data-no-sort>Aksi</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        <?php if ($users): ?><?php foreach ($users as $user): ?>
                            <tr class="transition hover:bg-slate-50/70"><td class="px-4 py-3.5"><div class="font-semibold text-slate-900"><?= $escape($user['nama']); ?></div><div class="mt-1 text-xs text-slate-500">ID <?= (int) $user['id']; ?></div></td><td class="px-4 py-3.5 text-slate-600"><?= $escape($user['nama_role']); ?></td><td class="max-w-xs px-4 py-3.5 text-slate-600"><?= $user['alamat'] !== null && $user['alamat'] !== '' ? nl2br($escape($user['alamat'])) : '<span class="text-slate-400">-</span>'; ?></td><td class="px-4 py-3.5 text-xs text-slate-500" data-sort-value="<?= (int) strtotime($user['tanggal']); ?>"><?= $escape(date('d M Y', strtotime($user['tanggal']))); ?></td><td class="px-4 py-3.5"><div class="flex justify-end gap-2">
                                <a href="edit_user.php?id=<?= (int) $user['id']; ?>" class="grid h-8 w-8 place-items-center rounded-md border border-slate-300 text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800" aria-label="Edit <?= $escape($user['nama']); ?>" title="Edit user"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="m16 4 4 4L9 19l-5 1 1-5L16 4Z"/><path d="m14 6 4 4"/></svg></a>
                                <form method="POST" onsubmit="return confirm('Hapus user ini?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $user['id']; ?>"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>"><button type="submit" class="grid h-8 w-8 place-items-center rounded-md border border-red-200 text-red-700 transition hover:border-red-400 hover:bg-red-50" aria-label="Hapus <?= $escape($user['nama']); ?>" title="Hapus user"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2m3 0-1 14H6L5 6"/><path d="M10 11v5m4-5v5"/></svg></button></form>
                            </div></td></tr>
                        <?php endforeach; ?><?php else: ?>
                            <tr><td colspan="5" class="px-4 py-14 text-center"><p class="text-sm font-semibold text-slate-700">Belum ada user.</p><a href="tambah_user.php" class="mt-4 inline-flex rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Tambah user</a></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table></div>
            </div>
        </div></main>
    </div>
</body>
</html>