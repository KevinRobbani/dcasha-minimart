<?php
require_once __DIR__ . '/../config/db.php';
cekRole(['Admin']);

$id = $_GET['id'] ?? '';
if ($id === '') {
    header("Location: " . BASE_URL . "/index.php?tab=barang_masuk");
    exit;
}

// Ambil seluruh rincian batch pada faktur barang masuk ini
$q_detail = pg_query_params(
    $conn,
    "SELECT dbm.id_barcode, dbm.jumlah, p.nama_produk, p.kategori_produk, p.stok_saat_ini
     FROM detail_barang_masuk dbm
     JOIN produk p ON dbm.id_barcode = p.id_barcode
     WHERE dbm.id_barang_masuk = $1",
    array($id)
);

if (!$q_detail) {
    $_SESSION['flash_error'] = "Gagal membaca rincian barang masuk: " . pg_last_error($conn);
    header("Location: " . BASE_URL . "/index.php?tab=barang_masuk");
    exit;
}

$items = [];
while ($row = pg_fetch_assoc($q_detail)) {
    $items[] = $row;
}

// Validasi agar stok tidak menjadi minus jika sebagian barang sudah terjual
foreach ($items as $it) {
    if ($it['kategori_produk'] !== 'Layanan' && (int)$it['stok_saat_ini'] < (int)$it['jumlah']) {
        $_SESSION['flash_error'] = "Tidak dapat menghapus faktur <strong>" . htmlspecialchars($id) . "</strong> karena stok produk <strong>" . htmlspecialchars($it['nama_produk']) . "</strong> saat ini (" . $it['stok_saat_ini'] . ") lebih kecil dari jumlah batch masuk (" . $it['jumlah'] . ") — sebagian barang sudah terjual.";
        header("Location: " . BASE_URL . "/index.php?tab=barang_masuk");
        exit;
    }
}

pg_query($conn, "BEGIN");
$ok = true;

// 1. Kurangi kembali stok_saat_ini pada tabel PRODUK
foreach ($items as $it) {
    if ($it['kategori_produk'] !== 'Layanan') {
        $upd = pg_query_params(
            $conn,
            "UPDATE produk SET stok_saat_ini = stok_saat_ini - $1 WHERE id_barcode = $2",
            array((int)$it['jumlah'], $it['id_barcode'])
        );
        if (!$upd) {
            $ok = false;
            break;
        }
    }
}

// 2. Hapus header BARANG_MASUK (DETAIL_BARANG_MASUK otomatis terhapus via ON DELETE CASCADE)
if ($ok) {
    $del = pg_query_params($conn, "DELETE FROM barang_masuk WHERE id_barang_masuk = $1", array($id));
    if (!$del) {
        $ok = false;
    }
}

if ($ok) {
    pg_query($conn, "COMMIT");
    $_SESSION['flash_sukses'] = "Faktur barang masuk <strong>" . htmlspecialchars($id) . "</strong> berhasil dihapus dan stok produk telah dikurangi kembali secara otomatis.";
} else {
    $err = pg_last_error($conn);
    pg_query($conn, "ROLLBACK");
    $_SESSION['flash_error'] = "Gagal menghapus faktur barang masuk: " . htmlspecialchars($err);
}

header("Location: " . BASE_URL . "/index.php?tab=barang_masuk");
exit;