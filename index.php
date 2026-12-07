<?php
require_once __DIR__ . '/config/db.php';
cekLogin();

$role = $_SESSION['peran'];
$tab  = $_GET['tab'] ?? 'dashboard';

function renderTabel($conn, $sql, $params = []) {
    $res = empty($params) ? pg_query($conn, $sql) : pg_query_params($conn, $sql, $params);
    if (!$res) {
        echo "<div class='alert alert-error'>Error SQL: " . htmlspecialchars(pg_last_error($conn)) . "</div>";
        return;
    }
    $cols = pg_num_fields($res);
    echo "<div class='table-wrap'><table><tr>";
    for ($i = 0; $i < $cols; $i++) {
        echo "<th>" . htmlspecialchars(pg_field_name($res, $i)) . "</th>";
    }
    echo "</tr>";
    if (pg_num_rows($res) === 0) {
        echo "<tr><td colspan='{$cols}' style='text-align:center;'><em>Tidak ada data yang sesuai filter.</em></td></tr>";
    } else {
        while ($row = pg_fetch_assoc($res)) {
            echo "<tr>";
            foreach ($row as $val) {
                echo "<td>" . ($val === null ? "<em>NULL</em>" : htmlspecialchars($val)) . "</td>";
            }
            echo "</tr>";
        }
    }
    echo "</table></div>";
}

include __DIR__ . '/layout/header.php';
?>

<div class="alert alert-info">
    <strong>Hak Akses Aktif (<?= htmlspecialchars($role) ?>):</strong>
    <?php if ($role === 'Kasir'): ?>
        Anda dapat melakukan <strong>CRUD pada Produk</strong>, mengelola <strong>Transaksi POS</strong>, serta membuat <strong>Draft Keranjang Pesanan Ulang</strong>.
    <?php elseif ($role === 'Admin'): ?>
        Anda dapat melakukan <strong>CRUD pada Produk & Pemasok</strong>, menyetujui <strong>Pesanan Ulang Stok</strong>, serta mencatat <strong>Penerimaan Barang Masuk</strong>.
    <?php elseif ($role === 'Owner'): ?>
        Anda dapat melakukan <strong>CRUD pada Data Pegawai</strong> serta memantau seluruh <strong>Laporan Keuangan, Bagi Hasil UMKM, dan Stok</strong>.
    <?php endif; ?>
</div>

<?php
// ============================================================================
// TAB 1: DASHBOARD & LAPORAN SQL (4.1 - 4.6)
// ============================================================================
if ($tab === 'dashboard'):
    $kpi_produk = pg_fetch_result(pg_query($conn, "SELECT COUNT(*) FROM produk WHERE status_aktif = TRUE"), 0, 0);
    $kpi_kritis = pg_fetch_result(pg_query($conn, "SELECT COUNT(*) FROM produk WHERE stok_saat_ini <= stok_minimal"), 0, 0);
    $kpi_trx    = pg_fetch_result(pg_query($conn, "SELECT COUNT(*) FROM transaksi_pos WHERE status_pembayaran = 'Lunas'"), 0, 0);
    $kpi_omzet  = pg_fetch_result(pg_query($conn, "SELECT COALESCE(SUM(total_harga), 0) FROM transaksi_pos WHERE status_pembayaran = 'Lunas'"), 0, 0);

    $preset_queries = [
        '4.1' => [
            'label' => '4.1 Stok Kritis & Keranjang Aktif',
            'sql'   => "SELECT p.id_barcode, p.nama_produk, p.stok_saat_ini, p.stok_minimal,
       pm.nama_pemasok AS pemasok_tujuan, ka.id_keranjang, ka.status AS status_pesanan,
       COALESCE(pg.nama_lengkap, 'Belum Disetujui Admin') AS admin_penyetuju
FROM produk p
JOIN pemasok pm ON p.id_pemasok = pm.id_pemasok
LEFT JOIN (
    SELECT dpu.id_barcode, k.id_keranjang, k.status, k.id_pegawai
    FROM detail_pesanan_ulang dpu
    JOIN keranjang_pesanan_ulang k ON dpu.id_keranjang = k.id_keranjang
    WHERE k.status IN ('Dibuat', 'Disetujui')
) ka ON p.id_barcode = ka.id_barcode
LEFT JOIN pegawai pg ON ka.id_pegawai = pg.id_pegawai
WHERE p.stok_saat_ini <= p.stok_minimal
ORDER BY p.id_barcode ASC"
        ],
        '4.2' => [
            'label' => '4.2 Omzet Sah per Metode Bayar',
            'sql'   => "SELECT mp.nama_metode, COUNT(t.id_transaksi) AS jumlah_transaksi_sah,
       SUM(t.total_harga) AS total_omzet
FROM transaksi_pos t
JOIN metode_pembayaran mp ON t.id_metode = mp.id_metode
WHERE t.status_pembayaran = 'Lunas'
GROUP BY mp.nama_metode
ORDER BY total_omzet DESC"
        ],
        '4.3' => [
            'label' => '4.3 Bagi Hasil Konsinyasi UMKM',
            'sql'   => "SELECT s.nama_pemasok AS mitra_umkm, u.rekening_pembayaran,
       u.bagi_hasil AS persen_komisi_toko,
       SUM(dt.subtotal) AS total_penjualan_kotor,
       ROUND(SUM(dt.subtotal) * (u.bagi_hasil / 100), 2) AS hak_komisi_toko,
       ROUND(SUM(dt.subtotal) * (1 - (u.bagi_hasil / 100)), 2) AS hak_bersih_umkm
FROM detail_transaksi dt
JOIN transaksi_pos t ON dt.id_transaksi = t.id_transaksi
JOIN produk p ON dt.id_barcode = p.id_barcode
JOIN pemasok s ON p.id_pemasok = s.id_pemasok
JOIN pemasok_umkm u ON s.id_pemasok = u.id_pemasok
WHERE t.status_pembayaran = 'Lunas'
GROUP BY s.nama_pemasok, u.rekening_pembayaran, u.bagi_hasil"
        ],
        '4.4' => [
            'label' => '4.4 Rekapitulasi Struk Transaksi',
            'sql'   => "SELECT t.id_transaksi, t.waktu_transaksi, pg.nama_lengkap AS nama_kasir,
       ks.shift, p.nama_produk, p.kategori_produk, dt.jumlah,
       dt.harga_satuan, dt.nominal_diskon, dt.subtotal, t.status_pembayaran
FROM transaksi_pos t
JOIN kasir ks ON t.id_pegawai = ks.id_pegawai
JOIN pegawai pg ON ks.id_pegawai = pg.id_pegawai
JOIN detail_transaksi dt ON t.id_transaksi = dt.id_transaksi
JOIN produk p ON dt.id_barcode = p.id_barcode
ORDER BY t.waktu_transaksi ASC, dt.no_baris ASC"
        ],
        '4.5' => [
            'label' => '4.5 Batch Mendekati Kedaluwarsa (0-30 Hari)',
            'sql'   => "SELECT dbm.id_barang_masuk, bm.tanggal_diterima, p.id_barcode, p.nama_produk,
       dbm.jumlah AS jumlah_batch, dbm.tanggal_kedaluwarsa,
       (dbm.tanggal_kedaluwarsa - CURRENT_DATE) AS sisa_hari
FROM detail_barang_masuk dbm
JOIN barang_masuk bm ON dbm.id_barang_masuk = bm.id_barang_masuk
JOIN produk p ON dbm.id_barcode = p.id_barcode
WHERE dbm.tanggal_kedaluwarsa IS NOT NULL
  AND dbm.tanggal_kedaluwarsa >= CURRENT_DATE
  AND (dbm.tanggal_kedaluwarsa - CURRENT_DATE) <= 30
ORDER BY dbm.tanggal_kedaluwarsa ASC"
        ],
        '4.6' => [
            'label' => '4.6 Batch Melewati Kedaluwarsa',
            'sql'   => "SELECT dbm.id_barang_masuk, pr.id_barcode, pr.nama_produk,
       dbm.jumlah AS jumlah_batch, dbm.tanggal_kedaluwarsa,
       (CURRENT_DATE - dbm.tanggal_kedaluwarsa) AS hari_terlewat
FROM detail_barang_masuk dbm
JOIN produk pr ON dbm.id_barcode = pr.id_barcode
WHERE dbm.tanggal_kedaluwarsa IS NOT NULL
  AND dbm.tanggal_kedaluwarsa < CURRENT_DATE
ORDER BY dbm.tanggal_kedaluwarsa ASC"
        ]
    ];

    $active_sql = '';
    if (isset($_POST['preset_key']) && isset($preset_queries[$_POST['preset_key']])) {
        $active_sql = $preset_queries[$_POST['preset_key']]['sql'];
    } elseif (!empty($_POST['custom_sql'])) {
        $active_sql = trim($_POST['custom_sql']);
    }
