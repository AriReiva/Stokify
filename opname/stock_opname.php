<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$kode_barang = '';
$stok_fisik = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
		$errors[] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
	} elseif (($_POST['action'] ?? '') === 'clear') {
		unset($_SESSION['opname_items'], $_SESSION['opname_saved_code']);
		header('Location: stock_opname.php');
		exit;
	} else {
		$kode_barang = trim((string) ($_POST['kode_barang'] ?? ''));
		$stok_fisik = trim((string) ($_POST['stok_fisik'] ?? ''));
		if ($kode_barang === '' || strlen($kode_barang) > 50) {
			$errors[] = 'Kode barang wajib diisi dan maksimal 50 karakter.';
		} elseif (filter_var($stok_fisik, FILTER_VALIDATE_INT) === false || (int) $stok_fisik < 0 || (int) $stok_fisik > 2147483647) {
			$errors[] = 'Jumlah fisik harus berupa angka bulat antara 0 dan 2.147.483.647.';
		}
	}

	if (!$errors && ($_POST['action'] ?? '') !== 'clear') {
		try {
			$productQuery = $pdo->prepare('SELECT kode_barang, nama_barang, stok, satuan FROM barang WHERE kode_barang = ?');
			$productQuery->execute([$kode_barang]);
			$product = $productQuery->fetch(PDO::FETCH_ASSOC);

			if (!$product) {
				$errors[] = 'Kode barang tidak ditemukan. Periksa kode atau tambahkan barang terlebih dahulu.';
			} else {
				$systemStock = (int) $product['stok'];
				$physicalStock = (int) $stok_fisik;
				$opnameItems = $_SESSION['opname_items'] ?? [];
				unset($opnameItems[$product['kode_barang']]);
				$opnameItems[$product['kode_barang']] = [
					'kode_barang' => $product['kode_barang'],
					'nama_barang' => $product['nama_barang'],
					'stok_sistem' => $systemStock,
					'stok_fisik' => $physicalStock,
					'selisih' => $physicalStock - $systemStock,
					'tanggal_opname' => date('Y-m-d H:i:s'),
				];
				$_SESSION['opname_items'] = $opnameItems;
				$_SESSION['opname_saved_code'] = $product['kode_barang'];
				header('Location: stock_opname.php');
				exit;
			}
		} catch (PDOException $exception) {
			$errors[] = 'Data stok belum dapat diperiksa. Silakan coba kembali.';
		}
	}
}

$savedRecord = null;
if (isset($_SESSION['opname_saved_code'])) {
	$savedCode = (string) $_SESSION['opname_saved_code'];
	unset($_SESSION['opname_saved_code']);
	$savedRecord = $_SESSION['opname_items'][$savedCode] ?? null;
}

