<?php
$current_page = basename($_SERVER['PHP_SELF'] ?? '');
$current_directory = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$inside_module = in_array($current_directory, ['barang', 'opname', 'transaksi', 'notifikasi', 'roles', 'user'], true);
$root_path = $inside_module ? '..' : '.';
$navigation = [
    [
        'label' => 'Home',
        'href' => $root_path . '/index.php',
        'page' => 'index.php',
        'icon' => '<path d="m3 10 9-7 9 7"/><path d="M5 9v12h14V9M9 21v-7h6v7"/>',
    ],
    [
        'label' => 'Master Barang',
        'href' => $root_path . '/barang/master_barang.php',
        'page' => 'master_barang.php',
        'icon' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 4V2m8 2V2M7 9h10M7 13h10M7 17h5"/>',
    ],
    [
        'label' => 'Master Role',
        'href' => $root_path . '/roles/master_roles.php',
        'page' => 'master_roles.php',
        'module' => 'roles',
        'icon' => '<path d="M12 3 4 7v5c0 5 3.4 8 8 9 4.6-1 8-4 8-9V7l-8-4Z"/><path d="m9 12 2 2 4-4"/>',
    ],
    [
        'label' => 'Master User',
        'href' => $root_path . '/user/master_user.php',
        'page' => 'master_user.php',
        'module' => 'user',
        'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 8v6m3-3h-6"/>',
    ],
    [
        'label' => 'Stock Opname',
        'href' => $root_path . '/opname/stock_opname.php',
        'page' => 'stock_opname.php',
        'module' => 'opname',
        'icon' => '<path d="M4 5h16M4 12h16M4 19h16"/><path d="m7 5 1 1 2-2m4 8 1 1 2-2m-9 8 1 1 2-2"/>',
    ],
    [
        'label' => 'Barang Masuk',
        'href' => $root_path . '/transaksi/masuk.php',
        'page' => 'masuk.php',
        'module' => 'transaksi',
        'icon' => '<path d="M12 19V5m-7 7 7-7 7 7"/><path d="M4 21h16"/>',
    ],
    [
        'label' => 'Barang Keluar',
        'href' => $root_path . '/transaksi/keluar.php',
        'page' => 'keluar.php',
        'module' => 'transaksi',
        'icon' => '<path d="M12 5v14m7-7-7 7-7-7"/><path d="M4 3h16"/>',
    ],
    [
        'label' => 'Riwayat',
        'href' => $root_path . '/riwayat.php',
        'page' => 'riwayat.php',
        'icon' => '<path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
    ],
];
?>
<aside class="z-20 w-full shrink-0 border-b border-slate-200 bg-white md:sticky md:top-0 md:h-screen md:w-64 md:border-b-0 md:border-r">
    <div class="flex h-full flex-col">
        <a href="<?= $root_path; ?>/barang/master_barang.php" class="flex items-center gap-3 px-5 py-4 md:px-6 md:py-6">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-700 text-white">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5" aria-hidden="true">
                    <path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z"/><path d="m3.5 7.8 8.5 4.4 8.5-4.4M12 12.2V21"/>
                </svg>
            </span>
            <span>
                <span class="block text-base font-bold tracking-tight text-slate-900">Stokify</span>
                <span class="block text-xs text-slate-500">Manajemen inventaris</span>
            </span>
        </a>

        <div class="hidden px-6 pb-2 pt-5 text-[11px] font-semibold uppercase text-slate-400 md:block">Workspace</div>
        <nav aria-label="Navigasi utama" class="flex gap-1 overflow-x-auto px-3 pb-3 md:flex-col md:overflow-visible md:px-3">
            <?php foreach ($navigation as $item): ?>
                <?php $is_active = $current_page === $item['page'] && (!isset($item['module']) ? !in_array($current_directory, ['opname', 'notifikasi'], true) : $current_directory === $item['module']) || ($item['page'] === 'master_barang.php' && $current_page === 'edit_barang.php') || (($item['module'] ?? '') === 'roles' && in_array($current_page, ['tambah_role.php', 'edit_role.php'], true)) || (($item['module'] ?? '') === 'user' && in_array($current_page, ['tambah_user.php', 'edit_user.php'], true)); ?>
                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>" <?= $is_active ? 'aria-current="page"' : ''; ?> class="flex shrink-0 items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition <?= $is_active ? 'bg-emerald-50 text-emerald-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'; ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="h-[18px] w-[18px] shrink-0" aria-hidden="true">
                        <?= $item['icon']; ?>
                    </svg>
                    <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php if ($is_active): ?>
                        <span class="ml-auto hidden h-1.5 w-1.5 rounded-full bg-emerald-600 md:block"></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="border-t border-slate-200 px-4 py-3 md:mx-3 md:rounded-lg md:border md:bg-slate-50">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-slate-800"><?= htmlspecialchars((string) ($_SESSION['auth_user']['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="truncate text-xs text-slate-500"><?= htmlspecialchars((string) ($_SESSION['auth_user']['role'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <form method="POST" action="<?= $root_path; ?>/logout.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-red-300 hover:bg-red-50 hover:text-red-700" title="Keluar dari akun">Keluar</button>
                </form>
            </div>
        </div>

        <div class="mt-auto hidden px-5 pb-5 md:block">
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <div class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                    <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                    Sistem siap digunakan
                </div>
                <p class="mt-1 text-xs leading-5 text-slate-500">Pantau stok dan pergerakan barang dari satu tempat.</p>
            </div>
        </div>
    </div>
</aside>
<?php if ($current_directory !== 'notifikasi'): ?>
<script src="<?= $root_path; ?>/notifikasi/auto.js?v=<?= filemtime(__DIR__ . '/../notifikasi/auto.js'); ?>" defer></script>
<?php endif; ?>