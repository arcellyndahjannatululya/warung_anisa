<?php
require 'config.php';

const KATEGORI = ['Jajanan', 'Ice Cream'];
$pages = [
    'products' => 'Data Barang',
    'stock'    => 'Stok Masuk',
    'sales'    => 'Transaksi',
    'report'   => 'Laporan Harian',
];
$page = $_GET['page'] ?? 'products';

if ($page === 'login') {
    if (!empty($_SESSION['uid'])) { header('Location: index.php'); exit; }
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
            header('Location: index.php');
            exit;
        }
        usleep(400000);
        $err = 'Username atau password salah.';
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Warung Annisa</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body>
<section id="login">
  <form class="box" method="post">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <h1>Warung Annisa</h1>
    <p>Masuk untuk mencatat stok dan penjualan.</p>
    <label for="u">Username</label><input id="u" name="username" autocomplete="username" required>
    <label for="p">Password</label><input id="p" name="password" type="password" autocomplete="current-password" required>
    <button class="btn full">Masuk</button>
    <div class="err"><?= e($err) ?></div>
  </form>
</section>
</body>
</html>
    <?php
    exit;
}

if ($page === 'logout') {
    session_destroy();
    header('Location: index.php?page=login');
    exit;
}

login_required();
if (!isset($pages[$page])) $page = 'products';

function panjang($s) {
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen(utf8_decode($s));
}

function baca_barang() {
    $nama  = trim($_POST['name'] ?? '');
    $kat   = $_POST['category'] ?? '';
    $harga = trim((string)($_POST['price'] ?? ''));
    $stok  = trim((string)($_POST['stock'] ?? ''));
    if ($stok === '') $stok = '0';
    if ($nama === '' || panjang($nama) > 120)  throw new RuntimeException('Nama barang wajib diisi (maksimal 120 karakter).');
    if (!in_array($kat, KATEGORI, true))         throw new RuntimeException('Kategori tidak valid.');
    if (!ctype_digit($harga))                    throw new RuntimeException('Harga harus berupa angka bulat 0 atau lebih.');
    if (!ctype_digit($stok))                     throw new RuntimeException('Stok harus berupa angka bulat 0 atau lebih.');
    return [$nama, $kat, (int)$harga, (int)$stok];
}

