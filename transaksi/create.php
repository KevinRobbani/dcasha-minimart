<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir']);

$last_res = pg_query($conn, "SELECT id_transaksi FROM transaksi_pos ORDER BY id_transaksi DESC LIMIT 1");
$last_row = $last_res ? pg_fetch_assoc($last_res) : null;
$next_num = $last_row ? ((int)substr($last_row['id_transaksi'], 3) + 1) : 1;
$default_id = 'TRX' . str_pad((string)$next_num, 4, '0', STR_PAD_LEFT);

$metode_res = pg_query($conn, "SELECT * FROM metode_pembayaran ORDER BY id_metode");
$produk_res = pg_query($conn, "SELECT p.id_barcode, p.nama_produk, p.kategori_produk, p.harga_jual, p.stok_saat_ini,
                                      COALESCE(ed.jml_ed, 0) AS jml_ed,
                                      COALESCE(ed.jml_hampir_ed, 0) AS jml_hampir_ed,
                                      COALESCE(ed.jml_valid, 0) AS jml_valid
                               FROM produk p
                               LEFT JOIN (
                                   SELECT id_barcode,
                                          SUM(CASE WHEN tanggal_kedaluwarsa IS NOT NULL AND tanggal_kedaluwarsa < CURRENT_DATE THEN 1 ELSE 0 END) AS jml_ed,
                                          SUM(CASE WHEN tanggal_kedaluwarsa IS NOT NULL AND tanggal_kedaluwarsa >= CURRENT_DATE AND (tanggal_kedaluwarsa - CURRENT_DATE) <= 30 THEN 1 ELSE 0 END) AS jml_hampir_ed,
                                          SUM(CASE WHEN tanggal_kedaluwarsa IS NULL OR tanggal_kedaluwarsa >= CURRENT_DATE THEN 1 ELSE 0 END) AS jml_valid
                                   FROM detail_barang_masuk
                                   GROUP BY id_barcode
                               ) ed ON p.id_barcode = ed.id_barcode
                               WHERE p.status_aktif = TRUE
                               ORDER BY p.nama_produk");
$produk_list = [];
while ($p = pg_fetch_assoc($produk_res)) {
    $produk_list[] = $p;
}

$error = '';
$peringatan_ed = [];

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

        $pq = pg_query_params($conn, "SELECT p.nama_produk, p.kategori_produk, p.harga_jual, p.stok_saat_ini,
                                             COALESCE(ed.jml_ed, 0) AS jml_ed,
                                             COALESCE(ed.jml_valid, 0) AS jml_valid
                                      FROM produk p
                                      LEFT JOIN (
                                          SELECT id_barcode,
                                                 SUM(CASE WHEN tanggal_kedaluwarsa IS NOT NULL AND tanggal_kedaluwarsa < CURRENT_DATE THEN 1 ELSE 0 END) AS jml_ed,
                                                 SUM(CASE WHEN tanggal_kedaluwarsa IS NULL OR tanggal_kedaluwarsa >= CURRENT_DATE THEN 1 ELSE 0 END) AS jml_valid
                                          FROM detail_barang_masuk
                                          GROUP BY id_barcode
                                      ) ed ON p.id_barcode = ed.id_barcode
                                      WHERE p.id_barcode = $1", array($bc));
        $pr = pg_fetch_assoc($pq);

        // Validasi status kedaluwarsa batch produk
        if ((int)$pr['jml_ed'] > 0 && (int)$pr['jml_valid'] === 0) {
            $error = "Transaksi ditolak: Seluruh batch untuk produk '" . $pr['nama_produk'] . "' sudah melewati tanggal kedaluwarsa.";
            break;
        } elseif ((int)$pr['jml_ed'] > 0 && (int)$pr['jml_valid'] > 0) {
            $peringatan_ed[] = $pr['nama_produk'];
        }

        $harga_satuan = (float)$pr['harga_jual'];
        if ($dsc < 0 || $dsc >= ($qty * $harga_satuan)) {
            $error = "Nominal diskon untuk " . $pr['nama_produk'] . " tidak valid (harus >= 0 dan lebih kecil dari total harga item).";
            break;
        }

        $subtotal = ($qty * $harga_satuan) - $dsc;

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
            $msg = "Transaksi <strong>" . htmlspecialchars($id_transaksi) . "</strong> berhasil disimpan (Total: Rp " . number_format($total_harga, 0, ',', '.') . ")!";
            if (!empty($peringatan_ed)) {
                $msg .= " <strong>Perhatian:</strong> Produk <em>" . htmlspecialchars(implode(', ', $peringatan_ed)) . "</em> memiliki batch lama yang kedaluwarsa; pastikan barang yang diberikan ke pembeli berasal dari batch yang masih aman.";
            }
            $_SESSION['flash_sukses'] = $msg;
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

    <div class="alert alert-info" style="margin-bottom:14px;">
        <strong>Panduan Diskon Kedaluwarsa:</strong> Periksa fisik produk yang dibawa pembeli. Jika produk termasuk <em>batch</em> yang mendekati kedaluwarsa, centang kolom <strong>Batch Mendekati ED</strong> untuk menerapkan diskon asumsi <strong>5%</strong> secara otomatis (nominal tetap dapat diedit manual jika ada kesepakatan khusus dengan UMKM/toko).
    </div>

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
        <div class="table-wrap">
            <table id="tabel-item-trx">
                <tr>
                    <th>No.</th>
                    <th>Pilih Produk</th>
                    <th style="width:110px;">Jumlah</th>
                    <th style="width:190px;">Batch Mendekati ED?</th>
                    <th style="width:160px;">Nominal Diskon (Rp)</th>
                    <th style="width:150px;">Estimasi Subtotal</th>
                </tr>
                <?php for ($baris = 1; $baris <= 3; $baris++): ?>
                <tr class="baris-item">
                    <td><?= $baris ?></td>
                    <td>
                        <select name="id_barcode[]" class="sel-produk" onchange="onProdukAtauQtyChange(this)" <?= $baris === 1 ? 'required' : '' ?>>
                            <option value="" data-harga="0">-- Pilih Produk --</option>
                            <?php foreach ($produk_list as $p): ?>
                                <?php
                                $label_ed = '';
                                if ((int)$p['jml_ed'] > 0 && (int)$p['jml_valid'] === 0) {
                                    $label_ed = ' [KEDALUWARSA - Diblokir]';
                                } elseif ((int)$p['jml_ed'] > 0) {
                                    $label_ed = ' [Peringatan: Ada Batch Kedaluwarsa]';
                                } elseif ((int)$p['jml_hampir_ed'] > 0) {
                                    $label_ed = ' [Ada Batch Mendekati ED]';
                                }
                                ?>
                                <option value="<?= $p['id_barcode'] ?>" data-harga="<?= (float)$p['harga_jual'] ?>">
                                    <?= htmlspecialchars($p['nama_produk']) ?> — Rp <?= number_format((float)$p['harga_jual'], 0, ',', '.') ?>
                                    (<?= $p['stok_saat_ini'] !== null ? 'Stok: ' . $p['stok_saat_ini'] : 'Layanan' ?>)<?= $label_ed ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td>
                        <input type="number" step="0.01" min="0" name="jumlah[]" class="inp-qty"
                               value="<?= $baris === 1 ? '1' : '' ?>" oninput="onProdukAtauQtyChange(this)">
                    </td>
                    <td>
                        <label style="font-weight:normal; cursor:pointer; display:flex; align-items:center; gap:6px; margin:0;">
                            <input type="checkbox" class="chk-ed" style="width:auto;" onchange="onCheckboxEdChange(this)">
                            <span>Ya (Diskon 5%)</span>
                        </label>
                    </td>
                    <td>
                        <input type="number" step="0.01" min="0" name="diskon[]" class="inp-diskon"
                               value="0" oninput="hitungSemuaSubtotal()">
                    </td>
                    <td class="cell-subtotal" style="font-weight:bold;">Rp 0</td>
                </tr>
                <?php endfor; ?>
                <tr>
                    <td colspan="5" style="text-align:right; font-weight:bold;">Estimasi Total Pembayaran:</td>
                    <td id="cell-grand-total" style="font-weight:bold; color:#16a34a;">Rp 0</td>
                </tr>
            </table>
        </div>

        <button type="submit" class="btn btn-primary">Simpan Transaksi</button>
        <a href="<?= BASE_URL ?>/index.php?tab=transaksi" class="btn">Batal</a>
    </form>
</div>

<script>
function formatRupiah(angka) {
    return 'Rp ' + Math.round(angka).toLocaleString('id-ID');
}

function terapkanDiskonOtomatis(row) {
    const sel = row.querySelector('.sel-produk');
    const opt = sel.options[sel.selectedIndex];
    const harga = parseFloat(opt ? opt.getAttribute('data-harga') : '0') || 0;
    const qty = parseFloat(row.querySelector('.inp-qty').value) || 0;
    const chk = row.querySelector('.chk-ed');
    const inpDiskon = row.querySelector('.inp-diskon');

    if (chk.checked) {
        const diskon5Persen = Math.round(harga * qty * 0.05);
        inpDiskon.value = diskon5Persen;
    } else {
        inpDiskon.value = 0;
    }
}

function onCheckboxEdChange(checkbox) {
    const row = checkbox.closest('tr');
    terapkanDiskonOtomatis(row);
    hitungSemuaSubtotal();
}

function onProdukAtauQtyChange(el) {
    const row = el.closest('tr');
    const chk = row.querySelector('.chk-ed');
    if (chk.checked) {
        terapkanDiskonOtomatis(row);
    }
    hitungSemuaSubtotal();
}

function hitungSemuaSubtotal() {
    let grandTotal = 0;
    document.querySelectorAll('#tabel-item-trx tr.baris-item').forEach(function(row) {
        const sel = row.querySelector('.sel-produk');
        const opt = sel.options[sel.selectedIndex];
        const harga = parseFloat(opt ? opt.getAttribute('data-harga') : '0') || 0;
        const qty = parseFloat(row.querySelector('.inp-qty').value) || 0;
        const diskon = parseFloat(row.querySelector('.inp-diskon').value) || 0;

        let subtotal = 0;
        if (sel.value !== '' && qty > 0) {
            subtotal = Math.max(0, (harga * qty) - diskon);
        }
        row.querySelector('.cell-subtotal').textContent = formatRupiah(subtotal);
        grandTotal += subtotal;
    });
    document.getElementById('cell-grand-total').textContent = formatRupiah(grandTotal);
}

document.addEventListener('DOMContentLoaded', hitungSemuaSubtotal);
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>