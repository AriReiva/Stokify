<?php
require_once __DIR__ . '/components/auth.php';
require_once __DIR__ . '/config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$today = new DateTimeImmutable('today');
$from = trim((string) ($_GET['from'] ?? $today->modify('first day of this month')->format('Y-m-d')));
$to = trim((string) ($_GET['to'] ?? $today->format('Y-m-d')));
$errors = [];
$isValidDate = static function (string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};

if (!$isValidDate($from) || !$isValidDate($to)) {
    $errors[] = 'Rentang tanggal tidak valid.';
    $from = $today->modify('first day of this month')->format('Y-m-d');
    $to = $today->format('Y-m-d');
} elseif ($from > $to) {
    $errors[] = 'Tanggal awal tidak boleh melewati tanggal akhir.';
    $from = $today->modify('first day of this month')->format('Y-m-d');
    $to = $today->format('Y-m-d');
}
$toExclusive = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
$reportQuery = $pdo->prepare("SELECT b.kode_barang, b.nama_barang, b.kategori, b.stok, b.satuan, b.harga_beli, b.harga_jual, COALESCE(SUM(CASE WHEN t.tipe_transaksi = 'MASUK' THEN t.jumlah ELSE 0 END), 0) AS jumlah_masuk, COALESCE(SUM(CASE WHEN t.tipe_transaksi = 'KELUAR' THEN t.jumlah ELSE 0 END), 0) AS jumlah_keluar, COALESCE(SUM(CASE WHEN t.tipe_transaksi = 'RETURN' THEN t.jumlah ELSE 0 END), 0) AS jumlah_return, COALESCE(SUM(CASE WHEN t.tipe_transaksi = 'KELUAR' THEN t.jumlah * b.harga_jual ELSE 0 END), 0) AS pendapatan, COALESCE(SUM(CASE WHEN t.tipe_transaksi = 'MASUK' THEN t.jumlah * b.harga_beli ELSE 0 END), 0) AS pengeluaran FROM barang b LEFT JOIN transaksi t ON t.kode_barang = b.kode_barang AND t.tanggal_transaksi >= ? AND t.tanggal_transaksi < ? GROUP BY b.kode_barang, b.nama_barang, b.kategori, b.stok, b.satuan, b.harga_beli, b.harga_jual ORDER BY b.nama_barang ASC");
$reportQuery->execute([$from . ' 00:00:00', $toExclusive]);
$reportRows = $reportQuery->fetchAll(PDO::FETCH_ASSOC);
$summary = ['jenis_barang' => count($reportRows), 'total_stok' => 0, 'stok_rendah' => 0, 'jumlah_masuk' => 0, 'jumlah_keluar' => 0, 'jumlah_return' => 0, 'pendapatan' => 0, 'pengeluaran' => 0];
foreach ($reportRows as $row) {
    $summary['total_stok'] += (int) $row['stok'];
    $summary['stok_rendah'] += (int) $row['stok'] <= 5 ? 1 : 0;
    $summary['jumlah_masuk'] += (int) $row['jumlah_masuk'];
    $summary['jumlah_keluar'] += (int) $row['jumlah_keluar'];
    $summary['jumlah_return'] += (int) $row['jumlah_return'];
    $summary['pendapatan'] += (float) $row['pendapatan'];
    $summary['pengeluaran'] += (float) $row['pengeluaran'];
}

