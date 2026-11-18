<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$type = 'MASUK';
$errors = [];
$kode_barang = '';
$jumlah = '';
$keterangan = '';
$notice = null;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode_barang = trim((string) ($_POST['kode_barang'] ?? ''));
    $jumlah = trim((string) ($_POST['jumlah'] ?? ''));
    $keterangan = trim((string) ($_POST['keterangan'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($kode_barang === '' || strlen($kode_barang) > 50) {
        $errors[] = 'Kode barang wajib diisi dan maksimal 50 karakter.';
    } elseif (filter_var($jumlah, FILTER_VALIDATE_INT) === false || (int) $jumlah < 1 || (int) $jumlah > 2147483647) {
        $errors[] = 'Jumlah harus berupa angka bulat minimal 1.';
    } elseif (strlen($keterangan) > 2000) {
        $errors[] = 'Keterangan maksimal 2.000 karakter.';
    } else {
        try {
            $pdo->beginTransaction();
            $productQuery = $pdo->prepare('SELECT kode_barang, nama_barang, stok, satuan, harga_beli FROM barang WHERE kode_barang = ? FOR UPDATE');
            $productQuery->execute([$kode_barang]);
            $product = $productQuery->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                throw new DomainException('Kode barang tidak ditemukan. Periksa kode atau tambahkan barang terlebih dahulu.');
            }

            $currentStock = (int) $product['stok'];
            $quantity = (int) $jumlah;
            if ($quantity > 2147483647 - $currentStock) {
                throw new DomainException('Jumlah melebihi batas stok yang dapat disimpan.');
            }

            $update = $pdo->prepare('UPDATE barang SET stok = ? WHERE kode_barang = ?');
            $update->execute([$currentStock + $quantity, $kode_barang]);
            $unitPrice = (string) $product['harga_beli'];
            $insert = $pdo->prepare('INSERT INTO transaksi (kode_barang, tipe_transaksi, jumlah, harga_satuan, subtotal, keterangan) VALUES (?, ?, ?, ?, ROUND(CAST(? AS DECIMAL(15, 2)) * ?, 2), ?)');
            $insert->execute([$kode_barang, $type, $quantity, $unitPrice, $unitPrice, $quantity, $keterangan !== '' ? $keterangan : null]);
            $pdo->commit();

            $_SESSION['transaction_notice'] = $product['nama_barang'] . ' · ' . number_format($quantity) . ' ' . $product['satuan'];
            header('Location: masuk.php');
            exit;
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Transaksi belum dapat disimpan. Silakan coba kembali.';
        }
    }
}

if (isset($_SESSION['transaction_notice'])) {
    $notice = (string) $_SESSION['transaction_notice'];
    unset($_SESSION['transaction_notice']);
}

$recentQuery = $pdo->prepare('SELECT t.jumlah, t.harga_satuan, t.subtotal, t.keterangan, t.tanggal_transaksi, b.nama_barang, b.kode_barang, b.satuan FROM transaksi t JOIN barang b ON b.kode_barang = t.kode_barang WHERE t.tipe_transaksi = ? ORDER BY t.tanggal_transaksi DESC, t.id DESC');
$recentQuery->execute([$type]);
$recent_transactions = $recentQuery->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barang Masuk - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/@ericblade/quagga2@1.8.4/dist/quagga.min.js" defer></script>
    <script src="../assets/barcode_scan.js?v=<?= filemtime(__DIR__ . '/../assets/barcode_scan.js'); ?>" defer></script>
    <script src="../assets/table_tools.js?v=<?= filemtime(__DIR__ . '/../assets/table_tools.js'); ?>" defer></script>
    <link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>">
    <style>
		#barcode-scan-dialog {
			max-height: calc(100vh - 1rem);
			overflow-y: auto;
		}
		@supports (height: 100dvh) {
			#barcode-scan-dialog {
				max-height: calc(100dvh - 1rem);
			}
		}

		#barcode-camera {
			position: relative;
			width: 100%;
			aspect-ratio: 4 / 3;
			max-height: 60vh;
			overflow: hidden;
			background: #000;
		}
		@supports (height: 100dvh) {
			#barcode-camera {
				max-height: 60dvh;
			}
		}

		/* Di HP / tablet portrait (termasuk HP layar lebar), gunakan rasio vertikal 3:4 */
		@media (orientation: portrait), (pointer: coarse) and (max-width: 900px) {
			#barcode-camera {
				aspect-ratio: 3 / 4;
				max-height: 65dvh;
			}
		}

		#barcode-camera video,
		#barcode-camera canvas {
			position: absolute !important;
			inset: 0;
			width: 100% !important;
			height: 100% !important;
			object-fit: cover;
		}

		#barcode-camera canvas {
			pointer-events: none;
		}
	</style>
