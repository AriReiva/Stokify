<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$statuses = ['PENDING', 'DIPROSES', 'SELESAI', 'DIBATALKAN'];
$statusStyles = [
    'PENDING' => 'bg-amber-50 text-amber-800',
    'DIPROSES' => 'bg-sky-50 text-sky-800',
    'SELESAI' => 'bg-emerald-50 text-emerald-800',
    'DIBATALKAN' => 'bg-rose-50 text-rose-800',
];
$itemStatusStyles = [
    'BELUM' => 'bg-amber-50 text-amber-800',
    'SELESAI' => 'bg-emerald-50 text-emerald-800',
    'DIBATALKAN' => 'bg-rose-50 text-rose-800',
];
$errors = [];
$cancelled = ($_GET['cancelled'] ?? '') === '1';
$returnedId = filter_var($_GET['pesanan'] ?? null, FILTER_VALIDATE_INT);
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_order') {
    $cancelId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($cancelId === false || $cancelId === null || $cancelId < 1) {
        $errors[] = 'Pesanan yang dipilih tidak valid.';
    } else {
        try {
            $pdo->beginTransaction();
            $lockOrder = $pdo->prepare('SELECT status FROM pesanan WHERE id = ? FOR UPDATE');
            $lockOrder->execute([$cancelId]);
            $cancelOrder = $lockOrder->fetch(PDO::FETCH_ASSOC);
            if (!$cancelOrder) {
                throw new DomainException('Pesanan tidak ditemukan.');
            }
            if ($cancelOrder['status'] !== 'PENDING') {
                throw new DomainException('Pesanan hanya bisa dibatalkan saat masih berstatus PENDING.');
            }
            $updateOrder = $pdo->prepare("UPDATE pesanan SET status = 'DIBATALKAN' WHERE id = ? AND status = 'PENDING'");
            $updateOrder->execute([$cancelId]);
            if ($updateOrder->rowCount() !== 1) {
                throw new DomainException('Pesanan sudah berubah dan tidak dapat dibatalkan.');
            }
            $cancelItems = $pdo->prepare("UPDATE detail_pesanan SET status = 'DIBATALKAN' WHERE id_pesanan = ? AND status = 'BELUM'");
            $cancelItems->execute([$cancelId]);
            $pdo->commit();
            header('Location: operator_pesanan.php?cancelled=1');
            exit;
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Pesanan belum dapat dibatalkan. Coba kembali.';
        }
    }
}

