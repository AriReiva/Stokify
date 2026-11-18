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
    password VARCHAR(255) NOT NULL,
    tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    role INT NOT NULL,
    alamat TEXT,
    FOREIGN KEY (role) REFERENCES roles(id)
);

-- Tabel Master Barang
CREATE TABLE IF NOT EXISTS barang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_barang VARCHAR(50) UNIQUE NOT NULL,
    nama_barang VARCHAR(100) NOT NULL,
    kategori VARCHAR(50) NOT NULL,
    prefix_kategori VARCHAR(10) NOT NULL,
    stok INT NOT NULL DEFAULT 0,
    satuan VARCHAR(20) NOT NULL,
    harga_beli DECIMAL(15, 2) NOT NULL DEFAULT 0,
    harga_jual DECIMAL(15, 2) NOT NULL DEFAULT 0,
    tanggal_ditambahkan TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabel Transaksi Barang Masuk & Keluar
CREATE TABLE IF NOT EXISTS transaksi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_barang VARCHAR(50) NOT NULL,
    tipe_transaksi ENUM('MASUK', 'KELUAR', 'RETURN') NOT NULL,
    jumlah INT NOT NULL,
    harga_satuan DECIMAL(15, 2) NOT NULL DEFAULT 0,
    subtotal DECIMAL(15, 2) NOT NULL DEFAULT 0,
    keterangan TEXT,
    tanggal_transaksi TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kode_barang) REFERENCES barang(kode_barang) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS pesanan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_pesanan VARCHAR(50) UNIQUE NOT NULL,
    nama_pemesan VARCHAR(100) NOT NULL,   
    id_admin INT NOT NULL,                    
    status ENUM('PENDING', 'DIPROSES', 'MENUNGGU_PEMERIKSAAN', 'SELESAI', 'DIBATALKAN') NOT NULL DEFAULT 'PENDING',
    catatan TEXT,
    id_operator INT NULL,
    id_checker INT NULL,
    tanggal_pesanan TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    tanggal_selesai TIMESTAMP NULL,
    tanggal_diperiksa TIMESTAMP NULL,
    catatan_pemeriksaan TEXT,
    FOREIGN KEY (id_admin) REFERENCES user(id),
    FOREIGN KEY (id_operator) REFERENCES `user`(id),
    FOREIGN KEY (id_checker) REFERENCES `user`(id)
);

-- 2. Tabel Detail Item Pesanan
CREATE TABLE IF NOT EXISTS detail_pesanan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pesanan INT NOT NULL,
    kode_barang VARCHAR(50) NOT NULL,
    jumlah_diminta INT NOT NULL,
    jumlah_diambil INT NOT NULL DEFAULT 0,
    status ENUM('BELUM', 'SELESAI', 'DIBATALKAN') NOT NULL DEFAULT 'BELUM',
    FOREIGN KEY (id_pesanan) REFERENCES pesanan(id) ON DELETE CASCADE,
    FOREIGN KEY (kode_barang) REFERENCES barang(kode_barang)
);

CREATE TABLE IF NOT EXISTS retur_pesanan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_retur VARCHAR(50) UNIQUE NOT NULL,
    id_pesanan INT NOT NULL,
    id_checker INT NOT NULL,
    alasan TEXT NOT NULL,
    tanggal_retur TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_pesanan) REFERENCES pesanan(id),
    FOREIGN KEY (id_checker) REFERENCES `user`(id)
);

CREATE TABLE IF NOT EXISTS detail_retur_pesanan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_retur INT NOT NULL,
    id_detail_pesanan INT NOT NULL,
    jumlah INT NOT NULL,
    UNIQUE KEY uq_retur_detail (id_retur, id_detail_pesanan),
    FOREIGN KEY (id_retur) REFERENCES retur_pesanan(id) ON DELETE CASCADE,
    FOREIGN KEY (id_detail_pesanan) REFERENCES detail_pesanan(id)
);

ALTER TABLE transaksi 
ADD COLUMN id_pesanan INT NULL,
ADD COLUMN id_detail_pesanan INT NULL,
ADD COLUMN id_detail_retur INT NULL,
ADD FOREIGN KEY (id_pesanan) REFERENCES pesanan(id) ON DELETE SET NULL,
ADD FOREIGN KEY (id_detail_pesanan) REFERENCES detail_pesanan(id) ON DELETE SET NULL,
ADD FOREIGN KEY (id_detail_retur) REFERENCES detail_retur_pesanan(id) ON DELETE SET NULL;