function barang_aktif(PDO $pdo, $id, $lock = false) {
    $q = $pdo->prepare('SELECT * FROM products WHERE id = ? AND is_active = 1' . ($lock ? ' FOR UPDATE' : ''));
    $q->execute([(int)$id]);
    return $q->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $aksi = $_POST['action'] ?? '';
    $back = array_key_exists($_POST['back'] ?? '', $pages) ? $_POST['back'] : 'products';

    try {
        switch ($aksi) {
            case 'product_add':
                [$n, $k, $h, $s] = baca_barang();
                $pdo->prepare('INSERT INTO products(name,category,price,stock) VALUES(?,?,?,?)')->execute([$n, $k, $h, $s]);
                notice('Barang disimpan.');
                break;

            case 'product_edit':
                [$n, $k, $h, $s] = baca_barang();
                if (!barang_aktif($pdo, $_POST['id'] ?? 0)) throw new RuntimeException('Barang tidak ditemukan.');
                $pdo->prepare('UPDATE products SET name=?, category=?, price=?, stock=? WHERE id=? AND is_active=1')
                    ->execute([$n, $k, $h, $s, (int)$_POST['id']]);
                notice('Perubahan disimpan.');
                break;

            case 'product_delete':
                $id = (int)($_POST['id'] ?? 0);
                if (!barang_aktif($pdo, $id)) throw new RuntimeException('Barang tidak ditemukan.');
                $pdo->prepare('UPDATE products SET is_active = 0 WHERE id = ?')->execute([$id]);
                unset($_SESSION['cart'][$id]);
                notice('Barang dihapus.');
                break;

            case 'stock_add':
                $qty = (int)($_POST['quantity'] ?? 0);
                if ($qty < 1) throw new RuntimeException('Pilih barang dan isi jumlah.');
                $pdo->beginTransaction();
                $p = barang_aktif($pdo, $_POST['product_id'] ?? 0, true);
                if (!$p) throw new RuntimeException('Barang tidak ditemukan.');
                $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?')->execute([$qty, $p['id']]);
                $pdo->prepare('INSERT INTO stock_movements(product_id,quantity,created_at) VALUES(?,?,?)')
                    ->execute([$p['id'], $qty, date('Y-m-d H:i:s')]);
                $pdo->commit();
                notice('Stok bertambah.');
                break;

            case 'cart_add':
                $qty = (int)($_POST['quantity'] ?? 0);
                $p = barang_aktif($pdo, $_POST['product_id'] ?? 0);
                if (!$p || $qty < 1) throw new RuntimeException('Pilih barang dan jumlah.');
                $sudah = $_SESSION['cart'][$p['id']] ?? 0;
                if ($sudah + $qty > $p['stock']) throw new RuntimeException('Stok ' . $p['name'] . ' tidak cukup.');
                $_SESSION['cart'][$p['id']] = $sudah + $qty;
                $back = 'sales';
                break;

            case 'cart_remove':
                unset($_SESSION['cart'][(int)($_POST['id'] ?? 0)]);
                break;

            case 'checkout':
                $cart = $_SESSION['cart'] ?? [];
                if (!$cart) throw new RuntimeException('Keranjang masih kosong.');
                ksort($cart);
                $pdo->beginTransaction();
                $baris = []; $total = 0;
                foreach ($cart as $pid => $qty) {
                    $p = barang_aktif($pdo, $pid, true);
                    if (!$p || $p['stock'] < $qty) {
                        throw new RuntimeException('Stok ' . ($p['name'] ?? 'barang') . ' tidak cukup.');
                    }
                    $baris[] = [$p, $qty];
                    $total  += $p['price'] * $qty;
                }
                $inv = 'INV-' . date('YmdHis') . '-' . random_int(100, 999);
                $pdo->prepare('INSERT INTO sales(invoice_no,total,created_at) VALUES(?,?,?)')
                    ->execute([$inv, $total, date('Y-m-d H:i:s')]);
                $sid = $pdo->lastInsertId();
                $insItem = $pdo->prepare('INSERT INTO sale_items(sale_id,product_id,quantity,price,subtotal) VALUES(?,?,?,?,?)');
                $updStok = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
                foreach ($baris as [$p, $qty]) {
                    $insItem->execute([$sid, $p['id'], $qty, $p['price'], $p['price'] * $qty]);
                    $updStok->execute([$qty, $p['id']]);
                }
                $pdo->commit();
                $_SESSION['cart'] = [];
                notice('Transaksi selesai: ' . rp($total));
                $back = 'sales';
                break;
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        notice($ex->getMessage(), 'err');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[warung_annisa] ' . $ex->getMessage());
        notice('Terjadi kesalahan pada server. Coba lagi.', 'err');
    }
    header('Location: index.php?page=' . $back);
    exit;
}

$note = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);

$products = $pdo->query('SELECT * FROM products WHERE is_active = 1 ORDER BY category, name')->fetchAll();
$byId = [];
foreach ($products as $p) $byId[$p['id']] = $p;

$riwayatStok = [];
if ($page === 'stock') {
    $riwayatStok = $pdo->query(
        'SELECT m.created_at, p.name, m.quantity FROM stock_movements m
         JOIN products p ON p.id = m.product_id ORDER BY m.id DESC LIMIT 50'
    )->fetchAll();
}

$cart = [];
$totalCart = 0;
if ($page === 'sales') {
    foreach (($_SESSION['cart'] ?? []) as $pid => $qty) {
        if (!isset($byId[$pid])) { unset($_SESSION['cart'][$pid]); continue; }
        $sub = $byId[$pid]['price'] * $qty;
        $cart[] = ['id' => $pid, 'name' => $byId[$pid]['name'], 'qty' => $qty, 'sub' => $sub];
        $totalCart += $sub;
    }
}

