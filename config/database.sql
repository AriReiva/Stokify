CREATE DATABASE IF NOT EXISTS db_gudangin;
USE db_gudangin;

-- Tabel Master Role
CREATE TABLE IF NOT EXISTS roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role VARCHAR(50) NOT NULL UNIQUE
);

-- Tabel Master User
CREATE TABLE IF NOT EXISTS `user` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    role INT NOT NULL,
    alamat TEXT,
    FOREIGN KEY (role) REFERENCES roles(id)
);

SET @has_old_password_column = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME = 'pw'
);
SET @rename_password_column = IF(
    @has_old_password_column > 0,
    'ALTER TABLE `user` CHANGE COLUMN `pw` `password` VARCHAR(255) NOT NULL',
    'SELECT 1'
);
PREPARE rename_password_statement FROM @rename_password_column;
EXECUTE rename_password_statement;
DEALLOCATE PREPARE rename_password_statement;

-- Tabel Master Barang
CREATE TABLE IF NOT EXISTS barang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_barang VARCHAR(50) UNIQUE NOT NULL,
    nama_barang VARCHAR(100) NOT NULL,
    kategori VARCHAR(50) NOT NULL,
    prefix_kategori VARCHAR(10) NOT NULL,
    stok INT NOT NULL DEFAULT 0,
    satuan VARCHAR(20) NOT NULL,
    tanggal_ditambahkan TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabel Transaksi Barang Masuk & Keluar
CREATE TABLE IF NOT EXISTS transaksi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_barang VARCHAR(50) NOT NULL,
    tipe_transaksi ENUM('MASUK', 'KELUAR') NOT NULL,
    jumlah INT NOT NULL,
    keterangan TEXT,
    tanggal_transaksi TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kode_barang) REFERENCES barang(kode_barang) ON DELETE CASCADE
);

