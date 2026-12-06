-- ============================================================================
-- BASIS DATA: d'Casha Mini Mart (PostgreSQL)
-- Kelompok 13 - Proyek Basis Data (Fase 3 & Fase 4)
-- Catatan: Siap dijalankan langsung di Supabase, Neon, DBeaver, maupun psql.
-- ============================================================================

-- Bersihkan tabel lama jika sudah ada agar skrip aman dijalankan ulang
DROP TABLE IF EXISTS DETAIL_BARANG_MASUK CASCADE;
DROP TABLE IF EXISTS BARANG_MASUK CASCADE;
DROP TABLE IF EXISTS DETAIL_PESANAN_ULANG CASCADE;
DROP TABLE IF EXISTS KERANJANG_PESANAN_ULANG CASCADE;
DROP TABLE IF EXISTS DETAIL_TRANSAKSI CASCADE;
DROP TABLE IF EXISTS TRANSAKSI_POS CASCADE;
DROP TABLE IF EXISTS METODE_PEMBAYARAN CASCADE;
DROP TABLE IF EXISTS PRODUK CASCADE;
DROP TABLE IF EXISTS PEMASOK_UMKM CASCADE;
DROP TABLE IF EXISTS PEMASOK_INDOGROSIR CASCADE;
DROP TABLE IF EXISTS PEMASOK CASCADE;
DROP TABLE IF EXISTS OWNER CASCADE;
DROP TABLE IF EXISTS KASIR CASCADE;
DROP TABLE IF EXISTS ADMIN CASCADE;
DROP TABLE IF EXISTS PEGAWAI CASCADE;

-- ============================================================================
-- 1. KELOMPOK PEGAWAI (SUPERCLASS & SUBCLASS DISJOINT)
-- ============================================================================
CREATE TABLE PEGAWAI (
    ID_Pegawai      VARCHAR(10)  PRIMARY KEY,
    Nama_Lengkap    VARCHAR(100) NOT NULL,
    No_Telepon      VARCHAR(15)  NOT NULL,
    Nama_Pengguna   VARCHAR(30)  NOT NULL UNIQUE,
    Kata_Sandi      VARCHAR(255) NOT NULL,
    Peran           VARCHAR(10)  NOT NULL,
    Status_Aktif    BOOLEAN      NOT NULL DEFAULT TRUE,
    CONSTRAINT chk_pegawai_telp CHECK (No_Telepon ~ '^\+?[0-9]{10,15}$'),
    CONSTRAINT chk_pegawai_peran CHECK (Peran IN ('Admin', 'Kasir', 'Owner'))
);

