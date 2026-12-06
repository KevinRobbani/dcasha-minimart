<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir']);

// Buat ID Transaksi otomatis berikutnya
$last_res = pg_query($conn, "SELECT id_transaksi FROM transaksi_pos ORDER BY id_transaksi DESC LIMIT 1");
$last_row = $last_res ? pg_fetch_assoc($last_res) : null;
$next_num = $last_row ? ((int)substr($last_row['id_transaksi'], 3) + 1) : 1;
$default_id = 'TRX' . str_pad((string)$next_num, 4, '0', STR_PAD_LEFT);

$metode_res = pg_query($conn, "SELECT * FROM metode_pembayaran ORDER BY id_metode");
$produk_res = pg_query($conn, "SELECT id_barcode, nama_produk, kategori_produk, harga_jual, stok_saat_ini FROM produk WHERE status_aktif = TRUE ORDER BY nama_produk");
$produk_list = [];
while ($p = pg_fetch_assoc($produk_res)) {
    $produk_list[] = $p;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_transaksi      = trim($_POST['id_transaksi']);
    $id_metode         = $_POST['id_metode'];
    $status_pembayaran = $_POST['status_pembayaran'];
    $id_kasir          = $_SESSION['id_pegawai'];

    $barcodes = $_POST['id_barcode'] ?? [];
    $jumlahs  = $_POST['jumlah'] ?? [];
    $diskons  = $_POST['diskon'] ?? [];

    $items = [];
    $total_harga = 0;

    for ($i = 0; $i < count($barcodes); $i++) {
        $bc  = $barcodes[$i];
        $qty = (float)($jumlahs[$i] ?? 0);
        $dsc = (float)($diskons[$i] ?? 0);

        if ($bc === '' || $qty <= 0) continue;

        if (isset($items[$bc])) {
            $error = "Produk yang sama tidak boleh dipilih dua kali dalam satu transaksi.";
            break;
        }

        // Ambil harga jual & stok terbaru dari database
        $pq = pg_query_params($conn, "SELECT nama_produk, kategori_produk, harga_jual, stok_saat_ini FROM produk WHERE id_barcode = $1", array($bc));
        $pr = pg_fetch_assoc($pq);
        $harga_satuan = (float)$pr['harga_jual'];
        $subtotal = ($qty * $harga_satuan) - $dsc;

        if ($subtotal <= 0) {
            $error = "Subtotal untuk " . $pr['nama_produk'] . " harus lebih dari 0.";
            break;
        }
        if ($pr['kategori_produk'] !== 'Layanan' && $status_pembayaran === 'Lunas' && (float)$pr['stok_saat_ini'] < $qty) {
            $error = "Stok " . $pr['nama_produk'] . " tidak mencukupi (tersedia: " . $pr['stok_saat_ini'] . ").";
            break;
        }

        $items[$bc] = [
            'id_barcode'      => $bc,
            'kategori'        => $pr['kategori_produk'],
            'jumlah'          => $qty,
            'harga_satuan'    => $harga_satuan,
            'nominal_diskon'  => $dsc,
            'subtotal'        => $subtotal
        ];
        $total_harga += $subtotal;
    }

    if ($error === '' && empty($items)) {
        $error = "Minimal harus memilih 1 item produk untuk membuat transaksi.";
    }

    if ($error === '') {
        pg_query($conn, "BEGIN");
        $ins_hdr = pg_query_params($conn,
            "INSERT INTO transaksi_pos (id_transaksi, waktu_transaksi, total_harga, status_pembayaran, id_pegawai, id_metode)
             VALUES ($1, CURRENT_TIMESTAMP, $2, $3, $4, $5)",
            array($id_transaksi, $total_harga, $status_pembayaran, $id_kasir, $id_metode)
        );

        $ok = (bool)$ins_hdr;
        $no_baris = 1;
        foreach ($items as $it) {
            if (!$ok) break;
            $ins_dtl = pg_query_params($conn,
                "INSERT INTO detail_transaksi (id_transaksi, id_barcode, no_baris, jumlah, harga_satuan, nominal_diskon, subtotal)
                 VALUES ($1, $2, $3, $4, $5, $6, $7)",
                array($id_transaksi, $it['id_barcode'], $no_baris++, $it['jumlah'], $it['harga_satuan'], $it['nominal_diskon'], $it['subtotal'])
            );
            if (!$ins_dtl) $ok = false;

            if ($ok && $status_pembayaran === 'Lunas' && $it['kategori'] !== 'Layanan') {
                $upd_stok = pg_query_params($conn,
                    "UPDATE produk SET stok_saat_ini = stok_saat_ini - $1 WHERE id_barcode = $2",
                    array((int)ceil($it['jumlah']), $it['id_barcode'])
                );
                if (!$upd_stok) $ok = false;
            }
        }

        if ($ok) {
            pg_query($conn, "COMMIT");
            $_SESSION['flash_sukses'] = "Transaksi <strong>" . htmlspecialchars($id_transaksi) . "</strong> berhasil disimpan (Total: Rp " . number_format($total_harga, 0, ',', '.') . ")!";
            header("Location: " . BASE_URL . "/index.php?tab=transaksi");
            exit;
        } else {
            $err_db = pg_last_error($conn);
            pg_query($conn, "ROLLBACK");
            $error = "Gagal menyimpan transaksi: " . $err_db;
        }
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Buat Transaksi Penjualan Baru (Kasir: <?= htmlspecialchars($_SESSION['nama_lengkap']) ?>)</h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>ID Transaksi *</label>
                <input type="text" name="id_transaksi" value="<?= htmlspecialchars($default_id) ?>" required>
            </div>
            <div class="form-group">
                <label>Metode Pembayaran *</label>
                <select name="id_metode" required>
                    <?php while ($m = pg_fetch_assoc($metode_res)): ?>
                        <option value="<?= $m['id_metode'] ?>"><?= $m['id_metode'] ?> - <?= htmlspecialchars($m['nama_metode']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Status Pembayaran *</label>
                <select name="status_pembayaran" required>
                    <option value="Lunas">Lunas (Otomatis potong stok)</option>
                    <option value="Menunggu">Menunggu</option>
                </select>
            </div>
        </div>

        <h3>Rincian Item Belanja (Isi minimal Baris 1)</h3>
        <table>
            <tr>
                <th>No.</th>
                <th>Pilih Produk</th>
                <th>Jumlah (Qty / Kg)</th>
                <th>Nominal Diskon (Rp)</th>
            </tr>
            <?php for ($baris = 1; $baris <= 3; $baris++): ?>
            <tr>
                <td><?= $baris ?></td>
                <td>
                    <select name="id_barcode[]" <?= $baris === 1 ? 'required' : '' ?>>
                        <option value="">-- Pilih Produk --</option>
                        <?php foreach ($produk_list as $p): ?>
                            <option value="<?= $p['id_barcode'] ?>">
                                <?= htmlspecialchars($p['nama_produk']) ?> — Rp <?= number_format((float)$p['harga_jual'], 0, ',', '.') ?>
                                (<?= $p['stok_saat_ini'] !== null ? 'Stok: ' . $p['stok_saat_ini'] : 'Layanan' ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td><input type="number" step="0.01" min="0" name="jumlah[]" value="<?= $baris === 1 ? '1' : '' ?>"></td>
                <td><input type="number" step="0.01" min="0" name="diskon[]" value="0"></td>
            </tr>
            <?php endfor; ?>
        </table>

        <button type="submit" class="btn btn-primary">Simpan Transaksi</button>
        <a href="<?= BASE_URL ?>/index.php?tab=transaksi" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>