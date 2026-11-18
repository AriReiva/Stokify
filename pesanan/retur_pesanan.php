<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$errors = [];
$reason = trim((string) ($_POST['alasan'] ?? ''));
$submittedQuantities = is_array($_POST['jumlah_retur'] ?? null) ? $_POST['jumlah_retur'] : [];
$returned = ($_GET['returned'] ?? '') === '1';
$returnCode = (string) ($_GET['kode_retur'] ?? '');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$orderId = filter_var($_POST['id_pesanan'] ?? $_GET['pesanan'] ?? null, FILTER_VALIDATE_INT);
if ($orderId === false || $orderId === null || $orderId < 1) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}

$findOrder = $pdo->prepare('SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.status, p.catatan, p.tanggal_pesanan, p.tanggal_selesai, u.nama AS nama_admin FROM pesanan p INNER JOIN `user` u ON u.id = p.id_admin WHERE p.id = ?');
$findOrder->execute([$orderId]);
$order = $findOrder->fetch(PDO::FETCH_ASSOC);
if (!$order) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_return') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($reason === '' || strlen($reason) > 2000) {
        $errors[] = 'Alasan retur wajib diisi dan maksimal 2.000 karakter.';
    }

    $requested = [];
    foreach ($submittedQuantities as $rawDetailId => $rawQuantity) {
        $detailId = filter_var($rawDetailId, FILTER_VALIDATE_INT);
        $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
        if ($detailId === false || $detailId === null || $detailId < 1 || $quantity === false || $quantity < 0 || $quantity > 2147483647) {
            $errors[] = 'Jumlah retur atau detail barang tidak valid.';
            break;
        }
        if ($quantity > 0) {
            $requested[$detailId] = $quantity;
        }
    }
    if (!$requested) {
        $errors[] = 'Masukkan jumlah pada minimal satu barang yang diretur.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $lockOrder = $pdo->prepare('SELECT status, kode_pesanan FROM pesanan WHERE id = ? FOR UPDATE');
            $lockOrder->execute([$orderId]);
            $lockedOrder = $lockOrder->fetch(PDO::FETCH_ASSOC);
            if (!$lockedOrder || $lockedOrder['status'] !== 'SELESAI') {
                throw new DomainException('Retur hanya dapat dibuat untuk pesanan berstatus SELESAI.');
            }

            $lockDetails = $pdo->prepare('SELECT d.id, d.kode_barang, d.jumlah_diambil, d.status, b.nama_barang FROM detail_pesanan d INNER JOIN barang b ON b.kode_barang = d.kode_barang WHERE d.id_pesanan = ? FOR UPDATE');
            $lockDetails->execute([$orderId]);
            $detailsById = [];
            foreach ($lockDetails->fetchAll(PDO::FETCH_ASSOC) as $detail) {
                $detailsById[(int) $detail['id']] = $detail;
            }

            $returnLines = [];
            $findIssues = $pdo->prepare("SELECT COALESCE(SUM(jumlah), 0) AS jumlah_keluar, COALESCE(SUM(subtotal), 0) AS nilai_keluar FROM transaksi WHERE id_detail_pesanan = ? AND tipe_transaksi = 'KELUAR'");
            $findReturned = $pdo->prepare('SELECT COALESCE(SUM(dr.jumlah), 0) FROM detail_retur_pesanan dr INNER JOIN retur_pesanan r ON r.id = dr.id_retur WHERE dr.id_detail_pesanan = ? AND r.id_pesanan = ?');
            foreach ($requested as $detailId => $quantity) {
                if (!isset($detailsById[$detailId]) || $detailsById[$detailId]['status'] !== 'SELESAI') {
                    throw new DomainException('Barang yang dipilih bukan detail selesai pada pesanan ini.');
                }
                $detail = $detailsById[$detailId];
                $findIssues->execute([$detailId]);
                $issue = $findIssues->fetch(PDO::FETCH_ASSOC);
                $findReturned->execute([$detailId, $orderId]);
                $returnedQuantity = (int) $findReturned->fetchColumn();
                $issuedQuantity = min((int) $detail['jumlah_diambil'], (int) $issue['jumlah_keluar']);
                $availableQuantity = max(0, $issuedQuantity - $returnedQuantity);
                if ($quantity > $availableQuantity) {
                    throw new DomainException($detail['nama_barang'] . ': retur maksimal ' . number_format($availableQuantity) . ' unit.');
                }
                if ($issuedQuantity < 1) {
                    throw new DomainException($detail['nama_barang'] . ': transaksi barang keluar tidak ditemukan untuk detail pesanan ini.');
                }
                $returnLines[] = [
                    'detail_id' => $detailId,
                    'kode_barang' => $detail['kode_barang'],
                    'nama_barang' => $detail['nama_barang'],
                    'jumlah' => $quantity,
                    'harga_satuan' => number_format((float) $issue['nilai_keluar'] / (int) $issue['jumlah_keluar'], 2, '.', ''),
                ];
            }

            $returnCode = 'RET-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $createReturn = $pdo->prepare('INSERT INTO retur_pesanan (kode_retur, id_pesanan, id_operator, alasan) VALUES (?, ?, ?, ?)');
            $createReturn->execute([$returnCode, $orderId, (int) $_SESSION['auth_user']['id'], $reason]);
            $returnId = (int) $pdo->lastInsertId();
            $createReturnDetail = $pdo->prepare('INSERT INTO detail_retur_pesanan (id_retur, id_detail_pesanan, jumlah) VALUES (?, ?, ?)');
            $lockProduct = $pdo->prepare('SELECT stok FROM barang WHERE kode_barang = ? FOR UPDATE');
            $increaseStock = $pdo->prepare('UPDATE barang SET stok = ? WHERE kode_barang = ?');
            $createTransaction = $pdo->prepare('INSERT INTO transaksi (kode_barang, tipe_transaksi, jumlah, harga_satuan, subtotal, keterangan, id_pesanan, id_detail_pesanan, id_detail_retur) VALUES (?, \'RETURN\', ?, ?, ROUND(CAST(? AS DECIMAL(15, 2)) * ?, 2), ?, ?, ?, ?)');

            foreach ($returnLines as $line) {
                $lockProduct->execute([$line['kode_barang']]);
                $stock = $lockProduct->fetchColumn();
                if ($stock === false || (int) $stock > 2147483647 - $line['jumlah']) {
                    throw new DomainException($line['nama_barang'] . ': stok melewati batas penyimpanan.');
                }
                $increaseStock->execute([(int) $stock + $line['jumlah'], $line['kode_barang']]);
                $createReturnDetail->execute([$returnId, $line['detail_id'], $line['jumlah']]);
                $returnDetailId = (int) $pdo->lastInsertId();
                $createTransaction->execute([
                    $line['kode_barang'],
                    $line['jumlah'],
                    $line['harga_satuan'],
                    $line['harga_satuan'],
                    $line['jumlah'],
                    'Retur ' . $returnCode . ': ' . $reason,
                    $orderId,
                    $line['detail_id'],
                    $returnDetailId,
                ]);
            }

            $pdo->commit();
            header('Location: operator_pesanan.php?returned=1&pesanan=' . $orderId . '&kode_retur=' . rawurlencode($returnCode));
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
            $errors[] = 'Retur belum dapat disimpan. Periksa stok dan data transaksi.';
        }
    }
}

