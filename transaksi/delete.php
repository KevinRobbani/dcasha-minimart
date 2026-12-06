<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir']);

$id = $_GET['id'] ?? '';
if ($id !== '') {
    $res = pg_query_params($conn, "DELETE FROM transaksi_pos WHERE id_transaksi = $1", array($id));
    if ($res) {
        $_SESSION['flash_sukses'] = "Transaksi <strong>" . htmlspecialchars($id) . "</strong> berhasil dihapus.";
    } else {
        $_SESSION['flash_error'] = "Gagal menghapus transaksi: " . pg_last_error($conn);
    }
}
header("Location: " . BASE_URL . "/index.php?tab=transaksi");
exit;
?>