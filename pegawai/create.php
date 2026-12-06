<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Owner']);

$last_res = pg_query($conn, "SELECT id_pegawai FROM pegawai ORDER BY id_pegawai DESC LIMIT 1");
$last_row = $last_res ? pg_fetch_assoc($last_res) : null;
$next_num = $last_row ? ((int)substr($last_row['id_pegawai'], 3) + 1) : 1;
$default_id = 'PGW' . str_pad((string)$next_num, 2, '0', STR_PAD_LEFT);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_pegawai    = trim($_POST['id_pegawai']);
    $nama_lengkap  = trim($_POST['nama_lengkap']);
    $no_telepon    = trim($_POST['no_telepon']);
    $nama_pengguna = trim($_POST['nama_pengguna']);
    $kata_sandi    = trim($_POST['kata_sandi']);
    $peran         = $_POST['peran'];
    $shift         = $_POST['shift'] ?? 'Pagi';

    pg_query($conn, "BEGIN");
    $ins_pg = pg_query_params($conn,
        "INSERT INTO pegawai (id_pegawai, nama_lengkap, no_telepon, nama_pengguna, kata_sandi, peran, status_aktif)
         VALUES ($1, $2, $3, $4, $5, $6, TRUE)",
        array($id_pegawai, $nama_lengkap, $no_telepon, $nama_pengguna, $kata_sandi, $peran)
    );

    $ok = (bool)$ins_pg;
    if ($ok) {
        if ($peran === 'Admin') {
            $ins_sub = pg_query_params($conn, "INSERT INTO admin (id_pegawai) VALUES ($1)", array($id_pegawai));
        } elseif ($peran === 'Kasir') {
            $ins_sub = pg_query_params($conn, "INSERT INTO kasir (id_pegawai, shift) VALUES ($1, $2)", array($id_pegawai, $shift));
        } else {
            $ins_sub = pg_query_params($conn, "INSERT INTO owner (id_pegawai) VALUES ($1)", array($id_pegawai));
        }
        if (!$ins_sub) $ok = false;
    }

    if ($ok) {
        pg_query($conn, "COMMIT");
        $_SESSION['flash_sukses'] = "Pegawai <strong>" . htmlspecialchars($nama_lengkap) . "</strong> ($peran) berhasil ditambahkan!";
        header("Location: " . BASE_URL . "/index.php?tab=pegawai");
        exit;
    } else {
        $err_db = pg_last_error($conn);
        pg_query($conn, "ROLLBACK");
        $error = "Gagal menambahkan pegawai: " . $err_db;
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Tambah Pegawai Baru (Superclass & Subclass Disjoint)</h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>ID Pegawai *</label>
                <input type="text" name="id_pegawai" value="<?= htmlspecialchars($default_id) ?>" required>
            </div>
            <div class="form-group">
                <label>Nama Lengkap *</label>
                <input type="text" name="nama_lengkap" placeholder="Contoh: Bagas Pratama" required>
            </div>
            <div class="form-group">
                <label>No. Telepon (10-15 digit angka) *</label>
                <input type="text" name="no_telepon" placeholder="Contoh: 081234567899" required>
            </div>
            <div class="form-group">
                <label>Nama Pengguna (Username) *</label>
                <input type="text" name="nama_pengguna" placeholder="Contoh: bagas.kasir" required>
            </div>
            <div class="form-group">
                <label>Kata Sandi (Password) *</label>
                <input type="text" name="kata_sandi" placeholder="Contoh: BagasPratama" required>
            </div>
            <div class="form-group">
                <label>Peran (Subclass) *</label>
                <select name="peran" required>
                    <option value="Kasir">Kasir</option>
                    <option value="Admin">Admin</option>
                    <option value="Owner">Owner</option>
                </select>
            </div>
            <div class="form-group">
                <label>Shift (Khusus jika Peran = Kasir)</label>
                <select name="shift">
                    <option value="Pagi">Pagi</option>
                    <option value="Sore">Sore</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Pegawai</button>
        <a href="<?= BASE_URL ?>/index.php?tab=pegawai" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>