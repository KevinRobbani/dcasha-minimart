<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$doc_root  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']));
$proj_root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$base_url  = str_replace($doc_root, '', $proj_root);
define('BASE_URL', $base_url);

// Mengambil konfigurasi dari server online jika ada, atau fallback ke localhost XAMPP
$host     = getenv('DB_HOST') ?: 'localhost';
$port     = getenv('DB_PORT') ?: '5432';
$dbname   = getenv('DB_NAME') ?: 'db_dcasha_minimart';
$user     = getenv('DB_USER') ?: 'postgres';
$password = getenv('DB_PASS') ?: 'uhuy123';

$conn = pg_connect("host=$host port=$port dbname=$dbname user=$user password=$password");
if (!$conn) {
    die("Koneksi database gagal: " . pg_last_error());
}

function cekLogin() {
    if (!isset($_SESSION['id_pegawai'])) {
        header("Location: " . BASE_URL . "/auth/login.php");
        exit;
    }
}

function cekRole(array $allowed_roles) {
    cekLogin();
    if (!in_array($_SESSION['peran'], $allowed_roles, true)) {
        $_SESSION['flash_error'] = "Akses ditolak! Peran Anda (" . $_SESSION['peran'] . ") tidak memiliki izin untuk aksi tersebut.";
        header("Location: " . BASE_URL . "/index.php");
        exit;
    }
}
?>