$history = array_reverse(array_values($_SESSION['opname_items'] ?? []));
$summary = ['total' => count($history), 'kurang' => 0, 'lebih' => 0, 'sesuai' => 0];
foreach ($history as $record) {
	if ((int) $record['selisih'] < 0) {
		$summary['kurang']++;
	} elseif ((int) $record['selisih'] > 0) {
		$summary['lebih']++;
	} else {
		$summary['sesuai']++;
	}
}
$statusLabel = static fn($difference) => (int) $difference < 0 ? 'Kurang' : ((int) $difference > 0 ? 'Lebih' : 'Sesuai');
$statusClass = static fn($difference) => (int) $difference < 0 ? 'bg-red-50 text-red-700' : ((int) $difference > 0 ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800');
$formatDifference = static fn($difference) => ((int) $difference > 0 ? '+' : '') . number_format((int) $difference);
?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Stock Opname - Stokify</title>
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
				<header class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
					<div>
						<p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Persediaan</p>
						<h1 class="text-2xl font-bold tracking-tight text-slate-900">Stock opname</h1>
						<p class="mt-1 text-sm text-slate-500">Bandingkan hitungan fisik dengan stok yang tercatat.</p>
					</div>
					<a href="../barang/master_barang.php" class="text-sm font-semibold text-slate-600 underline decoration-slate-300 underline-offset-4 hover:text-emerald-800">Buka master barang</a>
				</header>

				<?php if ($savedRecord): ?>
					<?php $savedDifference = (int) $savedRecord['selisih']; ?>
					<div class="mb-6 border-l-4 px-4 py-3 <?= $savedDifference < 0 ? 'border-red-600 bg-red-50 text-red-900' : ($savedDifference > 0 ? 'border-amber-500 bg-amber-50 text-amber-900' : 'border-emerald-600 bg-emerald-50 text-emerald-900'); ?>" role="status">
						<p class="font-semibold"><?= $escape($savedRecord['nama_barang']); ?> · <?= $escape($statusLabel($savedDifference)); ?></p>
						<p class="mt-1 text-sm">Sistem <?= number_format((int) $savedRecord['stok_sistem']); ?>, fisik <?= number_format((int) $savedRecord['stok_fisik']); ?>, selisih <?= $escape($formatDifference($savedDifference)); ?>.</p>
					</div>
				<?php endif; ?>

				<?php if ($errors): ?>
					<div class="mb-6 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
						<?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?>
					</div>
				<?php endif; ?>

				<section class="mb-8 border-y border-slate-200 bg-white" aria-labelledby="count-heading">
					<div class="border-b border-slate-200 px-4 py-4 sm:px-6">
						<h2 id="count-heading" class="text-base font-semibold text-slate-900">Hitung barang</h2>
						<p class="mt-1 text-sm text-slate-500">Scan barcode atau ketik kode barang, lalu masukkan jumlah fisik.</p>
					</div>
					<form method="POST" class="grid gap-4 px-4 py-5 sm:grid-cols-[minmax(0,1.3fr)_minmax(12rem,0.7fr)_auto] sm:items-end sm:px-6">
						<input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
						<input type="hidden" name="action" value="count">
						<div>
							<label for="kode_barang" class="mb-1.5 block text-sm font-medium text-slate-700">Kode barang / barcode</label>
							<div class="flex gap-2">
								<input id="kode_barang" name="kode_barang" type="text" value="<?= $escape($kode_barang); ?>" maxlength="50" autocomplete="off" required class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3.5 py-2.5 font-mono text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100" placeholder="SKU dari hasil scan" readonly>
								<button id="open-barcode-scan" type="button" class="shrink-0 rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800">Buka kamera</button>
							</div>
							<p id="barcode-scan-support" class="mt-1.5 text-xs text-slate-500" aria-live="polite">Scan memakai kamera web. Izinkan akses kamera saat diminta.</p>
						</div>
						<div>
							<label for="stok_fisik" class="mb-1.5 block text-sm font-medium text-slate-700">Jumlah fisik</label>
							<input id="stok_fisik" name="stok_fisik" type="number" value="<?= $escape($stok_fisik); ?>" min="0" max="2147483647" step="1" inputmode="numeric" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100" placeholder="0">
						</div>
						<button type="submit" class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2">Bandingkan &amp; catat</button>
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
							<div class="relative overflow-hidden rounded-md bg-black">
								<div id="barcode-camera" class="w-full"></div>
							</div>
							<p id="barcode-scan-status" class="mt-3 min-h-5 text-sm text-slate-600" role="status" aria-live="polite">Arahkan barcode ke kamera.</p>
						</div>
					</dialog>
					<p class="px-4 pb-4 text-xs text-slate-500 sm:px-6">Hasil tersimpan sementara selama sesi ini dan tidak mengubah stok resmi.</p>
				</section>

				<section class="mb-8 grid grid-cols-2 divide-x divide-y divide-slate-200 border-y border-slate-200 bg-white sm:grid-cols-4 sm:divide-y-0" aria-label="Ringkasan stock opname">
					<div class="px-4 py-4 sm:px-5"><p class="text-xs font-medium text-slate-500">Total hitungan</p><p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900"><?= number_format((int) $summary['total']); ?></p></div>
					<div class="px-4 py-4 sm:px-5"><p class="text-xs font-medium text-slate-500">Kurang</p><p class="mt-1 text-2xl font-semibold tabular-nums text-red-700"><?= number_format((int) $summary['kurang']); ?></p></div>
					<div class="px-4 py-4 sm:px-5"><p class="text-xs font-medium text-slate-500">Lebih</p><p class="mt-1 text-2xl font-semibold tabular-nums text-amber-700"><?= number_format((int) $summary['lebih']); ?></p></div>
					<div class="px-4 py-4 sm:px-5"><p class="text-xs font-medium text-slate-500">Sesuai</p><p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-700"><?= number_format((int) $summary['sesuai']); ?></p></div>
				</section>

				<section class="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-labelledby="history-heading">
					<div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5">
						<div>
							<h2 id="history-heading" class="text-sm font-semibold text-slate-800">Daftar hitungan sementara</h2>
							<p class="mt-0.5 text-xs text-slate-500"><?= number_format(count($history)); ?> barang dalam sesi ini</p>
						</div>
						<?php if ($history): ?>
							<form method="POST" onsubmit="return confirm('Kosongkan daftar hitungan sementara?');">
								<input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
								<input type="hidden" name="action" value="clear">
								<button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">Kosongkan daftar</button>
							</form>
						<?php endif; ?>
					</div>
					<div class="overflow-x-auto">
						<table class="w-full min-w-[760px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100">
							<thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Stok sistem</th><th class="px-4 py-3">Fisik</th><th class="px-4 py-3">Selisih</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Waktu</th></tr></thead>
							<tbody class="divide-y divide-slate-100 text-sm">
								<?php if ($history): ?>
									<?php foreach ($history as $record): ?>
										<?php $difference = (int) $record['selisih']; ?>
										<tr>
											<td class="px-4 py-3.5"><p class="font-semibold text-slate-900"><?= $escape($record['nama_barang']); ?></p><p class="mt-1 font-mono text-xs text-slate-500"><?= $escape($record['kode_barang']); ?></p></td>
											<td class="px-4 py-3.5 tabular-nums" data-sort-value="<?= (int) $record['stok_sistem']; ?>"><?= number_format((int) $record['stok_sistem']); ?></td>
											<td class="px-4 py-3.5 tabular-nums" data-sort-value="<?= (int) $record['stok_fisik']; ?>"><?= number_format((int) $record['stok_fisik']); ?></td>
											<td class="px-4 py-3.5 font-semibold tabular-nums" data-sort-value="<?= $difference; ?>"><?= $escape($formatDifference($difference)); ?></td>
											<td class="px-4 py-3.5"><span class="inline-flex rounded-md px-2 py-1 text-xs font-semibold <?= $statusClass($difference); ?>"><?= $escape($statusLabel($difference)); ?></span></td>
											<td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-500" data-sort-value="<?= (int) strtotime($record['tanggal_opname']); ?>"><?= $escape(date('d M Y, H:i', strtotime($record['tanggal_opname']))); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php else: ?>
									<tr><td colspan="6" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada hitungan stock opname.</td></tr>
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