$selectedId = filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT);
$selectedOrder = null;
$orderItems = [];
if ($selectedId !== false && $selectedId !== null && $selectedId > 0) {
    $findOrder = $pdo->prepare('SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.status, p.catatan, p.tanggal_pesanan, p.tanggal_selesai, p.id_operator, u.nama AS nama_admin, op.nama AS nama_operator FROM pesanan p INNER JOIN `user` u ON u.id = p.id_admin LEFT JOIN `user` op ON op.id = p.id_operator WHERE p.id = ?');
    $findOrder->execute([$selectedId]);
    $selectedOrder = $findOrder->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($selectedOrder) {
        $findItems = $pdo->prepare('SELECT d.id AS detail_id, d.kode_barang, b.nama_barang, b.satuan, b.stok, d.jumlah_diminta, d.jumlah_diambil, d.status FROM detail_pesanan d INNER JOIN barang b ON b.kode_barang = d.kode_barang WHERE d.id_pesanan = ? ORDER BY b.nama_barang ASC');
        $findItems->execute([$selectedId]);
        $orderItems = $findItems->fetchAll(PDO::FETCH_ASSOC);
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$orderSql = 'SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.status, p.catatan, p.tanggal_pesanan, COALESCE(d.jumlah_jenis, 0) AS jumlah_jenis, COALESCE(d.jumlah_diminta, 0) AS jumlah_diminta, COALESCE(d.jumlah_diambil, 0) AS jumlah_diambil FROM pesanan p LEFT JOIN (SELECT id_pesanan, COUNT(*) AS jumlah_jenis, SUM(jumlah_diminta) AS jumlah_diminta, SUM(jumlah_diambil) AS jumlah_diambil FROM detail_pesanan GROUP BY id_pesanan) d ON d.id_pesanan = p.id WHERE 1 = 1';
$orderParams = [];
if ($search !== '') {
    $orderSql .= ' AND (p.kode_pesanan LIKE ? OR p.nama_pemesan LIKE ?)';
    $orderParams[] = '%' . $search . '%';
    $orderParams[] = '%' . $search . '%';
}
if (in_array($statusFilter, $statuses, true)) {
    $orderSql .= ' AND p.status = ?';
    $orderParams[] = $statusFilter;
}
$orderSql .= ' ORDER BY CASE p.status WHEN \'PENDING\' THEN 0 WHEN \'DIPROSES\' THEN 1 ELSE 2 END, p.tanggal_pesanan DESC, p.id DESC LIMIT 100';
$orderQuery = $pdo->prepare($orderSql);
$orderQuery->execute($orderParams);
$orders = $orderQuery->fetchAll(PDO::FETCH_ASSOC);

$processed = ($_GET['processed'] ?? '') === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Operator - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>">
</head>
<body class="bg-slate-50 font-sans text-slate-800">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div><p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Operasional Gudang</p><h1 class="text-2xl font-bold tracking-tight text-slate-900">Pesanan untuk dipenuhi</h1><p class="mt-1 text-sm text-slate-500">Pilih pesanan, periksa detail barang, lalu proses barang keluar dengan scan.</p></div>
                    <?php if ($selectedOrder): ?><a href="operator_pesanan.php" class="text-sm font-semibold text-emerald-800 underline decoration-emerald-300 underline-offset-4">Kembali ke daftar pesanan</a><?php endif; ?>
                </header>

                <?php if ($processed): ?><div class="mb-5 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">Barang keluar berhasil dicatat.</div><?php endif; ?>
                <?php if ($returnedId !== false && $returnedId !== null && $returnedId > 0): ?><div class="mb-5 border-l-4 border-sky-600 bg-sky-50 px-4 py-3 text-sm text-sky-900" role="status">Retur <?= $escape($_GET['kode_retur'] ?? ''); ?> berhasil dicatat dan stok diperbarui.</div><?php endif; ?>
                <?php if ($cancelled): ?><div class="mb-5 border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">Pesanan berhasil dibatalkan.</div><?php endif; ?>
                <?php if ($errors): ?><div class="mb-5 border-l-4 border-rose-600 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert"><?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?></div><?php endif; ?>

                <?php if (isset($_GET['detail']) && !$selectedOrder): ?>
                    <div class="border-l-4 border-rose-600 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">Pesanan tidak ditemukan.</div>
                <?php elseif ($selectedOrder): ?>
                    <section class="mb-6 border-y border-slate-200 bg-white" aria-labelledby="order-heading">
                        <div class="flex flex-col gap-4 border-b border-slate-200 px-4 py-5 sm:flex-row sm:items-start sm:justify-between sm:px-6">
                            <div><p class="text-xs font-semibold uppercase text-emerald-700">ID Pesanan #<?= (int) $selectedOrder['id']; ?></p><h2 id="order-heading" class="mt-1 font-mono text-lg font-bold text-slate-900"><?= $escape($selectedOrder['kode_pesanan']); ?></h2><p class="mt-1 text-sm text-slate-500">Pemesan: <span class="font-semibold text-slate-800"><?= $escape($selectedOrder['nama_pemesan']); ?></span></p></div>
                            <span class="inline-flex w-fit rounded-sm px-2.5 py-1.5 text-xs font-semibold <?= $statusStyles[$selectedOrder['status']] ?? 'bg-slate-100 text-slate-700'; ?>"><?= $escape($selectedOrder['status']); ?></span>
                        </div>
                        <dl class="grid gap-x-6 gap-y-4 px-4 py-4 sm:grid-cols-2 sm:px-6 lg:grid-cols-4">
                            <div><dt class="text-xs font-medium text-slate-500">Tanggal dibuat</dt><dd class="mt-1 text-sm text-slate-800"><?= $escape(date('d M Y, H:i', strtotime($selectedOrder['tanggal_pesanan']))); ?></dd></div>
                            <div><dt class="text-xs font-medium text-slate-500">Dibuat oleh</dt><dd class="mt-1 text-sm text-slate-800"><?= $escape($selectedOrder['nama_admin']); ?></dd></div>
                            <div><dt class="text-xs font-medium text-slate-500">Operator</dt><dd class="mt-1 text-sm text-slate-800"><?= $escape($selectedOrder['nama_operator'] ?: 'Belum ditugaskan'); ?></dd></div>
                            <div class="sm:col-span-2"><dt class="text-xs font-medium text-slate-500">Keterangan pesanan</dt><dd class="mt-1 text-sm text-slate-800"><?= $selectedOrder['catatan'] !== null && $selectedOrder['catatan'] !== '' ? nl2br($escape($selectedOrder['catatan'])) : 'Tidak ada catatan'; ?></dd></div>
                        </dl>
                    </section>

                    <section aria-labelledby="items-heading">
                        <div class="mb-3 flex items-end justify-between gap-3"><div><h2 id="items-heading" class="text-base font-semibold text-slate-900">Detail barang</h2><p class="mt-1 text-xs text-slate-500">Tiap item diproses lewat Barang Keluar agar stok dan progres pesanan tercatat.</p></div><span class="text-xs tabular-nums text-slate-500"><?= number_format(count($orderItems)); ?> jenis</span></div>
                        <div class="divide-y divide-slate-200 border-y border-slate-200 bg-white">
                            <?php foreach ($orderItems as $item): ?>
                                <?php $remaining = max(0, (int) $item['jumlah_diminta'] - (int) $item['jumlah_diambil']); ?>
                                <article class="flex flex-col gap-4 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                    <div class="min-w-0">
                                        <h3 class="font-semibold text-slate-900"><?= $escape($item['nama_barang']); ?></h3>
                                        <p class="mt-1 font-mono text-xs text-slate-500">Kode barang: <?= $escape($item['kode_barang']); ?></p>
                                        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs text-slate-600">
                                            <span>Diminta: <strong class="text-slate-900"><?= number_format((int) $item['jumlah_diminta']); ?> <?= $escape($item['satuan']); ?></strong></span>
                                            <span>Sudah keluar: <strong class="text-slate-900"><?= number_format((int) $item['jumlah_diambil']); ?> <?= $escape($item['satuan']); ?></strong></span>
                                            <span>Sisa: <strong class="<?= $remaining > 0 ? 'text-amber-700' : 'text-emerald-700'; ?>"><?= number_format($remaining); ?> <?= $escape($item['satuan']); ?></strong></span>
                                            <span>Stok saat ini: <strong class="text-slate-900"><?= number_format((int) $item['stok']); ?> <?= $escape($item['satuan']); ?></strong></span>
                                            <span>Status item: <strong class="inline-flex rounded-sm px-2 py-0.5 text-[11px] <?= $itemStatusStyles[$item['status']] ?? 'bg-slate-100 text-slate-700'; ?>"><?= $escape($item['status']); ?></strong></span>
                                        </div>
                                    </div>
                                    <?php if ($remaining > 0 && !in_array($selectedOrder['status'], ['SELESAI', 'DIBATALKAN'], true)): ?>
                                        <a href="../transaksi/keluar.php?pesanan=<?= (int) $selectedOrder['id']; ?>&amp;detail=<?= (int) $item['detail_id']; ?>" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-md bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800" aria-label="Proses barang keluar <?= $escape($item['nama_barang']); ?>">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                                            Proses barang keluar
                                        </a>
                                    <?php else: ?>
                                        <span class="shrink-0 text-sm font-semibold <?= $remaining === 0 ? 'text-emerald-700' : 'text-slate-500'; ?>"><?= $remaining === 0 ? 'Sudah terpenuhi' : 'Pesanan ditutup'; ?></span>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                            <?php if (!$orderItems): ?><p class="px-5 py-12 text-center text-sm text-slate-500">Pesanan ini belum memiliki detail barang.</p><?php endif; ?>
                        </div>
                    </section>

                    <?php if ($selectedOrder['status'] === 'SELESAI'): ?>
                        <div class="mt-5 flex flex-col gap-3 border-y border-emerald-200 bg-emerald-50 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-sm text-emerald-900">Semua barang pada pesanan ini telah terpenuhi dan pesanan selesai.</p>
                            <a href="retur_pesanan.php?pesanan=<?= (int) $selectedOrder['id']; ?>" class="inline-flex w-fit shrink-0 items-center justify-center rounded-md border border-sky-700 bg-white px-4 py-2 text-xs font-semibold text-sky-800 transition hover:bg-sky-50">Catat retur</a>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <section class="mb-5 border-y border-slate-200 bg-white px-4 py-4 sm:px-5">
                        <form method="GET" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto] sm:items-end">
                            <div><label for="search" class="mb-1 block text-xs font-medium text-slate-600">Cari pesanan</label><input id="search" name="search" type="search" value="<?= $escape($search); ?>" placeholder="Kode pesanan atau pemesan" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"></div>
                            <div><label for="status" class="mb-1 block text-xs font-medium text-slate-600">Status</label><select id="status" name="status" class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm"><option value="">Semua status</option><?php foreach ($statuses as $status): ?><option value="<?= $escape($status); ?>" <?= $statusFilter === $status ? 'selected' : ''; ?>><?= $escape($status); ?></option><?php endforeach; ?></select></div>
                            <button type="submit" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Filter</button>
                        </form>
                    </section>
                    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="Daftar pesanan">
                        <?php foreach ($orders as $order): ?>
                            <?php $progress = (int) $order['jumlah_diminta'] > 0 ? min(100, (int) round((int) $order['jumlah_diambil'] / (int) $order['jumlah_diminta'] * 100)) : 0; ?>
                            <article class="overflow-hidden rounded-lg border border-slate-200 bg-white transition hover:border-emerald-400 hover:shadow-sm">
                                <div class="h-1 <?= $order['status'] === 'PENDING' ? 'bg-amber-400' : ($order['status'] === 'DIPROSES' ? 'bg-sky-500' : ($order['status'] === 'SELESAI' ? 'bg-emerald-600' : 'bg-rose-400')); ?>"></div>
                                <div class="p-4 sm:p-5">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0"><p class="text-[11px] font-semibold uppercase text-slate-500">ID Pesanan #<?= (int) $order['id']; ?></p><h2 class="mt-1 truncate font-mono text-sm font-bold text-slate-900"><?= $escape($order['kode_pesanan']); ?></h2></div>
                                        <span class="inline-flex shrink-0 rounded-sm px-2 py-1 text-[11px] font-semibold <?= $statusStyles[$order['status']] ?? 'bg-slate-100 text-slate-700'; ?>"><?= $escape($order['status']); ?></span>
                                    </div>
                                    <p class="mt-4 text-sm font-semibold text-slate-800"><?= $escape($order['nama_pemesan']); ?></p>
                                    <p class="mt-1 text-xs text-slate-500">Dibuat <?= $escape(date('d M Y, H:i', strtotime($order['tanggal_pesanan']))); ?></p>
                                    <?php if (!empty($order['catatan'])): ?><p class="mt-3 line-clamp-2 border-l-2 border-slate-200 pl-3 text-xs leading-5 text-slate-600"><?= $escape($order['catatan']); ?></p><?php endif; ?>
                                    <div class="mt-5">
                                        <div class="mb-1.5 flex items-center justify-between gap-2 text-xs"><span class="text-slate-500">Pemenuhan barang</span><span class="font-semibold tabular-nums text-slate-700"><?= number_format((int) $order['jumlah_diambil']); ?> / <?= number_format((int) $order['jumlah_diminta']); ?> unit</span></div>
                                        <div class="h-1.5 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label="Progres pemenuhan pesanan" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $progress; ?>"><div class="h-full rounded-full bg-emerald-600 transition-all" style="width: <?= $progress; ?>%"></div></div>
                                        <p class="mt-2 text-[11px] text-slate-500"><?= number_format((int) $order['jumlah_jenis']); ?> jenis barang</p>
                                    </div>
                                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                        <a href="operator_pesanan.php?detail=<?= (int) $order['id']; ?>" class="inline-flex items-center gap-1.5 text-sm font-semibold text-emerald-800 hover:text-emerald-950">
                                            Lihat detail
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                                        </a>
                                        <?php if ($order['status'] === 'PENDING'): ?>
                                            <form method="POST" onsubmit="return confirm('Batalkan pesanan <?= $escape($order['kode_pesanan']); ?>?');">
                                                <input type="hidden" name="action" value="cancel_order">
                                                <input type="hidden" name="order_id" value="<?= (int) $order['id']; ?>">
                                                <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                                                <button type="submit" class="rounded-md border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:border-rose-400 hover:bg-rose-50">Batalkan</button>
                                            </form>
                                        <?php elseif ($order['status'] === 'SELESAI'): ?>
                                            <a href="retur_pesanan.php?pesanan=<?= (int) $order['id']; ?>" class="rounded-md border border-sky-300 px-3 py-1.5 text-xs font-semibold text-sky-800 transition hover:bg-sky-50">Catat retur</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <?php if (!$orders): ?><p class="col-span-full border-y border-slate-200 bg-white px-5 py-12 text-center text-sm text-slate-500">Belum ada pesanan untuk ditampilkan.</p><?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>