$itemQuery = $pdo->prepare("SELECT d.id, d.kode_barang, b.nama_barang, b.satuan, d.jumlah_diambil, d.status, COALESCE(outgoing.jumlah_keluar, 0) AS jumlah_keluar, COALESCE(outgoing.nilai_keluar, 0) AS nilai_keluar, COALESCE(returned.jumlah_retur, 0) AS jumlah_retur FROM detail_pesanan d INNER JOIN barang b ON b.kode_barang = d.kode_barang LEFT JOIN (SELECT id_detail_pesanan, SUM(jumlah) AS jumlah_keluar, SUM(subtotal) AS nilai_keluar FROM transaksi WHERE tipe_transaksi = 'KELUAR' AND id_detail_pesanan IS NOT NULL GROUP BY id_detail_pesanan) outgoing ON outgoing.id_detail_pesanan = d.id LEFT JOIN (SELECT id_detail_pesanan, SUM(jumlah) AS jumlah_retur FROM detail_retur_pesanan GROUP BY id_detail_pesanan) returned ON returned.id_detail_pesanan = d.id WHERE d.id_pesanan = ? ORDER BY b.nama_barang ASC");
$itemQuery->execute([$orderId]);
$returnItems = $itemQuery->fetchAll(PDO::FETCH_ASSOC);
foreach ($returnItems as &$item) {
    $item['jumlah_maksimal_retur'] = max(0, min((int) $item['jumlah_diambil'], (int) $item['jumlah_keluar']) - (int) $item['jumlah_retur']);
}
unset($item);