if ($page === 'report') {
    $tgl = $_GET['date'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');

    $q = $pdo->prepare('SELECT COUNT(*) c, COALESCE(SUM(total),0) t FROM sales WHERE DATE(created_at) = ?');
    $q->execute([$tgl]);
    $ringkas = $q->fetch();

    $q = $pdo->prepare(
        'SELECT p.category, SUM(i.quantity) qty, SUM(i.subtotal) income
         FROM sale_items i JOIN sales s ON s.id = i.sale_id JOIN products p ON p.id = i.product_id
         WHERE DATE(s.created_at) = ? GROUP BY p.category'
    );
    $q->execute([$tgl]);
    $kat = ['Jajanan' => 0, 'Ice Cream' => 0];
    $itemTerjual = 0;
    foreach ($q as $r) { $kat[$r['category']] = $r['income']; $itemTerjual += $r['qty']; }

    $q = $pdo->prepare(
        "SELECT TIME_FORMAT(s.created_at,'%H:%i') jam, s.total,
                GROUP_CONCAT(CONCAT(p.name,' x',i.quantity) ORDER BY i.id SEPARATOR ', ') barang
         FROM sales s JOIN sale_items i ON i.sale_id = s.id JOIN products p ON p.id = i.product_id
         WHERE DATE(s.created_at) = ?
         GROUP BY s.id, s.created_at, s.total ORDER BY s.created_at DESC"
    );
    $q->execute([$tgl]);
    $rincian = $q->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Warung Annisa</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body>

<section id="app">
  <header><h2>Warung Annisa</h2><a class="btn sm" href="index.php?page=logout">Keluar</a></header>
  <nav id="nav">
    <?php foreach ($pages as $k => $label): ?>
      <a href="index.php?page=<?= $k ?>" class="<?= $page === $k ? 'on' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <main>

<?php if ($page === 'products'): ?>
    <div class="card">
      <h3>Tambah barang</h3>
      <form class="row" method="post">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="action" value="product_add">
        <input type="hidden" name="back" value="products">
        <div><label for="bNama">Nama barang</label><input id="bNama" name="name" maxlength="120" required></div>
        <div><label for="bKat">Kategori</label>
          <select id="bKat" name="category"><?php foreach (KATEGORI as $k): ?><option><?= e($k) ?></option><?php endforeach; ?></select></div>
        <div><label for="bHarga">Harga (Rp)</label><input id="bHarga" name="price" type="number" min="0" required></div>
        <div><label for="bStok">Stok awal</label><input id="bStok" name="stock" type="number" min="0"></div>
        <button class="btn">Simpan barang</button>
      </form>
    </div>
    <div class="card">
      <h3>Daftar barang</h3>
      <div class="table-wrap"><table>
        <thead><tr><th>Nama</th><th>Kategori</th><th>Harga</th><th>Stok</th><th>Aksi</th></tr></thead>
        <tbody id="tbBarang">
        <?php if (!$products): ?>
          <tr><td colspan="5" class="empty">Belum ada barang. Tambahkan barang pertama di atas.</td></tr>
        <?php endif; ?>
        <?php foreach ($products as $p): ?>
          <tr>
            <td><?= e($p['name']) ?></td>
            <td><span class="tag<?= $p['category'] === 'Ice Cream' ? ' es' : '' ?>"><?= e($p['category']) ?></span></td>
            <td><?= rp($p['price']) ?></td>
            <td class="<?= $p['stock'] <= 5 ? 'low' : '' ?>"><?= (int)$p['stock'] ?></td>
            <td class="act">
              <button type="button" class="btn alt sm" data-aksi="edit"
                data-id="<?= (int)$p['id'] ?>" data-nama="<?= e($p['name']) ?>" data-kat="<?= e($p['category']) ?>"
                data-harga="<?= (int)$p['price'] ?>" data-stok="<?= (int)$p['stock'] ?>">Edit</button>
              <button type="button" class="btn del sm" data-aksi="hapus"
                data-id="<?= (int)$p['id'] ?>" data-nama="<?= e($p['name']) ?>">Hapus</button>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
<?php endif; ?>

<?php if ($page === 'stock'): ?>
    <div class="card">
      <h3>Catat stok masuk</h3>
      <form class="row" method="post">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="action" value="stock_add">
        <input type="hidden" name="back" value="stock">
        <div><label for="sBarang">Barang</label>
          <select id="sBarang" name="product_id">
            <?php if (!$products): ?><option value="">Belum ada barang</option><?php endif; ?>
            <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (stok <?= (int)$p['stock'] ?>)</option><?php endforeach; ?>
          </select></div>
        <div><label for="sQty">Jumlah masuk</label><input id="sQty" name="quantity" type="number" min="1" required></div>
        <button class="btn">Tambah stok</button>
      </form>
    </div>
    <div class="card">
      <h3>Riwayat stok masuk</h3>
      <div class="table-wrap"><table>
        <thead><tr><th>Tanggal</th><th>Barang</th><th>Jumlah</th></tr></thead>
        <tbody>
        <?php if (!$riwayatStok): ?><tr><td colspan="3" class="empty">Belum ada stok masuk.</td></tr><?php endif; ?>
        <?php foreach ($riwayatStok as $r): ?>
          <tr><td><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td><td><?= e($r['name']) ?></td><td>+<?= (int)$r['quantity'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
<?php endif; ?>

<?php if ($page === 'sales'): ?>
    <div class="card">
      <h3>Transaksi baru</h3>
      <form class="row" method="post">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="action" value="cart_add">
        <input type="hidden" name="back" value="sales">
        <div><label for="tBarang">Barang</label>
          <select id="tBarang" name="product_id">
            <?php if (!$products): ?><option value="">Belum ada barang</option><?php endif; ?>
            <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (stok <?= (int)$p['stock'] ?>)</option><?php endforeach; ?>
          </select></div>
        <div><label for="tQty">Jumlah</label><input id="tQty" name="quantity" type="number" min="1" value="1" required></div>
        <button class="btn alt">Masukkan ke keranjang</button>
      </form>
    </div>
    <div class="card">
      <h3>Keranjang</h3>
      <div class="table-wrap"><table>
        <thead><tr><th>Barang</th><th>Jumlah</th><th>Subtotal</th><th></th></tr></thead>
        <tbody>
        <?php if (!$cart): ?><tr><td colspan="4" class="empty">Keranjang masih kosong.</td></tr><?php endif; ?>
        <?php foreach ($cart as $c): ?>
          <tr>
            <td><?= e($c['name']) ?></td><td><?= (int)$c['qty'] ?></td><td><?= rp($c['sub']) ?></td>
            <td>
              <form class="inline" method="post">
                <input type="hidden" name="csrf" value="<?= e(token()) ?>">
                <input type="hidden" name="action" value="cart_remove">
                <input type="hidden" name="back" value="sales">
                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <button class="btn del sm">Keluarkan</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p><b>Total: <span><?= rp($totalCart) ?></span></b></p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="action" value="checkout">
        <input type="hidden" name="back" value="sales">
        <button class="btn">Selesaikan transaksi</button>
      </form>
    </div>
<?php endif; ?>

<?php if ($page === 'report'): ?>
    <div class="card">
      <form class="row" method="get">
        <input type="hidden" name="page" value="report">
        <div><label for="lTgl">Tanggal</label><input id="lTgl" name="date" type="date" value="<?= e($tgl) ?>" onchange="this.form.submit()"></div>
      </form>
    </div>
    <div class="stats">
      <div class="stat"><small>Pendapatan</small><b><?= rp($ringkas['t']) ?></b></div>
      <div class="stat"><small>Jumlah transaksi</small><b><?= (int)$ringkas['c'] ?></b></div>
      <div class="stat"><small>Barang terjual</small><b><?= (int)$itemTerjual ?></b></div>
      <div class="stat"><small>Pendapatan Jajanan</small><b><?= rp($kat['Jajanan']) ?></b></div>
      <div class="stat"><small>Pendapatan Ice Cream</small><b><?= rp($kat['Ice Cream']) ?></b></div>
    </div>
    <div class="card">
      <h3>Rincian penjualan</h3>
      <div class="table-wrap"><table>
        <thead><tr><th>Jam</th><th>Barang</th><th>Total</th></tr></thead>
        <tbody>
        <?php if (!$rincian): ?><tr><td colspan="3" class="empty">Belum ada penjualan di tanggal ini.</td></tr><?php endif; ?>
        <?php foreach ($rincian as $r): ?>
          <tr><td><?= e($r['jam']) ?></td><td><?= e($r['barang']) ?></td><td><?= rp($r['total']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
<?php endif; ?>

  </main>
</section>

<?php if ($page === 'products'): ?>
<dialog id="dlgEdit">
  <form method="post">
    <h3>Edit barang</h3>
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="action" value="product_edit">
    <input type="hidden" name="back" value="products">
    <input type="hidden" name="id" id="eId">
    <label for="eNama">Nama barang</label><input id="eNama" name="name" maxlength="120" required>
    <label for="eKat">Kategori</label>
    <select id="eKat" name="category"><?php foreach (KATEGORI as $k): ?><option><?= e($k) ?></option><?php endforeach; ?></select>
    <label for="eHarga">Harga (Rp)</label><input id="eHarga" name="price" type="number" min="0" required>
    <label for="eStok">Stok</label><input id="eStok" name="stock" type="number" min="0" required>
    <div class="dlg-act">
      <button type="button" class="btn alt" id="eBatal">Batal</button>
      <button class="btn">Simpan perubahan</button>
    </div>
  </form>
</dialog>

<dialog id="dlgHapus">
  <form method="post">
    <h3>Hapus barang?</h3>
    <p id="hapusInfo"></p>
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="action" value="product_delete">
    <input type="hidden" name="back" value="products">
    <input type="hidden" name="id" id="hId">
    <div class="dlg-act">
      <button type="button" class="btn alt" id="hBatal">Batal</button>
      <button class="btn del">Hapus</button>
    </div>
  </form>
</dialog>
<?php endif; ?>

<div class="toast" id="toast" data-msg="<?= e($note['m'] ?? '') ?>" data-type="<?= e($note['t'] ?? '') ?>"></div>

<script>
(function () {
  var $ = function (id) { return document.getElementById(id); };

  var t = $('toast');
  if (t.dataset.msg) {
    t.textContent = t.dataset.msg;
    if (t.dataset.type === 'err') t.classList.add('err');
    t.classList.add('show');
    setTimeout(function () { t.classList.remove('show'); }, t.dataset.type === 'err' ? 4000 : 2200);
  }

  var tb = $('tbBarang');
  if (!tb) return;
  tb.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-aksi]');
    if (!btn) return;
    var d = btn.dataset;
    if (d.aksi === 'edit') {
      $('eId').value = d.id;
      $('eNama').value = d.nama;
      $('eKat').value = d.kat;
      $('eHarga').value = d.harga;
      $('eStok').value = d.stok;
      $('dlgEdit').showModal();
    } else if (d.aksi === 'hapus') {
      $('hId').value = d.id;
      $('hapusInfo').textContent = '"' + d.nama + '" akan dihapus dari daftar barang.';
      $('dlgHapus').showModal();
    }
  });
  $('eBatal').addEventListener('click', function () { $('dlgEdit').close(); });
  $('hBatal').addEventListener('click', function () { $('dlgHapus').close(); });
})();
</script>
</body>
</html>