<?php
require_once __DIR__ . '/session.php';

if (empty($_SESSION['auth_user']['id'])) {
    $scriptName = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($scriptName === 'check.php') {
        http_response_code(401);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['message' => 'Silakan login kembali.']);
        exit;
    }

    $currentDirectory = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $moduleDirectories = ['barang', 'notifikasi', 'opname', 'pesanan', 'roles', 'transaksi', 'user'];
    $rootPath = in_array($currentDirectory, $moduleDirectories, true) ? '..' : '.';
    header('Location: ' . $rootPath . '/login.php');
    exit;
}

function auth_user_can(string $permission): bool
{
    $role = (string) ($_SESSION['auth_user']['role'] ?? '');
    if ($role === 'Kepala Gudang') {
        return true;
    }

    $permissions = [
        'operator' => ['Operator Gudang'],
        'operator_orders' => ['Operator Gudang'],
        'checker' => ['Checker Gudang'],
        'master' => ['Admin Gudang'],
        'pesanan' => ['Admin Gudang'],
        'riwayat' => [],
        'laporan' => [],
    ];

    return in_array($role, $permissions[$permission] ?? [], true);
}

$currentDirectory = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$requiredPermission = match (true) {
    $currentPage === 'operator_pesanan.php' => 'operator_orders',
    in_array($currentPage, ['checker_pesanan.php', 'retur_pesanan.php'], true) => 'checker',
    in_array($currentDirectory, ['barang', 'roles', 'user'], true) => 'master',
    $currentDirectory === 'pesanan' => 'pesanan',
    in_array($currentDirectory, ['transaksi', 'opname'], true) => 'operator',
    $currentPage === 'riwayat.php' => 'riwayat',
    $currentPage === 'laporan.php' => 'laporan',
    default => null,
};

if ($requiredPermission !== null && !auth_user_can($requiredPermission)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Akses ditolak. Role Anda tidak memiliki izin untuk halaman ini.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}