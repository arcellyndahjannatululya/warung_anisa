
<?php

require 'config.php';

$page = $_GET['page'] ?? 'dashboard';

// ==============================
// HALAMAN LOGIN
// ==============================

if ($page === 'login') {
    $err = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_token();

        $s = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $s->execute([trim($_POST['username'] ?? '')]);

        $u = $s->fetch();

        if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
            session_regenerate_id(true);

            $_SESSION['uid'] = $u['id'];
            $_SESSION['uname'] = $u['username'];

            header('Location:index.php');
            exit;
        }

        $err = 'Username atau password salah.';
    }
?>

<!doctype html>
<html lang="id">

<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">

<link rel="stylesheet" href="assets/style.css">

<body class="loginbg">

    <main class="login">
        <h1>Warung Annisa</h1>

        <p>Sistem pencatatan stok dan pendapatan</p>

        <?php if ($err): ?>
            <p class="error"><?= e($err) ?></p>
        <?php endif; ?>

        <form method="post">
            <input
                type="hidden"
                name="csrf"
                value="<?= e(token()) ?>"
            >

            <label>Username</label>
            <input name="username" required>

            <label>Password</label>
            <input
                type="password"
                name="password"
                required
            >

            <button class="btn">Masuk</button>
        </form>

        <small>
            Akun awal: admin / admin123 (buat melalui setup.php)
        </small>
    </main>

</body>
</html>

<?php
    exit;
}

// ==============================
// LOGOUT
// ==============================

if ($page === 'logout') {
    session_destroy();

    header('Location:index.php?page=login');
    exit;
}

login_required();

// ==============================
// PROSES FORM
// ==============================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();

    $a = $_POST['action'] ?? '';

    try {

        // Tambah barang
        if ($a === 'product') {
            $n = trim($_POST['name']);
            $c = $_POST['category'];
            $pr = (float) $_POST['price'];
            $st = (int) $_POST['stock'];

            if (
                !$n ||
                !in_array($c, ['Jajanan', 'Ice Cream'], true) ||
                $pr < 0 ||
                $st < 0
            ) {
                throw new Exception('Periksa data barang.');
            }

            $q = $pdo->prepare(
                'INSERT INTO products(name,category,price,stock)
                 VALUES(?,?,?,?)'
            );

            $q->execute([$n, $c, $pr, $st]);

            notice('Barang ditambahkan.');
        }

        // Stok masuk
        if ($a === 'stock') {
            $id = (int) $_POST['product_id'];
            $qty = (int) $_POST['quantity'];

            if ($qty < 1) {
                throw new Exception('Jumlah minimal 1.');
            }

            $pdo->beginTransaction();

            $q = $pdo->prepare(
                'UPDATE products
                 SET stock = stock + ?
                 WHERE id = ?'
            );

            $q->execute([$qty, $id]);

            $q = $pdo->prepare(
                'INSERT INTO stock_movements(product_id,quantity,note)
                 VALUES(?,?,?)'
            );

            $q->execute([
                $id,
                $qty,
                trim($_POST['note'] ?? '')
            ]);

            $pdo->commit();

            notice('Stok masuk dicatat.');
        }

        // Penjualan
        if ($a === 'sell') {
            $id = (int) $_POST['product_id'];
            $qty = (int) $_POST['quantity'];

            if ($qty < 1) {
                throw new Exception('Jumlah minimal 1.');
            }

            $pdo->beginTransaction();

            $q = $pdo->prepare(
                'SELECT *
                 FROM products
                 WHERE id = ?
                 FOR UPDATE'
            );

            $q->execute([$id]);

            $p = $q->fetch();

            if (!$p || $p['stock'] < $qty) {
                throw new Exception(
                    'Barang tidak ditemukan atau stok tidak cukup.'
                );
            }

            $sub = $p['price'] * $qty;

            $inv = 'INV-' .
                date('YmdHis') .
                '-' .
                random_int(100, 999);

            $q = $pdo->prepare(
                'INSERT INTO sales(invoice_no,total)
                 VALUES(?,?)'
            );

            $q->execute([$inv, $sub]);

            $sid = $pdo->lastInsertId();

            $q = $pdo->prepare(
                'INSERT INTO sale_items
                 (sale_id,product_id,quantity,price,subtotal)
                 VALUES(?,?,?,?,?)'
            );

            $q->execute([
                $sid,
                $id,
                $qty,
                $p['price'],
                $sub
            ]);

            $q = $pdo->prepare(
                'UPDATE products
                 SET stock = stock - ?
                 WHERE id = ?'
            );

            $q->execute([$qty, $id]);

            $pdo->commit();

            notice("Penjualan tersimpan: $inv");
        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        notice($e->getMessage(), 'error');
    }

    header(
        'Location:index.php?page=' .
        urlencode($_POST['back'] ?? 'dashboard')
    );

    exit;
}

// ==============================
// PENGAMBILAN DATA
// ==============================

$note = $_SESSION['notice'] ?? null;

