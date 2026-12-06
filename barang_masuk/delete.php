<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Admin']);

$id = $_GET['id'] ?? '';
if ($id !== '') {
    $res = pg_query_params($conn, "DELETE FROM barang_masuk WHERE id_barang_masuk = $1", array($id));
    if ($res) {
        $_SESSION['flash_sukses'] = "Faktur barang masuk <strong>" . htmlspecialchars($id) . "</strong> berhasil dihapus.";
    }
}
header("Location: " . BASE_URL . "/index.php?tab=barang_masuk");
exit;
?>