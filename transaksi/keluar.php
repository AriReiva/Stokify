<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$type = 'KELUAR';
$errors = [];
$kode_barang = '';
$jumlah = '';
$keterangan = '';
$notice = null;
$orderId = filter_var($_POST['id_pesanan'] ?? $_GET['pesanan'] ?? null, FILTER_VALIDATE_INT);
$detailId = filter_var($_POST['id_detail'] ?? $_GET['detail'] ?? null, FILTER_VALIDATE_INT);
$hasOrderContext = isset($_POST['id_pesanan'], $_POST['id_detail']) || isset($_GET['pesanan'], $_GET['detail']) || isset($_POST['id_pesanan']) || isset($_GET['pesanan']) || isset($_POST['id_detail']) || isset($_GET['detail']);
$orderContext = null;

if ($hasOrderContext && ($orderId === false || $detailId === false || $orderId < 1 || $detailId < 1)) {
    $errors[] = 'Konteks pesanan tidak lengkap.';
} elseif ($hasOrderContext) {
    $contextQuery = $pdo->prepare('SELECT p.id AS id_pesanan, p.kode_pesanan, p.nama_pemesan, p.status AS status_pesanan, p.id_operator, p.catatan AS catatan_pesanan, p.tanggal_pesanan, d.id AS id_detail, d.kode_barang, d.jumlah_diminta, d.jumlah_diambil, d.status AS status_detail, b.nama_barang, b.stok, b.satuan, b.harga_jual FROM pesanan p INNER JOIN detail_pesanan d ON d.id_pesanan = p.id INNER JOIN barang b ON b.kode_barang = d.kode_barang WHERE p.id = ? AND d.id = ?');
    $contextQuery->execute([$orderId, $detailId]);
    $orderContext = $contextQuery->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$orderContext) {
        $errors[] = 'Detail barang pada pesanan tidak ditemukan.';
    } else {
        $remaining = max(0, (int) $orderContext['jumlah_diminta'] - (int) $orderContext['jumlah_diambil']);
        // $kode_barang = $orderContext['kode_barang'];
        $jumlah = (string) $remaining;
        $keterangan = 'Barang keluar dari pesanan ' . $orderContext['kode_pesanan'] . ' untuk ' . $orderContext['nama_pemesan'];
    }
}
$remainingQuantity = $orderContext
    ? max(0, (int) $orderContext['jumlah_diminta'] - (int) $orderContext['jumlah_diambil'])
    : null;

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
        $quantity = (int) $jumlah;
        try {
            $pdo->beginTransaction();
            $lockedOrderDetail = null;
            if ($hasOrderContext) {
                $lockDetail = $pdo->prepare('SELECT p.id, p.kode_pesanan, p.nama_pemesan, p.status AS status_pesanan, p.id_operator, d.kode_barang, d.jumlah_diminta, d.jumlah_diambil FROM pesanan p INNER JOIN detail_pesanan d ON d.id_pesanan = p.id WHERE p.id = ? AND d.id = ? FOR UPDATE');
                $lockDetail->execute([$orderId, $detailId]);
                $lockedOrderDetail = $lockDetail->fetch(PDO::FETCH_ASSOC);
                if (!$lockedOrderDetail) {
                    throw new DomainException('Detail pesanan tidak ditemukan. Muat ulang halaman pesanan.');
                }
                if (in_array($lockedOrderDetail['status_pesanan'], ['MENUNGGU_PEMERIKSAAN', 'SELESAI', 'DIBATALKAN'], true)) {
                    throw new DomainException('Pesanan ini sudah ditutup dan tidak dapat diproses lagi.');
                }
                if ($lockedOrderDetail['id_operator'] !== null && (int) $lockedOrderDetail['id_operator'] !== (int) $_SESSION['auth_user']['id']) {
                    throw new DomainException('Pesanan ini sedang dikerjakan Operator lain.');
                }
                if ($kode_barang !== $lockedOrderDetail['kode_barang']) {
                    throw new DomainException('Barcode tidak cocok dengan barang pada detail pesanan ini.');
                }
                $remaining = (int) $lockedOrderDetail['jumlah_diminta'] - (int) $lockedOrderDetail['jumlah_diambil'];
                if ($remaining < 1 || $quantity > $remaining) {
                    throw new DomainException('Jumlah keluar melebihi sisa pesanan: ' . number_format(max(0, $remaining)) . '.');
                }
            }

            $productQuery = $pdo->prepare('SELECT kode_barang, nama_barang, stok, satuan, harga_jual FROM barang WHERE kode_barang = ? FOR UPDATE');
            $productQuery->execute([$kode_barang]);
            $product = $productQuery->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                throw new DomainException('Kode barang tidak ditemukan. Periksa kode atau tambahkan barang terlebih dahulu.');
            }

            $currentStock = (int) $product['stok'];
            if ($quantity > $currentStock) {
                throw new DomainException('Stok tidak mencukupi. Stok tersedia: ' . number_format($currentStock) . ' ' . $product['satuan'] . '.');
            }

            $update = $pdo->prepare('UPDATE barang SET stok = ? WHERE kode_barang = ?');
            $update->execute([$currentStock - $quantity, $kode_barang]);
            $unitPrice = (string) $product['harga_jual'];
            $insert = $pdo->prepare('INSERT INTO transaksi (kode_barang, tipe_transaksi, jumlah, harga_satuan, subtotal, keterangan, id_pesanan, id_detail_pesanan) VALUES (?, ?, ?, ?, ROUND(CAST(? AS DECIMAL(15, 2)) * ?, 2), ?, ?, ?)');
            $transactionNote = $keterangan !== ''
                ? $keterangan
                : ($lockedOrderDetail ? 'Barang keluar dari pesanan ' . $lockedOrderDetail['kode_pesanan'] . ' untuk ' . $lockedOrderDetail['nama_pemesan'] : null);
            $insert->execute([$kode_barang, $type, $quantity, $unitPrice, $unitPrice, $quantity, $transactionNote, $hasOrderContext ? $orderId : null, $hasOrderContext ? $detailId : null]);
            if ($lockedOrderDetail) {
                $updateDetail = $pdo->prepare("UPDATE detail_pesanan SET status = CASE WHEN jumlah_diambil + ? >= jumlah_diminta THEN 'SELESAI' ELSE 'BELUM' END, jumlah_diambil = jumlah_diambil + ? WHERE id = ?");
                $updateDetail->execute([$quantity, $quantity, $detailId]);
                $unfinishedQuery = $pdo->prepare("SELECT COUNT(*) FROM detail_pesanan WHERE id_pesanan = ? AND status <> 'SELESAI'");
                $unfinishedQuery->execute([$orderId]);
                if ((int) $unfinishedQuery->fetchColumn() === 0) {
                    $updateOrder = $pdo->prepare("UPDATE pesanan SET status = 'MENUNGGU_PEMERIKSAAN', id_operator = COALESCE(id_operator, ?), id_checker = NULL, tanggal_diperiksa = NULL, catatan_pemeriksaan = NULL WHERE id = ?");
                    $updateOrder->execute([(int) $_SESSION['auth_user']['id'], $orderId]);
                } else {
                    $updateOrder = $pdo->prepare("UPDATE pesanan SET status = 'DIPROSES', id_operator = COALESCE(id_operator, ?) WHERE id = ?");
                    $updateOrder->execute([(int) $_SESSION['auth_user']['id'], $orderId]);
                }
            }
            $pdo->commit();

            if ($hasOrderContext) {
                header('Location: ../pesanan/operator_pesanan.php?detail=' . $orderId . '&processed=1');
            } else {
                $_SESSION['transaction_notice'] = $product['nama_barang'] . ' · ' . number_format($quantity) . ' ' . $product['satuan'];
                header('Location: keluar.php');
            }
            exit;
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Transaksi belum dapat disimpan. Silakan coba kembali.';
        }
    }
}

