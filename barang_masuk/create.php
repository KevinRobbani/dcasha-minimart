<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Admin']);

$last_res = pg_query($conn, "SELECT id_barang_masuk FROM barang_masuk ORDER BY id_barang_masuk DESC LIMIT 1");
$last_row = $last_res ? pg_fetch_assoc($last_res) : null;
$next_num = $last_row ? ((int)substr($last_row['id_barang_masuk'], 3) + 1) : 1;
$default_id = 'BMK' . str_pad((string)$next_num, 4, '0', STR_PAD_LEFT);

$pemasok_res = pg_query($conn, "SELECT id_pemasok, nama_pemasok FROM pemasok WHERE status_aktif = TRUE ORDER BY id_pemasok");
$produk_res  = pg_query($conn, "SELECT id_barcode, nama_produk, stok_saat_ini FROM produk WHERE kategori_produk <> 'Layanan' AND status_aktif = TRUE ORDER BY nama_produk");
$produk_list = [];
while ($p = pg_fetch_assoc($produk_res)) {
    $produk_list[] = $p;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_bm      = trim($_POST['id_barang_masuk']);
    $tgl_terima = $_POST['tanggal_diterima'];
    $id_pemasok = $_POST['id_pemasok'];
    $id_pegawai = $_SESSION['id_pegawai'];

    $barcodes = $_POST['id_barcode'] ?? [];
    $qtys     = $_POST['jumlah'] ?? [];
    $exps     = $_POST['tanggal_kedaluwarsa'] ?? [];

    $items = [];
    for ($i = 0; $i < count($barcodes); $i++) {
        $bc  = $barcodes[$i];
        $qty = (int)($qtys[$i] ?? 0);
        $exp = ($exps[$i] ?? '') !== '' ? $exps[$i] : null;
        if ($bc === '' || $qty <= 0) continue;
        $items[$bc] = ['jumlah' => $qty, 'exp' => $exp];
    }

    if (empty($items)) {
        $error = "Isi minimal 1 produk fisik yang diterima.";
    } else {
        pg_query($conn, "BEGIN");
        $ins_hdr = pg_query_params($conn,
            "INSERT INTO barang_masuk (id_barang_masuk, tanggal_diterima, id_pemasok, id_pegawai) VALUES ($1, $2, $3, $4)",
            array($id_bm, $tgl_terima, $id_pemasok, $id_pegawai)
        );
        $ok = (bool)$ins_hdr;
        $no_baris = 1;
        foreach ($items as $bc => $det) {
            if (!$ok) break;
            $ins_dtl = pg_query_params($conn,
                "INSERT INTO detail_barang_masuk (id_barang_masuk, id_barcode, no_baris, jumlah, tanggal_kedaluwarsa)
                 VALUES ($1, $2, $3, $4, $5)",
                array($id_bm, $bc, $no_baris++, $det['jumlah'], $det['exp'])
            );
            $upd_stok = pg_query_params($conn,
                "UPDATE produk SET stok_saat_ini = stok_saat_ini + $1 WHERE id_barcode = $2",
                array($det['jumlah'], $bc)
            );
            if (!$ins_dtl || !$upd_stok) $ok = false;
        }

        if ($ok) {
            pg_query($conn, "COMMIT");
            $_SESSION['flash_sukses'] = "Penerimaan barang masuk <strong>" . htmlspecialchars($id_bm) . "</strong> dicatat & stok produk otomatis bertambah!";
            header("Location: " . BASE_URL . "/index.php?tab=barang_masuk");
            exit;
        } else {
            $err_db = pg_last_error($conn);
            pg_query($conn, "ROLLBACK");
            $error = "Gagal mencatat barang masuk: " . $err_db;
        }
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Catat Penerimaan Barang Masuk (Admin: <?= htmlspecialchars($_SESSION['nama_lengkap']) ?>)</h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>ID Barang Masuk *</label>
                <input type="text" name="id_barang_masuk" value="<?= htmlspecialchars($default_id) ?>" required>
            </div>
            <div class="form-group">
                <label>Tanggal Diterima (Maks hari ini) *</label>
                <input type="date" name="tanggal_diterima" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="form-group">
                <label>Pemasok Pengirim *</label>
                <select name="id_pemasok" required>
                    <?php while ($pm = pg_fetch_assoc($pemasok_res)): ?>
                        <option value="<?= $pm['id_pemasok'] ?>"><?= $pm['id_pemasok'] ?> - <?= htmlspecialchars($pm['nama_pemasok']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
        </div>

        <h3>Rincian Batch Barang Diterima</h3>
        <table>
            <tr>
                <th>No.</th>
                <th>Produk Fisik</th>
                <th>Jumlah Masuk</th>
                <th>Tanggal Kedaluwarsa (Opsional)</th>
            </tr>
            <?php for ($i = 1; $i <= 2; $i++): ?>
            <tr>
                <td><?= $i ?></td>
                <td>
                    <select name="id_barcode[]" <?= $i === 1 ? 'required' : '' ?>>
                        <option value="">-- Pilih Produk --</option>
                        <?php foreach ($produk_list as $p): ?>
                            <option value="<?= $p['id_barcode'] ?>"><?= htmlspecialchars($p['nama_produk']) ?> (Stok saat ini: <?= $p['stok_saat_ini'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td><input type="number" min="1" name="jumlah[]" value="<?= $i === 1 ? '10' : '' ?>"></td>
                <td><input type="date" name="tanggal_kedaluwarsa[]"></td>
            </tr>
            <?php endfor; ?>
        </table>

        <button type="submit" class="btn btn-primary">Simpan Barang Masuk</button>
        <a href="<?= BASE_URL ?>/index.php?tab=barang_masuk" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>