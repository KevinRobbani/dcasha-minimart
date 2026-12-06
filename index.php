<?php
require_once __DIR__ . '/config/db.php';
cekLogin();

$role = $_SESSION['peran'];
$tab  = $_GET['tab'] ?? 'dashboard';

// Helper untuk merender tabel secara umum
function renderTabel($conn, $sql) {
    $res = pg_query($conn, $sql);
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
        echo "<tr><td colspan='{$cols}' style='text-align:center;'><em>Tidak ada data.</em></td></tr>";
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

<!-- BANNER INFORMASI HAK AKSES ROLE -->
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
            'label' => '4.5 Batch Mendekati Kedaluwarsa',
            'sql'   => "SELECT dbm.id_barang_masuk, bm.tanggal_diterima, p.id_barcode, p.nama_produk,
       dbm.jumlah AS jumlah_batch, dbm.tanggal_kedaluwarsa,
       (dbm.tanggal_kedaluwarsa - CURRENT_DATE) AS sisa_hari
FROM detail_barang_masuk dbm
JOIN barang_masuk bm ON dbm.id_barang_masuk = bm.id_barang_masuk
JOIN produk p ON dbm.id_barcode = p.id_barcode
WHERE dbm.tanggal_kedaluwarsa IS NOT NULL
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
// TAB 2: PRODUK (CRUD: KASIR & ADMIN | READ: OWNER)
// ============================================================================
elseif ($tab === 'produk'):
    $can_crud = in_array($role, ['Kasir', 'Admin'], true);
    $cari     = trim($_GET['cari'] ?? '');
    $kategori = $_GET['filter_kategori'] ?? '';
    $kat_opsi = ['Makanan Ringan', 'Makanan Instan', 'Minuman', 'Sembako', 'Layanan', 'Kebersihan'];

    $sql = "SELECT p.*, pm.nama_pemasok FROM produk p LEFT JOIN pemasok pm ON p.id_pemasok = pm.id_pemasok WHERE 1=1";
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
            <input type="text" name="cari" placeholder="Cari nama produk / barcode..." value="<?= htmlspecialchars($cari) ?>" style="min-width:220px;">
            <select name="filter_kategori">
                <option value="">-- Semua Kategori --</option>
                <?php foreach ($kat_opsi as $k): ?>
                    <option value="<?= $k ?>" <?= $kategori === $k ? 'selected' : '' ?>><?= $k ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn">Cari</button>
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
                    <th>Pemasok</th>
                    <th>Status</th>
                    <?php if ($can_crud): ?><th>Aksi</th><?php endif; ?>
                </tr>
                <?php while ($r = pg_fetch_assoc($res)): ?>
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
                        <td><?= $r['id_pemasok'] ? htmlspecialchars($r['id_pemasok'] . ' - ' . $r['nama_pemasok']) : '<em>NULL</em>' ?></td>
                        <td>
                            <?php if ($r['status_aktif'] === 't'): ?>
                                <span class="badge badge-aktif">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-nonaktif">Non-Aktif</span>
                            <?php endif; ?>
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
                <?php endwhile; ?>
            </table>
        </div>
    </div>

<?php
// ============================================================================
// TAB 3: TRANSAKSI POS (CRUD: KASIR | READ: ADMIN & OWNER)
// ============================================================================
elseif ($tab === 'transaksi'):
    $can_crud = ($role === 'Kasir');
    $res_trx = pg_query($conn, "SELECT t.*, pg.nama_lengkap AS nama_kasir, mp.nama_metode
                                FROM transaksi_pos t
                                JOIN pegawai pg ON t.id_pegawai = pg.id_pegawai
                                JOIN metode_pembayaran mp ON t.id_metode = mp.id_metode
                                ORDER BY t.id_transaksi ASC");
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Transaksi Penjualan (Tabel TRANSAKSI_POS)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/transaksi/create.php" class="btn btn-primary">+ Buat Transaksi Baru</a>
            <?php endif; ?>
        </div>
        <hr>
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
                <?php while ($r = pg_fetch_assoc($res_trx)): ?>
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
                <?php endwhile; ?>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>Rincian Item Transaksi (Tabel DETAIL_TRANSAKSI)</h2>
        <?php renderTabel($conn, "SELECT dt.id_transaksi, dt.no_baris, dt.id_barcode, p.nama_produk, dt.jumlah, dt.harga_satuan, dt.nominal_diskon, dt.subtotal FROM detail_transaksi dt JOIN produk p ON dt.id_barcode = p.id_barcode ORDER BY dt.id_transaksi, dt.no_baris"); ?>
    </div>

<?php
// ============================================================================
// TAB 4: KERANJANG PESANAN ULANG (CREATE/DELETE DRAFT: KASIR | FULL+APPROVAL: ADMIN)
// ============================================================================
elseif ($tab === 'restock'):
    $can_create = in_array($role, ['Kasir', 'Admin'], true);
    $is_admin   = ($role === 'Admin');
    $res_krj    = pg_query($conn, "SELECT k.*, pm.nama_pemasok, pg.nama_lengkap AS admin_penyetuju
                                   FROM keranjang_pesanan_ulang k
                                   JOIN pemasok pm ON k.id_pemasok = pm.id_pemasok
                                   LEFT JOIN pegawai pg ON k.id_pegawai = pg.id_pegawai
                                   ORDER BY k.id_keranjang ASC");
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Keranjang Pesanan Ulang Indogrosir (KERANJANG_PESANAN_ULANG)</h2>
            <?php if ($can_create): ?>
                <a href="<?= BASE_URL ?>/restock/create.php" class="btn btn-primary">+ Buat Keranjang Pesanan</a>
            <?php endif; ?>
        </div>
        <hr>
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
                <?php while ($r = pg_fetch_assoc($res_krj)): ?>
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
                <?php endwhile; ?>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>Detail Item Pesanan Ulang (Tabel DETAIL_PESANAN_ULANG)</h2>
        <?php renderTabel($conn, "SELECT dpu.id_keranjang, dpu.id_barcode, p.nama_produk, dpu.jumlah_pesan FROM detail_pesanan_ulang dpu JOIN produk p ON dpu.id_barcode = p.id_barcode ORDER BY dpu.id_keranjang, dpu.id_barcode"); ?>
    </div>

<?php
// ============================================================================
// TAB 5: PENERIMAAN BARANG MASUK (CRUD: ADMIN | READ: KASIR & OWNER)
// ============================================================================
elseif ($tab === 'barang_masuk'):
    $can_crud = ($role === 'Admin');
    $res_bm   = pg_query($conn, "SELECT bm.*, pm.nama_pemasok, pg.nama_lengkap AS penerima
                                 FROM barang_masuk bm
                                 JOIN pemasok pm ON bm.id_pemasok = pm.id_pemasok
                                 JOIN pegawai pg ON bm.id_pegawai = pg.id_pegawai
                                 ORDER BY bm.id_barang_masuk ASC");
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Penerimaan Barang Masuk (Tabel BARANG_MASUK)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/barang_masuk/create.php" class="btn btn-primary">+ Catat Barang Masuk</a>
            <?php endif; ?>
        </div>
        <hr>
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
        <h2>Rincian Batch & Kedaluwarsa (Tabel DETAIL_BARANG_MASUK)</h2>
        <?php renderTabel($conn, "SELECT dbm.id_barang_masuk, dbm.no_baris, dbm.id_barcode, p.nama_produk, dbm.jumlah, dbm.tanggal_kedaluwarsa FROM detail_barang_masuk dbm JOIN produk p ON dbm.id_barcode = p.id_barcode ORDER BY dbm.id_barang_masuk, dbm.no_baris"); ?>
    </div>

<?php
// ============================================================================
// TAB 6: PEMASOK (CRUD: ADMIN | READ: KASIR & OWNER)
// ============================================================================
elseif ($tab === 'pemasok'):
    $can_crud = ($role === 'Admin');
    $res_pm   = pg_query($conn, "SELECT pm.*, pi.id_anggota, pu.bagi_hasil, pu.rekening_pembayaran
                                 FROM pemasok pm
                                 LEFT JOIN pemasok_indogrosir pi ON pm.id_pemasok = pi.id_pemasok
                                 LEFT JOIN pemasok_umkm pu ON pm.id_pemasok = pu.id_pemasok
                                 ORDER BY pm.id_pemasok ASC");
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Data Mitra Pemasok (PEMASOK, INDOGROSIR, UMKM)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/pemasok/create.php" class="btn btn-primary">+ Tambah Pemasok Baru</a>
            <?php endif; ?>
        </div>
        <hr>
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
                <?php while ($r = pg_fetch_assoc($res_pm)): ?>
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
                <?php endwhile; ?>
            </table>
        </div>
    </div>

<?php
// ============================================================================
// TAB 7: PEGAWAI (CRUD: OWNER | READ: ADMIN & KASIR)
// ============================================================================
elseif ($tab === 'pegawai'):
    $can_crud = ($role === 'Owner');
    $res_pg   = pg_query($conn, "SELECT pg.*, ks.shift
                                 FROM pegawai pg
                                 LEFT JOIN kasir ks ON pg.id_pegawai = ks.id_pegawai
                                 ORDER BY pg.id_pegawai ASC");
?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h2 style="border:none; margin:0; padding:0;">Manajemen Pegawai (PEGAWAI, ADMIN, KASIR, OWNER)</h2>
            <?php if ($can_crud): ?>
                <a href="<?= BASE_URL ?>/pegawai/create.php" class="btn btn-primary">+ Tambah Pegawai Baru</a>
            <?php endif; ?>
        </div>
        <hr>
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
                <?php while ($r = pg_fetch_assoc($res_pg)): ?>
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
                <?php endwhile; ?>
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