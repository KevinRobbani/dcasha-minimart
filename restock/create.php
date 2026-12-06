<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir', 'Admin']);

$role = $_SESSION['peran'];
$last_res = pg_query($conn, "SELECT id_keranjang FROM keranjang_pesanan_ulang ORDER BY id_keranjang DESC LIMIT 1");
$last_row = $last_res ? pg_fetch_assoc($last_res) : null;
$next_num = $last_row ? ((int)substr($last_row['id_keranjang'], 3) + 1) : 1;
$default_id = 'KRJ' . str_pad((string)$next_num, 4, '0', STR_PAD_LEFT);

// Hanya pemasok Indogrosir yang valid sesuai fk_keranjang_indogrosir
$pemasok_res = pg_query($conn, "SELECT pi.id_pemasok, pm.nama_pemasok FROM pemasok_indogrosir pi JOIN pemasok pm ON pi.id_pemasok = pm.id_pemasok ORDER BY pi.id_pemasok");
$produk_res  = pg_query($conn, "SELECT p.id_barcode, p.nama_produk, p.stok_saat_ini, p.stok_minimal FROM produk p JOIN pemasok_indogrosir pi ON p.id_pemasok = pi.id_pemasok WHERE p.status_aktif = TRUE ORDER BY p.nama_produk");
$produk_list = [];
while ($p = pg_fetch_assoc($produk_res)) {
    $produk_list[] = $p;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_keranjang = trim($_POST['id_keranjang']);
    $id_pemasok   = $_POST['id_pemasok'];
    $status       = ($role === 'Admin' && isset($_POST['status'])) ? $_POST['status'] : 'Dibuat';
    $id_admin     = ($status !== 'Dibuat' && $role === 'Admin') ? $_SESSION['id_pegawai'] : null;

    $barcodes = $_POST['id_barcode'] ?? [];
    $qtys     = $_POST['jumlah_pesan'] ?? [];

    $items = [];
    for ($i = 0; $i < count($barcodes); $i++) {
        $bc  = $barcodes[$i];
        $qty = (int)($qtys[$i] ?? 0);
        if ($bc === '' || $qty <= 0) continue;
        $items[$bc] = $qty;
    }

    if (empty($items)) {
        $error = "Pilih minimal 1 produk untuk dimasukkan ke keranjang pesanan ulang.";
    } else {
        pg_query($conn, "BEGIN");
        $ins_hdr = pg_query_params($conn,
            "INSERT INTO keranjang_pesanan_ulang (id_keranjang, tanggal_dibuat, status, id_pegawai, id_pemasok)
             VALUES ($1, CURRENT_DATE, $2, $3, $4)",
            array($id_keranjang, $status, $id_admin, $id_pemasok)
        );
        $ok = (bool)$ins_hdr;
        foreach ($items as $bc => $qty) {
            if (!$ok) break;
            $ins_dtl = pg_query_params($conn,
                "INSERT INTO detail_pesanan_ulang (id_keranjang, id_barcode, jumlah_pesan) VALUES ($1, $2, $3)",
                array($id_keranjang, $bc, $qty)
            );
            if (!$ins_dtl) $ok = false;
        }

        if ($ok) {
            pg_query($conn, "COMMIT");
            $_SESSION['flash_sukses'] = "Keranjang pesanan ulang <strong>" . htmlspecialchars($id_keranjang) . "</strong> berhasil dibuat (Status: $status)!";
            header("Location: " . BASE_URL . "/index.php?tab=restock");
            exit;
        } else {
            $err_db = pg_last_error($conn);
            pg_query($conn, "ROLLBACK");
            $error = "Gagal menyimpan keranjang: " . $err_db;
        }
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Buat Keranjang Pesanan Ulang ke Indogrosir</h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>ID Keranjang *</label>
                <input type="text" name="id_keranjang" value="<?= htmlspecialchars($default_id) ?>" required>
            </div>
            <div class="form-group">
                <label>Pemasok Tujuan (Khusus Indogrosir) *</label>
                <select name="id_pemasok" required>
                    <?php while ($pm = pg_fetch_assoc($pemasok_res)): ?>
                        <option value="<?= $pm['id_pemasok'] ?>"><?= $pm['id_pemasok'] ?> - <?= htmlspecialchars($pm['nama_pemasok']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Status Awal</label>
                <?php if ($role === 'Admin'): ?>
                    <select name="status">
                        <option value="Dibuat">Dibuat (Draft)</option>
                        <option value="Disetujui">Disetujui Langsung oleh Admin</option>
                    </select>
                <?php else: ?>
                    <input type="text" value="Dibuat (Menunggu Approval Admin)" disabled>
                <?php endif; ?>
            </div>
        </div>

        <h3>Daftar Produk yang Dipesan</h3>
        <table>
            <tr>
                <th>No.</th>
                <th>Produk Indogrosir</th>
                <th>Jumlah Pesan</th>
            </tr>
            <?php for ($i = 1; $i <= 2; $i++): ?>
            <tr>
                <td><?= $i ?></td>
                <td>
                    <select name="id_barcode[]" <?= $i === 1 ? 'required' : '' ?>>
                        <option value="">-- Pilih Produk --</option>
                        <?php foreach ($produk_list as $p): ?>
                            <option value="<?= $p['id_barcode'] ?>">
                                <?= htmlspecialchars($p['nama_produk']) ?> (Stok: <?= $p['stok_saat_ini'] ?> / Min: <?= $p['stok_minimal'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td><input type="number" min="1" name="jumlah_pesan[]" value="<?= $i === 1 ? '20' : '' ?>"></td>
            </tr>
            <?php endfor; ?>
        </table>

        <button type="submit" class="btn btn-primary">Simpan Keranjang</button>
        <a href="<?= BASE_URL ?>/index.php?tab=restock" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>