?>
    <div class="kpi-grid">
        <div class="kpi-box">
            <div class="kpi-title">Total Produk Aktif</div>
            <div class="kpi-val"><?= htmlspecialchars($kpi_produk) ?> Item</div>
        </div>
        <div class="kpi-box">
            <div class="kpi-title">Produk Stok Kritis (&le; Min)</div>
            <div class="kpi-val" style="color:#dc2626;"><?= htmlspecialchars($kpi_kritis) ?> Item</div>
        </div>
        <div class="kpi-box">
            <div class="kpi-title">Transaksi Lunas</div>
            <div class="kpi-val"><?= htmlspecialchars($kpi_trx) ?> Transaksi</div>
        </div>
        <div class="kpi-box">
            <div class="kpi-title">Total Omzet Sah</div>
            <div class="kpi-val" style="color:#16a34a;">Rp <?= number_format((float)$kpi_omzet, 0, ',', '.') ?></div>
        </div>
    </div>

    <div class="card">
        <h2>Laporan Pengujian Query (4.1 – 4.6) & SQL Console</h2>
        <p>Klik salah satu tombol laporan di bawah atau jalankan kueri <code>SELECT</code> / <code>JOIN</code> secara manual:</p>

        <form method="POST" action="index.php?tab=dashboard" class="inline-form">
            <?php foreach ($preset_queries as $key => $item): ?>
                <button type="submit" name="preset_key" value="<?= $key ?>" class="btn">
                    <?= htmlspecialchars($item['label']) ?>
                </button>
            <?php endforeach; ?>
        </form>

        <form method="POST" action="index.php?tab=dashboard">
            <div class="form-group" style="margin-bottom: 10px;">
                <textarea name="custom_sql" rows="5" placeholder="Ketik perintah SELECT atau JOIN di sini..."><?= htmlspecialchars($active_sql) ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Jalankan Query</button>
            <a href="index.php?tab=dashboard" class="btn">Bersihkan</a>
        </form>

        <?php
        if ($active_sql !== '') {
            echo "<hr style='margin:18px 0;'><h3>Hasil Eksekusi Query:</h3>";
            if (preg_match('/^\s*(SELECT|WITH)\b/i', $active_sql)) {
                renderTabel($conn, $active_sql);
            } else {
                echo "<div class='alert alert-error'>Hanya perintah pembacaan data (<code>SELECT</code>) yang diizinkan pada konsol ini.</div>";
            }
        }
        ?>
    </div>

