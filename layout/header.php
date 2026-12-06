<?php
$current_tab = $_GET['tab'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>d'Casha Mini Mart - Sistem Basis Data</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 0;
            background-color: #f4f6f8;
            color: #222;
            font-size: 14px;
        }
        .topbar {
            background-color: #1e293b;
            color: #fff;
            padding: 14px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .topbar h1 {
            margin: 0;
            font-size: 18px;
        }
        .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
        }
        .badge {
            padding: 3px 8px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 12px;
        }
        .badge-Kasir { background: #0284c7; color: #fff; }
        .badge-Admin { background: #16a34a; color: #fff; }
        .badge-Owner { background: #d97706; color: #fff; }
        .badge-aktif { background: #dcfce7; color: #166534; }
        .badge-nonaktif { background: #fee2e2; color: #991b1b; }

        .nav-tabs {
            background-color: #fff;
            border-bottom: 2px solid #cbd5e1;
            padding: 0 28px;
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
        }
        .nav-tabs a {
            text-decoration: none;
            color: #334155;
            padding: 11px 15px;
            font-weight: bold;
            border-bottom: 3px solid transparent;
            margin-bottom: -2px;
        }
        .nav-tabs a:hover {
            background-color: #f1f5f9;
        }
        .nav-tabs a.active {
            color: #0f172a;
            border-bottom: 3px solid #2563eb;
            background-color: #eff6ff;
        }

        .container {
            max-width: 1250px;
            margin: 24px auto;
            padding: 0 20px;
        }
        .card {
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 22px;
        }
        .card h2 {
            margin-top: 0;
            font-size: 17px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 8px;
        }
        .alert {
            padding: 12px 16px;
            border-radius: 5px;
            margin-bottom: 18px;
            border: 1px solid transparent;
        }
        .alert-success {
            background: #dcfce7;
            color: #166534;
            border-color: #86efac;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fca5a5;
        }
        .alert-info {
            background: #e0f2fe;
            color: #075985;
            border-color: #7dd3fc;
        }

        .table-wrap { overflow-x: auto; }
        table {
            border-collapse: collapse;
            width: 100%;
            margin-top: 10px;
            margin-bottom: 10px;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            text-align: left;
        }
        th {
            background-color: #f1f5f9;
            font-weight: bold;
        }
        tr:nth-child(even) { background-color: #fafafa; }

        .btn {
            display: inline-block;
            padding: 7px 13px;
            font-size: 13px;
            border: 1px solid #94a3b8;
            border-radius: 4px;
            background-color: #fff;
            color: #1e293b;
            text-decoration: none;
            cursor: pointer;
        }
        .btn:hover { background-color: #f1f5f9; }
        .btn-primary { background-color: #2563eb; color: #fff; border-color: #1d4ed8; }
        .btn-primary:hover { background-color: #1d4ed8; }
        .btn-success { background-color: #16a34a; color: #fff; border-color: #15803d; }
        .btn-success:hover { background-color: #15803d; }
        .btn-warning { background-color: #f59e0b; color: #fff; border-color: #d97706; }
        .btn-danger  { background-color: #dc2626; color: #fff; border-color: #b91c1c; }
        .btn-danger:hover { background-color: #b91c1c; }
        .btn-sm { padding: 4px 8px; font-size: 12px; }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .form-group label {
            font-weight: bold;
            font-size: 13px;
        }
        input, select, textarea {
            padding: 7px 10px;
            border: 1px solid #94a3b8;
            border-radius: 4px;
            font-size: 13px;
            font-family: inherit;
        }
        .inline-form {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
            margin-bottom: 12px;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }
        .kpi-box {
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            padding: 14px;
            background: #f8fafc;
        }
        .kpi-box .kpi-title { font-size: 12px; color: #475569; }
        .kpi-box .kpi-val { font-size: 20px; font-weight: bold; margin-top: 4px; color: #0f172a; }
    </style>
</head>
<body>

<?php if (isset($_SESSION['id_pegawai'])): ?>
<div class="topbar">
    <h1>d'Casha Mini Mart — Sistem Informasi Basis Data</h1>
    <div class="user-info">
        <span>
            Login sebagai: <strong><?= htmlspecialchars($_SESSION['nama_lengkap']) ?></strong>
            (<?= htmlspecialchars($_SESSION['id_pegawai']) ?>)
        </span>
        <span class="badge badge-<?= htmlspecialchars($_SESSION['peran']) ?>">
            <?= htmlspecialchars($_SESSION['peran']) ?>
            <?= !empty($_SESSION['shift']) ? ' - Shift ' . htmlspecialchars($_SESSION['shift']) : '' ?>
        </span>
        <a href="<?= BASE_URL ?>/auth/logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
</div>

<div class="nav-tabs">
    <a href="<?= BASE_URL ?>/index.php?tab=dashboard" class="<?= ($current_tab === 'dashboard' || $current_tab === '') ? 'active' : '' ?>">1. Dashboard & Laporan</a>
    <a href="<?= BASE_URL ?>/index.php?tab=produk" class="<?= $current_tab === 'produk' ? 'active' : '' ?>">2. Produk</a>
    <a href="<?= BASE_URL ?>/index.php?tab=transaksi" class="<?= $current_tab === 'transaksi' ? 'active' : '' ?>">3. Transaksi POS</a>
    <a href="<?= BASE_URL ?>/index.php?tab=restock" class="<?= $current_tab === 'restock' ? 'active' : '' ?>">4. Pesanan Ulang</a>
    <a href="<?= BASE_URL ?>/index.php?tab=barang_masuk" class="<?= $current_tab === 'barang_masuk' ? 'active' : '' ?>">5. Barang Masuk</a>
    <a href="<?= BASE_URL ?>/index.php?tab=pemasok" class="<?= $current_tab === 'pemasok' ? 'active' : '' ?>">6. Pemasok</a>
    <a href="<?= BASE_URL ?>/index.php?tab=pegawai" class="<?= $current_tab === 'pegawai' ? 'active' : '' ?>">7. Pegawai</a>
    <a href="<?= BASE_URL ?>/index.php?tab=referensi" class="<?= $current_tab === 'referensi' ? 'active' : '' ?>">8. Tabel Referensi</a>
</div>
<?php endif; ?>

<div class="container">
    <?php if (!empty($_SESSION['flash_sukses'])): ?>
        <div class="alert alert-success"><?= $_SESSION['flash_sukses']; unset($_SESSION['flash_sukses']); ?></div>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_error'])): ?>
        <div class="alert alert-error"><?= $_SESSION['flash_error']; unset($_SESSION['flash_error']); ?></div>
    <?php endif; ?>