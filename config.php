<?php

// Memulai session
session_start();


// Konfigurasi database
$host = getenv('DB_HOST') ?: 'localhost';
$db = getenv('DB_NAME') ?: 'warung_annisa';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') ?: '';


// Koneksi database
try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

} catch (PDOException $e) {
    http_response_code(500);

    exit(
        'Koneksi database gagal. Periksa pengaturan database pada config.php.'
    );
}


// Fungsi keamanan untuk menampilkan data
function e($v) {
    return htmlspecialchars(
        (string) $v,
        ENT_QUOTES,
        'UTF-8'
    );
}


// Fungsi format mata uang Rupiah
function rp($v) {
    return 'Rp ' . number_format(
        (float) $v,
        0,
        ',',
        '.'
    );
}


// Fungsi membuat token CSRF
function token() {

    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf'];
}


// Fungsi memeriksa token CSRF
function check_token() {

    if (!hash_equals(
        $_SESSION['csrf'] ?? '',
        $_POST['csrf'] ?? ''
    )) {
        http_response_code(403);

        exit('Permintaan tidak valid.');
    }
}


// Fungsi memeriksa status login
function login_required() {

    if (empty($_SESSION['uid'])) {
        header('Location: index.php?page=login');
        exit;
    }
}


// Fungsi menampilkan notifikasi
function notice($m, $t = 'success') {

    $_SESSION['notice'] = [
        'm' => $m,
        't' => $t
    ];
}

?>
