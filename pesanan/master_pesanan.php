<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$statuses = ['PENDING', 'DIPROSES', 'MENUNGGU_PEMERIKSAAN', 'SELESAI', 'DIBATALKAN'];
$view = ($_GET['view'] ?? 'buat') === 'daftar' ? 'daftar' : 'buat';
$errors = [];
$initialCart = [];
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_order') {
    $customer = trim((string) ($_POST['nama_pemesan'] ?? ''));
    $note = trim((string) ($_POST['catatan'] ?? ''));
    $items = json_decode((string) ($_POST['items'] ?? ''), true);

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    }
    if ($customer === '' || (function_exists('mb_strlen') ? mb_strlen($customer, 'UTF-8') : strlen($customer)) > 100) {
        $errors[] = 'Nama pemesan wajib diisi dan maksimal 100 karakter.';
    }
    if ((function_exists('mb_strlen') ? mb_strlen($note, 'UTF-8') : strlen($note)) > 2000) {
        $errors[] = 'Catatan maksimal 2.000 karakter.';
    }
    if (!is_array($items) || count($items) < 1 || count($items) > 100) {
        $errors[] = 'Pilih minimal satu barang dan maksimal 100 jenis barang.';
    }

    $itemsByCode = [];
    if (is_array($items)) {
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['kode_barang'] ?? null)) {
                $errors[] = 'Data barang pada pesanan tidak valid.';
                break;
            }
            $code = trim($item['kode_barang']);
            $quantity = filter_var($item['jumlah'] ?? null, FILTER_VALIDATE_INT);
            if ($code === '' || strlen($code) > 50 || $quantity === false || $quantity < 1 || $quantity > 2147483647) {
                $errors[] = 'Kode barang atau jumlah pesanan tidak valid.';
                break;
            }
            if (array_key_exists($code, $itemsByCode)) {
                $errors[] = 'Barang yang sama hanya boleh muncul satu kali pada daftar pesanan.';
                break;
            }
            $itemsByCode[$code] = $quantity;
            $initialCart[] = ['kode_barang' => $code, 'jumlah' => $quantity];
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $productPlaceholders = implode(', ', array_fill(0, count($itemsByCode), '?'));
            $productQuery = $pdo->prepare('SELECT kode_barang FROM barang WHERE kode_barang IN (' . $productPlaceholders . ') FOR UPDATE');
            $productQuery->execute(array_keys($itemsByCode));
            $foundProducts = array_fill_keys($productQuery->fetchAll(PDO::FETCH_COLUMN), true);
            if (count($foundProducts) !== count($itemsByCode)) {
                throw new DomainException('Satu atau lebih barang tidak lagi tersedia di master barang. Muat ulang halaman.');
            }

            $orderCode = 'ORD-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $createOrder = $pdo->prepare('INSERT INTO pesanan (kode_pesanan, nama_pemesan, id_admin, status, catatan) VALUES (?, ?, ?, ?, ?)');
            $createOrder->execute([
                $orderCode,
                $customer,
                (int) $_SESSION['auth_user']['id'],
                'PENDING',
                $note !== '' ? $note : null,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $createDetail = $pdo->prepare('INSERT INTO detail_pesanan (id_pesanan, kode_barang, jumlah_diminta, jumlah_diambil, status) VALUES (?, ?, ?, 0, ?)');
            foreach ($itemsByCode as $code => $quantity) {
                $createDetail->execute([$orderId, $code, $quantity, 'BELUM']);
            }
            $pdo->commit();
            header('Location: master_pesanan.php?view=daftar&detail=' . $orderId . '&created=1');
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
            $errors[] = 'Pesanan belum dapat disimpan. Periksa data lalu coba kembali.';
        }
    }
}

