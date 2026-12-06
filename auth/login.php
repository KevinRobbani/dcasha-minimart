<?php
require_once __DIR__ . '/../config/db.php';

if (isset($_SESSION['id_pegawai'])) {
    header("Location: " . BASE_URL . "/index.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['nama_pengguna'] ?? '');
    $password = trim($_POST['kata_sandi'] ?? '');

    $res = pg_query_params($conn, "SELECT * FROM pegawai WHERE nama_pengguna = $1", array($username));
    $user = $res ? pg_fetch_assoc($res) : null;

    if (!$user) {
        $error = "Nama pengguna tidak ditemukan.";
    } elseif ($user['status_aktif'] !== 't') {
        $error = "Akun pegawai berstatus NON-AKTIF dan tidak diizinkan masuk.";
    } elseif ($password !== $user['kata_sandi']) {
        $error = "Kata sandi salah.";
    } else {
        $_SESSION['id_pegawai']   = $user['id_pegawai'];
        $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
        $_SESSION['peran']        = $user['peran'];
        $_SESSION['shift']        = '';

        if ($user['peran'] === 'Kasir') {
            $res_kasir = pg_query_params($conn, "SELECT shift FROM kasir WHERE id_pegawai = $1", array($user['id_pegawai']));
            if ($res_kasir && ($k = pg_fetch_assoc($res_kasir))) {
                $_SESSION['shift'] = $k['shift'];
            }
        }

        $_SESSION['flash_sukses'] = "Selamat datang, " . htmlspecialchars($user['nama_lengkap']) . " (" . $user['peran'] . ")!";
        header("Location: " . BASE_URL . "/index.php?tab=dashboard");
        exit;
    }
}

include __DIR__ . '/../layout/header.php';
?>

<div style="max-width: 680px; margin: 40px auto;">
    <div class="card">
        <h2>Layar 1 — Login Sistem d'Casha Mini Mart</h2>
        <p>Masukkan akun pegawai yang terdaftar pada tabel <code>PEGAWAI</code>:</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-grid">
                <div class="form-group">
                    <label>Nama Pengguna (Username)</label>
                    <input type="text" name="nama_pengguna" placeholder="Contoh: siti.kasir" required>
                </div>
                <div class="form-group">
                    <label>Kata Sandi (Password)</label>
                    <input type="password" name="kata_sandi" placeholder="Masukkan kata sandi" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Masuk ke Dashboard</button>
        </form>
    </div>

    <div class="card">
        <h2>Daftar Akun Uji Coba (Berdasarkan Data Tabel PEGAWAI)</h2>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Peran</th>
                    <th>Nama Pengguna</th>
                    <th>Kata Sandi</th>
                    <th>Status</th>
                    <th>Hak Akses Utama</th>
                </tr>
                <tr>
                    <td><span class="badge badge-Kasir">Kasir</span></td>
                    <td><code>siti.kasir</code></td>
                    <td><code>SitiAminah</code></td>
                    <td>Aktif</td>
                    <td>CRUD Produk, Transaksi POS, Buat Draft Pesanan Ulang</td>
                </tr>
                <tr>
                    <td><span class="badge badge-Admin">Admin</span></td>
                    <td><code>rina.admin</code></td>
                    <td><code>RinaMarlina</code></td>
                    <td>Aktif</td>
                    <td>CRUD Produk, Pemasok, Barang Masuk, Approval Pesanan Ulang</td>
                </tr>
                <tr>
                    <td><span class="badge badge-Owner">Owner</span></td>
                    <td><code>hendra.owner</code></td>
                    <td><code>HendraWijaya</code></td>
                    <td>Aktif</td>
                    <td>CRUD Data Pegawai & Monitoring Seluruh Laporan</td>
                </tr>
                <tr>
                    <td><span class="badge badge-Kasir">Kasir</span></td>
                    <td><code>rizky.kasir</code></td>
                    <td><code>RizkyRamadhan</code></td>
                    <td>Non-Aktif</td>
                    <td>Ditolak saat login (Uji validasi <code>Status_Aktif</code>)</td>
                </tr>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>