<?php
// ============================================================================
// TAB 2: PRODUK (FILTER LENGKAP + INDIKATOR BATCH KEDALUWARSA DINAMIS)
// ============================================================================
elseif ($tab === 'produk'):
    $can_crud = in_array($role, ['Kasir', 'Admin'], true);
    $cari     = trim($_GET['cari'] ?? '');
    $kategori = $_GET['filter_kategori'] ?? '';
    $status_f = $_GET['filter_status'] ?? '';
    $kondisi  = $_GET['filter_kondisi'] ?? '';
    $kat_opsi = ['Makanan Ringan', 'Makanan Instan', 'Minuman', 'Sembako', 'Layanan', 'Kebersihan'];

    $sql = "SELECT p.*, pm.nama_pemasok,
                   COALESCE(ed.jml_batch_ed, 0) AS jml_batch_ed,
                   COALESCE(ed.jml_batch_hampir_ed, 0) AS jml_batch_hampir_ed
            FROM produk p
            LEFT JOIN pemasok pm ON p.id_pemasok = pm.id_pemasok
            LEFT JOIN (
                SELECT id_barcode,
                       SUM(CASE WHEN tanggal_kedaluwarsa IS NOT NULL AND tanggal_kedaluwarsa < CURRENT_DATE THEN 1 ELSE 0 END) AS jml_batch_ed,
                       SUM(CASE WHEN tanggal_kedaluwarsa IS NOT NULL AND tanggal_kedaluwarsa >= CURRENT_DATE AND (tanggal_kedaluwarsa - CURRENT_DATE) <= 30 THEN 1 ELSE 0 END) AS jml_batch_hampir_ed
                FROM detail_barang_masuk
                GROUP BY id_barcode
            ) ed ON p.id_barcode = ed.id_barcode
            WHERE 1=1";
    $params = [];
    $idx = 1;
    if ($cari !== '') {
        $sql .= " AND (p.nama_produk ILIKE $" . $idx . " OR p.id_barcode ILIKE $" . $idx . ")";
        $params[] = "%$cari%";
        $idx++;
    }
    if ($kategori !== '') {
        $sql .= " AND p.kategori_produk = $" . $idx;
        $params[] = $kategori;
        $idx++;
    }
    if ($status_f === 't' || $status_f === 'f') {
        $sql .= " AND p.status_aktif = $" . $idx;
        $params[] = ($status_f === 't' ? 'true' : 'false');
        $idx++;
    }
    if ($kondisi === 'kritis') {
        $sql .= " AND p.stok_saat_ini IS NOT NULL AND p.stok_saat_ini <= p.stok_minimal";
    } elseif ($kondisi === 'ed') {
        $sql .= " AND (COALESCE(ed.jml_batch_ed, 0) > 0 OR COALESCE(ed.jml_batch_hampir_ed, 0) > 0)";
    }
    $sql .= " ORDER BY p.id_barcode ASC";
    $res = empty($params) ? pg_query($conn, $sql) : pg_query_params($conn, $sql, $params);
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Daftar Master Produk (Tabel PRODUK)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/produk/create.php" class="btn btn-primary">+ Tambah Produk Baru</a>
            <?php endif; ?>
        </div>
        <hr>

        <form method="GET" action="index.php" class="inline-form">
            <input type="hidden" name="tab" value="produk">
            <input type="text" name="cari" placeholder="Cari nama / barcode..." value="<?= htmlspecialchars($cari) ?>" style="min-width:190px;">
            <select name="filter_kategori">
                <option value="">-- Semua Kategori --</option>
                <?php foreach ($kat_opsi as $k): ?>
                    <option value="<?= $k ?>" <?= $kategori === $k ? 'selected' : '' ?>><?= $k ?></option>
                <?php endforeach; ?>
            </select>
            <select name="filter_status">
                <option value="">-- Semua Status --</option>
                <option value="t" <?= $status_f === 't' ? 'selected' : '' ?>>Aktif</option>
                <option value="f" <?= $status_f === 'f' ? 'selected' : '' ?>>Non-Aktif</option>
            </select>
            <select name="filter_kondisi">
                <option value="">-- Semua Kondisi Stok/Batch --</option>
                <option value="kritis" <?= $kondisi === 'kritis' ? 'selected' : '' ?>>Stok Kritis (&le; Min)</option>
                <option value="ed" <?= $kondisi === 'ed' ? 'selected' : '' ?>>Ada Batch Kedaluwarsa / Hampir ED</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="index.php?tab=produk" class="btn">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID Barcode</th>
                    <th>Nama Produk</th>
                    <th>Kategori</th>
                    <th>Harga Beli</th>
                    <th>Harga Jual</th>
                    <th>Stok / Min</th>
                    <th>Peringatan Batch</th>
                    <th>Pemasok</th>
                    <th>Status</th>
                    <?php if ($can_crud): ?><th>Aksi</th><?php endif; ?>
                </tr>
                <?php if (pg_num_rows($res) === 0): ?>
                    <tr><td colspan="<?= $can_crud ? 10 : 9 ?>" style="text-align:center;"><em>Tidak ada produk sesuai filter.</em></td></tr>
                <?php else: while ($r = pg_fetch_assoc($res)): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($r['id_barcode']) ?></code></td>
                        <td><?= htmlspecialchars($r['nama_produk']) ?></td>
                        <td><?= htmlspecialchars($r['kategori_produk']) ?></td>
                        <td><?= $r['harga_beli'] !== null ? 'Rp ' . number_format((float)$r['harga_beli'], 0, ',', '.') : '<em>NULL</em>' ?></td>
                        <td><strong>Rp <?= number_format((float)$r['harga_jual'], 0, ',', '.') ?></strong></td>
                        <td>
                            <?php if ($r['stok_saat_ini'] === null): ?>
                                <em>Layanan</em>
                            <?php else: ?>
                                <?= $r['stok_saat_ini'] ?> / <?= $r['stok_minimal'] ?>
                                <?php if ((int)$r['stok_saat_ini'] <= (int)$r['stok_minimal']): ?>
                                    <span style="color:#dc2626; font-weight:bold;">(Kritis)</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int)$r['jml_batch_ed'] > 0): ?>
                                <span class="badge badge-nonaktif"><?= $r['jml_batch_ed'] ?> Batch Kedaluwarsa</span>
                            <?php endif; ?>
                            <?php if ((int)$r['jml_batch_hampir_ed'] > 0): ?>
                                <span class="badge" style="background:#fef3c7; color:#92400e;"><?= $r['jml_batch_hampir_ed'] ?> Batch Hampir ED</span>
                            <?php endif; ?>
                            <?php if ((int)$r['jml_batch_ed'] === 0 && (int)$r['jml_batch_hampir_ed'] === 0): ?>
                                <span style="color:#64748b;">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $r['id_pemasok'] ? htmlspecialchars($r['id_pemasok'] . ' - ' . $r['nama_pemasok']) : '<em>NULL</em>' ?></td>
                        <td>
                            <?= $r['status_aktif'] === 't' ? '<span class="badge badge-aktif">Aktif</span>' : '<span class="badge badge-nonaktif">Non-Aktif</span>' ?>
                        </td>
                        <?php if ($can_crud): ?>
                        <td>
                            <a href="<?= BASE_URL ?>/produk/edit.php?id=<?= urlencode($r['id_barcode']) ?>" class="btn btn-warning btn-sm">Edit</a>
                            <a href="<?= BASE_URL ?>/produk/delete.php?id=<?= urlencode($r['id_barcode']) ?>"
                               class="btn btn-danger btn-sm"
                               onclick="return confirm('Yakin ingin menghapus produk <?= htmlspecialchars($r['id_barcode']) ?>?');">Hapus</a>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; endif; ?>
            </table>
        </div>
    </div>

