<?php
require_once __DIR__ . '/../components/auth.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $products = $pdo->query('SELECT id, nama_barang, kode_barang, stok, satuan FROM barang WHERE stok <= 5 ORDER BY stok ASC, nama_barang ASC')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['products' => $products], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (PDOException $exception) {
    http_response_code(500);
    echo json_encode(['message' => 'Stok belum dapat diperiksa.']);
}