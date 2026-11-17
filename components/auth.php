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
    $moduleDirectories = ['barang', 'notifikasi', 'opname', 'roles', 'transaksi', 'user'];
    $rootPath = in_array($currentDirectory, $moduleDirectories, true) ? '..' : '.';
    header('Location: ' . $rootPath . '/login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}