<?php
// ============================================================================
// TAB 3: TRANSAKSI POS (DENGAN FILTER TRANSAKSI & FILTER RINCIAN ITEM/DISKON)
// ============================================================================
elseif ($tab === 'transaksi'):
    $can_crud      = ($role === 'Kasir');
    $cari_trx      = trim($_GET['cari_trx'] ?? '');
    $st_trx        = $_GET['filter_status_trx'] ?? '';
    $mtd_trx       = $_GET['filter_metode'] ?? '';

    $cari_dtl      = trim($_GET['cari_dtl'] ?? '');
    $filter_diskon = $_GET['filter_diskon'] ?? '';
    $tgl_mulai_dtl = $_GET['tgl_mulai_dtl'] ?? '';

    $sql_trx = "SELECT t.*, pg.nama_lengkap AS nama_kasir, mp.nama_metode
                FROM transaksi_pos t
                JOIN pegawai pg ON t.id_pegawai = pg.id_pegawai
                JOIN metode_pembayaran mp ON t.id_metode = mp.id_metode
                WHERE 1=1";
    $p_trx = [];
    $idx = 1;
    if ($cari_trx !== '') {
        $sql_trx .= " AND (t.id_transaksi ILIKE $" . $idx . " OR pg.nama_lengkap ILIKE $" . $idx . ")";
        $p_trx[] = "%$cari_trx%";
        $idx++;
    }
    if ($st_trx !== '') {
        $sql_trx .= " AND t.status_pembayaran = $" . $idx;
        $p_trx[] = $st_trx;
        $idx++;
    }
    if ($mtd_trx !== '') {
        $sql_trx .= " AND t.id_metode = $" . $idx;
        $p_trx[] = $mtd_trx;
        $idx++;
    }
    $sql_trx .= " ORDER BY t.id_transaksi ASC";
    $res_trx = empty($p_trx) ? pg_query($conn, $sql_trx) : pg_query_params($conn, $sql_trx, $p_trx);
    $res_mtd = pg_query($conn, "SELECT * FROM metode_pembayaran ORDER BY id_metode");

    // Query Rincian Item Transaksi (DETAIL_TRANSAKSI)
    $sql_dtl = "SELECT dt.id_transaksi, dt.no_baris, dt.id_barcode, p.nama_produk,
                       dt.jumlah, dt.harga_satuan, dt.nominal_diskon, dt.subtotal,
                       t.status_pembayaran
                FROM detail_transaksi dt
                JOIN transaksi_pos t ON dt.id_transaksi = t.id_transaksi
                JOIN pegawai pg ON t.id_pegawai = pg.id_pegawai
                JOIN produk p ON dt.id_barcode = p.id_barcode
                WHERE 1=1";
    $p_dtl = [];
    $idx = 1;
    if ($cari_trx !== '') {
        $sql_dtl .= " AND (t.id_transaksi ILIKE $" . $idx . " OR pg.nama_lengkap ILIKE $" . $idx . ")";
        $p_dtl[] = "%$cari_trx%";
        $idx++;
    }
    if ($st_trx !== '') {
        $sql_dtl .= " AND t.status_pembayaran = $" . $idx;
        $p_dtl[] = $st_trx;
        $idx++;
    }
    if ($mtd_trx !== '') {
        $sql_dtl .= " AND t.id_metode = $" . $idx;
        $p_dtl[] = $mtd_trx;
        $idx++;
    }
    if ($cari_dtl !== '') {
        $sql_dtl .= " AND (p.nama_produk ILIKE $" . $idx . " OR dt.id_barcode ILIKE $" . $idx . " OR dt.id_transaksi ILIKE $" . $idx . ")";
        $p_dtl[] = "%$cari_dtl%";
        $idx++;
    }
    if ($filter_diskon === 'ada') {
        $sql_dtl .= " AND dt.nominal_diskon > 0";
    } elseif ($filter_diskon === 'tidak') {
        $sql_dtl .= " AND dt.nominal_diskon = 0";
    }
    if ($tgl_mulai_dtl !== '') {
        $sql_dtl .= " AND DATE(t.waktu_transaksi) >= $" . $idx;
        $p_dtl[] = $tgl_mulai_dtl;
        $idx++;
    }
    $sql_dtl .= " ORDER BY dt.id_transaksi ASC, dt.no_baris ASC";
    $res_dtl = empty($p_dtl) ? pg_query($conn, $sql_dtl) : pg_query_params($conn, $sql_dtl, $p_dtl);
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Transaksi Penjualan (Tabel TRANSAKSI_POS)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/transaksi/create.php" class="btn btn-primary">+ Buat Transaksi Baru</a>
            <?php endif; ?>
        </div>
        <hr>

        <form method="GET" action="index.php" class="inline-form">
            <input type="hidden" name="tab" value="transaksi">
            <input type="hidden" name="cari_dtl" value="<?= htmlspecialchars($cari_dtl) ?>">
            <input type="hidden" name="filter_diskon" value="<?= htmlspecialchars($filter_diskon) ?>">
            <input type="hidden" name="tgl_mulai_dtl" value="<?= htmlspecialchars($tgl_mulai_dtl) ?>">

            <input type="text" name="cari_trx" placeholder="Cari ID Transaksi / Kasir..." value="<?= htmlspecialchars($cari_trx) ?>">
            <select name="filter_status_trx">
                <option value="">-- Semua Status Bayar --</option>
                <?php foreach (['Lunas', 'Menunggu', 'Dibatalkan'] as $st): ?>
                    <option value="<?= $st ?>" <?= $st_trx === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
            <select name="filter_metode">
                <option value="">-- Semua Metode Bayar --</option>
                <?php while ($m = pg_fetch_assoc($res_mtd)): ?>
                    <option value="<?= $m['id_metode'] ?>" <?= $mtd_trx === $m['id_metode'] ? 'selected' : '' ?>><?= htmlspecialchars($m['nama_metode']) ?></option>
                <?php endwhile; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="index.php?tab=transaksi" class="btn">Reset Semua</a>
        </form>

        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID Transaksi</th>
                    <th>Waktu Transaksi</th>
                    <th>Kasir</th>
                    <th>Metode Bayar</th>
                    <th>Total Harga</th>
                    <th>Status Pembayaran</th>
                    <?php if ($can_crud): ?><th>Aksi</th><?php endif; ?>
                </tr>
                <?php if (pg_num_rows($res_trx) === 0): ?>
                    <tr><td colspan="<?= $can_crud ? 7 : 6 ?>" style="text-align:center;"><em>Tidak ada transaksi sesuai filter.</em></td></tr>
                <?php else: while ($r = pg_fetch_assoc($res_trx)): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($r['id_transaksi']) ?></code></td>
                        <td><?= htmlspecialchars($r['waktu_transaksi']) ?></td>
                        <td><?= htmlspecialchars($r['id_pegawai'] . ' - ' . $r['nama_kasir']) ?></td>
                        <td><?= htmlspecialchars($r['nama_metode']) ?></td>
                        <td><strong>Rp <?= number_format((float)$r['total_harga'], 0, ',', '.') ?></strong></td>
                        <td><?= htmlspecialchars($r['status_pembayaran']) ?></td>
                        <?php if ($can_crud): ?>
                        <td>
                            <a href="<?= BASE_URL ?>/transaksi/edit.php?id=<?= urlencode($r['id_transaksi']) ?>" class="btn btn-warning btn-sm">Ubah Status</a>
                            <a href="<?= BASE_URL ?>/transaksi/delete.php?id=<?= urlencode($r['id_transaksi']) ?>"
                               class="btn btn-danger btn-sm"
                               onclick="return confirm('Hapus transaksi <?= htmlspecialchars($r['id_transaksi']) ?> beserta rinciannya?');">Hapus</a>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; endif; ?>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>Rincian Item Transaksi (Tabel DETAIL_TRANSAKSI)</h2>

        <form method="GET" action="index.php" class="inline-form">
            <input type="hidden" name="tab" value="transaksi">
            <input type="hidden" name="cari_trx" value="<?= htmlspecialchars($cari_trx) ?>">
            <input type="hidden" name="filter_status_trx" value="<?= htmlspecialchars($st_trx) ?>">
            <input type="hidden" name="filter_metode" value="<?= htmlspecialchars($mtd_trx) ?>">

            <input type="text" name="cari_dtl" placeholder="Cari produk / barcode / ID TRX..." value="<?= htmlspecialchars($cari_dtl) ?>" style="min-width:210px;">
            <select name="filter_diskon">
                <option value="">-- Semua Status Diskon --</option>
                <option value="ada" <?= $filter_diskon === 'ada' ? 'selected' : '' ?>>Dengan Diskon (&gt; 0)</option>
                <option value="tidak" <?= $filter_diskon === 'tidak' ? 'selected' : '' ?>>Tanpa Diskon (= 0)</option>
            </select>
            <input type="date" name="tgl_mulai_dtl" value="<?= htmlspecialchars($tgl_mulai_dtl) ?>" title="Dari tanggal transaksi">
            <button type="submit" class="btn btn-primary">Filter Item</button>
            <a href="index.php?tab=transaksi" class="btn">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID Transaksi</th>
                    <th>No. Baris</th>
                    <th>ID Barcode</th>
                    <th>Nama Produk</th>
                    <th>Jumlah</th>
                    <th>Harga Satuan</th>
                    <th>Nominal Diskon</th>
                    <th>Subtotal</th>
                    <th>Status TRX</th>
                </tr>
                <?php
                $total_qty_sah = 0;
                $total_diskon_sah = 0;
                if (pg_num_rows($res_dtl) === 0):
                ?>
                    <tr><td colspan="9" style="text-align:center;"><em>Tidak ada rincian item sesuai filter.</em></td></tr>
                <?php
                else:
                    while ($d = pg_fetch_assoc($res_dtl)):
                        if ($d['status_pembayaran'] !== 'Dibatalkan') {
                            $total_qty_sah += (float)$d['jumlah'];
                            $total_diskon_sah += (float)$d['nominal_diskon'];
                        }
                ?>
                    <tr>
                        <td><code><?= htmlspecialchars($d['id_transaksi']) ?></code></td>
                        <td><?= htmlspecialchars($d['no_baris']) ?></td>
                        <td><code><?= htmlspecialchars($d['id_barcode']) ?></code></td>
                        <td><?= htmlspecialchars($d['nama_produk']) ?></td>
                        <td><?= htmlspecialchars($d['jumlah']) ?></td>
                        <td>Rp <?= number_format((float)$d['harga_satuan'], 0, ',', '.') ?></td>
                        <td>
                            <?php if ((float)$d['nominal_diskon'] > 0): ?>
                                <strong style="color:#16a34a;">Rp <?= number_format((float)$d['nominal_diskon'], 0, ',', '.') ?></strong>
                            <?php else: ?>
                                Rp 0
                            <?php endif; ?>
                        </td>
                        <td><strong>Rp <?= number_format((float)$d['subtotal'], 0, ',', '.') ?></strong></td>
                        <td><?= htmlspecialchars($d['status_pembayaran']) ?></td>
                    </tr>
                <?php
                    endwhile;
                endif;
                ?>
            </table>
        </div>

        <div style="margin-top:10px; font-size:13px; color:#334155;">
            <strong>Rekap Filter Aktif (Transaksi Tidak Dibatalkan):</strong>
            Total Kuantitas Terjual = <strong><?= number_format($total_qty_sah, 2, ',', '.') ?></strong> |
            Total Potongan Diskon = <strong>Rp <?= number_format($total_diskon_sah, 0, ',', '.') ?></strong>
        </div>
    </div>
