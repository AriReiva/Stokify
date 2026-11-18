<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../components/master_data_excel.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$excel_config = [
    'table' => 'barang',
    'columns' => [
        'kode_barang' => 'Kode Barang',
        'nama_barang' => 'Nama Barang',
        'kategori' => 'Kategori',
        'prefix_kategori' => 'Prefix Kategori',
        'stok' => 'Stok',
        'satuan' => 'Satuan',
        'harga_beli' => 'Harga Beli',
        'harga_jual' => 'Harga Jual',
    ],
    'required' => ['kode_barang', 'nama_barang', 'kategori', 'prefix_kategori', 'stok', 'satuan', 'harga_beli', 'harga_jual'],
    'max_lengths' => [
        'kode_barang' => 50,
        'nama_barang' => 100,
        'kategori' => 50,
        'prefix_kategori' => 10,
        'satuan' => 20,
    ],
    'upsert_update_columns' => ['nama_barang', 'kategori', 'prefix_kategori', 'stok', 'satuan', 'harga_beli', 'harga_jual'],
    'validate_row' => static function (array $row) {
        if (!preg_match('/^[\x20-\x7E]+$/D', $row['kode_barang'])) {
            return 'Kode Barang harus berisi karakter ASCII yang dapat dicetak.';
        }
        if (filter_var($row['stok'], FILTER_VALIDATE_INT) === false || (int) $row['stok'] < 0) {
            return 'Stok harus berupa angka bulat nol atau lebih.';
        }
        foreach (['harga_beli', 'harga_jual'] as $column) {
            if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $row[$column])) {
                return 'Harga beli dan harga jual harus berupa angka nol atau lebih dengan maksimal 2 angka desimal.';
            }
        }

        return '';
    },
    'insert_columns' => ['kode_barang', 'nama_barang', 'kategori', 'prefix_kategori', 'stok', 'satuan', 'harga_beli', 'harga_jual'],
    'transform_row' => static function (array $row) {
        $row['prefix_kategori'] = strtoupper($row['prefix_kategori']);
        $row['stok'] = (int) $row['stok'];
        foreach (['harga_beli', 'harga_jual'] as $column) {
            [$integer, $fraction] = array_pad(explode('.', $row[$column], 2), 2, '');
            $row[$column] = $integer . '.' . str_pad($fraction, 2, '0');
        }

        return $row;
    },
    'export_query' => "SELECT kode_barang, nama_barang, kategori, prefix_kategori, stok, satuan, harga_beli, harga_jual FROM barang ORDER BY id DESC",
    'filename' => 'barang',
];
master_data_excel_handle($pdo, $excel_config);

