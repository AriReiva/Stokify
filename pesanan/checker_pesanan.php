<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$errors = [];
$approvedId = filter_var($_GET['approved'] ?? null, FILTER_VALIDATE_INT);
$selectedId = filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT);
$returnedId = filter_var($_GET['pesanan'] ?? null, FILTER_VALIDATE_INT);
$reviewNote = trim((string) ($_POST['catatan_pemeriksaan'] ?? ''));
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'approve_order') {
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($orderId === false || $orderId === null || $orderId < 1) {
        $errors[] = 'Pesanan yang dipilih tidak valid.';
    } elseif (strlen($reviewNote) > 2000) {
        $errors[] = 'Catatan pemeriksaan maksimal 2.000 karakter.';
    } else {
        try {
            $pdo->beginTransaction();
            $lockOrder = $pdo->prepare('SELECT status, id_operator FROM pesanan WHERE id = ? FOR UPDATE');
            $lockOrder->execute([$orderId]);
            $orderToApprove = $lockOrder->fetch(PDO::FETCH_ASSOC);
            if (!$orderToApprove || $orderToApprove['status'] !== 'MENUNGGU_PEMERIKSAAN') {
                throw new DomainException('Pesanan tidak lagi menunggu pemeriksaan. Muat ulang antrean.');
            }
            if ($orderToApprove['id_operator'] === null) {
                throw new DomainException('Operator pesanan belum tercatat. Pesanan ini belum bisa disahkan.');
            }
            if ((int) $orderToApprove['id_operator'] === (int) $_SESSION['auth_user']['id']) {
                throw new DomainException('Checker harus berbeda dari Operator yang menyiapkan pesanan.');
            }

            $checkItems = $pdo->prepare("SELECT COUNT(*) FROM detail_pesanan WHERE id_pesanan = ? AND (status <> 'SELESAI' OR jumlah_diambil <> jumlah_diminta)");
            $checkItems->execute([$orderId]);
            if ((int) $checkItems->fetchColumn() > 0) {
                throw new DomainException('Masih ada detail pesanan yang belum terpenuhi.');
            }

            $approve = $pdo->prepare("UPDATE pesanan SET status = 'SELESAI', id_checker = ?, tanggal_diperiksa = CURRENT_TIMESTAMP, tanggal_selesai = CURRENT_TIMESTAMP, catatan_pemeriksaan = ? WHERE id = ? AND status = 'MENUNGGU_PEMERIKSAAN'");
            $approve->execute([
                (int) $_SESSION['auth_user']['id'],
                $reviewNote !== '' ? $reviewNote : null,
                $orderId,
            ]);
            if ($approve->rowCount() !== 1) {
                throw new DomainException('Pesanan berubah saat diperiksa. Coba muat ulang.');
            }
            $pdo->commit();
            header('Location: checker_pesanan.php?approved=' . $orderId);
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
            $errors[] = 'Pemeriksaan belum dapat disimpan. Coba kembali.';
        }
    }
}

$selectedOrder = null;
$selectedItems = [];
if ($selectedId !== false && $selectedId !== null && $selectedId > 0) {
    $findOrder = $pdo->prepare('SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.status, p.catatan, p.tanggal_pesanan, p.id_operator, op.nama AS nama_operator, u.nama AS nama_admin FROM pesanan p INNER JOIN `user` u ON u.id = p.id_admin LEFT JOIN `user` op ON op.id = p.id_operator WHERE p.id = ?');
    $findOrder->execute([$selectedId]);
    $selectedOrder = $findOrder->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($selectedOrder) {
        $findItems = $pdo->prepare('SELECT d.kode_barang, b.nama_barang, b.satuan, b.stok, d.jumlah_diminta, d.jumlah_diambil, d.status FROM detail_pesanan d INNER JOIN barang b ON b.kode_barang = d.kode_barang WHERE d.id_pesanan = ? ORDER BY b.nama_barang ASC');
        $findItems->execute([$selectedId]);
        $selectedItems = $findItems->fetchAll(PDO::FETCH_ASSOC);
    }
}

