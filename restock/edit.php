<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Admin']);

$id = $_GET['id'] ?? '';
$res = pg_query_params($conn, "SELECT * FROM keranjang_pesanan_ulang WHERE id_keranjang = $1", array($id));
$data = $res ? pg_fetch_assoc($res) : null;

if (!$data) {
    $_SESSION['flash_error'] = "Keranjang pesanan tidak ditemukan.";
    header("Location: " . BASE_URL . "/index.php?tab=restock");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status_baru = $_POST['status'];
    // Sesuai chk_keranjang_approval: jika selain 'Dibuat', ID_Pegawai wajib terisi ID Admin
    $id_admin = ($status_baru === 'Dibuat') ? null : $_SESSION['id_pegawai'];

    $upd = pg_query_params($conn,
        "UPDATE keranjang_pesanan_ulang SET status = $1, id_pegawai = $2 WHERE id_keranjang = $3",
        array($status_baru, $id_admin, $id)
    );
    if ($upd) {
        $_SESSION['flash_sukses'] = "Status keranjang <strong>" . htmlspecialchars($id) . "</strong> diperbarui menjadi <strong>" . htmlspecialchars($status_baru) . "</strong>.";
        header("Location: " . BASE_URL . "/index.php?tab=restock");
        exit;
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card" style="max-width:520px;">
    <h2>Approval & Update Status Keranjang: <code><?= htmlspecialchars($data['id_keranjang']) ?></code></h2>
    <p>Admin yang memproses: <strong><?= htmlspecialchars($_SESSION['nama_lengkap']) ?></strong> (<?= htmlspecialchars($_SESSION['id_pegawai']) ?>)</p>

    <form method="POST" action="">
        <div class="form-group" style="margin-bottom:14px;">
            <label>Status Pesanan Ulang *</label>
            <select name="status" required>
                <?php foreach (['Dibuat', 'Disetujui', 'Dipesan', 'Selesai'] as $st): ?>
                    <option value="<?= $st ?>" <?= $data['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-success">Simpan Status</button>
        <a href="<?= BASE_URL ?>/index.php?tab=restock" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>