<?php
// ============================================================================
// TAB 4: KERANJANG PESANAN ULANG (DENGAN FILTER STATUS & PEMASOK)
// ============================================================================
elseif ($tab === 'restock'):
    $can_create = in_array($role, ['Kasir', 'Admin'], true);
    $is_admin   = ($role === 'Admin');
    $st_krj     = $_GET['filter_status_krj'] ?? '';
    $pm_krj     = $_GET['filter_pemasok_krj'] ?? '';

    $sql_krj = "SELECT k.*, pm.nama_pemasok, pg.nama_lengkap AS admin_penyetuju
                FROM keranjang_pesanan_ulang k
                JOIN pemasok pm ON k.id_pemasok = pm.id_pemasok
                LEFT JOIN pegawai pg ON k.id_pegawai = pg.id_pegawai
                WHERE 1=1";
    $p_krj = [];
    $idx = 1;
    if ($st_krj !== '') {
        $sql_krj .= " AND k.status = $" . $idx;
        $p_krj[] = $st_krj;
        $idx++;
    }
    if ($pm_krj !== '') {
        $sql_krj .= " AND k.id_pemasok = $" . $idx;
        $p_krj[] = $pm_krj;
        $idx++;
    }
    $sql_krj .= " ORDER BY k.id_keranjang ASC";
    $res_krj = empty($p_krj) ? pg_query($conn, $sql_krj) : pg_query_params($conn, $sql_krj, $p_krj);
    $res_igr = pg_query($conn, "SELECT pi.id_pemasok, pm.nama_pemasok FROM pemasok_indogrosir pi JOIN pemasok pm ON pi.id_pemasok = pm.id_pemasok ORDER BY pi.id_pemasok");
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Keranjang Pesanan Ulang Indogrosir (KERANJANG_PESANAN_ULANG)</h2>
            <?php if ($can_create): ?>
                <a href="<?= BASE_URL ?>/restock/create.php" class="btn btn-primary">+ Buat Keranjang Pesanan</a>
            <?php endif; ?>
        </div>
        <hr>

        <form method="GET" action="index.php" class="inline-form">
            <input type="hidden" name="tab" value="restock">
            <select name="filter_status_krj">
                <option value="">-- Semua Status Pesanan --</option>
                <?php foreach (['Dibuat', 'Disetujui', 'Dipesan', 'Selesai'] as $st): ?>
                    <option value="<?= $st ?>" <?= $st_krj === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
            <select name="filter_pemasok_krj">
                <option value="">-- Semua Indogrosir --</option>
                <?php while ($ig = pg_fetch_assoc($res_igr)): ?>
                    <option value="<?= $ig['id_pemasok'] ?>" <?= $pm_krj === $ig['id_pemasok'] ? 'selected' : '' ?>><?= htmlspecialchars($ig['nama_pemasok']) ?></option>
                <?php endwhile; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="index.php?tab=restock" class="btn">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID Keranjang</th>
                    <th>Tanggal Dibuat</th>
                    <th>Pemasok Indogrosir</th>
                    <th>Status</th>
                    <th>Admin Penyetuju</th>
                    <?php if ($can_create): ?><th>Aksi</th><?php endif; ?>
                </tr>
                <?php if (pg_num_rows($res_krj) === 0): ?>
                    <tr><td colspan="<?= $can_create ? 6 : 5 ?>" style="text-align:center;"><em>Tidak ada keranjang pesanan sesuai filter.</em></td></tr>
                <?php else: while ($r = pg_fetch_assoc($res_krj)): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($r['id_keranjang']) ?></code></td>
                        <td><?= htmlspecialchars($r['tanggal_dibuat']) ?></td>
                        <td><?= htmlspecialchars($r['id_pemasok'] . ' - ' . $r['nama_pemasok']) ?></td>
                        <td><strong><?= htmlspecialchars($r['status']) ?></strong></td>
                        <td><?= $r['id_pegawai'] ? htmlspecialchars($r['id_pegawai'] . ' - ' . $r['admin_penyetuju']) : '<em>Belum Disetujui (NULL)</em>' ?></td>
                        <?php if ($can_create): ?>
                        <td>
                            <?php if ($is_admin): ?>
                                <a href="<?= BASE_URL ?>/restock/edit.php?id=<?= urlencode($r['id_keranjang']) ?>" class="btn btn-success btn-sm">Approval / Status</a>
                            <?php endif; ?>
                            <?php if ($is_admin || ($role === 'Kasir' && $r['status'] === 'Dibuat')): ?>
                                <a href="<?= BASE_URL ?>/restock/delete.php?id=<?= urlencode($r['id_keranjang']) ?>"
                                   class="btn btn-danger btn-sm"
                                   onclick="return confirm('Hapus keranjang <?= htmlspecialchars($r['id_keranjang']) ?>?');">Hapus</a>
                            <?php elseif ($role === 'Kasir'): ?>
                                <em>Terkunci (Sudah Diproses Admin)</em>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; endif; ?>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>Detail Item Pesanan Ulang (Tabel DETAIL_PESANAN_ULANG)</h2>
        <?php renderTabel($conn, "SELECT dpu.id_keranjang, dpu.id_barcode, p.nama_produk, dpu.jumlah_pesan FROM detail_pesanan_ulang dpu JOIN produk p ON dpu.id_barcode = p.id_barcode ORDER BY dpu.id_keranjang, dpu.id_barcode"); ?>
    </div>

