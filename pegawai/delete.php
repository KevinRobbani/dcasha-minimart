<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Owner']);

$id = $_GET['id'] ?? '';
if ($id === $_SESSION['id_pegawai']) {
    $_SESSION['flash_error'] = "Anda tidak dapat menghapus akun Owner yang sedang digunakan login.";
} elseif ($id !== '') {
    $res = @pg_query_params($conn, "DELETE FROM pegawai WHERE id_pegawai = $1", array($id));
    if ($res) {
        $_SESSION['flash_sukses'] = "Pegawai <strong>" . htmlspecialchars($id) . "</strong> berhasil dihapus.";
    } else {
        $_SESSION['flash_error'] = "Pegawai <strong>" . htmlspecialchars($id) . "</strong> tidak dapat dihapus permanen karena masih terkait transaksi/barang masuk. Nonaktifkan statusnya lewat tombol Edit.";
    }
}
header("Location: " . BASE_URL . "/index.php?tab=pegawai");
exit;
?>