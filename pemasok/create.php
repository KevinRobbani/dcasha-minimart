<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Admin']);

$last_res = pg_query($conn, "SELECT id_pemasok FROM pemasok ORDER BY id_pemasok DESC LIMIT 1");
$last_row = $last_res ? pg_fetch_assoc($last_res) : null;
$next_num = $last_row ? ((int)substr($last_row['id_pemasok'], 3) + 1) : 1;
$default_id = 'PMS' . str_pad((string)$next_num, 2, '0', STR_PAD_LEFT);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_pemasok      = trim($_POST['id_pemasok']);
    $nama_pemasok    = trim($_POST['nama_pemasok']);
    $kontak_personal = trim($_POST['kontak_personal']) !== '' ? trim($_POST['kontak_personal']) : null;
    $no_telepon      = trim($_POST['no_telepon']);
    $alamat          = trim($_POST['alamat']);
    $jenis_pemasok   = $_POST['jenis_pemasok'];

    pg_query($conn, "BEGIN");
    $ins_pm = pg_query_params($conn,
        "INSERT INTO pemasok (id_pemasok, nama_pemasok, kontak_personal, no_telepon, alamat, jenis_pemasok, status_aktif)
         VALUES ($1, $2, $3, $4, $5, $6, TRUE)",
        array($id_pemasok, $nama_pemasok, $kontak_personal, $no_telepon, $alamat, $jenis_pemasok)
    );

    $ok = (bool)$ins_pm;
    if ($ok) {
        if ($jenis_pemasok === 'Indogrosir') {
            $id_anggota = trim($_POST['id_anggota']);
            $ins_sub = pg_query_params($conn, "INSERT INTO pemasok_indogrosir (id_pemasok, id_anggota) VALUES ($1, $2)", array($id_pemasok, $id_anggota));
        } else {
            $bagi_hasil = $_POST['bagi_hasil'];
            $rekening   = trim($_POST['rekening_pembayaran']);
            $ins_sub = pg_query_params($conn, "INSERT INTO pemasok_umkm (id_pemasok, bagi_hasil, rekening_pembayaran) VALUES ($1, $2, $3)", array($id_pemasok, $bagi_hasil, $rekening));
        }
        if (!$ins_sub) $ok = false;
    }

    if ($ok) {
        pg_query($conn, "COMMIT");
        $_SESSION['flash_sukses'] = "Pemasok <strong>" . htmlspecialchars($nama_pemasok) . "</strong> ($jenis_pemasok) berhasil ditambahkan!";
        header("Location: " . BASE_URL . "/index.php?tab=pemasok");
        exit;
    } else {
        $err_db = pg_last_error($conn);
        pg_query($conn, "ROLLBACK");
        $error = "Gagal menambahkan pemasok: " . $err_db;
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card">
    <h2>Tambah Mitra Pemasok Baru (Superclass & Subclass)</h2>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>ID Pemasok *</label>
                <input type="text" name="id_pemasok" value="<?= htmlspecialchars($default_id) ?>" required>
            </div>
            <div class="form-group">
                <label>Nama Pemasok *</label>
                <input type="text" name="nama_pemasok" placeholder="Contoh: Dimsum Bu Rina" required>
            </div>
            <div class="form-group">
                <label>Kontak Personal</label>
                <input type="text" name="kontak_personal" placeholder="Contoh: Ibu Rina">
            </div>
            <div class="form-group">
                <label>No. Telepon (10-15 digit angka) *</label>
                <input type="text" name="no_telepon" placeholder="Contoh: 085711223399" required>
            </div>
            <div class="form-group">
                <label>Jenis Pemasok *</label>
                <select name="jenis_pemasok" required>
                    <option value="UMKM">UMKM</option>
                    <option value="Indogrosir">Indogrosir</option>
                </select>
            </div>
            <div class="form-group">
                <label>Alamat *</label>
                <input type="text" name="alamat" placeholder="Alamat lengkap pemasok" required>
            </div>
        </div>

        <h3>Atribut Subclass (Isi sesuai Jenis Pemasok yang dipilih)</h3>
        <div class="form-grid">
            <div class="form-group">
                <label>[Khusus Indogrosir] ID Anggota</label>
                <input type="text" name="id_anggota" placeholder="Contoh: IGR-BGR-2026099">
            </div>
            <div class="form-group">
                <label>[Khusus UMKM] Persentase Komisi Toko (%)</label>
                <input type="number" step="0.01" min="0.01" max="100" name="bagi_hasil" value="15.00">
            </div>
            <div class="form-group">
                <label>[Khusus UMKM] Rekening Pembayaran</label>
                <input type="text" name="rekening_pembayaran" placeholder="Contoh: BCA 7380112233 a.n. Rina">
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Simpan Pemasok</button>
        <a href="<?= BASE_URL ?>/index.php?tab=pemasok" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>