<?php
require_once __DIR__ . '/components/auth.php';
require_once __DIR__ . '/config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$types = ['MASUK', 'KELUAR', 'RETURN'];
$errors = [];
$type = (string) ($_GET['tipe'] ?? '');
if (!in_array($type, $types, true)) {
    $type = '';
}

$conditions = [];
$params = [];
if ($type !== '') {
    $conditions[] = 't.tipe_transaksi = ?';
    $params[] = $type;
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$historySelect = 'SELECT t.id, t.tipe_transaksi, t.jumlah, t.harga_satuan, t.subtotal, t.keterangan, t.tanggal_transaksi, t.id_pesanan, p.kode_pesanan, r.kode_retur, b.nama_barang, b.kode_barang, b.satuan FROM transaksi t INNER JOIN barang b ON b.kode_barang = t.kode_barang LEFT JOIN pesanan p ON p.id = t.id_pesanan LEFT JOIN detail_retur_pesanan dr ON dr.id = t.id_detail_retur LEFT JOIN retur_pesanan r ON r.id = dr.id_retur';
$historySql = $historySelect . $where . ' ORDER BY t.tanggal_transaksi DESC, t.id DESC';
$historyQuery = $pdo->prepare($historySql . ' LIMIT 500');
$historyQuery->execute($params);
$transactions = $historyQuery->fetchAll(PDO::FETCH_ASSOC);

$summarySql = 'SELECT COUNT(*) AS total_transaksi, COALESCE(SUM(CASE WHEN t.tipe_transaksi = \'MASUK\' THEN t.jumlah ELSE 0 END), 0) AS total_masuk, COALESCE(SUM(CASE WHEN t.tipe_transaksi = \'KELUAR\' THEN t.jumlah ELSE 0 END), 0) AS total_keluar, COALESCE(SUM(CASE WHEN t.tipe_transaksi = \'RETURN\' THEN t.jumlah ELSE 0 END), 0) AS total_return FROM transaksi t INNER JOIN barang b ON b.kode_barang = t.kode_barang' . $where;
$summaryQuery = $pdo->prepare($summarySql);
$summaryQuery->execute($params);
$summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);