if (isset($_SESSION['transaction_notice'])) {
    $notice = (string) $_SESSION['transaction_notice'];
    unset($_SESSION['transaction_notice']);
}

$recentQuery = $pdo->prepare('SELECT t.jumlah, t.harga_satuan, t.subtotal, t.id_pesanan, t.keterangan, t.tanggal_transaksi, b.nama_barang, b.kode_barang, b.satuan, p.kode_pesanan FROM transaksi t JOIN barang b ON b.kode_barang = t.kode_barang LEFT JOIN pesanan p ON p.id = t.id_pesanan WHERE t.tipe_transaksi = ? ORDER BY t.tanggal_transaksi DESC, t.id DESC');
$recentQuery->execute([$type]);
$recent_transactions = $recentQuery->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barang Keluar - Stokify</title>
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
                    <p class="mb-1 text-xs font-semibold uppercase text-rose-700">Workspace / Transaksi stok</p>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Barang keluar</h1>
                    <p class="mt-1 text-sm text-slate-500">Catat pengeluaran barang dari stok yang tersedia.</p>
                </header>

                <?php if ($orderContext): ?>
                    <section class="mb-6 border-y border-rose-200 bg-white" aria-labelledby="order-context-heading">
                        <div class="flex flex-col gap-3 border-b border-rose-100 px-4 py-4 sm:flex-row sm:items-start sm:justify-between sm:px-5">
                            <div><p class="text-xs font-semibold uppercase text-rose-700">Pemenuhan pesanan</p><h2 id="order-context-heading" class="mt-1 text-base font-semibold text-slate-900">Pesanan #<?= (int) $orderContext['id_pesanan']; ?> · <?= $escape($orderContext['kode_pesanan']); ?></h2><p class="mt-1 text-sm text-slate-600">Pemesan: <strong class="text-slate-900"><?= $escape($orderContext['nama_pemesan']); ?></strong></p></div>
                            <a href="../pesanan/operator_pesanan.php?detail=<?= (int) $orderContext['id_pesanan']; ?>" class="text-sm font-semibold text-rose-800 underline decoration-rose-300 underline-offset-4">Kembali ke detail pesanan</a>
                        </div>
                        <dl class="grid gap-x-6 gap-y-4 px-4 py-4 sm:grid-cols-2 sm:px-5 lg:grid-cols-4">
                            <div><dt class="text-xs font-medium text-slate-500">Tanggal pesanan dibuat</dt><dd class="mt-1 text-sm text-slate-800"><?= $escape(date('d M Y, H:i', strtotime($orderContext['tanggal_pesanan']))); ?></dd></div>
                            <div><dt class="text-xs font-medium text-slate-500">Nama barang</dt><dd class="mt-1 text-sm font-semibold text-slate-900"><?= $escape($orderContext['nama_barang']); ?></dd></div>
                            <div><dt class="text-xs font-medium text-slate-500">Kode barang</dt><dd class="mt-1 font-mono text-sm text-slate-800"><?= $escape($orderContext['kode_barang']); ?></dd></div>
                            <div><dt class="text-xs font-medium text-slate-500">Jumlah diminta / sisa</dt><dd class="mt-1 text-sm font-semibold tabular-nums text-slate-900"><?= number_format((int) $orderContext['jumlah_diminta']); ?> / <?= number_format($remainingQuantity); ?> <?= $escape($orderContext['satuan']); ?></dd></div>
                            <div class="sm:col-span-2 lg:col-span-4"><dt class="text-xs font-medium text-slate-500">Keterangan pesanan</dt><dd class="mt-1 text-sm text-slate-700"><?= $orderContext['catatan_pesanan'] !== null && $orderContext['catatan_pesanan'] !== '' ? nl2br($escape($orderContext['catatan_pesanan'])) : 'Tidak ada catatan pesanan'; ?></dd></div>
                        </dl>
                    </section>
                <?php endif; ?>

                <?php if ($notice): ?>
                    <div class="mb-6 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">Transaksi tersimpan: <?= $escape($notice); ?>.</div>
                <?php endif; ?>
                <?php if ($errors): ?>
                    <div class="mb-6 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                        <?php foreach ($errors as $error): ?><p><?= $escape($error); ?></p><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($orderContext && ($remainingQuantity < 1 || in_array($orderContext['status_pesanan'], ['SELESAI', 'DIBATALKAN'], true))): ?>
                    <div class="mb-6 border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">Pesanan ini sudah ditutup atau jumlahnya sudah terpenuhi. Tidak ada barang yang dapat dikeluarkan lagi.</div>
                <?php else: ?>
                <section class="mb-8 border-y border-slate-200 bg-white" aria-labelledby="transaction-heading">
                    <div class="border-b border-slate-200 px-4 py-4 sm:px-6">
                        <h2 id="transaction-heading" class="text-base font-semibold text-slate-900"><?= $orderContext ? 'Scan barang pesanan' : 'Catat barang keluar'; ?></h2>
                        <p class="mt-1 text-sm text-slate-500"><?= $orderContext ? 'Pastikan barcode sesuai dengan kode item di atas. Jumlah dibatasi oleh sisa pesanan dan stok.' : 'Scan barcode atau ketik kode barang, lalu masukkan jumlah.'; ?></p>
                    </div>
                    <form method="POST" class="grid gap-4 px-4 py-5 sm:grid-cols-[minmax(0,1.3fr)_minmax(10rem,0.6fr)_minmax(12rem,1fr)_auto] sm:items-end sm:px-6">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                        <?php if ($hasOrderContext): ?><input type="hidden" name="id_pesanan" value="<?= (int) $orderId; ?>"><input type="hidden" name="id_detail" value="<?= (int) $detailId; ?>"><?php endif; ?>
                        <div>
                            <label for="kode_barang" class="mb-1.5 block text-sm font-medium text-slate-700">Kode barang / barcode</label>
                            <div class="flex gap-2">
                                <input id="kode_barang" name="kode_barang" type="text" value="<?= $escape($kode_barang); ?>" maxlength="50" autocomplete="off" required <?= $orderContext ? 'readonly data-expected-code="' . $escape($orderContext['kode_barang']) . '"' : ''; ?> class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3.5 py-2.5 font-mono text-sm outline-none focus:border-rose-700 focus:ring-2 focus:ring-rose-100 read-only:bg-slate-50" placeholder="SKU dari hasil scan">
                                <button id="open-barcode-scan" type="button" class="shrink-0 rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-rose-700 hover:text-rose-800">Buka kamera</button>
                            </div>
                            <p id="barcode-scan-support" class="mt-1.5 text-xs text-slate-500" aria-live="polite">Scan memakai kamera. Izinkan akses kamera saat diminta.</p>
                        </div>
                        <div>
                            <label for="jumlah" class="mb-1.5 block text-sm font-medium text-slate-700">Jumlah keluar<?= $orderContext ? ' (maksimal sisa)' : ''; ?></label>
                            <input id="jumlah" name="jumlah" type="number" value="<?= $escape($jumlah); ?>" min="1" max="<?= $orderContext ? $remainingQuantity : 2147483647; ?>" step="1" inputmode="numeric" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-rose-700 focus:ring-2 focus:ring-rose-100" placeholder="1">
                        </div>
                        <div>
                            <label for="keterangan" class="mb-1.5 block text-sm font-medium text-slate-700">Keterangan <span class="font-normal text-slate-400">(opsional)</span></label>
                            <input id="keterangan" name="keterangan" type="text" value="<?= $escape($keterangan); ?>" maxlength="2000" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-rose-700 focus:ring-2 focus:ring-rose-100" placeholder="Catatan pengeluaran">
                        </div>
                        <button type="submit" class="rounded-lg bg-rose-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-600 focus:ring-offset-2">Simpan barang keluar</button>
                    </form>
                    <dialog id="barcode-scan-dialog" class="w-[min(94vw,36rem)] rounded-lg border border-slate-200 p-0 shadow-xl backdrop:bg-slate-950/60">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                            <h2 class="text-base font-semibold text-slate-900">Scan barcode barang</h2>
                            <div class="flex items-center gap-2">
                                <button id="flip-scan-camera" type="button" disabled class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:border-rose-700 hover:text-rose-800 disabled:cursor-not-allowed disabled:opacity-50">Balik kamera</button>
                                <button id="close-barcode-scan" type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tutup</button>
                            </div>
                        </div>
                        <div class="p-4">
                            <div class="relative overflow-hidden rounded-md bg-black"><div id="barcode-camera" class="w-full"></div></div>
                            <p id="barcode-scan-status" class="mt-3 min-h-5 text-sm text-slate-600" role="status" aria-live="polite">Arahkan barcode ke kamera.</p>
                        </div>
                    </dialog>
                </section>
                <?php endif; ?>

                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-labelledby="recent-heading">
                    <div class="border-b border-slate-200 px-4 py-3 sm:px-5"><h2 id="recent-heading" class="text-sm font-semibold text-slate-800">Riwayat barang keluar</h2></div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1080px] border-collapse text-left" data-table-tools data-page-size="10" data-page-sizes="10,25,50,100" data-date-column="7">
                            <thead><tr class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500"><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Jumlah</th><th class="px-4 py-3">Harga satuan</th><th class="px-4 py-3">Subtotal</th><th class="px-4 py-3">Pesanan</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3">Waktu</th></tr></thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if ($recent_transactions): ?>
                                    <?php foreach ($recent_transactions as $transaction): ?>
                                        <tr>
                                            <td class="px-4 py-3.5"><p class="font-semibold text-slate-900"><?= $escape($transaction['nama_barang']); ?></p><p class="mt-1 font-mono text-xs text-slate-500"><?= $escape($transaction['kode_barang']); ?></p></td>
                                            <td class="whitespace-nowrap px-4 py-3.5 font-semibold tabular-nums text-rose-700" data-sort-value="<?= -((int) $transaction['jumlah']); ?>">-<?= number_format((int) $transaction['jumlah']); ?> <span class="text-xs font-normal text-slate-500"><?= $escape($transaction['satuan']); ?></span></td>
                                            <td class="whitespace-nowrap px-4 py-3.5 tabular-nums text-slate-600">Rp <?= number_format((float) $transaction['harga_satuan'], 2, ',', '.'); ?></td>
                                            <td class="whitespace-nowrap px-4 py-3.5 font-semibold tabular-nums text-slate-800">Rp <?= number_format((float) $transaction['subtotal'], 2, ',', '.'); ?></td>
                                            <td class="px-4 py-3.5 font-mono text-xs text-slate-600"><?= $escape($transaction['kode_pesanan'] ?: '—'); ?></td>
                                            <td class="px-4 py-3.5 text-slate-600"><?= $escape($transaction['keterangan'] ?: '—'); ?></td>
                                            <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-500" data-sort-value="<?= (int) strtotime($transaction['tanggal_transaksi']); ?>" data-date="<?= $escape(date('Y-m-d', strtotime($transaction['tanggal_transaksi']))); ?>"><?= $escape(date('d M Y, H:i', strtotime($transaction['tanggal_transaksi']))); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="7" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada transaksi barang keluar.</td></tr>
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