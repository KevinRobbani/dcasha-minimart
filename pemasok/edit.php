<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Admin']);

$id = $_GET['id'] ?? '';
$res = pg_query_params($conn, "SELECT pm.*, pi.id_anggota, pu.bagi_hasil, pu.rekening_pembayaran
                               FROM pemasok pm
                               LEFT JOIN pemasok_indogrosir pi ON pm.id_pemasok = pi.id_pemasok
                               LEFT JOIN pemasok_umkm pu ON pm.id_pemasok = pu.id_pemasok
                               WHERE pm.id_pemasok = $1", array($id));
$data = $res ? pg_fetch_assoc($res) : null;

if (!$data) {
    $_SESSION['flash_error'] = "Data pemasok tidak ditemukan.";
    header("Location: " . BASE_URL . "/index.php?tab=pemasok");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_pemasok    = trim($_POST['nama_pemasok']);
    $kontak_personal = trim($_POST['kontak_personal']) !== '' ? trim($_POST['kontak_personal']) : null;
    $no_telepon      = trim($_POST['no_telepon']);
    $alamat          = trim($_POST['alamat']);
    $status_aktif    = $_POST['status_aktif'] === 't' ? 't' : 'f';

    pg_query($conn, "BEGIN");
    $upd_pm = pg_query_params($conn,
        "UPDATE pemasok SET nama_pemasok = $1, kontak_personal = $2, no_telepon = $3, alamat = $4, status_aktif = $5 WHERE id_pemasok = $6",
        array($nama_pemasok, $kontak_personal, $no_telepon, $alamat, $status_aktif, $id)
    );
    $ok = (bool)$upd_pm;
    if ($ok) {
        if ($data['jenis_pemasok'] === 'Indogrosir') {
            $upd_sub = pg_query_params($conn, "UPDATE pemasok_indogrosir SET id_anggota = $1 WHERE id_pemasok = $2", array(trim($_POST['id_anggota']), $id));
        } else {
            $upd_sub = pg_query_params($conn, "UPDATE pemasok_umkm SET bagi_hasil = $1, rekening_pembayaran = $2 WHERE id_pemasok = $3",
                array($_POST['bagi_hasil'], trim($_POST['rekening_pembayaran']), $id));
        }
        if (!$upd_sub) $ok = false;
    }

    if ($ok) {
        pg_query($conn, "COMMIT");
        $_SESSION['flash_sukses'] = "Pemasok <strong>" . htmlspecialchars($id) . "</strong> berhasil diperbarui!";
        header("Location: " . BASE_URL . "/index.php?tab=pemasok");
        exit;
    } else {
        $err_db = pg_last_error($conn);
        pg_query($conn, "ROLLBACK");
        $error = "Gagal memperbarui pemasok: " . $err_db;
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Edit Data Pemasok: <code><?= htmlspecialchars($data['id_pemasok']) ?></code> (<?= htmlspecialchars($data['jenis_pemasok']) ?>)</h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>Nama Pemasok *</label>
                <input type="text" name="nama_pemasok" value="<?= htmlspecialchars($data['nama_pemasok']) ?>" required>
            </div>
            <div class="form-group">
                <label>Kontak Personal</label>
                <input type="text" name="kontak_personal" value="<?= htmlspecialchars((string)$data['kontak_personal']) ?>">
            </div>
            <div class="form-group">
                <label>No. Telepon *</label>
                <input type="text" name="no_telepon" value="<?= htmlspecialchars($data['no_telepon']) ?>" required>
            </div>
            <div class="form-group">
                <label>Alamat *</label>
                <input type="text" name="alamat" value="<?= htmlspecialchars($data['alamat']) ?>" required>
            </div>
            <div class="form-group">
                <label>Status Aktif</label>
                <select name="status_aktif">
                    <option value="t" <?= $data['status_aktif'] === 't' ? 'selected' : '' ?>>Aktif (TRUE)</option>
                    <option value="f" <?= $data['status_aktif'] === 'f' ? 'selected' : '' ?>>Non-Aktif (FALSE)</option>
                </select>
            </div>
            <?php if ($data['jenis_pemasok'] === 'Indogrosir'): ?>
                <div class="form-group">
                    <label>ID Anggota Indogrosir *</label>
                    <input type="text" name="id_anggota" value="<?= htmlspecialchars((string)$data['id_anggota']) ?>" required>
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label>Bagi Hasil Komisi Toko (%) *</label>
                    <input type="number" step="0.01" min="0.01" max="100" name="bagi_hasil" value="<?= htmlspecialchars((string)$data['bagi_hasil']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Rekening Pembayaran UMKM *</label>
                    <input type="text" name="rekening_pembayaran" value="<?= htmlspecialchars((string)$data['rekening_pembayaran']) ?>" required>
                </div>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        <a href="<?= BASE_URL ?>/index.php?tab=pemasok" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>