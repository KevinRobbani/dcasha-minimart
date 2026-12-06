<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Admin']);

$id = $_GET['id'] ?? '';
if ($id !== '') {
    $res = @pg_query_params($conn, "DELETE FROM pemasok WHERE id_pemasok = $1", array($id));
    if ($res) {
        $_SESSION['flash_sukses'] = "Pemasok <strong>" . htmlspecialchars($id) . "</strong> berhasil dihapus.";
    } else {
        $_SESSION['flash_error'] = "Pemasok <strong>" . htmlspecialchars($id) . "</strong> tidak dapat dihapus karena masih memiliki produk atau riwayat barang masuk. Nonaktifkan lewat tombol Edit.";
    }
}
header("Location: " . BASE_URL . "/index.php?tab=pemasok");
exit;
?>