unset($_SESSION['notice']);

$products = $pdo->query(
    'SELECT *
     FROM products
     ORDER BY category,name'
)->fetchAll();

$date = $_GET['date'] ?? date('Y-m-d');

// Query pendapatan harian
$sql = "
    SELECT
        p.category,
        SUM(i.quantity) qty,
        SUM(i.subtotal) income
    FROM sale_items i
    JOIN sales s ON s.id = i.sale_id
    JOIN products p ON p.id = i.product_id
    WHERE DATE(s.created_at) = ?
    GROUP BY p.category
";

$q = $pdo->prepare($sql);
$q->execute([$date]);

$sum = [
    'Jajanan' => [
        'qty' => 0,
        'income' => 0
    ],

    'Ice Cream' => [
        'qty' => 0,
        'income' => 0
    ]
];

foreach ($q as $r) {
    $sum[$r['category']] = $r;
}

$total = $sum['Jajanan']['income'] +
         $sum['Ice Cream']['income'];

// Fungsi navigasi
function nav($p, $v) {
    return $p === $v ? 'active' : '';
}

?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width,initial-scale=1"
    >

    <title>Warung Annisa</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

    <!-- SIDEBAR -->

    <aside>
        <h2>🍦 Warung Annisa</h2>

        <small>Panel Pengelola</small>

        <nav>
            <a
                class="<?= nav($page, 'dashboard') ?>"
                href="index.php"
            >
                Dashboard
            </a>

            <a
                class="<?= nav($page, 'products') ?>"
                href="?page=products"
            >
                Data Barang
            </a>

            <a
                class="<?= nav($page, 'stock') ?>"
                href="?page=stock"
            >
                Stok Masuk
            </a>

            <a
                class="<?= nav($page, 'sales') ?>"
                href="?page=sales"
            >
                Penjualan
            </a>

            <a
                class="<?= nav($page, 'report') ?>"
                href="?page=report"
            >
                Laporan Harian
            </a>
        </nav>

        <a class="logout" href="?page=logout">
            Keluar
        </a>
    </aside>

    <!-- KONTEN UTAMA -->

    <main class="content">

        <header>
            <div>
                <small>Sistem Informasi Penjualan</small>

                <h1>
                    <?= e([
                        'dashboard' => 'Dashboard',
                        'products' => 'Data Barang',
                        'stock' => 'Stok Masuk',
                        'sales' => 'Transaksi Penjualan',
                        'report' => 'Laporan Harian'
                    ][$page] ?? 'Warung Annisa') ?>
                </h1>
            </div>

            <span><?= date('d/m/Y') ?></span>
        </header>

        <!-- NOTIFIKASI -->

        <?php if ($note): ?>
            <p class="notice <?= e($note['t']) ?>">
                <?= e($note['m']) ?>
            </p>
        <?php endif; ?>

        <!-- DASHBOARD -->

        <?php if ($page === 'dashboard'): ?>

            <section class="cards">

                <div>
                    <small>Total Pendapatan Hari Ini</small>
                    <h2><?= rp($total) ?></h2>
                </div>

                <div>
                    <small>Pendapatan Jajanan</small>
                    <h2><?= rp($sum['Jajanan']['income']) ?></h2>
                    <small><?= $sum['Jajanan']['qty'] ?> item</small>
                </div>

                <div>
                    <small>Pendapatan Ice Cream</small>
                    <h2><?= rp($sum['Ice Cream']['income']) ?></h2>
                    <small><?= $sum['Ice Cream']['qty'] ?> item</small>
                </div>

                <div>
                    <small>Total Stok</small>
                    <h2>
                        <?= $pdo->query(
                            'SELECT COALESCE(SUM(stock),0) FROM products'
                        )->fetchColumn() ?>
                    </h2>
                </div>

            </section>

        <?php endif; ?>

        <!-- DATA BARANG -->

        <?php if ($page === 'products'): ?>

            <section class="panel">
                <h2>Tambah Barang</h2>

                <form method="post">

                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= e(token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="product"
                    >

                    <input
                        type="hidden"
                        name="back"
                        value="products"
                    >

                    <label>Nama barang</label>
                    <input name="name" required>

                    <label>Kategori</label>

                    <select name="category">
                        <option>Jajanan</option>
                        <option>Ice Cream</option>
                    </select>

                    <label>Harga jual</label>

                    <input
                        type="number"
                        name="price"
                        min="0"
                        required
                    >

                    <label>Stok awal</label>

                    <input
                        type="number"
                        name="stock"
                        min="0"
                        value="0"
                        required
                    >

                    <button class="btn">Simpan</button>

                </form>
            </section>

        <?php endif; ?>

        <!-- STOK MASUK -->

        <?php if ($page === 'stock'): ?>

            <section class="panel">
                <h2>Catat Stok Masuk</h2>

                <form method="post">

                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= e(token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="stock"
                    >

                    <input
                        type="hidden"
                        name="back"
                        value="stock"
                    >

                    <label>Barang</label>

                    <select name="product_id">

                        <?php foreach ($products as $p): ?>

                            <option value="<?= $p['id'] ?>">
                                <?= e($p['name']) ?>
                                (stok <?= $p['stock'] ?>)
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <label>Jumlah masuk</label>

                    <input
                        type="number"
                        name="quantity"
                        min="1"
                        required
                    >

                    <label>Keterangan</label>
                    <input name="note">

                    <button class="btn">Simpan Stok</button>

                </form>
            </section>

        <?php endif; ?>

        <!-- PENJUALAN -->

        <?php if ($page === 'sales'): ?>

            <section class="panel">
                <h2>Catat Penjualan</h2>

                <form method="post">

                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= e(token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="sell"
                    >

                    <input
                        type="hidden"
                        name="back"
                        value="sales"
                    >

                    <label>Barang</label>

                    <select name="product_id">

                        <?php foreach ($products as $p): ?>

                            <option value="<?= $p['id'] ?>">
                                <?= e($p['name']) ?>
                                — <?= e($p['category']) ?>
                                — stok <?= $p['stock'] ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <label>Jumlah terjual</label>

                    <input
                        type="number"
                        name="quantity"
                        min="1"
                        required
                    >

                    <button class="btn">Simpan Penjualan</button>

                </form>
            </section>

        <?php endif; ?>

        <!-- LAPORAN HARIAN -->

        <?php if ($page === 'report'): ?>

            <section class="panel">
                <h2>Rekap Pendapatan Harian</h2>

                <form method="get" class="dateform">

                    <input
                        type="hidden"
                        name="page"
                        value="report"
                    >

                    <input
                        type="date"
                        name="date"
                        value="<?= e($date) ?>"
                    >

                    <button class="btn">Tampilkan</button>

                </form>

                <div class="cards">

                    <div>
                        <small>Pendapatan Jajanan</small>

                        <h2>
                            <?= rp($sum['Jajanan']['income']) ?>
                        </h2>

                        <small>
                            <?= $sum['Jajanan']['qty'] ?> item
                        </small>
                    </div>

                    <div>
                        <small>Pendapatan Ice Cream</small>

                        <h2>
                            <?= rp($sum['Ice Cream']['income']) ?>
                        </h2>

                        <small>
                            <?= $sum['Ice Cream']['qty'] ?> item
                        </small>
                    </div>

                    <div>
                        <small>Total Pendapatan</small>
                        <h2><?= rp($total) ?></h2>
                    </div>

                </div>
            </section>

        <?php endif; ?>

        <!-- DAFTAR BARANG DAN STOK -->

        <?php if (in_array($page, ['dashboard', 'products'])): ?>

            <section class="panel">
                <h2>Daftar Barang dan Stok</h2>

                <div class="tablewrap">

                    <table>

                        <tr>
                            <th>Nama Barang</th>
                            <th>Kategori</th>
                            <th>Harga</th>
                            <th>Stok</th>
                        </tr>

                        <?php foreach ($products as $p): ?>

                            <tr>
                                <td><?= e($p['name']) ?></td>
                                <td><?= e($p['category']) ?></td>
                                <td><?= rp($p['price']) ?></td>
                                <td><?= $p['stock'] ?></td>
                            </tr>

                        <?php endforeach; ?>

                    </table>

                </div>
            </section>

        <?php endif; ?>

        <!-- RINCIAN TRANSAKSI -->

        <?php if (in_array($page, ['sales', 'report'])): ?>

            <section class="panel">
                <h2>Rincian Transaksi Terbaru</h2>

                <div class="tablewrap">

                    <table>

                        <tr>
                            <th>Tanggal</th>
                            <th>Nota</th>
                            <th>Barang</th>
                            <th>Kategori</th>
                            <th>Jumlah</th>
                            <th>Subtotal</th>
                        </tr>

                        <?php

                        $d = $pdo->prepare(
                            'SELECT
                                s.created_at,
                                s.invoice_no,
                                p.name,
                                p.category,
                                i.quantity,
                                i.subtotal
                             FROM sale_items i
                             JOIN sales s ON s.id = i.sale_id
                             JOIN products p ON p.id = i.product_id
                             WHERE DATE(s.created_at) = ?
                             ORDER BY s.created_at DESC'
                        );

                        $d->execute([$date]);

                        foreach ($d as $r):

                        ?>

                            <tr>
                                <td><?= e($r['created_at']) ?></td>
                                <td><?= e($r['invoice_no']) ?></td>
                                <td><?= e($r['name']) ?></td>
                                <td><?= e($r['category']) ?></td>
                                <td><?= $r['quantity'] ?></td>
                                <td><?= rp($r['subtotal']) ?></td>
                            </tr>

                        <?php endforeach; ?>

                    </table>

                </div>
            </section>

        <?php endif; ?>

        <!-- FOOTER -->

        <footer>
            Prototype Sistem Informasi Warung Annisa · PHP & MySQL
        </footer>

    </main>

</body>
</html>
