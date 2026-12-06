<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir']);

$id = $_GET['id'] ?? '';
$res = pg_query_params($conn, "SELECT * FROM transaksi_pos WHERE id_transaksi = $1", array($id));
$data = $res ? pg_fetch_assoc($res) : null;

if (!$data) {
    $_SESSION['flash_error'] = "Transaksi tidak ditemukan.";
    header("Location: " . BASE_URL . "/index.php?tab=transaksi");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status_baru = $_POST['status_pembayaran'];
    $upd = pg_query_params($conn, "UPDATE transaksi_pos SET status_pembayaran = $1 WHERE id_transaksi = $2", array($status_baru, $id));
    if ($upd) {
        $_SESSION['flash_sukses'] = "Status transaksi <strong>" . htmlspecialchars($id) . "</strong> diubah menjadi <strong>" . htmlspecialchars($status_baru) . "</strong>.";
        header("Location: " . BASE_URL . "/index.php?tab=transaksi");
        exit;
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div class="card" style="max-width:520px;">
    <h2>Ubah Status Pembayaran: <code><?= htmlspecialchars($data['id_transaksi']) ?></code></h2>
    <form method="POST" action="">
        <div class="form-group" style="margin-bottom:14px;">
            <label>Status Pembayaran *</label>
            <select name="status_pembayaran" required>
                <?php foreach (['Menunggu', 'Lunas', 'Dibatalkan'] as $st): ?>
                    <option value="<?= $st ?>" <?= $data['status_pembayaran'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Update Status</button>
        <a href="<?= BASE_URL ?>/index.php?tab=transaksi" class="btn">Batal</a>
    </form>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>