if (($_GET['export'] ?? '') === 'xlsx_json') {
    $exportConditions = $conditions;
    $exportParams = $params;
    $dateFrom = trim((string) ($_GET['date_from'] ?? ''));
    $dateTo = trim((string) ($_GET['date_to'] ?? ''));
    $isValidDate = static function (string $value): bool {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    };
    if ($isValidDate($dateFrom)) {
        $exportConditions[] = 't.tanggal_transaksi >= ?';
        $exportParams[] = $dateFrom . ' 00:00:00';
    }
    if ($isValidDate($dateTo)) {
        $exportConditions[] = 't.tanggal_transaksi < ?';
        $exportParams[] = (new DateTimeImmutable($dateTo))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    }
    $exportWhere = $exportConditions ? ' WHERE ' . implode(' AND ', $exportConditions) : '';
    $exportQuery = $pdo->prepare($historySelect . $exportWhere . ' ORDER BY t.tanggal_transaksi DESC, t.id DESC');
    $exportQuery->execute($exportParams);
    $exportRows = [];
    foreach ($exportQuery->fetchAll(PDO::FETCH_ASSOC) as $transaction) {
        $reference = $transaction['kode_retur'] ?: ($transaction['kode_pesanan'] ?: '');
        $exportRows[] = [$transaction['tanggal_transaksi'], $transaction['tipe_transaksi'], $transaction['kode_barang'], $transaction['nama_barang'], (int) $transaction['jumlah'], $transaction['satuan'], (float) $transaction['harga_satuan'], (float) $transaction['subtotal'], $reference, $transaction['keterangan']];
    }
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode(['headers' => ['Tanggal', 'Tipe', 'Kode Barang', 'Nama Barang', 'Jumlah', 'Satuan', 'Harga Satuan', 'Subtotal', 'Referensi Pesanan/Retur', 'Keterangan'], 'rows' => $exportRows], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js" defer></script>
    <script src="assets/table_tools.js?v=<?= filemtime(__DIR__ . '/assets/table_tools.js'); ?>" defer></script>
    <link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css'); ?>">
</head>
<body class="bg-slate-50 font-sans text-slate-800">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div><p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Laporan</p><h1 class="text-2xl font-bold tracking-tight text-slate-900">Riwayat transaksi</h1><p class="mt-1 text-sm text-slate-500">Pergerakan barang masuk, keluar, dan retur.</p></div>
                    <a href="laporan.php" class="text-sm font-semibold text-emerald-800 underline decoration-emerald-300 underline-offset-4">Buka laporan stok</a>
                </header>
                <?php if ($errors): ?><div class="mb-5 border-l-4 border-rose-600 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert"><?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?></div><?php endif; ?>

                <section class="mb-6 grid grid-cols-2 divide-x divide-y divide-slate-200 border-y border-slate-200 bg-white sm:grid-cols-4 sm:divide-y-0" aria-label="Ringkasan transaksi">
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Transaksi</p><p class="mt-1 text-xl font-semibold tabular-nums text-slate-900"><?= number_format((int) $summary['total_transaksi']); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Barang masuk</p><p class="mt-1 text-xl font-semibold tabular-nums text-emerald-700"><?= number_format((int) $summary['total_masuk']); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Barang keluar</p><p class="mt-1 text-xl font-semibold tabular-nums text-rose-700"><?= number_format((int) $summary['total_keluar']); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Retur</p><p class="mt-1 text-xl font-semibold tabular-nums text-sky-700"><?= number_format((int) $summary['total_return']); ?></p></div>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white" aria-labelledby="history-heading">
                    <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5"><h2 id="history-heading" class="text-sm font-semibold text-slate-800">Daftar transaksi</h2><div class="flex items-center justify-between gap-3"><p class="text-xs text-slate-500">Maksimal 500 baris</p><button id="export-xlsx" type="button" class="inline-flex min-h-9 items-center justify-center rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-4 focus:ring-emerald-100">Unduh Excel</button></div></div>
                    <div class="overflow-x-auto"><table id="history-table" class="w-full min-w-[1320px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100" data-date-column="1">
                        <thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Barang</th><th class="min-w-40 px-4 py-3" data-no-sort><label for="type-filter" class="mb-1.5 block">Status</label><select id="type-filter" data-table-filter class="block min-h-9 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium normal-case text-slate-700 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"><option value="">Semua status</option><?php foreach ($types as $option): ?><option value="<?= $escape($option); ?>" <?= $type === $option ? 'selected' : ''; ?>><?= $escape($option); ?></option><?php endforeach; ?></select></th><th class="px-4 py-3">Jumlah</th><th class="px-4 py-3">Harga satuan</th><th class="px-4 py-3">Subtotal</th><th class="px-4 py-3">Referensi</th><th class="px-4 py-3">Keterangan</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 text-sm">
                            <?php foreach ($transactions as $transaction): ?>
                                <?php $movementColor = $transaction['tipe_transaksi'] === 'MASUK' ? 'text-emerald-700' : ($transaction['tipe_transaksi'] === 'KELUAR' ? 'text-rose-700' : 'text-sky-700'); ?>
                                <tr><td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-500" data-date="<?= $escape(date('Y-m-d', strtotime($transaction['tanggal_transaksi']))); ?>" data-sort-value="<?= (int) strtotime($transaction['tanggal_transaksi']); ?>"><?= $escape(date('d M Y, H:i', strtotime($transaction['tanggal_transaksi']))); ?></td><td class="px-4 py-3.5"><p class="font-semibold text-slate-900"><?= $escape($transaction['nama_barang']); ?></p><p class="mt-1 font-mono text-xs text-slate-500"><?= $escape($transaction['kode_barang']); ?></p></td><td class="px-4 py-3.5 font-semibold <?= $movementColor; ?>" data-filter-value="<?= $escape($transaction['tipe_transaksi']); ?>"><?= $escape($transaction['tipe_transaksi']); ?></td><td class="px-4 py-3.5 font-semibold tabular-nums text-slate-800"><?= number_format((int) $transaction['jumlah']); ?> <span class="text-xs font-normal text-slate-500"><?= $escape($transaction['satuan']); ?></span></td><td class="whitespace-nowrap px-4 py-3.5 tabular-nums text-slate-600">Rp <?= number_format((float) $transaction['harga_satuan'], 2, ',', '.'); ?></td><td class="whitespace-nowrap px-4 py-3.5 font-semibold tabular-nums text-slate-800">Rp <?= number_format((float) $transaction['subtotal'], 2, ',', '.'); ?></td><td class="px-4 py-3.5 font-mono text-xs text-slate-600"><?= $escape($transaction['kode_retur'] ?: ($transaction['kode_pesanan'] ?: '-')); ?></td><td class="px-4 py-3.5 text-slate-600"><?= $escape($transaction['keterangan'] ?: '-'); ?></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$transactions): ?><tr><td colspan="8" class="px-4 py-12 text-center text-sm text-slate-500">Tidak ada transaksi untuk filter ini.</td></tr><?php endif; ?>
                        </tbody>
                    </table></div>
                </section>
            </div>
        </main>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.getElementById('export-xlsx').addEventListener('click', async (event) => {
                const button = event.currentTarget;
                button.disabled = true;
                try {
                    const url = new URL(window.location.href);
                    url.searchParams.set('export', 'xlsx_json');
                    const selectedType = document.getElementById('type-filter').value;
                    const dateFrom = document.querySelector('[data-date-filter-from]')?.value || '';
                    const dateTo = document.querySelector('[data-date-filter-to]')?.value || '';
                    if (selectedType) url.searchParams.set('tipe', selectedType);
                    else url.searchParams.delete('tipe');
                    if (dateFrom) url.searchParams.set('date_from', dateFrom);
                    else url.searchParams.delete('date_from');
                    if (dateTo) url.searchParams.set('date_to', dateTo);
                    else url.searchParams.delete('date_to');
                    const response = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (!response.ok) throw new Error('Data riwayat tidak dapat dimuat.');
                    const data = await response.json();
                    const sheet = XLSX.utils.aoa_to_sheet([data.headers, ...data.rows]);
                    const workbook = XLSX.utils.book_new();
                    XLSX.utils.book_append_sheet(workbook, sheet, 'Riwayat Transaksi');
                    XLSX.writeFile(workbook, `riwayat_transaksi_${new Date().toISOString().slice(0, 10)}.xlsx`);
                } catch (error) {
                    window.alert(error.message || 'Export Excel gagal.');
                } finally {
                    button.disabled = false;
                }
            });
        });
    </script>
</body>
</html>
