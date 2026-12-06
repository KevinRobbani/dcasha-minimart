<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Kasir', 'Admin']);

$id = $_GET['id'] ?? '';
if ($id !== '') {
    if ($_SESSION['peran'] === 'Kasir') {
        $cek = pg_query_params($conn, "SELECT status FROM keranjang_pesanan_ulang WHERE id_keranjang = $1", array($id));
        $row = pg_fetch_assoc($cek);
        if (!$row || $row['status'] !== 'Dibuat') {
            $_SESSION['flash_error'] = "Kasir hanya dapat menghapus keranjang yang masih berstatus 'Dibuat'.";
            header("Location: " . BASE_URL . "/index.php?tab=restock");
            exit;
        }
    }
    $res = pg_query_params($conn, "DELETE FROM keranjang_pesanan_ulang WHERE id_keranjang = $1", array($id));
    if ($res) {
        $_SESSION['flash_sukses'] = "Keranjang <strong>" . htmlspecialchars($id) . "</strong> berhasil dihapus.";
    }
}
header("Location: " . BASE_URL . "/index.php?tab=restock");
exit;
?>