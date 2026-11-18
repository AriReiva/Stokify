<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    http_response_code(404);
    exit('Barang tidak ditemukan.');
}

$find = $pdo->prepare('SELECT id, kode_barang, nama_barang, kategori, prefix_kategori, stok, satuan, harga_beli, harga_jual FROM barang WHERE id = ?');
$find->execute([$id]);
$form = $find->fetch(PDO::FETCH_ASSOC);
if (!$form) {
    http_response_code(404);
    exit('Barang tidak ditemukan.');
}

$errors = [];
$saved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors['general'] = 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.';
    } else {
        foreach (['kode_barang', 'nama_barang', 'kategori', 'prefix_kategori', 'stok', 'satuan'] as $field) {
            $form[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        foreach (['harga_beli', 'harga_jual'] as $field) {
            $form[$field] = trim((string) ($_POST[$field] ?? ''));
        }

        if ($form['kode_barang'] === '' || strlen($form['kode_barang']) > 50 || !preg_match('/^[\x20-\x7E]+$/D', $form['kode_barang'])) {
            $errors['kode_barang'] = 'Gunakan 1-50 karakter ASCII yang dapat dicetak agar SKU bisa dijadikan barcode.';
        }
        if ($form['nama_barang'] === '' || strlen($form['nama_barang']) > 100) {
            $errors['nama_barang'] = 'Nama barang wajib diisi dan maksimal 100 karakter.';
        }
        if ($form['kategori'] === '' || strlen($form['kategori']) > 50) {
            $errors['kategori'] = 'Kategori wajib diisi dan maksimal 50 karakter.';
        }
        if ($form['prefix_kategori'] === '' || strlen($form['prefix_kategori']) > 10) {
            $errors['prefix_kategori'] = 'Prefix wajib diisi dan maksimal 10 karakter.';
        }
        if (filter_var($form['stok'], FILTER_VALIDATE_INT) === false || (int) $form['stok'] < 0) {
            $errors['stok'] = 'Stok harus berupa angka nol atau lebih.';
        }
        if ($form['satuan'] === '' || strlen($form['satuan']) > 20) {
            $errors['satuan'] = 'Satuan wajib diisi dan maksimal 20 karakter.';
        }
        foreach (['harga_beli' => 'Harga beli', 'harga_jual' => 'Harga jual'] as $field => $label) {
            if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $form[$field])) {
                $errors[$field] = $label . ' harus berupa angka nol atau lebih dengan maksimal 2 angka desimal.';
            }
        }

        if (!$errors) {
            $duplicate = $pdo->prepare('SELECT COUNT(*) FROM barang WHERE kode_barang = ? AND id <> ?');
            $duplicate->execute([$form['kode_barang'], $id]);
            if ((int) $duplicate->fetchColumn() > 0) {
                $errors['kode_barang'] = 'Kode barang sudah digunakan. Masukkan kode lain.';
            }
        }

        if (!$errors) {
            $oldCodeQuery = $pdo->prepare('SELECT kode_barang FROM barang WHERE id = ?');
            $oldCodeQuery->execute([$id]);
            $oldCode = $oldCodeQuery->fetchColumn();
            if ($form['kode_barang'] !== $oldCode) {
                $linked = $pdo->prepare('SELECT COUNT(*) FROM transaksi WHERE kode_barang = ?');
                $linked->execute([$oldCode]);
                if ((int) $linked->fetchColumn() > 0) {
                    $errors['kode_barang'] = 'SKU tidak dapat diubah karena sudah dipakai pada riwayat transaksi.';
                }
            }
        }

        if (!$errors) {
            try {
                $update = $pdo->prepare('UPDATE barang SET kode_barang = ?, nama_barang = ?, kategori = ?, prefix_kategori = ?, stok = ?, satuan = ?, harga_beli = ?, harga_jual = ? WHERE id = ?');
                $update->execute([
                    $form['kode_barang'],
                    $form['nama_barang'],
                    $form['kategori'],
                    strtoupper($form['prefix_kategori']),
                    (int) $form['stok'],
                    $form['satuan'],
                    $form['harga_beli'],
                    $form['harga_jual'],
                    $id,
                ]);
                header('Location: master_barang.php?status=updated');
                exit;
            } catch (PDOException $exception) {
                $errors['general'] = $exception->getCode() === '23000'
                    ? 'SKU tidak dapat diubah karena sudah terkait dengan data lain.'
                    : 'Perubahan belum dapat disimpan. Silakan coba kembali.';
            }
        }
    }
}

