<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir', 'Admin']);

$id = $_GET['id'] ?? '';
$res_old = pg_query_params($conn, "SELECT * FROM produk WHERE id_barcode = $1", array($id));
$data = $res_old ? pg_fetch_assoc($res_old) : null;

if (!$data) {
    $_SESSION['flash_error'] = "Data produk tidak ditemukan.";
    header("Location: " . BASE_URL . "/index.php?tab=produk");
    exit;
}

$kat_opsi = ['Makanan Ringan', 'Makanan Instan', 'Minuman', 'Sembako', 'Layanan', 'Kebersihan'];
$pemasok_res = pg_query($conn, "SELECT id_pemasok, nama_pemasok FROM pemasok ORDER BY id_pemasok");

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_produk     = trim($_POST['nama_produk']);
    $kategori_produk = $_POST['kategori_produk'];
    $harga_beli      = $_POST['harga_beli'] !== '' ? $_POST['harga_beli'] : null;
    $harga_jual      = $_POST['harga_jual'];
    $harga_referensi = $_POST['harga_referensi'] !== '' ? $_POST['harga_referensi'] : null;
    $status_aktif    = $_POST['status_aktif'] === 't' ? 't' : 'f';

    if ($kategori_produk === 'Layanan') {
        $stok_saat_ini = null;
        $stok_minimal  = null;
        $id_pemasok    = null;
    } else {
        $stok_saat_ini = $_POST['stok_saat_ini'] !== '' ? $_POST['stok_saat_ini'] : 0;
        $stok_minimal  = $_POST['stok_minimal'] !== '' ? $_POST['stok_minimal'] : 0;
        $id_pemasok    = $_POST['id_pemasok'] !== '' ? $_POST['id_pemasok'] : null;
    }

    if ($kategori_produk !== 'Layanan' && $id_pemasok === null) {
        $error = "Produk fisik wajib memiliki Pemasok.";
    } else {
        $sql = "UPDATE produk
                SET nama_produk = $1, kategori_produk = $2, harga_beli = $3, harga_jual = $4,
                    harga_referensi = $5, stok_saat_ini = $6, stok_minimal = $7, status_aktif = $8, id_pemasok = $9
                WHERE id_barcode = $10";
        $res = pg_query_params($conn, $sql, array(
            $nama_produk, $kategori_produk, $harga_beli, $harga_jual,
            $harga_referensi, $stok_saat_ini, $stok_minimal, $status_aktif, $id_pemasok, $id
        ));

        if ($res) {
            $_SESSION['flash_sukses'] = "Produk <strong>" . htmlspecialchars($id) . "</strong> berhasil diperbarui!";
            header("Location: " . BASE_URL . "/index.php?tab=produk");
            exit;
        } else {
            $error = "Gagal memperbarui produk: " . pg_last_error($conn);
        }
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Edit Data Produk: <code><?= htmlspecialchars($data['id_barcode']) ?></code></h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>Nama Produk *</label>
                <input type="text" name="nama_produk" value="<?= htmlspecialchars($data['nama_produk']) ?>" required>
            </div>
            <div class="form-group">
                <label>Kategori Produk *</label>
                <select name="kategori_produk" required>
                    <?php foreach ($kat_opsi as $k): ?>
                        <option value="<?= $k ?>" <?= $data['kategori_produk'] === $k ? 'selected' : '' ?>><?= $k ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Harga Beli</label>
                <input type="number" step="0.01" min="1" name="harga_beli" value="<?= htmlspecialchars((string)$data['harga_beli']) ?>">
            </div>
            <div class="form-group">
                <label>Harga Jual *</label>
                <input type="number" step="0.01" min="1" name="harga_jual" value="<?= htmlspecialchars((string)$data['harga_jual']) ?>" required>
            </div>
            <div class="form-group">
                <label>Harga Referensi</label>
                <input type="number" step="0.01" min="1" name="harga_referensi" value="<?= htmlspecialchars((string)$data['harga_referensi']) ?>">
            </div>
            <div class="form-group">
                <label>Stok Saat Ini</label>
                <input type="number" min="0" name="stok_saat_ini" value="<?= htmlspecialchars((string)$data['stok_saat_ini']) ?>">
            </div>
            <div class="form-group">
                <label>Stok Minimal</label>
                <input type="number" min="0" name="stok_minimal" value="<?= htmlspecialchars((string)$data['stok_minimal']) ?>">
            </div>
            <div class="form-group">
                <label>Pemasok</label>
                <select name="id_pemasok">
                    <option value="">-- Pilih Pemasok --</option>
                    <?php while ($p = pg_fetch_assoc($pemasok_res)): ?>
                        <option value="<?= $p['id_pemasok'] ?>" <?= $data['id_pemasok'] === $p['id_pemasok'] ? 'selected' : '' ?>>
                            <?= $p['id_pemasok'] ?> - <?= htmlspecialchars($p['nama_pemasok']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Status Produk (Soft Delete)</label>
                <select name="status_aktif">
                    <option value="t" <?= $data['status_aktif'] === 't' ? 'selected' : '' ?>>Aktif (TRUE)</option>
                    <option value="f" <?= $data['status_aktif'] === 'f' ? 'selected' : '' ?>>Non-Aktif (FALSE)</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        <a href="<?= BASE_URL ?>/index.php?tab=produk" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>