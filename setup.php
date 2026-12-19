
<?php

require 'config.php';

// Memeriksa apakah sudah ada akun pengguna
if (!(int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()) {

    // Membuat akun admin awal
    $s = $pdo->prepare(
        'INSERT INTO users(username, password_hash) VALUES(?, ?)'
    );

    $s->execute([
        'admin',
        password_hash('admin123', PASSWORD_DEFAULT)
    ]);

    $msg = 'Akun admin dibuat.';

} else {

    $msg = 'Akun pengguna sudah tersedia.';
}

?>

<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Setup Warung Annisa</title>
    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

    <main class="login">
        <h1>Setup Warung Annisa</h1>

        <p><?= e($msg) ?></p>

        <p>
            Login awal:
            <b>admin</b> / <b>admin123</b>
        </p>

        <p>Hapus file setup.php setelah selesai.</p>

        <a class="btn" href="index.php?page=login">
            Login
        </a>
    </main>

</body>
</html>