<?php
// ============================================================================
// TAB 5: PENERIMAAN BARANG MASUK (FILTER + PENANDA STATUS KEDALUWARSA BATCH)
// ============================================================================
elseif ($tab === 'barang_masuk'):
    $can_crud = ($role === 'Admin');
    $pm_bm    = $_GET['filter_pemasok_bm'] ?? '';
    $ed_bm    = $_GET['filter_ed_bm'] ?? '';

    $sql_bm = "SELECT bm.*, pm.nama_pemasok, pg.nama_lengkap AS penerima
               FROM barang_masuk bm
               JOIN pemasok pm ON bm.id_pemasok = pm.id_pemasok
               JOIN pegawai pg ON bm.id_pegawai = pg.id_pegawai
               WHERE 1=1";
    $p_bm = [];
    if ($pm_bm !== '') {
        $sql_bm .= " AND bm.id_pemasok = $1";
        $p_bm[] = $pm_bm;
    }
    $sql_bm .= " ORDER BY bm.id_barang_masuk ASC";
    $res_bm = empty($p_bm) ? pg_query($conn, $sql_bm) : pg_query_params($conn, $sql_bm, $p_bm);
    $res_pm_opt = pg_query($conn, "SELECT id_pemasok, nama_pemasok FROM pemasok ORDER BY id_pemasok");

    // Query rincian batch + status kedaluwarsa
    $sql_dbm = "SELECT dbm.id_barang_masuk, dbm.no_baris, dbm.id_barcode, p.nama_produk,
                       dbm.jumlah, dbm.tanggal_kedaluwarsa,
                       CASE
                           WHEN dbm.tanggal_kedaluwarsa IS NULL THEN 'Tanpa ED'
                           WHEN dbm.tanggal_kedaluwarsa < CURRENT_DATE THEN 'Kedaluwarsa'
                           WHEN (dbm.tanggal_kedaluwarsa - CURRENT_DATE) <= 30 THEN 'Mendekati ED'
                           ELSE 'Aman'
                       END AS status_batch
                FROM detail_barang_masuk dbm
                JOIN barang_masuk bm ON dbm.id_barang_masuk = bm.id_barang_masuk
                JOIN produk p ON dbm.id_barcode = p.id_barcode
                WHERE 1=1";
    $p_dbm = [];
    $idx = 1;
    if ($pm_bm !== '') {
        $sql_dbm .= " AND bm.id_pemasok = $" . $idx;
        $p_dbm[] = $pm_bm;
        $idx++;
    }
    if ($ed_bm === 'expired') {
        $sql_dbm .= " AND dbm.tanggal_kedaluwarsa IS NOT NULL AND dbm.tanggal_kedaluwarsa < CURRENT_DATE";
    } elseif ($ed_bm === 'hampir_ed') {
        $sql_dbm .= " AND dbm.tanggal_kedaluwarsa IS NOT NULL AND dbm.tanggal_kedaluwarsa >= CURRENT_DATE AND (dbm.tanggal_kedaluwarsa - CURRENT_DATE) <= 30";
    } elseif ($ed_bm === 'aman') {
        $sql_dbm .= " AND (dbm.tanggal_kedaluwarsa IS NULL OR (dbm.tanggal_kedaluwarsa - CURRENT_DATE) > 30)";
    }
    $sql_dbm .= " ORDER BY dbm.id_barang_masuk, dbm.no_baris";
    $res_dbm = empty($p_dbm) ? pg_query($conn, $sql_dbm) : pg_query_params($conn, $sql_dbm, $p_dbm);
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Penerimaan Barang Masuk (Tabel BARANG_MASUK)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/barang_masuk/create.php" class="btn btn-primary">+ Catat Barang Masuk</a>
            <?php endif; ?>
        </div>
        <hr>

        <form method="GET" action="index.php" class="inline-form">
            <input type="hidden" name="tab" value="barang_masuk">
            <select name="filter_pemasok_bm">
                <option value="">-- Semua Pemasok --</option>
                <?php while ($pm = pg_fetch_assoc($res_pm_opt)): ?>
                    <option value="<?= $pm['id_pemasok'] ?>" <?= $pm_bm === $pm['id_pemasok'] ? 'selected' : '' ?>><?= htmlspecialchars($pm['nama_pemasok']) ?></option>
                <?php endwhile; ?>
            </select>
            <select name="filter_ed_bm">
                <option value="">-- Semua Status Kedaluwarsa Batch --</option>
                <option value="expired" <?= $ed_bm === 'expired' ? 'selected' : '' ?>>Sudah Kedaluwarsa</option>
                <option value="hampir_ed" <?= $ed_bm === 'hampir_ed' ? 'selected' : '' ?>>Mendekati ED (0-30 Hari)</option>
                <option value="aman" <?= $ed_bm === 'aman' ? 'selected' : '' ?>>Aman (&gt; 30 Hari)</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="index.php?tab=barang_masuk" class="btn">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID Barang Masuk</th>
                    <th>Tanggal Diterima</th>
                    <th>Pemasok</th>
                    <th>Pegawai Penerima</th>
                    <?php if ($can_crud): ?><th>Aksi</th><?php endif; ?>
                </tr>
                <?php while ($r = pg_fetch_assoc($res_bm)): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($r['id_barang_masuk']) ?></code></td>
                        <td><?= htmlspecialchars($r['tanggal_diterima']) ?></td>
                        <td><?= htmlspecialchars($r['id_pemasok'] . ' - ' . $r['nama_pemasok']) ?></td>
                        <td><?= htmlspecialchars($r['id_pegawai'] . ' - ' . $r['penerima']) ?></td>
                        <?php if ($can_crud): ?>
                        <td>
                            <a href="<?= BASE_URL ?>/barang_masuk/delete.php?id=<?= urlencode($r['id_barang_masuk']) ?>"
                               class="btn btn-danger btn-sm"
                               onclick="return confirm('Hapus faktur barang masuk <?= htmlspecialchars($r['id_barang_masuk']) ?>?');">Hapus</a>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; ?>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>Rincian Batch & Status Kedaluwarsa (Tabel DETAIL_BARANG_MASUK)</h2>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID Barang Masuk</th>
                    <th>No. Baris</th>
                    <th>ID Barcode</th>
                    <th>Nama Produk</th>
                    <th>Jumlah Batch</th>
                    <th>Tanggal Kedaluwarsa</th>
                    <th>Status Batch</th>
                </tr>
                <?php if (pg_num_rows($res_dbm) === 0): ?>
                    <tr><td colspan="7" style="text-align:center;"><em>Tidak ada batch sesuai filter.</em></td></tr>
                <?php else: while ($b = pg_fetch_assoc($res_dbm)): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($b['id_barang_masuk']) ?></code></td>
                        <td><?= htmlspecialchars($b['no_baris']) ?></td>
                        <td><code><?= htmlspecialchars($b['id_barcode']) ?></code></td>
                        <td><?= htmlspecialchars($b['nama_produk']) ?></td>
                        <td><?= htmlspecialchars($b['jumlah']) ?></td>
                        <td><?= $b['tanggal_kedaluwarsa'] ? htmlspecialchars($b['tanggal_kedaluwarsa']) : '<em>NULL</em>' ?></td>
                        <td>
                            <?php if ($b['status_batch'] === 'Kedaluwarsa'): ?>
                                <span class="badge badge-nonaktif">Kedaluwarsa</span>
                            <?php elseif ($b['status_batch'] === 'Mendekati ED'): ?>
                                <span class="badge" style="background:#fef3c7; color:#92400e;">Mendekati ED (&le; 30 Hari)</span>
                            <?php else: ?>
                                <span class="badge badge-aktif"><?= htmlspecialchars($b['status_batch']) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; endif; ?>
            </table>
        </div>
    </div>