$notice = '';
$notice_type = 'success';
$status_messages = [
    'added' => 'Barang berhasil ditambahkan.',
    'updated' => 'Perubahan barang berhasil disimpan.',
    'deleted' => 'Barang dan riwayat transaksinya berhasil dihapus.',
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
        $product_id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($product_id === false || $product_id === null) {
            $notice = 'Barang yang dipilih tidak valid.';
            $notice_type = 'error';
        } else {
            try {
                $delete = $pdo->prepare('DELETE FROM barang WHERE id = ?');
                $delete->execute([$product_id]);
                if ($delete->rowCount()) {
                    header('Location: master_barang.php?status=deleted');
                    exit;
                }
                $notice = 'Barang tidak ditemukan.';
                $notice_type = 'error';
            } catch (PDOException $exception) {
                $notice = 'Barang tidak dapat dihapus. Periksa transaksi yang terkait.';
                $notice_type = 'error';
            }
        }
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$category_filter = trim((string) ($_GET['kategori'] ?? ''));
$categories = $pdo->query('SELECT DISTINCT kategori FROM barang ORDER BY kategori ASC')->fetchAll(PDO::FETCH_COLUMN);
$summary = $pdo->query('SELECT COUNT(*) AS total_barang, COALESCE(SUM(stok), 0) AS total_stok, COALESCE(SUM(CASE WHEN stok <= 5 THEN 1 ELSE 0 END), 0) AS stok_menipis FROM barang')->fetch(PDO::FETCH_ASSOC);

$sql = 'SELECT id, kode_barang, nama_barang, kategori, stok, satuan, harga_beli, harga_jual, tanggal_ditambahkan FROM barang WHERE 1 = 1';
$params = [];
if ($search !== '') {
    $sql .= ' AND (nama_barang LIKE ? OR kode_barang LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($category_filter !== '') {
    $sql .= ' AND kategori = ?';
    $params[] = $category_filter;
}
$sql .= ' ORDER BY id DESC';
$statement = $pdo->prepare($sql);
$statement->execute($params);
$products = $statement->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master Barang - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js" defer></script>
    <script src="../assets/barcode_print.js" defer></script>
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
                        <p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Katalog</p>
                        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Master barang</h1>
                        <p class="mt-1 text-sm text-slate-500">Kelola data produk, stok, dan label barcode.</p>
                    </div>
                    <a href="tambah_barang.php" class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800">
                        <span class="text-lg leading-none">+</span> Tambah barang
                    </a>
                </header>

                <?php if ($notice !== ''): ?>
                    <div class="mb-5 border-l-4 px-4 py-3 text-sm <?= $notice_type === 'success' ? 'border-emerald-600 bg-emerald-50 text-emerald-900' : 'border-red-600 bg-red-50 text-red-800'; ?>" role="status"><?= $escape($notice); ?></div>
                <?php endif; ?>

                <?php master_data_excel_render_tools('master_barang.php', $excel_config['columns'], $excel_config['filename'], $_SESSION['csrf_token']); ?>
                <p class="-mt-3 mb-5 text-xs text-slate-500">Impor memperbarui barang dengan kode yang sama dan menambahkan kode baru. Stok serta harga akan mengikuti nilai di file.</p>

                <section class="mb-7 grid grid-cols-1 divide-y divide-slate-200 border-y border-slate-200 bg-white sm:grid-cols-3 sm:divide-x sm:divide-y-0" aria-label="Ringkasan stok">
                    <div class="px-4 py-4 sm:px-5">
                        <p class="text-xs font-medium text-slate-500">Jenis barang</p>
                        <p class="mt-1 text-xl font-semibold tabular-nums text-slate-900"><?= number_format((int) $summary['total_barang']); ?></p>
                    </div>
                    <div class="px-4 py-4 sm:px-5">
                        <p class="text-xs font-medium text-slate-500">Total unit stok</p>
                        <p class="mt-1 text-xl font-semibold tabular-nums text-slate-900"><?= number_format((int) $summary['total_stok']); ?></p>
                    </div>
                    <div class="px-4 py-4 sm:px-5">
                        <p class="text-xs font-medium text-slate-500">Stok menipis <span class="text-slate-400">(≤ 5)</span></p>
                        <p class="mt-1 text-xl font-semibold tabular-nums <?= (int) $summary['stok_menipis'] > 0 ? 'text-amber-700' : 'text-slate-900'; ?>"><?= number_format((int) $summary['stok_menipis']); ?></p>
                    </div>
                </section>

                <div id="selection-toolbar" class="mb-4 hidden flex-col gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <p id="selection-summary" class="text-sm font-medium text-emerald-900" aria-live="polite"></p>
                    <button id="print-barcodes" type="button" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-800">Cetak barcode</button>
                </div>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5">
                        <h2 class="text-sm font-semibold text-slate-800">Daftar barang</h2>
                        <p class="text-xs text-slate-500"><?= number_format(count($products)); ?> hasil</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1180px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100">
                            <thead>
                                <tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500">
                                    <th class="px-4 py-3">Barang</th>
                                    <th class="px-4 py-3">Kategori</th>
                                    <th class="px-4 py-3">Stok</th>
                                    <th class="px-4 py-3">Harga beli</th>
                                    <th class="px-4 py-3">Harga jual</th>
                                    <th class="px-4 py-3">Dibuat</th>
                                    <th class="px-4 py-3" data-no-sort>
                                        <label class="flex items-center gap-2 normal-case">
                                            <input id="select-all-products" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600" aria-label="Pilih semua barang">
                                            <span>Pilih / jumlah</span>
                                        </label>
                                    </th>
                                    <th class="px-4 py-3 text-right" data-no-sort>Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if ($products): ?>
                                    <?php foreach ($products as $product): ?>
                                        <tr class="transition hover:bg-slate-50/70">
                                            <td class="px-4 py-3.5">
                                                <div class="font-semibold text-slate-900"><?= $escape($product['nama_barang']); ?></div>
                                                <div class="mt-1 font-mono text-xs text-slate-500"><?= $escape($product['kode_barang']); ?></div>
                                            </td>
                                            <td class="px-4 py-3.5 text-slate-600"><?= $escape($product['kategori']); ?></td>
                                            <td class="px-4 py-3.5">
                                                <span class="font-semibold tabular-nums <?= (int) $product['stok'] <= 5 ? 'text-amber-700' : 'text-slate-800'; ?>"><?= number_format((int) $product['stok']); ?></span>
                                                <span class="ml-1 text-xs text-slate-500"><?= $escape($product['satuan']); ?></span>
                                            </td>
                                            <td class="px-4 py-3.5 font-semibold tabular-nums text-slate-700">Rp <?= number_format((float) $product['harga_beli'], 0, ',', '.'); ?></td>
                                            <td class="px-4 py-3.5 font-semibold tabular-nums text-emerald-700">Rp <?= number_format((float) $product['harga_jual'], 0, ',', '.'); ?></td>
                                            <td class="px-4 py-3.5 text-xs text-slate-500" data-sort-value="<?= (int) strtotime($product['tanggal_ditambahkan']); ?>"><?= $escape(date('d M Y', strtotime($product['tanggal_ditambahkan']))); ?></td>
                                            <td class="px-4 py-3.5">
                                                <div class="flex items-center gap-2">
                                                    <input type="checkbox" class="product-select h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600" data-code="<?= $escape($product['kode_barang']); ?>" data-name="<?= $escape($product['nama_barang']); ?>" aria-label="Pilih <?= $escape($product['nama_barang']); ?> untuk barcode">
                                                    <label class="flex items-center gap-2 text-xs text-slate-500">Qty
                                                        <input type="number" min="1" value="1" inputmode="numeric" class="product-quantity w-16 rounded-md border border-slate-300 px-2 py-1.5 text-sm text-slate-800 focus:border-emerald-600 focus:outline-none focus:ring-1 focus:ring-emerald-600" aria-label="Jumlah barcode untuk <?= $escape($product['nama_barang']); ?>" disabled>
                                                    </label>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3.5">
                                                <div class="flex justify-end gap-2">
                                                    <a href="edit_barang.php?id=<?= (int) $product['id']; ?>" class="grid h-8 w-8 place-items-center rounded-md border border-slate-300 text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800" aria-label="Edit <?= $escape($product['nama_barang']); ?>" title="Edit barang">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="m16 4 4 4L9 19l-5 1 1-5L16 4Z"/><path d="m14 6 4 4"/></svg>
                                                    </a>
                                                    <form method="POST" onsubmit="return confirm('Hapus barang ini? Riwayat transaksi barang ini juga akan terhapus permanen.');">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int) $product['id']; ?>">
                                                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                                                        <button type="submit" class="grid h-8 w-8 place-items-center rounded-md border border-red-200 text-red-700 transition hover:border-red-400 hover:bg-red-50" aria-label="Hapus <?= $escape($product['nama_barang']); ?>" title="Hapus barang">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2m3 0-1 14H6L5 6"/><path d="M10 11v5m4-5v5"/></svg>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="8" class="px-4 py-14 text-center">
                                        <p class="text-sm font-semibold text-slate-700">Belum ada barang yang cocok.</p>
                                        <p class="mt-1 text-sm text-slate-500">Coba ubah pencarian atau tambahkan barang baru.</p>
                                        <a href="tambah_barang.php" class="mt-4 inline-flex rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Tambah barang</a>
                                    </td></tr>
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