$created = $view === 'daftar' && ($_GET['created'] ?? '') === '1';
$selectedOrder = null;
$orderDetails = [];
$orderReturns = [];
if ($view === 'daftar' && isset($_GET['detail'])) {
    $detailId = filter_var($_GET['detail'], FILTER_VALIDATE_INT);
    if ($detailId !== false && $detailId !== null && $detailId > 0) {
        $findOrder = $pdo->prepare('SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.status, p.catatan, p.catatan_pemeriksaan, p.tanggal_pesanan, p.tanggal_selesai, p.tanggal_diperiksa, u.nama AS nama_admin, op.nama AS nama_operator, checker.nama AS nama_checker FROM pesanan p INNER JOIN `user` u ON u.id = p.id_admin LEFT JOIN `user` op ON op.id = p.id_operator LEFT JOIN `user` checker ON checker.id = p.id_checker WHERE p.id = ?');
        $findOrder->execute([$detailId]);
        $selectedOrder = $findOrder->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($selectedOrder) {
            $findDetails = $pdo->prepare('SELECT d.kode_barang, b.nama_barang, b.satuan, d.jumlah_diminta, d.jumlah_diambil, d.status, COALESCE(r.jumlah_diretur, 0) AS jumlah_diretur FROM detail_pesanan d INNER JOIN barang b ON b.kode_barang = d.kode_barang LEFT JOIN (SELECT id_detail_pesanan, SUM(jumlah) AS jumlah_diretur FROM detail_retur_pesanan GROUP BY id_detail_pesanan) r ON r.id_detail_pesanan = d.id WHERE d.id_pesanan = ? ORDER BY b.nama_barang ASC');
            $findDetails->execute([$detailId]);
            $orderDetails = $findDetails->fetchAll(PDO::FETCH_ASSOC);
            $findReturns = $pdo->prepare('SELECT r.id, r.kode_retur, r.alasan, r.tanggal_retur, u.nama AS checker, b.nama_barang, d.kode_barang, b.satuan, rd.jumlah FROM retur_pesanan r INNER JOIN `user` u ON u.id = r.id_checker INNER JOIN detail_retur_pesanan rd ON rd.id_retur = r.id INNER JOIN detail_pesanan d ON d.id = rd.id_detail_pesanan INNER JOIN barang b ON b.kode_barang = d.kode_barang WHERE r.id_pesanan = ? ORDER BY r.tanggal_retur DESC, r.id DESC, b.nama_barang ASC');
            $findReturns->execute([$detailId]);
            foreach ($findReturns->fetchAll(PDO::FETCH_ASSOC) as $returnLine) {
                $returnId = (int) $returnLine['id'];
                if (!isset($orderReturns[$returnId])) {
                    $orderReturns[$returnId] = [
                        'kode_retur' => $returnLine['kode_retur'],
                        'alasan' => $returnLine['alasan'],
                        'tanggal_retur' => $returnLine['tanggal_retur'],
                        'checker' => $returnLine['checker'],
                        'items' => [],
                    ];
                }
                $orderReturns[$returnId]['items'][] = $returnLine;
            }
            $orderReturns = array_values($orderReturns);
        }
    }
}

$orderSql = 'SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.status, p.tanggal_pesanan, u.nama AS nama_admin, COALESCE(d.jumlah_item, 0) AS jumlah_item, COALESCE(d.jumlah_diminta, 0) AS jumlah_diminta FROM pesanan p INNER JOIN `user` u ON u.id = p.id_admin LEFT JOIN (SELECT id_pesanan, COUNT(*) AS jumlah_item, SUM(jumlah_diminta) AS jumlah_diminta FROM detail_pesanan GROUP BY id_pesanan) d ON d.id_pesanan = p.id ORDER BY p.tanggal_pesanan DESC, p.id DESC';
$orderQuery = $pdo->query($orderSql);
$orders = $orderQuery->fetchAll(PDO::FETCH_ASSOC);

