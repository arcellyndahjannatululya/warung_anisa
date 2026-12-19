-- Membuat database
CREATE DATABASE IF NOT EXISTS warung_annisa
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;


-- Menggunakan database
USE warung_annisa;


-- Membuat tabel users
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL
);


-- Membuat tabel products
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    category ENUM('Jajanan', 'Ice Cream') NOT NULL,
    price DECIMAL(12,2) NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);


-- Membuat tabel stock_movements
CREATE TABLE IF NOT EXISTS stock_movements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    note VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (product_id)
    REFERENCES products(id)
);


-- Membuat tabel sales
CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_no VARCHAR(40) UNIQUE NOT NULL,
    total DECIMAL(12,2) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);


-- Membuat tabel sale_items
CREATE TABLE IF NOT EXISTS sale_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sale_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    price DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,

    FOREIGN KEY (sale_id)
    REFERENCES sales(id),

    FOREIGN KEY (product_id)
    REFERENCES products(id)
);


-- Memasukkan data awal produk
INSERT IGNORE INTO products (
    id,
    name,
    category,
    price,
    stock
)
VALUES
    (1, 'Ice Cream Cokelat', 'Ice Cream', 5000, 20),
    (2, 'Ice Cream Stroberi', 'Ice Cream', 5000, 15),
    (3, 'Keripik', 'Jajanan', 2000, 30),
    (4, 'Wafer', 'Jajanan', 1500, 25);
