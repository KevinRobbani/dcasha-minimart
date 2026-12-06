<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir', 'Admin']);

$kat_opsi = ['Makanan Ringan', 'Makanan Instan', 'Minuman', 'Sembako', 'Layanan', 'Kebersihan'];
$pemasok_res = pg_query($conn, "SELECT id_pemasok, nama_pemasok FROM pemasok WHERE status_aktif = TRUE ORDER BY id_pemasok");

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_barcode      = trim($_POST['id_barcode']);
    $nama_produk     = trim($_POST['nama_produk']);
    $kategori_produk = $_POST['kategori_produk'];
    $harga_beli      = $_POST['harga_beli'] !== '' ? $_POST['harga_beli'] : null;
    $harga_jual      = $_POST['harga_jual'];
    $harga_referensi = $_POST['harga_referensi'] !== '' ? $_POST['harga_referensi'] : null;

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
        $error = "Produk fisik selain kategori 'Layanan' wajib memilih Pemasok (Constraint chk_produk_layanan_pemasok).";
    } else {
        $sql = "INSERT INTO produk (id_barcode, nama_produk, kategori_produk, harga_beli, harga_jual, harga_referensi, stok_saat_ini, stok_minimal, status_aktif, id_pemasok)
                VALUES ($1, $2, $3, $4, $5, $6, $7, $8, TRUE, $9)";
        $res = pg_query_params($conn, $sql, array(
            $id_barcode, $nama_produk, $kategori_produk, $harga_beli,
            $harga_jual, $harga_referensi, $stok_saat_ini, $stok_minimal, $id_pemasok
        ));

        if ($res) {
            $_SESSION['flash_sukses'] = "Produk <strong>" . htmlspecialchars($nama_produk) . "</strong> berhasil ditambahkan!";
            header("Location: " . BASE_URL . "/index.php?tab=produk");
            exit;
        } else {
            $error = "Gagal menyimpan produk: " . pg_last_error($conn);
        }
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Tambah Data Produk Baru</h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>ID Barcode *</label>
                <input type="text" name="id_barcode" placeholder="Contoh: 8991234567890" required>
            </div>
            <div class="form-group">
                <label>Nama Produk *</label>
                <input type="text" name="nama_produk" placeholder="Contoh: Teh Botol Sosro 450 ml" required>
            </div>
            <div class="form-group">
                <label>Kategori Produk *</label>
                <select name="kategori_produk" required>
                    <?php foreach ($kat_opsi as $k): ?>
                        <option value="<?= $k ?>"><?= $k ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Harga Beli (Kosongkan jika UMKM/Layanan)</label>
                <input type="number" step="0.01" min="1" name="harga_beli" placeholder="Contoh: 3000">
            </div>
            <div class="form-group">
                <label>Harga Jual *</label>
                <input type="number" step="0.01" min="1" name="harga_jual" placeholder="Contoh: 4000" required>
            </div>
            <div class="form-group">
                <label>Harga Referensi (Opsional)</label>
                <input type="number" step="0.01" min="1" name="harga_referensi" placeholder="Contoh: 4500">
            </div>
            <div class="form-group">
                <label>Stok Saat Ini (Otomatis NULL jika Layanan)</label>
                <input type="number" min="0" name="stok_saat_ini" value="10">
            </div>
            <div class="form-group">
                <label>Stok Minimal (Otomatis NULL jika Layanan)</label>
                <input type="number" min="0" name="stok_minimal" value="5">
            </div>
            <div class="form-group">
                <label>Pemasok (Kosongkan jika Layanan)</label>
                <select name="id_pemasok">
                    <option value="">-- Pilih Pemasok --</option>
                    <?php while ($p = pg_fetch_assoc($pemasok_res)): ?>
                        <option value="<?= $p['id_pemasok'] ?>"><?= $p['id_pemasok'] ?> - <?= htmlspecialchars($p['nama_pemasok']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Produk</button>
        <a href="<?= BASE_URL ?>/index.php?tab=produk" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>