$waitingOrders = $pdo->query("SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.catatan, p.tanggal_pesanan, p.id_operator, op.nama AS nama_operator, COALESCE(d.jumlah_jenis, 0) AS jumlah_jenis, COALESCE(d.jumlah_diminta, 0) AS jumlah_diminta FROM pesanan p LEFT JOIN `user` op ON op.id = p.id_operator LEFT JOIN (SELECT id_pesanan, COUNT(*) AS jumlah_jenis, SUM(jumlah_diminta) AS jumlah_diminta FROM detail_pesanan GROUP BY id_pesanan) d ON d.id_pesanan = p.id WHERE p.status = 'MENUNGGU_PEMERIKSAAN' ORDER BY p.tanggal_pesanan ASC, p.id ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$completedOrders = $pdo->query("SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.tanggal_selesai FROM pesanan p WHERE p.status = 'SELESAI' ORDER BY p.tanggal_selesai DESC, p.id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemeriksaan Pesanan - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>">
</head>
<body class="bg-slate-50 font-sans text-slate-800">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-6"><p class="mb-1 text-xs font-semibold uppercase text-violet-700">Workspace / Checker</p><h1 class="text-2xl font-bold tracking-tight text-slate-900">Pemeriksaan pesanan</h1><p class="mt-1 text-sm text-slate-500">Periksa hasil ambil Operator sebelum pesanan dinyatakan selesai.</p></header>
                <?php if ($approvedId !== false && $approvedId !== null && $approvedId > 0): ?><div class="mb-5 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">Pesanan berhasil diperiksa dan diselesaikan.</div><?php endif; ?>
                <?php if ($returnedId !== false && $returnedId !== null && $returnedId > 0): ?><div class="mb-5 border-l-4 border-sky-600 bg-sky-50 px-4 py-3 text-sm text-sky-900" role="status">Retur <?= $escape($_GET['kode_retur'] ?? ''); ?> berhasil dicatat dan stok diperbarui.</div><?php endif; ?>
                <?php if ($errors): ?><div class="mb-5 border-l-4 border-rose-600 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert"><?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?></div><?php endif; ?>

                <?php if ($selectedOrder): ?>
                    <div class="mb-5 flex items-center justify-between gap-3"><h2 class="text-base font-semibold text-slate-900">Periksa #<?= (int) $selectedOrder['id']; ?> · <?= $escape($selectedOrder['kode_pesanan']); ?></h2><a href="checker_pesanan.php" class="text-sm font-semibold text-violet-800 underline underline-offset-4">Kembali ke antrean</a></div>
                    <?php if ($selectedOrder['status'] !== 'MENUNGGU_PEMERIKSAAN'): ?><div class="mb-5 border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">Pesanan ini tidak lagi menunggu pemeriksaan.</div><?php endif; ?>
                    <section class="mb-5 border-y border-slate-200 bg-white" aria-label="Informasi pesanan">
                        <dl class="grid gap-4 px-4 py-4 sm:grid-cols-2 lg:grid-cols-4 sm:px-5"><div><dt class="text-xs text-slate-500">Pemesan</dt><dd class="mt-1 text-sm font-semibold text-slate-800"><?= $escape($selectedOrder['nama_pemesan']); ?></dd></div><div><dt class="text-xs text-slate-500">Operator</dt><dd class="mt-1 text-sm font-semibold text-slate-800"><?= $escape($selectedOrder['nama_operator'] ?: 'Belum tercatat'); ?></dd></div><div><dt class="text-xs text-slate-500">Tanggal pesanan</dt><dd class="mt-1 text-sm text-slate-800"><?= $escape(date('d M Y, H:i', strtotime($selectedOrder['tanggal_pesanan']))); ?></dd></div><div><dt class="text-xs text-slate-500">Catatan Admin</dt><dd class="mt-1 text-sm text-slate-800"><?= $selectedOrder['catatan'] ? $escape($selectedOrder['catatan']) : '—'; ?></dd></div></dl>
                    </section>
                    <section class="mb-6 overflow-hidden border-y border-slate-200 bg-white" aria-labelledby="check-items-heading">
                        <div class="border-b border-slate-200 px-4 py-3 sm:px-5"><h2 id="check-items-heading" class="text-sm font-semibold text-slate-800">Rincian untuk dicocokkan</h2></div>
                        <div class="overflow-x-auto"><table class="w-full min-w-[760px] border-collapse text-left"><thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Diminta</th><th class="px-4 py-3">Diambil Operator</th><th class="px-4 py-3">Sisa Stok</th><th class="px-4 py-3">Status</th></tr></thead><tbody class="divide-y divide-slate-100 text-sm">
                            <?php foreach ($selectedItems as $item): ?><tr><td class="px-4 py-3.5 font-semibold text-slate-900"><?= $escape($item['nama_barang']); ?></td><td class="px-4 py-3.5 font-mono text-xs text-slate-500"><?= $escape($item['kode_barang']); ?></td><td class="px-4 py-3.5 tabular-nums"><?= number_format((int) $item['jumlah_diminta']); ?> <?= $escape($item['satuan']); ?></td><td class="px-4 py-3.5 tabular-nums font-semibold"><?= number_format((int) $item['jumlah_diambil']); ?> <?= $escape($item['satuan']); ?></td><td class="px-4 py-3.5 tabular-nums"><?= number_format((int) $item['stok']); ?> <?= $escape($item['satuan']); ?></td><td class="px-4 py-3.5 text-xs font-semibold <?= $item['status'] === 'SELESAI' ? 'text-emerald-700' : 'text-rose-700'; ?>"><?= $escape($item['status']); ?></td></tr><?php endforeach; ?>
                        </tbody></table></div>
                    </section>
                    <?php if ($selectedOrder['status'] === 'MENUNGGU_PEMERIKSAAN'): ?>
                        <form method="POST" class="border-y border-slate-200 bg-white px-4 py-4 sm:px-5" onsubmit="return confirm('Saya sudah mencocokkan barang fisik dengan pesanan ini. Sahkan pesanan?');">
                            <input type="hidden" name="action" value="approve_order"><input type="hidden" name="order_id" value="<?= (int) $selectedOrder['id']; ?>"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                            <label for="review-note" class="mb-1.5 block text-sm font-medium text-slate-700">Catatan pemeriksaan <span class="font-normal text-slate-400">(opsional)</span></label>
                            <textarea id="review-note" name="catatan_pemeriksaan" rows="2" maxlength="2000" class="w-full resize-y rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-violet-700 focus:ring-2 focus:ring-violet-100" placeholder="Catatan hasil pengecekan"></textarea>
                            <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><p class="text-xs text-slate-500">Pengesahan ditolak jika Anda adalah Operator yang mengerjakan pesanan.</p><button type="submit" class="rounded-md bg-violet-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-violet-800">Sahkan dan selesaikan</button></div>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <section class="mb-8" aria-labelledby="queue-heading"><div class="mb-3 flex items-end justify-between"><div><h2 id="queue-heading" class="text-base font-semibold text-slate-900">Menunggu pemeriksaan</h2><p class="mt-1 text-xs text-slate-500">Maksimal 100 pesanan terlama yang belum disahkan.</p></div><span class="text-xs font-semibold text-violet-800"><?= number_format(count($waitingOrders)); ?> antrean</span></div>
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            <?php foreach ($waitingOrders as $waiting): ?><a href="checker_pesanan.php?detail=<?= (int) $waiting['id']; ?>" class="block rounded-lg border border-slate-200 bg-white p-4 transition hover:border-violet-500 hover:bg-violet-50/30 focus:outline-none focus:ring-2 focus:ring-violet-600"><div class="flex items-start justify-between gap-3"><div><p class="text-[11px] font-semibold uppercase text-slate-500">Pesanan #<?= (int) $waiting['id']; ?></p><h3 class="mt-1 font-mono text-sm font-bold text-slate-900"><?= $escape($waiting['kode_pesanan']); ?></h3></div><span class="rounded-sm bg-violet-50 px-2 py-1 text-[11px] font-semibold text-violet-800">PERLU DICEK</span></div><p class="mt-4 text-sm font-semibold text-slate-800"><?= $escape($waiting['nama_pemesan']); ?></p><p class="mt-1 text-xs text-slate-500">Operator: <?= $escape($waiting['nama_operator'] ?: 'Belum tercatat'); ?></p><p class="mt-1 text-xs text-slate-500"><?= number_format((int) $waiting['jumlah_jenis']); ?> jenis · <?= number_format((int) $waiting['jumlah_diminta']); ?> unit · <?= $escape(date('d M Y, H:i', strtotime($waiting['tanggal_pesanan']))); ?></p></a><?php endforeach; ?>
                            <?php if (!$waitingOrders): ?><p class="col-span-full border-y border-slate-200 bg-white px-5 py-10 text-center text-sm text-slate-500">Tidak ada pesanan yang menunggu pemeriksaan.</p><?php endif; ?>
                        </div>
                    </section>
                    <section aria-labelledby="completed-heading"><div class="mb-3"><h2 id="completed-heading" class="text-base font-semibold text-slate-900">Pesanan selesai · retur</h2><p class="mt-1 text-xs text-slate-500">Retur hanya dicatat setelah Checker menyelesaikan pemeriksaan pesanan.</p></div><div class="divide-y divide-slate-100 border-y border-slate-200 bg-white">
                        <?php foreach ($completedOrders as $completed): ?><div class="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5"><div><p class="font-mono text-xs font-semibold text-slate-800"><?= $escape($completed['kode_pesanan']); ?></p><p class="mt-1 text-xs text-slate-500"><?= $escape($completed['nama_pemesan']); ?> · selesai <?= $completed['tanggal_selesai'] ? $escape(date('d M Y, H:i', strtotime($completed['tanggal_selesai']))) : '—'; ?></p></div><a href="retur_pesanan.php?pesanan=<?= (int) $completed['id']; ?>" class="w-fit rounded-md border border-sky-300 px-3 py-1.5 text-xs font-semibold text-sky-800 hover:bg-sky-50">Catat retur</a></div><?php endforeach; ?>
                        <?php if (!$completedOrders): ?><p class="px-5 py-8 text-sm text-slate-500">Belum ada pesanan selesai.</p><?php endif; ?>
                    </div></section>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