CREATE TABLE ADMIN (
    ID_Pegawai      VARCHAR(10)  PRIMARY KEY,
    CONSTRAINT fk_admin_pegawai FOREIGN KEY (ID_Pegawai)
        REFERENCES PEGAWAI (ID_Pegawai)
        ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE KASIR (
    ID_Pegawai      VARCHAR(10)  PRIMARY KEY,
    Shift           VARCHAR(10)  NOT NULL,
    CONSTRAINT chk_kasir_shift CHECK (Shift IN ('Pagi', 'Sore')),
    CONSTRAINT fk_kasir_pegawai FOREIGN KEY (ID_Pegawai)
        REFERENCES PEGAWAI (ID_Pegawai)
        ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE OWNER (
    ID_Pegawai      VARCHAR(10)  PRIMARY KEY,
    CONSTRAINT fk_owner_pegawai FOREIGN KEY (ID_Pegawai)
        REFERENCES PEGAWAI (ID_Pegawai)
        ON UPDATE CASCADE ON DELETE CASCADE
);

-- ============================================================================
-- 2. KELOMPOK PEMASOK (SUPERCLASS & SUBCLASS DISJOINT)
-- ============================================================================
CREATE TABLE PEMASOK (
    ID_Pemasok      VARCHAR(10)  PRIMARY KEY,
    Nama_Pemasok    VARCHAR(100) NOT NULL,
    Kontak_Personal VARCHAR(100),
    No_Telepon      VARCHAR(15)  NOT NULL,
    Alamat          TEXT         NOT NULL,
    Jenis_Pemasok   VARCHAR(15)  NOT NULL,
    Status_Aktif    BOOLEAN      NOT NULL DEFAULT TRUE,
    CONSTRAINT chk_pemasok_telp CHECK (No_Telepon ~ '^\+?[0-9]{10,15}$'),
    CONSTRAINT chk_pemasok_jenis CHECK (Jenis_Pemasok IN ('Indogrosir', 'UMKM'))
);

CREATE TABLE PEMASOK_INDOGROSIR (
    ID_Pemasok      VARCHAR(10)  PRIMARY KEY,
    ID_Anggota      VARCHAR(20)  NOT NULL UNIQUE,
    CONSTRAINT fk_indogrosir_pemasok FOREIGN KEY (ID_Pemasok)
        REFERENCES PEMASOK (ID_Pemasok)
        ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE PEMASOK_UMKM (
    ID_Pemasok          VARCHAR(10)  PRIMARY KEY,
    Bagi_Hasil          NUMERIC(5,2) NOT NULL,
    Rekening_Pembayaran VARCHAR(100) NOT NULL,
    CONSTRAINT chk_umkm_bagihasil CHECK (Bagi_Hasil > 0 AND Bagi_Hasil <= 100),
    CONSTRAINT fk_umkm_pemasok FOREIGN KEY (ID_Pemasok)
        REFERENCES PEMASOK (ID_Pemasok)
        ON UPDATE CASCADE ON DELETE CASCADE
);

-- ============================================================================
-- 3. DATA MASTER PRODUK & METODE PEMBAYARAN
-- ============================================================================
CREATE TABLE PRODUK (
    ID_Barcode      VARCHAR(20)   PRIMARY KEY,
    Nama_Produk     VARCHAR(100)  NOT NULL,
    Kategori_Produk VARCHAR(50)   NOT NULL,
    Harga_Beli      NUMERIC(12,2),
    Harga_Jual      NUMERIC(12,2) NOT NULL,
    Harga_Referensi NUMERIC(12,2),
    Stok_Saat_Ini   INTEGER,
    Stok_Minimal    INTEGER,
    Status_Aktif    BOOLEAN       NOT NULL DEFAULT TRUE,
    ID_Pemasok      VARCHAR(10),
    CONSTRAINT chk_produk_kategori CHECK (
        Kategori_Produk IN ('Makanan Ringan', 'Makanan Instan', 'Minuman', 'Sembako', 'Layanan', 'Kebersihan')
    ),
    CONSTRAINT chk_produk_harga CHECK (
        (Harga_Beli IS NULL OR Harga_Beli > 0) AND
        Harga_Jual > 0 AND
        (Harga_Referensi IS NULL OR Harga_Referensi > 0)
    ),
    CONSTRAINT chk_produk_stok CHECK (
        (Stok_Saat_Ini IS NULL OR Stok_Saat_Ini >= 0) AND
        (Stok_Minimal IS NULL OR Stok_Minimal >= 0)
    ),
    CONSTRAINT chk_produk_layanan_pemasok CHECK (
        (Kategori_Produk = 'Layanan' AND ID_Pemasok IS NULL AND Stok_Saat_Ini IS NULL AND Stok_Minimal IS NULL) OR
        (Kategori_Produk <> 'Layanan' AND ID_Pemasok IS NOT NULL AND Stok_Saat_Ini IS NOT NULL AND Stok_Minimal IS NOT NULL)
    ),
    CONSTRAINT fk_produk_pemasok FOREIGN KEY (ID_Pemasok)
        REFERENCES PEMASOK (ID_Pemasok)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE METODE_PEMBAYARAN (
    ID_Metode       VARCHAR(10)  PRIMARY KEY,
    Nama_Metode     VARCHAR(30)  NOT NULL UNIQUE,
    CONSTRAINT chk_metode_nama CHECK (
        Nama_Metode IN ('Tunai', 'QRIS')
    )
);

-- ============================================================================
-- 4. MODUL TRANSAKSI PENJUALAN (POS)
-- ============================================================================
CREATE TABLE TRANSAKSI_POS (
    ID_Transaksi      VARCHAR(15)   PRIMARY KEY,
    Waktu_Transaksi   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Total_Harga       NUMERIC(12,2) NOT NULL,
    Status_Pembayaran VARCHAR(15)   NOT NULL,
    ID_Pegawai        VARCHAR(10)   NOT NULL,
    ID_Metode         VARCHAR(10)   NOT NULL,
    CONSTRAINT chk_trx_total CHECK (Total_Harga > 0),
    CONSTRAINT chk_trx_status CHECK (Status_Pembayaran IN ('Menunggu', 'Lunas', 'Dibatalkan')),
    CONSTRAINT fk_trx_kasir FOREIGN KEY (ID_Pegawai)
        REFERENCES KASIR (ID_Pegawai)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_trx_metode FOREIGN KEY (ID_Metode)
        REFERENCES METODE_PEMBAYARAN (ID_Metode)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE DETAIL_TRANSAKSI (
    ID_Transaksi    VARCHAR(15)   NOT NULL,
    ID_Barcode      VARCHAR(20)   NOT NULL,
    No_Baris        INTEGER       NOT NULL,
    Jumlah          NUMERIC(6,2)  NOT NULL,
    Harga_Satuan    NUMERIC(12,2) NOT NULL,
    Nominal_Diskon  NUMERIC(12,2) NOT NULL DEFAULT 0,
    Subtotal        NUMERIC(12,2) NOT NULL,
    PRIMARY KEY (ID_Transaksi, ID_Barcode),
    CONSTRAINT uq_detail_trx_baris UNIQUE (ID_Transaksi, No_Baris),
    CONSTRAINT chk_dtrx_baris CHECK (No_Baris >= 1),
    CONSTRAINT chk_dtrx_nilai CHECK (
        Jumlah > 0 AND
        Harga_Satuan > 0 AND
        Nominal_Diskon >= 0 AND
        Nominal_Diskon <= (Jumlah * Harga_Satuan) AND
        Subtotal > 0
    ),
    CONSTRAINT fk_dtrx_transaksi FOREIGN KEY (ID_Transaksi)
        REFERENCES TRANSAKSI_POS (ID_Transaksi)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_dtrx_produk FOREIGN KEY (ID_Barcode)
        REFERENCES PRODUK (ID_Barcode)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

-- ============================================================================
-- 5. MODUL PESANAN ULANG STOK (RESTOCK INDOGROSIR)
-- ============================================================================
CREATE TABLE KERANJANG_PESANAN_ULANG (
    ID_Keranjang    VARCHAR(15) PRIMARY KEY,
    Tanggal_Dibuat  DATE        NOT NULL DEFAULT CURRENT_DATE,
    Status          VARCHAR(15) NOT NULL,
    ID_Pegawai      VARCHAR(10),
    ID_Pemasok      VARCHAR(10) NOT NULL,
    CONSTRAINT chk_keranjang_status CHECK (Status IN ('Dibuat', 'Disetujui', 'Dipesan', 'Selesai')),
    CONSTRAINT chk_keranjang_approval CHECK (
        (Status = 'Dibuat') OR
        (Status IN ('Disetujui', 'Dipesan', 'Selesai') AND ID_Pegawai IS NOT NULL)
    ),
    CONSTRAINT fk_keranjang_admin FOREIGN KEY (ID_Pegawai)
        REFERENCES ADMIN (ID_Pegawai)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_keranjang_indogrosir FOREIGN KEY (ID_Pemasok)
        REFERENCES PEMASOK_INDOGROSIR (ID_Pemasok)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE DETAIL_PESANAN_ULANG (
    ID_Keranjang    VARCHAR(15) NOT NULL,
    ID_Barcode      VARCHAR(20) NOT NULL,
    Jumlah_Pesan    INTEGER     NOT NULL,
    PRIMARY KEY (ID_Keranjang, ID_Barcode),
    CONSTRAINT chk_dpesan_jumlah CHECK (Jumlah_Pesan > 0),
    CONSTRAINT fk_dpesan_keranjang FOREIGN KEY (ID_Keranjang)
        REFERENCES KERANJANG_PESANAN_ULANG (ID_Keranjang)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_dpesan_produk FOREIGN KEY (ID_Barcode)
        REFERENCES PRODUK (ID_Barcode)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

-- ============================================================================
-- 6. MODUL PENERIMAAN BARANG MASUK
-- ============================================================================
CREATE TABLE BARANG_MASUK (
    ID_Barang_Masuk  VARCHAR(15) PRIMARY KEY,
    Tanggal_Diterima DATE        NOT NULL,
    ID_Pemasok       VARCHAR(10) NOT NULL,
    ID_Pegawai       VARCHAR(10) NOT NULL,
    CONSTRAINT chk_bmasuk_tanggal CHECK (Tanggal_Diterima <= CURRENT_DATE),
    CONSTRAINT fk_bmasuk_pemasok FOREIGN KEY (ID_Pemasok)
        REFERENCES PEMASOK (ID_Pemasok)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_bmasuk_pegawai FOREIGN KEY (ID_Pegawai)
        REFERENCES PEGAWAI (ID_Pegawai)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE DETAIL_BARANG_MASUK (
    ID_Barang_Masuk     VARCHAR(15) NOT NULL,
    ID_Barcode          VARCHAR(20) NOT NULL,
    No_Baris            INTEGER     NOT NULL,
    Jumlah              INTEGER     NOT NULL,
    Tanggal_Kedaluwarsa DATE,
    PRIMARY KEY (ID_Barang_Masuk, ID_Barcode),
    CONSTRAINT uq_detail_bmasuk_baris UNIQUE (ID_Barang_Masuk, No_Baris),
    CONSTRAINT chk_dbmasuk_baris CHECK (No_Baris >= 1),
    CONSTRAINT chk_dbmasuk_jumlah CHECK (Jumlah > 0),
    CONSTRAINT fk_dbmasuk_bmasuk FOREIGN KEY (ID_Barang_Masuk)
        REFERENCES BARANG_MASUK (ID_Barang_Masuk)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_dbmasuk_produk FOREIGN KEY (ID_Barcode)
        REFERENCES PRODUK (ID_Barcode)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

-- ============================================================================
-- 7. PENGISIAN DATA CONTOH (INSERT INTO)
-- ============================================================================

-- 1. INSERT PEGAWAI (15 record: 5 Admin, 5 Kasir, 5 Owner)
INSERT INTO PEGAWAI (ID_Pegawai, Nama_Lengkap, No_Telepon, Nama_Pengguna, Kata_Sandi, Peran, Status_Aktif) VALUES
('PGW01', 'Rina Marlina',    '081234567801', 'rina.admin',   'RinaMarlina',   'Admin', TRUE),
('PGW02', 'Siti Aminah',     '081234567802', 'siti.kasir',   'SitiAminah',    'Kasir', TRUE),
('PGW03', 'Andi Pratama',    '081234567803', 'andi.kasir',   'AndiPratama',   'Kasir', TRUE),
('PGW04', 'Hendra Wijaya',   '081234567804', 'hendra.owner', 'HendraWijaya',  'Owner', TRUE),
('PGW05', 'Dewi Lestari',    '081234567805', 'dewi.admin',   'DewiLestari',   'Admin', TRUE),
('PGW06', 'Budi Santoso',    '081234567806', 'budi.kasir',   'BudiSantoso',   'Kasir', TRUE),
('PGW07', 'Fajar Nugroho',   '081234567807', 'fajar.admin',  'FajarNugroho',  'Admin', TRUE),
('PGW08', 'Nadia Putri',     '081234567808', 'nadia.kasir',  'NadiaPutri',    'Kasir', TRUE),
('PGW09', 'Rizky Ramadhan',  '081234567809', 'rizky.kasir',  'RizkyRamadhan', 'Kasir', FALSE),
('PGW10', 'Maya Kartika',    '081234567810', 'maya.admin',   'MayaKartika',   'Admin', TRUE),
('PGW11', 'Dimas Saputra',   '081234567811', 'dimas.admin',  'DimasSaputra',  'Admin', FALSE),
('PGW12', 'Ratna Sari',      '081234567812', 'ratna.owner',  'RatnaSari',     'Owner', TRUE),
('PGW13', 'Agus Setiawan',   '081234567813', 'agus.owner',   'AgusSetiawan',  'Owner', TRUE),
('PGW14', 'Indah Permata',   '081234567814', 'indah.owner',  'IndahPermata',  'Owner', TRUE),
('PGW15', 'Taufik Hidayat',  '081234567815', 'taufik.owner', 'TaufikHidayat', 'Owner', TRUE);

-- 2. INSERT ADMIN (5 record)
INSERT INTO ADMIN (ID_Pegawai) VALUES
('PGW01'), ('PGW05'), ('PGW07'), ('PGW10'), ('PGW11');

-- 3. INSERT KASIR (5 record)
INSERT INTO KASIR (ID_Pegawai, Shift) VALUES
('PGW02', 'Pagi'),
('PGW03', 'Sore'),
('PGW06', 'Pagi'),
('PGW08', 'Sore'),
('PGW09', 'Pagi');

-- 4. INSERT OWNER (5 record)
INSERT INTO OWNER (ID_Pegawai) VALUES
('PGW04'), ('PGW12'), ('PGW13'), ('PGW14'), ('PGW15');

-- 5. INSERT PEMASOK (10 record: 5 Indogrosir, 5 UMKM)
INSERT INTO PEMASOK (ID_Pemasok, Nama_Pemasok, Kontak_Personal, No_Telepon, Alamat, Jenis_Pemasok, Status_Aktif) VALUES
('PMS01', 'Indogrosir Bogor',          'Bapak Wahyu', '02518321001',  'Jl. KH. Sholeh Iskandar No. 45, Bogor',   'Indogrosir', TRUE),
('PMS02', 'Dapur Bu Sari',             'Ibu Sari',    '085711223302', 'Perum Dramaga Cantik Blok C2, Bogor',     'UMKM',       TRUE),
('PMS03', 'Indogrosir Cibinong',       'Ibu Linda',   '02187901003',  'Jl. Raya Jakarta-Bogor Km. 42, Cibinong', 'Indogrosir', TRUE),
('PMS04', 'Indogrosir Depok',          'Bapak Deni',  '02177201004',  'Jl. Tole Iskandar No. 88, Depok',         'Indogrosir', TRUE),
('PMS05', 'Indogrosir Bekasi',         'Bapak Rudi',  '02188401005',  'Jl. Jend. Sudirman No. 12, Bekasi',       'Indogrosir', TRUE),
('PMS06', 'Indogrosir Tangerang',      'Ibu Anita',   '02155201006',  'Jl. Daan Mogot Km. 21, Tangerang',        'Indogrosir', FALSE),
('PMS07', 'Kue Basah Mama Nia',        'Ibu Nia',     '085711223307', 'Jl. Babakan Raya No. 14, Dramaga',        'UMKM',       TRUE),
('PMS08', 'Keripik Pisang Kang Ujang', 'Bapak Ujang', '085711223308', 'Jl. Raya Ciomas No. 29, Bogor',           'UMKM',       TRUE),
('PMS09', 'Sambal Roa Teh Euis',       'Ibu Euis',    '085711223309', 'Komplek IPB Alam Sinarsari, Dramaga',     'UMKM',       TRUE),
('PMS10', 'Roti Bakar Pak Maman',      'Bapak Maman', '085711223310', 'Jl. Lingkar Laladon No. 7, Bogor',        'UMKM',       FALSE);

-- 6. INSERT PEMASOK_INDOGROSIR (5 record)
INSERT INTO PEMASOK_INDOGROSIR (ID_Pemasok, ID_Anggota) VALUES
('PMS01', 'IGR-BGR-2024001'),
('PMS03', 'IGR-CBN-2024002'),
('PMS04', 'IGR-DPK-2024003'),
('PMS05', 'IGR-BKS-2024004'),
('PMS06', 'IGR-TGR-2024005');

-- 7. INSERT PEMASOK_UMKM (5 record)
INSERT INTO PEMASOK_UMKM (ID_Pemasok, Bagi_Hasil, Rekening_Pembayaran) VALUES
('PMS02', 15.00, 'BCA 7380123451 a.n. Sari Rahmawati'),
('PMS07', 12.50, 'BRI 051201004562 a.n. Nia Kurniawati'),
('PMS08', 15.00, 'Mandiri 13300987654 a.n. Ujang Suryana'),
('PMS09', 10.00, 'BNI 0897654321 a.n. Euis Komalasari'),
('PMS10', 15.00, 'BCA 7380998877 a.n. Maman Suparman');

-- 8. INSERT PRODUK (8 record: Indogrosir, UMKM, dan Layanan Laundry)
INSERT INTO PRODUK (ID_Barcode, Nama_Produk, Kategori_Produk, Harga_Beli, Harga_Jual, Harga_Referensi, Stok_Saat_Ini, Stok_Minimal, Status_Aktif, ID_Pemasok) VALUES
('089686010947',  'Indomie Goreng 85 g',            'Makanan Instan', 2700.00,  3500.00,  3500.00,  45,   15, TRUE, 'PMS01'),
('8886008101053', 'Aqua Botol 600 ml',              'Minuman',        2200.00,  3000.00,  3500.00,  12,   20, TRUE, 'PMS01'),
('8992761111011', 'Minyak Goreng Bimoli 1 L',       'Sembako',        16000.00, 18500.00, 19000.00, 8,    10, TRUE, 'PMS03'),
('8998866200315', 'Sabun Cair Lifebuoy 450 ml',     'Kebersihan',     19500.00, 24000.00, 25000.00, 18,   8,  TRUE, 'PMS04'),
('UMK0001',       'Keripik Singkong Pedas 150 g',   'Makanan Ringan', NULL,     12000.00, NULL,     14,   5,  TRUE, 'PMS02'),
('UMK0002',       'Brownies Panggang Mini',         'Makanan Ringan', NULL,     15000.00, NULL,     6,    5,  TRUE, 'PMS07'),
('UMK0003',       'Keripik Pisang Cokelat 200 g',   'Makanan Ringan', NULL,     14000.00, NULL,     10,   5,  TRUE, 'PMS08'),
('LDR0001',       'Laundry Kiloan Reguler (per kg)','Layanan',        NULL,     7000.00,  NULL,     NULL, NULL, TRUE, NULL);

-- 9. INSERT METODE_PEMBAYARAN (2 record: Tunai & QRIS)
INSERT INTO METODE_PEMBAYARAN (ID_Metode, Nama_Metode) VALUES
('MTD01', 'Tunai'),
('MTD02', 'QRIS');

-- 10. INSERT TRANSAKSI_POS (5 record)
INSERT INTO TRANSAKSI_POS (ID_Transaksi, Waktu_Transaksi, Total_Harga, Status_Pembayaran, ID_Pegawai, ID_Metode) VALUES
('TRX0001', '2026-11-10 08:15:00', 30000.00, 'Lunas',      'PGW02', 'MTD01'),
('TRX0002', '2026-11-10 16:40:00', 31500.00, 'Lunas',      'PGW03', 'MTD02'),
('TRX0003', '2026-11-11 10:20:00', 36000.00, 'Lunas',      'PGW06', 'MTD02'),
('TRX0004', '2026-11-12 14:05:00', 24000.00, 'Lunas',      'PGW08', 'MTD02'),
('TRX0005', '2026-11-13 19:10:00', 30000.00, 'Dibatalkan', 'PGW03', 'MTD01');

-- 11. INSERT DETAIL_TRANSAKSI (8 record)
INSERT INTO DETAIL_TRANSAKSI (ID_Transaksi, ID_Barcode, No_Baris, Jumlah, Harga_Satuan, Nominal_Diskon, Subtotal) VALUES
('TRX0001', '089686010947',  1, 4.00, 3500.00,  0.00,    14000.00),
('TRX0001', '8886008101053', 2, 2.00, 3000.00,  0.00,    6000.00),
('TRX0001', 'UMK0001',       3, 1.00, 12000.00, 2000.00, 10000.00),
('TRX0002', '089686010947',  1, 2.00, 3500.00,  0.00,    7000.00),
('TRX0002', 'LDR0001',       2, 3.50, 7000.00,  0.00,    24500.00),
('TRX0003', '8992761111011', 1, 2.00, 18500.00, 1000.00, 36000.00),
('TRX0004', '8998866200315', 1, 1.00, 24000.00, 0.00,    24000.00),
('TRX0005', 'UMK0002',       1, 2.00, 15000.00, 0.00,    30000.00);

-- 12. INSERT KERANJANG_PESANAN_ULANG (5 record)
INSERT INTO KERANJANG_PESANAN_ULANG (ID_Keranjang, Tanggal_Dibuat, Status, ID_Pegawai, ID_Pemasok) VALUES
('KRJ0001', '2026-11-01', 'Selesai',   'PGW01', 'PMS01'),
('KRJ0002', '2026-11-05', 'Dipesan',   'PGW05', 'PMS03'),
('KRJ0003', '2026-11-09', 'Disetujui', 'PGW01', 'PMS01'),
('KRJ0004', '2026-11-12', 'Dibuat',    NULL,    'PMS03'),
('KRJ0005', '2026-11-13', 'Dibuat',    NULL,    'PMS04');

-- 13. INSERT DETAIL_PESANAN_ULANG (6 record)
INSERT INTO DETAIL_PESANAN_ULANG (ID_Keranjang, ID_Barcode, Jumlah_Pesan) VALUES
('KRJ0001', '089686010947',  40),
('KRJ0001', '8886008101053', 24),
('KRJ0002', '8992761111011', 12),
('KRJ0003', '8886008101053', 36),
('KRJ0004', '8992761111011', 20),
('KRJ0005', '8998866200315', 15);

-- 14. INSERT BARANG_MASUK (5 record)
INSERT INTO BARANG_MASUK (ID_Barang_Masuk, Tanggal_Diterima, ID_Pemasok, ID_Pegawai) VALUES
('BMK0001', '2026-11-03', 'PMS01', 'PGW01'),
('BMK0002', '2026-11-04', 'PMS02', 'PGW05'),
('BMK0003', '2026-11-06', 'PMS03', 'PGW01'),
('BMK0004', '2026-11-08', 'PMS07', 'PGW07'),
('BMK0005', '2026-11-10', 'PMS04', 'PGW10');

-- 15. INSERT DETAIL_BARANG_MASUK (7 record)
INSERT INTO DETAIL_BARANG_MASUK (ID_Barang_Masuk, ID_Barcode, No_Baris, Jumlah, Tanggal_Kedaluwarsa) VALUES
('BMK0001', '089686010947',  1, 40, '2027-05-15'),
('BMK0001', '8886008101053', 2, 24, '2027-08-20'),
('BMK0002', 'UMK0001',       1, 20, '2027-01-10'),
('BMK0003', '8992761111011', 1, 15, '2027-09-30'),
('BMK0004', 'UMK0002',       1, 10, '2026-11-20'),
('BMK0005', '8998866200315', 1, 20, '2028-02-14'),
('BMK0005', '089686010947',  2, 20, '2027-06-01');