if (($_GET['export'] ?? '') === 'xlsx_json') {
    $exportRows = [];
    foreach ($reportRows as $row) {
        $exportRows[] = [$row['kode_barang'], $row['nama_barang'], $row['kategori'], (int) $row['jumlah_masuk'], (int) $row['jumlah_keluar'], (int) $row['jumlah_return'], (float) $row['pengeluaran'], (float) $row['pendapatan']];
    }
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode(['headers' => ['Kode Barang', 'Nama Barang', 'Kategori', 'Jumlah Masuk', 'Jumlah Keluar', 'Jumlah Retur', 'Estimasi Pengeluaran', 'Estimasi Pendapatan'], 'rows' => $exportRows], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Stok - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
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
                    <div><p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Laporan</p><h1 class="text-2xl font-bold tracking-tight text-slate-900">Laporan stok</h1><p class="mt-1 text-sm text-slate-500">Pendapatan, pengeluaran, dan pergerakan barang dalam periode pilihan.</p></div>
                    <a href="riwayat.php" class="text-sm font-semibold text-emerald-800 underline decoration-emerald-300 underline-offset-4">Buka riwayat transaksi</a>
                </header>
                <?php if ($errors): ?><div class="mb-5 border-l-4 border-rose-600 bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert"><?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?></div><?php endif; ?>

                <section class="mb-6 border-y border-slate-200 bg-white px-4 py-4 sm:px-5">
                    <form method="GET" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div><label for="from" class="mb-1 block text-xs font-medium text-slate-600">Dari tanggal</label><input id="from" name="from" type="date" value="<?= $escape($from); ?>" required class="rounded-md border border-slate-300 px-3 py-2 text-sm"></div>
                        <div><label for="to" class="mb-1 block text-xs font-medium text-slate-600">Sampai tanggal</label><input id="to" name="to" type="date" value="<?= $escape($to); ?>" required class="rounded-md border border-slate-300 px-3 py-2 text-sm"></div>
                        <button type="submit" class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Tampilkan</button>
                        <button id="export-xlsx" type="button" class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Unduh Excel</button>
                    </form>
                </section>

                <section class="mb-6 grid grid-cols-2 divide-x divide-y divide-slate-200 border-y border-slate-200 bg-white sm:grid-cols-3 xl:grid-cols-3" aria-label="Ringkasan laporan">
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Jenis barang</p><p class="mt-1 text-xl font-semibold tabular-nums text-slate-900"><?= number_format($summary['jenis_barang']); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Total stok</p><p class="mt-1 text-xl font-semibold tabular-nums text-slate-900"><?= number_format($summary['total_stok']); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Stok menipis</p><p class="mt-1 text-xl font-semibold tabular-nums <?= $summary['stok_rendah'] ? 'text-amber-700' : 'text-slate-900'; ?>"><?= number_format($summary['stok_rendah']); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Estimasi pendapatan</p><p class="mt-1 text-lg font-bold tabular-nums text-emerald-800">Rp <?= number_format($summary['pendapatan'], 0, ',', '.'); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Estimasi pengeluaran</p><p class="mt-1 text-lg font-bold tabular-nums text-rose-700">Rp <?= number_format($summary['pengeluaran'], 0, ',', '.'); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Selisih pendapatan - pengeluaran</p><p class="mt-1 text-lg font-bold tabular-nums <?= $summary['pendapatan'] >= $summary['pengeluaran'] ? 'text-emerald-800' : 'text-rose-700'; ?>">Rp <?= number_format($summary['pendapatan'] - $summary['pengeluaran'], 0, ',', '.'); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Barang masuk</p><p class="mt-1 text-xl font-semibold tabular-nums text-emerald-700"><?= number_format($summary['jumlah_masuk']); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Barang keluar</p><p class="mt-1 text-xl font-semibold tabular-nums text-rose-700"><?= number_format($summary['jumlah_keluar']); ?></p></div>
                    <div class="px-4 py-4"><p class="text-xs text-slate-500">Retur</p><p class="mt-1 text-xl font-semibold tabular-nums text-sky-700"><?= number_format($summary['jumlah_return']); ?></p></div>
                </section>

                <section class="mb-6 grid gap-5 lg:grid-cols-2" aria-label="Visualisasi laporan">
                    <div class="border-y border-slate-200 bg-white px-4 py-4 sm:px-5"><h2 class="text-sm font-semibold text-slate-800">Pendapatan dan pengeluaran</h2><p class="mt-1 text-xs text-slate-500">Estimasi rupiah selama periode yang dipilih</p><div class="mt-4 h-64"><canvas id="money-chart" aria-label="Diagram estimasi pendapatan dan pengeluaran"></canvas></div></div>
                    <div class="border-y border-slate-200 bg-white px-4 py-4 sm:px-5"><h2 class="text-sm font-semibold text-slate-800">Pergerakan barang</h2><p class="mt-1 text-xs text-slate-500">Total unit masuk, keluar, dan retur</p><div class="mt-4 h-64"><canvas id="movement-chart" aria-label="Diagram jumlah barang masuk, keluar, dan retur"></canvas></div></div>
                </section>
                <p class="mb-4 text-xs text-slate-500">Angka rupiah merupakan estimasi dari jumlah transaksi dikali harga barang saat ini; harga historis transaksi belum tersimpan.</p>

                <section class="overflow-hidden border-y border-slate-200 bg-white" aria-labelledby="report-heading">
                    <div class="flex flex-col gap-1 border-b border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5"><h2 id="report-heading" class="text-sm font-semibold text-slate-800">Rincian per barang</h2><p class="text-xs text-slate-500"><?= $escape(date('d M Y', strtotime($from))); ?> - <?= $escape(date('d M Y', strtotime($to))); ?></p></div>
                    <div class="overflow-x-auto"><table class="w-full min-w-[1180px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100">
                        <thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Stok saat ini</th><th class="px-4 py-3">Masuk</th><th class="px-4 py-3">Keluar</th><th class="px-4 py-3">Retur</th><th class="px-4 py-3">Estimasi pengeluaran</th><th class="px-4 py-3">Estimasi pendapatan</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 text-sm">
                            <?php foreach ($reportRows as $row): ?>
                                <tr><td class="px-4 py-3.5"><p class="font-semibold text-slate-900"><?= $escape($row['nama_barang']); ?></p><p class="mt-1 font-mono text-xs text-slate-500"><?= $escape($row['kode_barang']); ?></p></td><td class="px-4 py-3.5 text-slate-600"><?= $escape($row['kategori']); ?></td><td class="px-4 py-3.5 font-semibold tabular-nums <?= (int) $row['stok'] <= 5 ? 'text-amber-700' : 'text-slate-800'; ?>"><?= number_format((int) $row['stok']); ?> <span class="text-xs font-normal text-slate-500"><?= $escape($row['satuan']); ?></span></td><td class="px-4 py-3.5 font-semibold tabular-nums text-emerald-700">+<?= number_format((int) $row['jumlah_masuk']); ?></td><td class="px-4 py-3.5 font-semibold tabular-nums text-rose-700">-<?= number_format((int) $row['jumlah_keluar']); ?></td><td class="px-4 py-3.5 font-semibold tabular-nums text-sky-700"><?= number_format((int) $row['jumlah_return']); ?></td><td class="px-4 py-3.5 font-semibold tabular-nums text-rose-700">Rp <?= number_format((float) $row['pengeluaran'], 0, ',', '.'); ?></td><td class="px-4 py-3.5 font-semibold tabular-nums text-emerald-700">Rp <?= number_format((float) $row['pendapatan'], 0, ',', '.'); ?></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$reportRows): ?><tr><td colspan="8" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada data barang.</td></tr><?php endif; ?>
                        </tbody>
                    </table></div>
                </section>
            </div>
        </main>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
        const currencyFormat = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
        new Chart(document.getElementById('money-chart'), {
            type: 'bar',
            data: { labels: ['Pendapatan', 'Pengeluaran'], datasets: [{ data: [<?= (float) $summary['pendapatan']; ?>, <?= (float) $summary['pengeluaran']; ?>], backgroundColor: ['#059669', '#e11d48'], borderRadius: 4, maxBarThickness: 90 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (context) => ` Rp ${currencyFormat.format(context.raw)}` } } }, scales: { y: { beginAtZero: true, ticks: { callback: (value) => `Rp ${currencyFormat.format(value)}` } }, x: { grid: { display: false } } } }
        });
        const movementContext = document.getElementById('movement-chart');
        new Chart(movementContext, {
            type: 'bar',
            data: { labels: ['Masuk', 'Keluar', 'Retur'], datasets: [{ data: [<?= (int) $summary['jumlah_masuk']; ?>, <?= (int) $summary['jumlah_keluar']; ?>, <?= (int) $summary['jumlah_return']; ?>], backgroundColor: ['#059669', '#e11d48', '#0284c7'], borderRadius: 4, maxBarThickness: 64 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } }
        });
        document.getElementById('export-xlsx').addEventListener('click', async (event) => {
            const button = event.currentTarget;
            button.disabled = true;
            try {
                const url = new URL(window.location.href);
                url.searchParams.set('export', 'xlsx_json');
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Data laporan tidak dapat dimuat.');
                const data = await response.json();
                const sheet = XLSX.utils.aoa_to_sheet([data.headers, ...data.rows]);
                const workbook = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(workbook, sheet, 'Laporan Stok');
                XLSX.writeFile(workbook, `laporan_stok_<?= $escape($from); ?>_<?= $escape($to); ?>.xlsx`);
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