$categories = $pdo->query('SELECT DISTINCT kategori FROM barang ORDER BY kategori ASC')->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Barang - Stokify</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <script src="../assets/barcode_preview.js" defer></script>
    <link rel="stylesheet" href="../assets/app.css?v=<?= filemtime(__DIR__ . '/../assets/app.css'); ?>">
</head>
<body class="bg-slate-50 text-slate-800 font-sans">
    <div class="min-h-screen md:flex">
        <?php require __DIR__ . '/../components/sidebar.php'; ?>
        <main class="min-w-0 flex-1">
            <div class="mx-auto max-w-5xl px-4 py-6 md:px-8 md:py-8">
                <header class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="mb-1 text-xs font-semibold uppercase text-emerald-700">Workspace / Katalog</p>
                        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Edit barang</h1>
                        <p class="mt-1 text-sm text-slate-500">Perbarui identitas barang dan pantau preview labelnya.</p>
                    </div>
                    <a href="master_barang.php" class="text-sm font-semibold text-slate-600 underline decoration-slate-300 underline-offset-4 hover:text-emerald-800">Kembali ke master barang</a>
                </header>

                <?php if ($saved): ?>
                    <div class="mb-5 border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900" role="status">Perubahan untuk <strong><?= $escape($form['nama_barang']); ?></strong> berhasil disimpan.</div>
                <?php endif; ?>
                <?php if (isset($errors['general'])): ?>
                    <p class="mb-5 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"><?= $escape($errors['general']); ?></p>
                <?php endif; ?>

                <form method="POST" class="border-y border-slate-200 bg-white" novalidate>
                    <input type="hidden" name="id" value="<?= (int) $id; ?>">
                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']); ?>">
                    <section class="border-b border-slate-200 px-4 py-6 sm:px-7">
                        <div class="mb-5">
                            <h2 class="text-base font-semibold text-slate-900">Identitas barang</h2>
                            <p class="mt-1 text-sm text-slate-500">Perubahan SKU ditolak jika sudah digunakan pada riwayat transaksi.</p>
                        </div>
                        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(18rem,0.8fr)]">
                            <div class="grid content-start gap-5">
                                <div>
                                    <label for="kode_barang" class="mb-1.5 block text-sm font-medium text-slate-700">Kode barang / SKU <span class="text-red-600">*</span></label>
                                    <input id="kode_barang" name="kode_barang" type="text" value="<?= $escape($form['kode_barang']); ?>" maxlength="50" pattern="[ -~]{1,50}" autocomplete="off" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 font-mono text-sm outline-none transition focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100" aria-describedby="sku-help sku-error">
                                    <p id="sku-help" class="mt-1.5 text-xs text-slate-500">Preview barcode diperbarui saat kode berubah.</p>
                                    <?php if (isset($errors['kode_barang'])): ?><p id="sku-error" class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['kode_barang']); ?></p><?php endif; ?>
                                </div>
                                <div>
                                    <label for="nama_barang" class="mb-1.5 block text-sm font-medium text-slate-700">Nama barang <span class="text-red-600">*</span></label>
                                    <input id="nama_barang" name="nama_barang" type="text" value="<?= $escape($form['nama_barang']); ?>" maxlength="100" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                                    <?php if (isset($errors['nama_barang'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['nama_barang']); ?></p><?php endif; ?>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="kategori" class="mb-1.5 block text-sm font-medium text-slate-700">Kategori <span class="text-red-600">*</span></label>
                                        <input id="kategori" name="kategori" type="text" value="<?= $escape($form['kategori']); ?>" list="category-options" maxlength="50" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                                        <datalist id="category-options"><?php foreach ($categories as $category): ?><option value="<?= $escape($category); ?>"></option><?php endforeach; ?></datalist>
                                        <?php if (isset($errors['kategori'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['kategori']); ?></p><?php endif; ?>
                                    </div>
                                    <div>
                                        <label for="prefix_kategori" class="mb-1.5 block text-sm font-medium text-slate-700">Prefix kategori <span class="text-red-600">*</span></label>
                                        <input id="prefix_kategori" name="prefix_kategori" type="text" value="<?= $escape($form['prefix_kategori']); ?>" maxlength="10" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm uppercase outline-none transition focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                                        <?php if (isset($errors['prefix_kategori'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['prefix_kategori']); ?></p><?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <aside class="flex min-h-56 flex-col justify-between rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 sm:p-5" aria-label="Pratinjau barcode">
                                <div>
                                    <h2 class="text-sm font-semibold text-slate-800">Pratinjau barcode</h2>
                                    <p class="mt-0.5 text-xs text-slate-500">CODE128 · diperbarui langsung</p>
                                </div>
                                <div class="flex min-h-32 flex-1 items-center justify-center py-4">
                                    <svg id="barcode-preview" class="hidden h-auto max-h-32 w-full max-w-sm" role="img" aria-label="Pratinjau barcode SKU"></svg>
                                    <p id="barcode-placeholder" class="max-w-56 text-center text-sm leading-6 text-slate-400">Menyiapkan preview barcode...</p>
                                </div>
                                <p id="barcode-status" class="min-h-4 text-center text-xs text-slate-500" aria-live="polite"></p>
                            </aside>
                        </div>
                    </section>
                    <section class="px-4 py-6 sm:px-7">
                        <div class="mb-5">
                            <h2 class="text-base font-semibold text-slate-900">Stok dan satuan</h2>
                            <p class="mt-1 text-sm text-slate-500">Gunakan transaksi masuk atau keluar untuk mencatat perubahan stok berikutnya.</p>
                        </div>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="stok" class="mb-1.5 block text-sm font-medium text-slate-700">Stok saat ini <span class="text-red-600">*</span></label>
                                <input id="stok" name="stok" type="number" value="<?= $escape($form['stok']); ?>" min="0" step="1" inputmode="numeric" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                                <?php if (isset($errors['stok'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['stok']); ?></p><?php endif; ?>
                            </div>
                            <div>
                                <label for="satuan" class="mb-1.5 block text-sm font-medium text-slate-700">Satuan <span class="text-red-600">*</span></label>
                                <input id="satuan" name="satuan" type="text" value="<?= $escape($form['satuan']); ?>" maxlength="20" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100">
                                <?php if (isset($errors['satuan'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['satuan']); ?></p><?php endif; ?>
                            </div>
                            <div>
                                <label for="harga_beli" class="mb-1.5 block text-sm font-medium text-slate-700">Harga beli <span class="text-red-600">*</span></label>
                                <div class="flex rounded-lg border border-slate-300 focus-within:border-emerald-700 focus-within:ring-2 focus-within:ring-emerald-100">
                                    <span class="flex items-center border-r border-slate-200 px-3 text-sm text-slate-500">Rp</span>
                                    <input id="harga_beli" name="harga_beli" type="number" value="<?= $escape($form['harga_beli']); ?>" min="0" step="0.01" inputmode="decimal" required class="min-w-0 flex-1 border-0 px-3.5 py-2.5 text-sm outline-none">
                                </div>
                                <?php if (isset($errors['harga_beli'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['harga_beli']); ?></p><?php endif; ?>
                            </div>
                            <div>
                                <label for="harga_jual" class="mb-1.5 block text-sm font-medium text-slate-700">Harga jual <span class="text-red-600">*</span></label>
                                <div class="flex rounded-lg border border-slate-300 focus-within:border-emerald-700 focus-within:ring-2 focus-within:ring-emerald-100">
                                    <span class="flex items-center border-r border-slate-200 px-3 text-sm text-slate-500">Rp</span>
                                    <input id="harga_jual" name="harga_jual" type="number" value="<?= $escape($form['harga_jual']); ?>" min="0" step="0.01" inputmode="decimal" required class="min-w-0 flex-1 border-0 px-3.5 py-2.5 text-sm outline-none">
                                </div>
                                <?php if (isset($errors['harga_jual'])): ?><p class="mt-1.5 text-xs text-red-700" role="alert"><?= $escape($errors['harga_jual']); ?></p><?php endif; ?>
                            </div>
                        </div>
                    </section>
                    <footer class="flex flex-col-reverse gap-3 border-t border-slate-200 bg-slate-50 px-4 py-4 sm:flex-row sm:justify-end sm:px-7">
                        <a href="master_barang.php" class="rounded-lg px-4 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-200">Batal</a>
                        <button type="submit" class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2">Simpan perubahan</button>
                    </footer>
                </form>
            </div>
        </main>
    </div>
</body>
</html>