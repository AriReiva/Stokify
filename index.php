<?php
require_once __DIR__ . '/components/auth.php';
require_once __DIR__ . '/config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$summary = $pdo->query('SELECT COUNT(*) AS total_barang, COALESCE(SUM(stok), 0) AS total_stok, COALESCE(SUM(CASE WHEN stok <= 5 THEN 1 ELSE 0 END), 0) AS stok_rendah, COUNT(DISTINCT kategori) AS total_kategori FROM barang')->fetch(PDO::FETCH_ASSOC);
$can_view_pending_orders = auth_user_can('operator_orders') || auth_user_can('laporan');
$pending_orders = $can_view_pending_orders ? (int) $pdo->query("SELECT COUNT(*) FROM pesanan WHERE status = 'PENDING'")->fetchColumn() : 0;
$can_view_operator_orders = auth_user_can('operator_orders');
$can_view_checker_orders = auth_user_can('checker');
$operator_orders = $can_view_operator_orders ? $pdo->query("SELECT id, kode_pesanan, nama_pemesan, status, tanggal_pesanan FROM pesanan WHERE status IN ('PENDING', 'DIPROSES') ORDER BY CASE status WHEN 'PENDING' THEN 0 ELSE 1 END, tanggal_pesanan ASC, id ASC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC) : [];
$checker_orders = $can_view_checker_orders ? $pdo->query("SELECT id, kode_pesanan, nama_pemesan, tanggal_pesanan FROM pesanan WHERE status = 'MENUNGGU_PEMERIKSAAN' ORDER BY tanggal_pesanan ASC, id ASC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC) : [];
$low_stock = $pdo->query('SELECT nama_barang, kode_barang, stok, satuan FROM barang WHERE stok <= 5 ORDER BY stok ASC, nama_barang ASC LIMIT 6')->fetchAll(PDO::FETCH_ASSOC);
$recent_transactions = [];
if (auth_user_can('riwayat')) {
    $recent_transactions = $pdo->query('SELECT t.tipe_transaksi, t.jumlah, t.tanggal_transaksi, b.nama_barang, b.kode_barang, b.satuan FROM transaksi t JOIN barang b ON b.kode_barang = t.kode_barang ORDER BY t.tanggal_transaksi DESC, t.id DESC LIMIT 6')->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css'); ?>">
</head>
<body class="bg-slate-50 text-slate-800 font-sans">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Stokify / Home</p>
                        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Ringkasan gudang</h1>
                    </div>
                </header>

                <?php if ($can_view_operator_orders || $can_view_checker_orders): ?>
                    <section class="mb-8 grid gap-6 <?= $can_view_operator_orders && $can_view_checker_orders ? 'xl:grid-cols-2' : ''; ?>" aria-label="Daftar pesanan">
                        <?php if ($can_view_operator_orders): ?>
                            <div>
                                <div class="mb-3 flex items-center justify-between gap-3">
                                    <div><h2 class="text-base font-semibold text-slate-900">Pesanan untuk dipenuhi</h2><p class="mt-0.5 text-xs text-slate-500">Pesanan pending dan sedang diproses</p></div>
                                    <a href="pesanan/operator_pesanan.php" class="text-xs font-semibold text-emerald-800 hover:underline">Buka daftar</a>
                                </div>
                                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                    <?php if ($operator_orders): ?>
                                        <ul class="divide-y divide-slate-100">
                                            <?php foreach ($operator_orders as $order): ?>
                                                <li><a href="pesanan/operator_pesanan.php?detail=<?= (int) $order['id']; ?>" class="flex items-center justify-between gap-4 px-4 py-3.5 hover:bg-slate-50">
                                                    <div class="min-w-0"><p class="truncate font-mono text-sm font-semibold text-slate-800"><?= $escape($order['kode_pesanan']); ?></p><p class="mt-1 truncate text-xs text-slate-500"><?= $escape($order['nama_pemesan']); ?> · <?= $escape(date('d M Y, H:i', strtotime($order['tanggal_pesanan']))); ?></p></div>
                                                    <span class="shrink-0 rounded-sm px-2 py-1 text-[11px] font-semibold <?= $order['status'] === 'PENDING' ? 'bg-amber-50 text-amber-800' : 'bg-sky-50 text-sky-800'; ?>"><?= $escape($order['status']); ?></span>
                                                </a></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php else: ?>
                                        <p class="px-4 py-8 text-sm text-slate-500">Tidak ada pesanan pending atau yang sedang diproses.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($can_view_checker_orders): ?>
                            <div>
                                <div class="mb-3 flex items-center justify-between gap-3">
                                    <div><h2 class="text-base font-semibold text-slate-900">Pesanan perlu dicek</h2><p class="mt-0.5 text-xs text-slate-500">Menunggu pemeriksaan Checker</p></div>
                                    <a href="pesanan/checker_pesanan.php" class="text-xs font-semibold text-violet-800 hover:underline">Buka antrean</a>
                                </div>
                                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                    <?php if ($checker_orders): ?>
                                        <ul class="divide-y divide-slate-100">
                                            <?php foreach ($checker_orders as $order): ?>
                                                <li><a href="pesanan/checker_pesanan.php?detail=<?= (int) $order['id']; ?>" class="flex items-center justify-between gap-4 px-4 py-3.5 hover:bg-slate-50">
                                                    <div class="min-w-0"><p class="truncate font-mono text-sm font-semibold text-slate-800"><?= $escape($order['kode_pesanan']); ?></p><p class="mt-1 truncate text-xs text-slate-500"><?= $escape($order['nama_pemesan']); ?> · <?= $escape(date('d M Y, H:i', strtotime($order['tanggal_pesanan']))); ?></p></div>
                                                    <span class="shrink-0 rounded-sm bg-violet-50 px-2 py-1 text-[11px] font-semibold text-violet-800">PERLU DICEK</span>
                                                </a></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php else: ?>
                                        <p class="px-4 py-8 text-sm text-slate-500">Tidak ada pesanan yang menunggu pemeriksaan.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <section class="mb-8 grid grid-cols-2 divide-x divide-y divide-slate-200 border-y border-slate-200 bg-white <?= $can_view_pending_orders ? 'sm:grid-cols-4' : 'sm:grid-cols-4'; ?> sm:divide-y-0" aria-label="Ringkasan inventaris">
                    <div class="px-4 py-4 sm:px-5">
                        <p class="text-xs font-medium text-slate-500">Jenis barang</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900"><?= number_format((int) $summary['total_barang']); ?></p>
                    </div>
                    <div class="px-4 py-4 sm:px-5">
                        <p class="text-xs font-medium text-slate-500">Total unit</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900"><?= number_format((int) $summary['total_stok']); ?></p>
                    </div>
                    <div class="px-4 py-4 sm:px-5">
                        <p class="text-xs font-medium text-slate-500">Kategori</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900"><?= number_format((int) $summary['total_kategori']); ?></p>
                    </div>
                    <div class="px-4 py-4 sm:px-5">
                        <p class="text-xs font-medium text-slate-500">Stok rendah <span class="text-slate-400">(≤ 5)</span></p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums <?= (int) $summary['stok_rendah'] > 0 ? 'text-amber-700' : 'text-slate-900'; ?>"><?= number_format((int) $summary['stok_rendah']); ?></p>
                    </div>
                </section>

                <div class="grid gap-8 <?= auth_user_can('riwayat') ? 'xl:grid-cols-[minmax(0,1fr)_minmax(20rem,0.8fr)]' : ''; ?>">
                    <section>
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-slate-900">Perlu dicek</h2>
                                <p class="mt-0.5 text-xs text-slate-500">Barang dengan stok 5 atau kurang</p>
                            </div>
                            <?php if (auth_user_can('master')): ?><a href="barang/master_barang.php" class="text-xs font-semibold text-emerald-800 hover:underline">Lihat semua</a><?php endif; ?>
                        </div>
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                            <?php if ($low_stock): ?>
                                <ul class="divide-y divide-slate-100">
                                    <?php foreach ($low_stock as $item): ?>
                                        <li class="flex items-center justify-between gap-4 px-4 py-3.5">
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-semibold text-slate-800"><?= $escape($item['nama_barang']); ?></p>
                                                <p class="mt-0.5 font-mono text-xs text-slate-500"><?= $escape($item['kode_barang']); ?></p>
                                            </div>
                                            <p class="shrink-0 text-sm font-semibold tabular-nums <?= (int) $item['stok'] === 0 ? 'text-red-700' : 'text-amber-700'; ?>">
                                                <?= number_format((int) $item['stok']); ?> <span class="text-xs font-normal text-slate-500"><?= $escape($item['satuan']); ?></span>
                                            </p>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p class="px-4 py-8 text-sm text-slate-500">Semua stok berada di atas batas minimum.</p>
                            <?php endif; ?>
                        </div>
                    </section>

                    <?php if (auth_user_can('riwayat')): ?>
                    <section>
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-slate-900">Transaksi terbaru</h2>
                                <p class="mt-0.5 text-xs text-slate-500">Pergerakan barang terakhir</p>
                            </div>
                            <a href="riwayat.php" class="text-xs font-semibold text-emerald-800 hover:underline">Buka riwayat</a>
                        </div>
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                            <?php if ($recent_transactions): ?>
                                <ul class="divide-y divide-slate-100">
                                    <?php foreach ($recent_transactions as $transaction): ?>
                                        <?php $is_incoming = $transaction['tipe_transaksi'] === 'MASUK'; ?>
                                        <li class="flex items-center gap-3 px-4 py-3.5">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold <?= $is_incoming ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'; ?>" aria-hidden="true"><?= $is_incoming ? '+' : '−'; ?></span>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-semibold text-slate-800"><?= $escape($transaction['nama_barang']); ?></p>
                                                <p class="mt-0.5 text-xs text-slate-500"><?= $is_incoming ? 'Masuk' : 'Keluar'; ?> · <?= $escape(date('d M Y, H:i', strtotime($transaction['tanggal_transaksi']))); ?></p>
                                            </div>
                                            <p class="shrink-0 text-sm font-semibold tabular-nums <?= $is_incoming ? 'text-emerald-700' : 'text-rose-700'; ?>"><?= $is_incoming ? '+' : '−'; ?><?= number_format((int) $transaction['jumlah']); ?> <span class="text-xs font-normal text-slate-500"><?= $escape($transaction['satuan']); ?></span></p>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p class="px-4 py-8 text-sm text-slate-500">Belum ada transaksi tercatat.</p>
                            <?php endif; ?>
                        </div>
                    </section>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>