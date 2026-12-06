<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Owner']);

$id = $_GET['id'] ?? '';
$res = pg_query_params($conn, "SELECT pg.*, ks.shift FROM pegawai pg LEFT JOIN kasir ks ON pg.id_pegawai = ks.id_pegawai WHERE pg.id_pegawai = $1", array($id));
$data = $res ? pg_fetch_assoc($res) : null;

if (!$data) {
    $_SESSION['flash_error'] = "Data pegawai tidak ditemukan.";
    header("Location: " . BASE_URL . "/index.php?tab=pegawai");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_lengkap  = trim($_POST['nama_lengkap']);
    $no_telepon    = trim($_POST['no_telepon']);
    $nama_pengguna = trim($_POST['nama_pengguna']);
    $kata_sandi    = trim($_POST['kata_sandi']);
    $status_aktif  = $_POST['status_aktif'] === 't' ? 't' : 'f';

    pg_query($conn, "BEGIN");
    $upd_pg = pg_query_params($conn,
        "UPDATE pegawai SET nama_lengkap = $1, no_telepon = $2, nama_pengguna = $3, kata_sandi = $4, status_aktif = $5 WHERE id_pegawai = $6",
        array($nama_lengkap, $no_telepon, $nama_pengguna, $kata_sandi, $status_aktif, $id)
    );
    $ok = (bool)$upd_pg;
    if ($ok && $data['peran'] === 'Kasir') {
        $upd_ks = pg_query_params($conn, "UPDATE kasir SET shift = $1 WHERE id_pegawai = $2", array($_POST['shift'], $id));
        if (!$upd_ks) $ok = false;
    }

    if ($ok) {
        pg_query($conn, "COMMIT");
        $_SESSION['flash_sukses'] = "Data pegawai <strong>" . htmlspecialchars($id) . "</strong> berhasil diperbarui!";
        header("Location: " . BASE_URL . "/index.php?tab=pegawai");
        exit;
    } else {
        $err_db = pg_last_error($conn);
        pg_query($conn, "ROLLBACK");
        $error = "Gagal memperbarui pegawai: " . $err_db;
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Edit Data Pegawai: <code><?= htmlspecialchars($data['id_pegawai']) ?></code> (<?= htmlspecialchars($data['peran']) ?>)</h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>Nama Lengkap *</label>
                <input type="text" name="nama_lengkap" value="<?= htmlspecialchars($data['nama_lengkap']) ?>" required>
            </div>
            <div class="form-group">
                <label>No. Telepon *</label>
                <input type="text" name="no_telepon" value="<?= htmlspecialchars($data['no_telepon']) ?>" required>
            </div>
            <div class="form-group">
                <label>Nama Pengguna *</label>
                <input type="text" name="nama_pengguna" value="<?= htmlspecialchars($data['nama_pengguna']) ?>" required>
            </div>
            <div class="form-group">
                <label>Kata Sandi *</label>
                <input type="text" name="kata_sandi" value="<?= htmlspecialchars($data['kata_sandi']) ?>" required>
            </div>
            <div class="form-group">
                <label>Status Aktif</label>
                <select name="status_aktif">
                    <option value="t" <?= $data['status_aktif'] === 't' ? 'selected' : '' ?>>Aktif (TRUE)</option>
                    <option value="f" <?= $data['status_aktif'] === 'f' ? 'selected' : '' ?>>Non-Aktif (FALSE)</option>
                </select>
            </div>
            <?php if ($data['peran'] === 'Kasir'): ?>
                <div class="form-group">
                    <label>Shift Kasir</label>
                    <select name="shift">
                        <option value="Pagi" <?= $data['shift'] === 'Pagi' ? 'selected' : '' ?>>Pagi</option>
                        <option value="Sore" <?= $data['shift'] === 'Sore' ? 'selected' : '' ?>>Sore</option>
                    </select>
                </div>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        <a href="<?= BASE_URL ?>/index.php?tab=pegawai" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>