<?php
// ============================================================================
// TAB 6: PEMASOK (DENGAN FILTER NAMA, JENIS, & STATUS)
// ============================================================================
elseif ($tab === 'pemasok'):
    $can_crud  = ($role === 'Admin');
    $cari_pm   = trim($_GET['cari_pm'] ?? '');
    $jenis_pm  = $_GET['filter_jenis_pm'] ?? '';
    $status_pm = $_GET['filter_status_pm'] ?? '';

    $sql_pm = "SELECT pm.*, pi.id_anggota, pu.bagi_hasil, pu.rekening_pembayaran
               FROM pemasok pm
               LEFT JOIN pemasok_indogrosir pi ON pm.id_pemasok = pi.id_pemasok
               LEFT JOIN pemasok_umkm pu ON pm.id_pemasok = pu.id_pemasok
               WHERE 1=1";
    $p_pm = [];
    $idx = 1;
    if ($cari_pm !== '') {
        $sql_pm .= " AND (pm.nama_pemasok ILIKE $" . $idx . " OR pm.kontak_personal ILIKE $" . $idx . ")";
        $p_pm[] = "%$cari_pm%";
        $idx++;
    }
    if ($jenis_pm !== '') {
        $sql_pm .= " AND pm.jenis_pemasok = $" . $idx;
        $p_pm[] = $jenis_pm;
        $idx++;
    }
    if ($status_pm === 't' || $status_pm === 'f') {
        $sql_pm .= " AND pm.status_aktif = $" . $idx;
        $p_pm[] = ($status_pm === 't' ? 'true' : 'false');
        $idx++;
    }
    $sql_pm .= " ORDER BY pm.id_pemasok ASC";
    $res_pm = empty($p_pm) ? pg_query($conn, $sql_pm) : pg_query_params($conn, $sql_pm, $p_pm);
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Data Mitra Pemasok (PEMASOK, INDOGROSIR, UMKM)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/pemasok/create.php" class="btn btn-primary">+ Tambah Pemasok Baru</a>
            <?php endif; ?>
        </div>
        <hr>

        <form method="GET" action="index.php" class="inline-form">
            <input type="hidden" name="tab" value="pemasok">
            <input type="text" name="cari_pm" placeholder="Cari nama pemasok / kontak..." value="<?= htmlspecialchars($cari_pm) ?>">
            <select name="filter_jenis_pm">
                <option value="">-- Semua Jenis --</option>
                <option value="Indogrosir" <?= $jenis_pm === 'Indogrosir' ? 'selected' : '' ?>>Indogrosir</option>
                <option value="UMKM" <?= $jenis_pm === 'UMKM' ? 'selected' : '' ?>>UMKM</option>
            </select>
            <select name="filter_status_pm">
                <option value="">-- Semua Status --</option>
                <option value="t" <?= $status_pm === 't' ? 'selected' : '' ?>>Aktif</option>
                <option value="f" <?= $status_pm === 'f' ? 'selected' : '' ?>>Non-Aktif</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="index.php?tab=pemasok" class="btn">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID</th>
                    <th>Nama Pemasok</th>
                    <th>Jenis</th>
                    <th>Kontak & Telepon</th>
                    <th>Detail Subclass (ID Anggota / Bagi Hasil & Rekening)</th>
                    <th>Status</th>
                    <?php if ($can_crud): ?><th>Aksi</th><?php endif; ?>
                </tr>
                <?php if (pg_num_rows($res_pm) === 0): ?>
                    <tr><td colspan="<?= $can_crud ? 7 : 6 ?>" style="text-align:center;"><em>Tidak ada pemasok sesuai filter.</em></td></tr>
                <?php else: while ($r = pg_fetch_assoc($res_pm)): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($r['id_pemasok']) ?></code></td>
                        <td><?= htmlspecialchars($r['nama_pemasok']) ?></td>
                        <td><strong><?= htmlspecialchars($r['jenis_pemasok']) ?></strong></td>
                        <td><?= htmlspecialchars(($r['kontak_personal'] ?? '-') . ' (' . $r['no_telepon'] . ')') ?></td>
                        <td>
                            <?php if ($r['jenis_pemasok'] === 'Indogrosir'): ?>
                                ID Anggota: <code><?= htmlspecialchars((string)$r['id_anggota']) ?></code>
                            <?php else: ?>
                                Komisi Toko: <strong><?= htmlspecialchars((string)$r['bagi_hasil']) ?>%</strong> |
                                Rek: <?= htmlspecialchars((string)$r['rekening_pembayaran']) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= $r['status_aktif'] === 't' ? '<span class="badge badge-aktif">Aktif</span>' : '<span class="badge badge-nonaktif">Non-Aktif</span>' ?>
                        </td>
                        <?php if ($can_crud): ?>
                        <td>
                            <a href="<?= BASE_URL ?>/pemasok/edit.php?id=<?= urlencode($r['id_pemasok']) ?>" class="btn btn-warning btn-sm">Edit</a>
                            <a href="<?= BASE_URL ?>/pemasok/delete.php?id=<?= urlencode($r['id_pemasok']) ?>"
                               class="btn btn-danger btn-sm"
                               onclick="return confirm('Hapus pemasok <?= htmlspecialchars($r['id_pemasok']) ?>?');">Hapus</a>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; endif; ?>
            </table>
        </div>
    </div>

