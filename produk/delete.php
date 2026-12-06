<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir', 'Admin']);

$id = $_GET['id'] ?? '';
if ($id !== '') {
    $res = @pg_query_params($conn, "DELETE FROM produk WHERE id_barcode = $1", array($id));
    if ($res) {
        $_SESSION['flash_sukses'] = "Produk <strong>" . htmlspecialchars($id) . "</strong> berhasil dihapus permanen.";
    } else {
        $_SESSION['flash_error'] = "Produk <strong>" . htmlspecialchars($id) . "</strong> tidak dapat dihapus permanen karena sudah tercatat dalam riwayat transaksi/pesanan/barang masuk. Silakan gunakan tombol <strong>Edit &rarr; Non-Aktif (FALSE)</strong> sebagai <em>Soft Delete</em>.";
    }
}
header("Location: " . BASE_URL . "/index.php?tab=produk");
exit;
?>