$products = [];
$categories = [];
if ($view === 'buat') {
    $products = $pdo->query('SELECT kode_barang, nama_barang, kategori, stok, satuan FROM barang ORDER BY nama_barang ASC')->fetchAll(PDO::FETCH_ASSOC);
    $categories = array_values(array_unique(array_column($products, 'kategori')));
}
$statusStyles = [
    'PENDING' => 'bg-amber-50 text-amber-800',
    'DIPROSES' => 'bg-sky-50 text-sky-800',
    'MENUNGGU_PEMERIKSAAN' => 'bg-violet-50 text-violet-800',
    'SELESAI' => 'bg-emerald-50 text-emerald-800',
    'DIBATALKAN' => 'bg-rose-50 text-rose-800',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>">
    <?php if ($view === 'buat'): ?><script src="../assets/pesanan.js?v=<?= filemtime(__DIR__ . '/../assets/pesanan.js'); ?>" defer></script><?php endif; ?>
    <?php if ($view === 'daftar'): ?><script src="../assets/table_tools.js?v=<?= filemtime(__DIR__ . '/../assets/table_tools.js'); ?>" defer></script><?php endif; ?>
</head>
<body class="bg-slate-50 font-sans text-slate-800">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Operasional</p>
                        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Pesanan</h1>
                        <p class="mt-1 text-sm text-slate-500">Buat permintaan barang dan pantau detail pemenuhannya.</p>
                    </div>
                    <nav class="flex w-full border-b border-slate-300 sm:w-auto" aria-label="Tampilan pesanan">
                        <a href="master_pesanan.php?view=buat" class="border-b-2 px-4 py-2.5 text-sm font-semibold <?= $view === 'buat' ? 'border-emerald-700 text-emerald-800' : 'border-transparent text-slate-500 hover:text-slate-800'; ?>" <?= $view === 'buat' ? 'aria-current="page"' : ''; ?>>Buat pesanan</a>
                        <a href="master_pesanan.php?view=daftar" class="border-b-2 px-4 py-2.5 text-sm font-semibold <?= $view === 'daftar' ? 'border-emerald-700 text-emerald-800' : 'border-transparent text-slate-500 hover:text-slate-800'; ?>" <?= $view === 'daftar' ? 'aria-current="page"' : ''; ?>>Daftar pesanan</a>
                    </nav>
                </header>

                <?php if ($created): ?>
                    <div class="mb-5 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">Pesanan berhasil dibuat dan menunggu diproses.</div>
                <?php endif; ?>
                <?php if ($errors): ?>
                    <div class="mb-5 border-l-4 border-rose-600 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">
                        <?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($view === 'buat'): ?>
                    <form id="order-form" method="POST" class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(21rem,0.78fr)]" data-order-builder data-initial-cart="<?= $escape(json_encode($initialCart, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); ?>">
                        <input type="hidden" name="action" value="create_order">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="items" value="[]" data-order-items>
                        <section class="min-w-0 border-y border-slate-200 bg-white" aria-labelledby="products-heading">
                            <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:px-5">
                                <div class="flex items-center justify-between gap-3">
                                    <div><h2 id="products-heading" class="text-base font-semibold text-slate-900">Pilih barang</h2><p class="mt-1 text-xs text-slate-500"><?= number_format(count($products)); ?> barang tersedia</p></div>
                                    <span class="text-xs font-medium text-slate-500" data-product-count></span>
                                </div>
                                <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_12rem]">
                                    <label class="sr-only" for="product-search">Cari barang</label>
                                    <input id="product-search" type="search" data-product-search placeholder="Cari nama atau kode barang" class="min-w-0 rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                                    <label class="sr-only" for="product-category">Filter kategori</label>
                                    <select id="product-category" data-product-category class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                                        <option value="">Semua kategori</option>
                                        <?php foreach ($categories as $category): ?><option value="<?= $escape($category); ?>"><?= $escape($category); ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="max-h-[34rem] divide-y divide-slate-100 overflow-y-auto" data-products-list>
                                <?php foreach ($products as $product): ?>
                                    <article class="flex items-center justify-between gap-3 px-4 py-3.5 sm:px-5" data-product-card data-code="<?= $escape($product['kode_barang']); ?>" data-name="<?= $escape($product['nama_barang']); ?>" data-category="<?= $escape($product['kategori']); ?>" data-unit="<?= $escape($product['satuan']); ?>" data-stock="<?= (int) $product['stok']; ?>">
                                        <div class="min-w-0">
                                            <h3 class="truncate text-sm font-semibold text-slate-900"><?= $escape($product['nama_barang']); ?></h3>
                                            <p class="mt-1 truncate font-mono text-xs text-slate-500"><?= $escape($product['kode_barang']); ?> <span class="font-sans">· <?= $escape($product['kategori']); ?></span></p>
                                            <p class="mt-1 text-xs text-slate-500">Stok <?= number_format((int) $product['stok']); ?> <?= $escape($product['satuan']); ?></p>
                                        </div>
                                        <button type="button" data-add-product class="shrink-0 rounded-md border border-emerald-700 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-50" aria-label="Tambah <?= $escape($product['nama_barang']); ?>">Tambah</button>
                                    </article>
                                <?php endforeach; ?>
                                <?php if (!$products): ?><p class="px-5 py-12 text-center text-sm text-slate-500">Belum ada barang di master barang.</p><?php endif; ?>
                                <p class="hidden px-5 py-12 text-center text-sm text-slate-500" data-products-empty>Barang tidak ditemukan.</p>
                            </div>
                        </section>

                        <section class="border-y border-slate-200 bg-white lg:sticky lg:top-4" aria-labelledby="cart-heading">
                            <div class="border-b border-slate-200 px-4 py-4 sm:px-5">
                                <div class="flex items-center justify-between gap-3"><h2 id="cart-heading" class="text-base font-semibold text-slate-900">Detail pesanan</h2><span class="text-xs font-medium tabular-nums text-slate-500" data-cart-count>0 jenis</span></div>
                                <p class="mt-1 text-xs text-slate-500">Tambahkan barang, lalu isi pemesan dan kirim.</p>
                            </div>
                            <div class="px-4 py-4 sm:px-5">
                                <label for="nama-pemesan" class="mb-1.5 block text-sm font-medium text-slate-700">Nama pemesan</label>
                                <input id="nama-pemesan" name="nama_pemesan" type="text" maxlength="100" required value="<?= $escape($_POST['nama_pemesan'] ?? ''); ?>" class="mb-4 w-full rounded-md border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100" placeholder="Nama pemesan">
                                <label for="order-note" class="mb-1.5 block text-sm font-medium text-slate-700">Catatan <span class="font-normal text-slate-400">(opsional)</span></label>
                                <textarea id="order-note" name="catatan" rows="2" maxlength="2000" class="w-full resize-y rounded-md border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100" placeholder="Catatan untuk pesanan"><?= $escape($_POST['catatan'] ?? ''); ?></textarea>
                            </div>
                            <div class="min-h-28 border-y border-slate-200 px-4 sm:px-5">
                                <ul class="divide-y divide-slate-100" data-cart-list></ul>
                                <p class="py-8 text-center text-sm text-slate-400" data-cart-empty>Belum ada barang dipilih.</p>
                            </div>
                            <div class="px-4 py-4 sm:px-5">
                                <p class="mb-3 text-xs leading-5 text-slate-500">Pesanan dicatat sebagai permintaan. Stok baru berkurang saat barang keluar dicatat.</p>
                                <button type="submit" data-submit-order disabled class="w-full rounded-md bg-emerald-700 px-4 py-3 text-sm font-semibold text-white transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-40"> Buat pesanan</button>
                            </div>
                        </section>
                    </form>
                <?php else: ?>
                    <section class="mb-6 border-y border-slate-200 bg-white" aria-labelledby="orders-heading">
                        <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <div><h2 id="orders-heading" class="text-base font-semibold text-slate-900">Daftar pesanan</h2><p class="mt-1 text-xs text-slate-500">Semua pesanan, dari yang terbaru.</p></div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[860px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100" data-date-column="5" data-persist-state data-state-key="master-orders-list">
                                <thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Pesanan</th><th class="px-4 py-3">Pemesan</th><th class="px-4 py-3">Barang</th><th class="min-w-44 px-4 py-3" data-no-sort><label for="order-status-filter" class="mb-1.5 block">Status</label><select id="order-status-filter" data-table-filter data-filter-param="status" class="block min-h-9 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium normal-case text-slate-700 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"><option value="">Semua status</option><?php foreach ($statuses as $status): ?><option value="<?= $escape($status); ?>"><?= $escape($status); ?></option><?php endforeach; ?></select></th><th class="px-4 py-3">Dibuat</th><th class="px-4 py-3 text-right" data-no-sort>Detail</th></tr></thead>
                                <tbody class="divide-y divide-slate-100 text-sm">
                                    <?php if ($orders): ?>
                                        <?php foreach ($orders as $order): ?>
                                            <tr class="hover:bg-slate-50/70">
                                                <td class="px-4 py-3.5"><p class="font-mono text-xs font-semibold text-slate-800"><?= $escape($order['kode_pesanan']); ?></p><p class="mt-1 text-xs text-slate-500">Admin: <?= $escape($order['nama_admin']); ?></p></td>
                                                <td class="px-4 py-3.5 font-medium text-slate-800"><?= $escape($order['nama_pemesan']); ?></td>
                                                <td class="px-4 py-3.5 tabular-nums text-slate-600"><?= number_format((int) $order['jumlah_item']); ?> jenis · <?= number_format((int) $order['jumlah_diminta']); ?> unit</td>
                                                <td class="px-4 py-3.5"><span class="inline-flex rounded-sm px-2 py-1 text-xs font-semibold <?= $statusStyles[$order['status']] ?? 'bg-slate-100 text-slate-700'; ?>"><?= $escape($order['status']); ?></span></td>
                                                <td class="px-4 py-3.5 whitespace-nowrap text-xs text-slate-500" data-date="<?= $escape(date('Y-m-d', strtotime($order['tanggal_pesanan']))); ?>" data-sort-value="<?= (int) strtotime($order['tanggal_pesanan']); ?>"><?= $escape(date('d M Y, H:i', strtotime($order['tanggal_pesanan']))); ?></td>
                                                <td class="px-4 py-3.5 text-right"><a href="master_pesanan.php?view=daftar&detail=<?= (int) $order['id']; ?>" class="font-semibold text-emerald-800 underline decoration-emerald-300 underline-offset-4 hover:text-emerald-950">Lihat detail</a></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="6" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada pesanan.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <?php if (isset($_GET['detail']) && !$selectedOrder): ?>
                        <div class="border-l-4 border-rose-600 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">Pesanan tidak ditemukan.</div>
                    <?php elseif ($selectedOrder): ?>
                        <section class="border-y border-slate-200 bg-white" aria-labelledby="detail-heading">
                            <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-start sm:justify-between sm:px-5">
                                <div><p class="text-xs font-semibold uppercase text-emerald-700">Detail pesanan</p><h2 id="detail-heading" class="mt-1 font-mono text-lg font-bold text-slate-900"><?= $escape($selectedOrder['kode_pesanan']); ?></h2><p class="mt-1 text-sm text-slate-500"><?= $escape($selectedOrder['nama_pemesan']); ?> · dibuat oleh <?= $escape($selectedOrder['nama_admin']); ?></p></div>
                                <span class="inline-flex w-fit rounded-sm px-2.5 py-1.5 text-xs font-semibold <?= $statusStyles[$selectedOrder['status']] ?? 'bg-slate-100 text-slate-700'; ?>"><?= $escape($selectedOrder['status']); ?></span>
                            </div>
                            <dl class="grid gap-3 border-b border-slate-200 px-4 py-3 text-sm sm:grid-cols-2 sm:px-5"><div><dt class="text-xs text-slate-500">Operator</dt><dd class="mt-1 text-slate-800"><?= $escape($selectedOrder['nama_operator'] ?: 'Belum ditugaskan'); ?></dd></div><div><dt class="text-xs text-slate-500">Checker</dt><dd class="mt-1 text-slate-800"><?= $escape($selectedOrder['nama_checker'] ?: 'Belum diperiksa'); ?><?= !empty($selectedOrder['tanggal_diperiksa']) ? ' · ' . $escape(date('d M Y, H:i', strtotime($selectedOrder['tanggal_diperiksa']))) : ''; ?></dd></div><?php if (!empty($selectedOrder['catatan'])): ?><div><dt class="text-xs text-slate-500">Catatan pesanan</dt><dd class="mt-1 text-slate-800"><?= nl2br($escape($selectedOrder['catatan'])); ?></dd></div><?php endif; ?><?php if (!empty($selectedOrder['catatan_pemeriksaan'])): ?><div><dt class="text-xs text-slate-500">Catatan pemeriksaan</dt><dd class="mt-1 text-slate-800"><?= nl2br($escape($selectedOrder['catatan_pemeriksaan'])); ?></dd></div><?php endif; ?></dl>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[620px] border-collapse text-left">
                                    <thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Diminta</th><th class="px-4 py-3">Diambil</th><th class="px-4 py-3">Diretur</th><th class="px-4 py-3">Status item</th></tr></thead>
                                    <tbody class="divide-y divide-slate-100 text-sm">
                                        <?php foreach ($orderDetails as $detail): ?>
                                            <tr><td class="px-4 py-3.5"><p class="font-semibold text-slate-900"><?= $escape($detail['nama_barang']); ?></p><p class="mt-1 font-mono text-xs text-slate-500"><?= $escape($detail['kode_barang']); ?></p></td><td class="px-4 py-3.5 font-semibold tabular-nums text-slate-800"><?= number_format((int) $detail['jumlah_diminta']); ?> <span class="text-xs font-normal text-slate-500"><?= $escape($detail['satuan']); ?></span></td><td class="px-4 py-3.5 tabular-nums text-slate-600"><?= number_format((int) $detail['jumlah_diambil']); ?> <span class="text-xs text-slate-500"><?= $escape($detail['satuan']); ?></span></td><td class="px-4 py-3.5 tabular-nums text-sky-800"><?= number_format((int) $detail['jumlah_diretur']); ?> <span class="text-xs text-slate-500"><?= $escape($detail['satuan']); ?></span></td><td class="px-4 py-3.5 text-xs font-semibold text-slate-600"><?= $escape($detail['status']); ?></td></tr>
                                        <?php endforeach; ?>
                                        <?php if (!$orderDetails): ?><tr><td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500">Pesanan ini belum memiliki detail barang.</td></tr><?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <section class="border-t border-slate-200" aria-labelledby="admin-return-history-heading"><div class="border-b border-slate-200 px-4 py-3 sm:px-5"><h3 id="admin-return-history-heading" class="text-sm font-semibold text-slate-800">Riwayat retur</h3></div><?php if ($orderReturns): ?><div class="divide-y divide-slate-100"><?php foreach ($orderReturns as $return): ?><article class="px-4 py-3.5 sm:px-5"><div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between"><div><p class="font-mono text-xs font-semibold text-slate-900"><?= $escape($return['kode_retur']); ?></p><p class="mt-1 text-[11px] text-slate-500"><?= $escape(date('d M Y, H:i', strtotime($return['tanggal_retur']))); ?> · checker <?= $escape($return['checker']); ?></p></div><p class="text-xs text-slate-600"><?= nl2br($escape($return['alasan'])); ?></p></div><ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600"><?php foreach ($return['items'] as $returnItem): ?><li><?= $escape($returnItem['nama_barang']); ?>: <strong><?= number_format((int) $returnItem['jumlah']); ?> <?= $escape($returnItem['satuan']); ?></strong></li><?php endforeach; ?></ul></article><?php endforeach; ?></div><?php else: ?><p class="px-4 py-4 text-sm text-slate-500 sm:px-5">Belum ada retur pada pesanan ini.</p><?php endif; ?></section>
                            <div class="border-t border-slate-200 px-4 py-3 text-xs text-slate-500 sm:px-5">Dibuat <?= $escape(date('d M Y, H:i', strtotime($selectedOrder['tanggal_pesanan']))); ?><?php if (!empty($selectedOrder['tanggal_selesai'])): ?> · selesai <?= $escape(date('d M Y, H:i', strtotime($selectedOrder['tanggal_selesai']))); ?><?php endif; ?></div>
                        </section>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