<?php
// ============================================================================
// TAB 7: PEGAWAI (DENGAN FILTER NAMA, PERAN, & STATUS)
// ============================================================================
elseif ($tab === 'pegawai'):
    $can_crud  = ($role === 'Owner');
    $cari_pg   = trim($_GET['cari_pg'] ?? '');
    $peran_pg  = $_GET['filter_peran_pg'] ?? '';
    $status_pg = $_GET['filter_status_pg'] ?? '';

    $sql_pg = "SELECT pg.*, ks.shift
               FROM pegawai pg
               LEFT JOIN kasir ks ON pg.id_pegawai = ks.id_pegawai
               WHERE 1=1";
    $p_pg = [];
    $idx = 1;
    if ($cari_pg !== '') {
        $sql_pg .= " AND (pg.nama_lengkap ILIKE $" . $idx . " OR pg.nama_pengguna ILIKE $" . $idx . ")";
        $p_pg[] = "%$cari_pg%";
        $idx++;
    }
    if ($peran_pg !== '') {
        $sql_pg .= " AND pg.peran = $" . $idx;
        $p_pg[] = $peran_pg;
        $idx++;
    }
    if ($status_pg === 't' || $status_pg === 'f') {
        $sql_pg .= " AND pg.status_aktif = $" . $idx;
        $p_pg[] = ($status_pg === 't' ? 'true' : 'false');
        $idx++;
    }
    $sql_pg .= " ORDER BY pg.id_pegawai ASC";
    $res_pg = empty($p_pg) ? pg_query($conn, $sql_pg) : pg_query_params($conn, $sql_pg, $p_pg);
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Manajemen Pegawai (PEGAWAI, ADMIN, KASIR, OWNER)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/pegawai/create.php" class="btn btn-primary">+ Tambah Pegawai Baru</a>
            <?php endif; ?>
        </div>
        <hr>

        <form method="GET" action="index.php" class="inline-form">
            <input type="hidden" name="tab" value="pegawai">
            <input type="text" name="cari_pg" placeholder="Cari nama / username..." value="<?= htmlspecialchars($cari_pg) ?>">
            <select name="filter_peran_pg">
                <option value="">-- Semua Peran --</option>
                <?php foreach (['Admin', 'Kasir', 'Owner'] as $pr): ?>
                    <option value="<?= $pr ?>" <?= $peran_pg === $pr ? 'selected' : '' ?>><?= $pr ?></option>
                <?php endforeach; ?>
            </select>
            <select name="filter_status_pg">
                <option value="">-- Semua Status --</option>
                <option value="t" <?= $status_pg === 't' ? 'selected' : '' ?>>Aktif</option>
                <option value="f" <?= $status_pg === 'f' ? 'selected' : '' ?>>Non-Aktif</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="index.php?tab=pegawai" class="btn">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID Pegawai</th>
                    <th>Nama Lengkap</th>
                    <th>No. Telepon</th>
                    <th>Username</th>
                    <th>Peran (Subclass)</th>
                    <th>Status</th>
                    <?php if ($can_crud): ?><th>Aksi</th><?php endif; ?>
                </tr>
                <?php if (pg_num_rows($res_pg) === 0): ?>
                    <tr><td colspan="<?= $can_crud ? 7 : 6 ?>" style="text-align:center;"><em>Tidak ada pegawai sesuai filter.</em></td></tr>
                <?php else: while ($r = pg_fetch_assoc($res_pg)): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($r['id_pegawai']) ?></code></td>
                        <td><?= htmlspecialchars($r['nama_lengkap']) ?></td>
                        <td><?= htmlspecialchars($r['no_telepon']) ?></td>
                        <td><code><?= htmlspecialchars($r['nama_pengguna']) ?></code></td>
                        <td>
                            <span class="badge badge-<?= htmlspecialchars($r['peran']) ?>"><?= htmlspecialchars($r['peran']) ?></span>
                            <?= $r['shift'] ? ' (Shift: ' . htmlspecialchars($r['shift']) . ')' : '' ?>
                        </td>
                        <td>
                            <?= $r['status_aktif'] === 't' ? '<span class="badge badge-aktif">Aktif</span>' : '<span class="badge badge-nonaktif">Non-Aktif</span>' ?>
                        </td>
                        <?php if ($can_crud): ?>
                        <td>
                            <a href="<?= BASE_URL ?>/pegawai/edit.php?id=<?= urlencode($r['id_pegawai']) ?>" class="btn btn-warning btn-sm">Edit</a>
                            <a href="<?= BASE_URL ?>/pegawai/delete.php?id=<?= urlencode($r['id_pegawai']) ?>"
                               class="btn btn-danger btn-sm"
                               onclick="return confirm('Hapus pegawai <?= htmlspecialchars($r['id_pegawai']) ?>?');">Hapus</a>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; endif; ?>
            </table>
        </div>
    </div>

<?php
// ============================================================================
// TAB 8: TABEL REFERENSI & SUBCLASS LAINNYA
// ============================================================================
elseif ($tab === 'referensi'):
?>
    <div class="card">
        <h2>Tabel METODE_PEMBAYARAN</h2>
        <?php renderTabel($conn, "SELECT * FROM metode_pembayaran ORDER BY id_metode"); ?>
    </div>
    <div class="card">
        <h2>Tabel Subclass Pegawai (ADMIN, KASIR, OWNER)</h2>
        <?php renderTabel($conn, "SELECT * FROM admin ORDER BY id_pegawai"); ?>
        <?php renderTabel($conn, "SELECT * FROM kasir ORDER BY id_pegawai"); ?>
        <?php renderTabel($conn, "SELECT * FROM owner ORDER BY id_pegawai"); ?>
    </div>
    <div class="card">
        <h2>Tabel Subclass Pemasok (PEMASOK_INDOGROSIR & PEMASOK_UMKM)</h2>
        <?php renderTabel($conn, "SELECT * FROM pemasok_indogrosir ORDER BY id_pemasok"); ?>
        <?php renderTabel($conn, "SELECT * FROM pemasok_umkm ORDER BY id_pemasok"); ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/layout/footer.php'; ?>