</head>
<body class="bg-slate-50 font-sans text-slate-800">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-7">
                    <p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Transaksi stok</p>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Barang masuk</h1>
                    <p class="mt-1 text-sm text-slate-500">Catat penerimaan barang dan tambahkan jumlahnya ke stok.</p>
                </header>

                <?php if ($notice): ?>
                    <div class="mb-6 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">Transaksi tersimpan: <?= $escape($notice); ?>.</div>
                <?php endif; ?>
                <?php if ($errors): ?>
                    <div class="mb-6 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                        <?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <section class="mb-8 border-y border-slate-200 bg-white" aria-labelledby="transaction-heading">
                    <div class="border-b border-slate-200 px-4 py-4 sm:px-6">
                        <h2 id="transaction-heading" class="text-base font-semibold text-slate-900">Catat barang masuk</h2>
                        <p class="mt-1 text-sm text-slate-500">Scan barcode atau ketik kode barang, lalu masukkan jumlah.</p>
                    </div>
                    <form method="POST" class="grid gap-4 px-4 py-5 sm:grid-cols-[minmax(0,1.3fr)_minmax(10rem,0.6fr)_minmax(12rem,1fr)_auto] sm:items-end sm:px-6">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                        <div>
                            <label for="kode_barang" class="mb-1.5 block text-sm font-medium text-slate-700">Kode barang / barcode</label>
                            <div class="flex gap-2">
                                <input id="kode_barang" name="kode_barang" type="text" value="<?= $escape($kode_barang); ?>" maxlength="50" autocomplete="off" required class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3.5 py-2.5 font-mono text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100" placeholder="SKU dari hasil scan" readonly>
                                <button id="open-barcode-scan" type="button" class="shrink-0 rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800">Buka kamera</button>
                            </div>
                            <p id="barcode-scan-support" class="mt-1.5 text-xs text-slate-500" aria-live="polite">Scan memakai kamera. Izinkan akses kamera saat diminta.</p>
                        </div>
                        <div>
                            <label for="jumlah" class="mb-1.5 block text-sm font-medium text-slate-700">Jumlah masuk</label>
                            <input id="jumlah" name="jumlah" type="number" value="<?= $escape($jumlah); ?>" min="1" max="2147483647" step="1" inputmode="numeric" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100" placeholder="1">
                        </div>
                        <div>
                            <label for="keterangan" class="mb-1.5 block text-sm font-medium text-slate-700">Keterangan <span class="font-normal text-slate-400">(opsional)</span></label>
                            <input id="keterangan" name="keterangan" type="text" value="<?= $escape($keterangan); ?>" maxlength="2000" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100" placeholder="Catatan penerimaan">
                        </div>
                        <button type="submit" class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2">Simpan barang masuk</button>
                    </form>
                    <dialog id="barcode-scan-dialog" class="w-[min(94vw,36rem)] rounded-lg border border-slate-200 p-0 shadow-xl backdrop:bg-slate-950/60">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                            <h2 class="text-base font-semibold text-slate-900">Scan barcode barang</h2>
                            <div class="flex items-center gap-2">
                                <button id="flip-scan-camera" type="button" disabled class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">Balik kamera</button>
                                <button id="close-barcode-scan" type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tutup</button>
                            </div>
                        </div>
                        <div class="p-4">
                            <div class="relative overflow-hidden rounded-md bg-black"><div id="barcode-camera" class="w-full"></div></div>
                            <p id="barcode-scan-status" class="mt-3 min-h-5 text-sm text-slate-600" role="status" aria-live="polite">Arahkan barcode ke kamera.</p>
                        </div>
                    </dialog>
                </section>

                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-labelledby="recent-heading">
                    <div class="border-b border-slate-200 px-4 py-3 sm:px-5"><h2 id="recent-heading" class="text-sm font-semibold text-slate-800">Riwayat barang masuk</h2></div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[900px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100" data-date-column="6">
                            <thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Jumlah</th><th class="px-4 py-3">Harga satuan</th><th class="px-4 py-3">Subtotal</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3">Waktu</th></tr></thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if ($recent_transactions): ?>
                                    <?php foreach ($recent_transactions as $transaction): ?>
                                        <tr>
                                            <td class="px-4 py-3.5"><p class="font-semibold text-slate-900"><?= $escape($transaction['nama_barang']); ?></p><p class="mt-1 font-mono text-xs text-slate-500"><?= $escape($transaction['kode_barang']); ?></p></td>
                                            <td class="whitespace-nowrap px-4 py-3.5 font-semibold tabular-nums text-emerald-700" data-sort-value="<?= (int) $transaction['jumlah']; ?>">+<?= number_format((int) $transaction['jumlah']); ?> <span class="text-xs font-normal text-slate-500"><?= $escape($transaction['satuan']); ?></span></td>
                                            <td class="whitespace-nowrap px-4 py-3.5 tabular-nums text-slate-600">Rp <?= number_format((float) $transaction['harga_satuan'], 2, ',', '.'); ?></td>
                                            <td class="whitespace-nowrap px-4 py-3.5 font-semibold tabular-nums text-slate-800">Rp <?= number_format((float) $transaction['subtotal'], 2, ',', '.'); ?></td>
                                            <td class="px-4 py-3.5 text-slate-600"><?= $escape($transaction['keterangan'] ?: '—'); ?></td>
                                            <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-500" data-sort-value="<?= (int) strtotime($transaction['tanggal_transaksi']); ?>" data-date="<?= $escape(date('Y-m-d', strtotime($transaction['tanggal_transaksi']))); ?>"><?= $escape(date('d M Y, H:i', strtotime($transaction['tanggal_transaksi']))); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="6" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada transaksi barang masuk.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </main>
    </div>
</body>
</html>