$historyQuery = $pdo->prepare('SELECT r.id, r.kode_retur, r.alasan, r.tanggal_retur, u.nama AS operator FROM retur_pesanan r INNER JOIN `user` u ON u.id = r.id_operator WHERE r.id_pesanan = ? ORDER BY r.tanggal_retur DESC, r.id DESC');
$historyQuery->execute([$orderId]);
$returnHistory = $historyQuery->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Retur Pesanan - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>">
</head>
<body class="bg-slate-50 font-sans text-slate-800">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-6xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div><p class="mb-1 text-xs font-semibold uppercase text-sky-700">Workspace / Retur</p><h1 class="text-2xl font-bold tracking-tight text-slate-900">Retur beberapa barang</h1><p class="mt-1 text-sm text-slate-500">Satu retur dapat memuat beberapa item dari pesanan selesai.</p></div>
                    <a href="operator_pesanan.php?detail=<?= (int) $order['id']; ?>" class="text-sm font-semibold text-emerald-800 underline decoration-emerald-300 underline-offset-4">Kembali ke pesanan operator</a>
                </header>

                <section class="mb-6 border-y border-slate-200 bg-white" aria-labelledby="order-summary-heading">
                    <div class="border-b border-slate-200 px-4 py-4 sm:px-5"><p class="text-xs font-semibold uppercase text-slate-500">Pesanan #<?= (int) $order['id']; ?></p><h2 id="order-summary-heading" class="mt-1 font-mono text-lg font-bold text-slate-900"><?= $escape($order['kode_pesanan']); ?></h2></div>
                    <dl class="grid gap-4 px-4 py-4 sm:grid-cols-3 sm:px-5"><div><dt class="text-xs text-slate-500">Pemesan</dt><dd class="mt-1 text-sm font-semibold text-slate-800"><?= $escape($order['nama_pemesan']); ?></dd></div><div><dt class="text-xs text-slate-500">Tanggal pesanan</dt><dd class="mt-1 text-sm text-slate-800"><?= $escape(date('d M Y, H:i', strtotime($order['tanggal_pesanan']))); ?></dd></div><div><dt class="text-xs text-slate-500">Status</dt><dd class="mt-1 text-sm font-semibold <?= $order['status'] === 'SELESAI' ? 'text-emerald-700' : 'text-amber-700'; ?>"><?= $escape($order['status']); ?></dd></div></dl>
                </section>

                <?php if ($errors): ?><div class="mb-5 border-l-4 border-rose-600 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert"><?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?></div><?php endif; ?>
                <?php if ($order['status'] !== 'SELESAI'): ?><div class="border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">Retur hanya dapat dicatat setelah semua barang pada pesanan selesai dipenuhi.</div><?php endif; ?>

                <?php if ($order['status'] === 'SELESAI' && array_filter($returnItems, static fn($item) => $item['jumlah_maksimal_retur'] > 0)): ?>
                    <form method="POST" class="mb-8 border-y border-slate-200 bg-white" onsubmit="return confirm('Simpan retur untuk barang yang dipilih? Stok barang akan bertambah.');">
                        <input type="hidden" name="action" value="create_return">
                        <input type="hidden" name="id_pesanan" value="<?= (int) $order['id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                        <div class="border-b border-slate-200 px-4 py-4 sm:px-5"><h2 class="text-base font-semibold text-slate-900">Pilih barang yang diretur</h2><p class="mt-1 text-xs text-slate-500">Jumlah maksimal adalah barang keluar dikurangi retur sebelumnya.</p></div>
                        <div class="divide-y divide-slate-100">
                            <?php foreach ($returnItems as $item): ?>
                                <?php if ($item['jumlah_maksimal_retur'] < 1) continue; ?>
                                <label class="grid gap-3 px-4 py-4 sm:grid-cols-[minmax(0,1fr)_9rem] sm:items-center sm:px-5">
                                    <span class="min-w-0"><span class="block text-sm font-semibold text-slate-900"><?= $escape($item['nama_barang']); ?></span><span class="mt-1 block font-mono text-xs text-slate-500"><?= $escape($item['kode_barang']); ?></span><span class="mt-1 block text-xs text-slate-600">Keluar <?= number_format((int) $item['jumlah_diambil']); ?> · sudah diretur <?= number_format((int) $item['jumlah_retur']); ?> · maksimal retur <?= number_format((int) $item['jumlah_maksimal_retur']); ?> <?= $escape($item['satuan']); ?></span></span>
                                    <span><span class="mb-1 block text-xs font-medium text-slate-600">Jumlah retur</span><input type="number" name="jumlah_retur[<?= (int) $item['id']; ?>]" min="0" max="<?= (int) $item['jumlah_maksimal_retur']; ?>" step="1" inputmode="numeric" value="<?= $escape($submittedQuantities[$item['id']] ?? '0'); ?>" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm tabular-nums outline-none focus:border-sky-700 focus:ring-2 focus:ring-sky-100"></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="border-t border-slate-200 px-4 py-4 sm:px-5"><label for="return-reason" class="mb-1.5 block text-sm font-medium text-slate-700">Alasan retur</label><textarea id="return-reason" name="alasan" rows="3" maxlength="2000" required class="w-full resize-y rounded-md border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-sky-700 focus:ring-2 focus:ring-sky-100" placeholder="Contoh: barang rusak saat diterima"><?= $escape($reason); ?></textarea><div class="mt-4 flex justify-end"><button type="submit" class="rounded-md bg-sky-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-sky-800">Simpan retur</button></div></div>
                    </form>
                <?php elseif ($order['status'] === 'SELESAI'): ?>
                    <div class="mb-8 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">Semua jumlah yang sudah keluar telah diretur.</div>
                <?php endif; ?>

                <section class="border-y border-slate-200 bg-white" aria-labelledby="return-history-heading">
                    <div class="border-b border-slate-200 px-4 py-4 sm:px-5"><h2 id="return-history-heading" class="text-base font-semibold text-slate-900">Riwayat retur pesanan</h2><p class="mt-1 text-xs text-slate-500"><?= number_format(count($returnHistory)); ?> proses retur</p></div>
                    <?php if ($returnHistory): ?>
                        <div class="divide-y divide-slate-200">
                            <?php foreach ($returnHistory as $return): ?>
                                <?php $returnItemsQuery = $pdo->prepare('SELECT b.nama_barang, d.kode_barang, b.satuan, rd.jumlah FROM detail_retur_pesanan rd INNER JOIN detail_pesanan d ON d.id = rd.id_detail_pesanan INNER JOIN barang b ON b.kode_barang = d.kode_barang WHERE rd.id_retur = ? ORDER BY b.nama_barang ASC'); $returnItemsQuery->execute([$return['id']]); $returnLines = $returnItemsQuery->fetchAll(PDO::FETCH_ASSOC); ?>
                                <article class="px-4 py-4 sm:px-5"><div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between"><div><h3 class="font-mono text-sm font-semibold text-slate-900"><?= $escape($return['kode_retur']); ?></h3><p class="mt-1 text-xs text-slate-500"><?= $escape(date('d M Y, H:i', strtotime($return['tanggal_retur']))); ?> · operator <?= $escape($return['operator']); ?></p></div><p class="text-sm text-slate-700"><?= nl2br($escape($return['alasan'])); ?></p></div><ul class="mt-3 flex flex-wrap gap-x-5 gap-y-1 border-t border-slate-100 pt-3 text-xs text-slate-600"><?php foreach ($returnLines as $line): ?><li><?= $escape($line['nama_barang']); ?> <span class="font-mono text-slate-400">(<?= $escape($line['kode_barang']); ?>)</span>: <strong class="text-slate-800"><?= number_format((int) $line['jumlah']); ?> <?= $escape($line['satuan']); ?></strong></li><?php endforeach; ?></ul></article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="px-4 py-10 text-center text-sm text-slate-500">Belum ada retur pada pesanan ini.</p>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
</body>
</html>