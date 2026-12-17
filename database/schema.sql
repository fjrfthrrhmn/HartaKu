-- ============================================================
-- HARTAKU | MariaDB schema + seed data
-- Basis: Functional Requirement v1.4.0 dan ERD v1.2.0
-- Periode transaksi/setoran: 2026-09-17 s.d. 2026-12-17
-- Jalankan sekali pada database baru/kosong; script tidak menghapus tabel yang ada.
-- Akun demo: demo@hartaku.id | Password: HartakuDemo2026!
-- Hash password dibuat dengan PHP password_hash() (bcrypt).
-- ============================================================

CREATE DATABASE IF NOT EXISTS hartaku
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE hartaku;

SET NAMES utf8mb4;
-- ------------------------------------------------------------
-- 1. USERS (FR-01 s.d. FR-05)
-- ------------------------------------------------------------
CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. CATEGORIES (FR-06 s.d. FR-09)
-- ------------------------------------------------------------
CREATE TABLE categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    nama VARCHAR(50) NOT NULL,
    tipe ENUM('pemasukan', 'pengeluaran') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_user_nama (user_id, nama),
    KEY idx_categories_user_tipe (user_id, tipe),
    CONSTRAINT fk_categories_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. GOALS (FR-23 s.d. FR-26)
-- ------------------------------------------------------------
CREATE TABLE goals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    nama VARCHAR(100) NOT NULL,
    target_nominal DECIMAL(15,2) NOT NULL,
    tanggal_target DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_goals_user (user_id),
    CONSTRAINT chk_goals_target_nominal CHECK (target_nominal > 0),
    CONSTRAINT fk_goals_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. TRANSACTIONS (FR-10 s.d. FR-15, FR-20 s.d. FR-22,
--                  FR-29 s.d. FR-32)
-- ------------------------------------------------------------
CREATE TABLE transactions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    jumlah DECIMAL(15,2) NOT NULL,
    tanggal DATE NOT NULL,
    catatan VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_transactions_user_tanggal (user_id, tanggal),
    KEY idx_transactions_category (category_id),
    CONSTRAINT chk_transactions_jumlah CHECK (jumlah > 0),
    CONSTRAINT fk_transactions_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_transactions_category
        FOREIGN KEY (category_id) REFERENCES categories (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. BUDGETS (FR-16 s.d. FR-19)
-- ------------------------------------------------------------
CREATE TABLE budgets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    bulan TINYINT UNSIGNED NOT NULL,
    tahun SMALLINT UNSIGNED NOT NULL,
    batas DECIMAL(15,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_budgets_user_category_period (user_id, category_id, bulan, tahun),
    KEY idx_budgets_category (category_id),
    CONSTRAINT chk_budgets_bulan CHECK (bulan BETWEEN 1 AND 12),
    CONSTRAINT chk_budgets_batas CHECK (batas > 0),
    CONSTRAINT fk_budgets_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_budgets_category
        FOREIGN KEY (category_id) REFERENCES categories (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. GOAL_SAVINGS (FR-27 dan FR-28)
-- ------------------------------------------------------------
CREATE TABLE goal_savings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    goal_id INT UNSIGNED NOT NULL,
    jumlah DECIMAL(15,2) NOT NULL,
    tanggal DATE NOT NULL,
    catatan VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_goal_savings_goal_tanggal (goal_id, tanggal),
    CONSTRAINT chk_goal_savings_jumlah CHECK (jumlah > 0),
    CONSTRAINT fk_goal_savings_goal
        FOREIGN KEY (goal_id) REFERENCES goals (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEEDER / DATA DUMMY
-- ============================================================

-- Pengguna demo. Password asli: HartakuDemo2026!
INSERT INTO users (id, nama, email, password, created_at, updated_at) VALUES
(1, 'Pengguna Demo', 'demo@hartaku.id', '$2y$12$4FCoylhYqeg7h6m9J3tW6uohgaL0DRm8dQX8urmkWjQDEJAk/u6By', '2026-09-17 08:00:00', '2026-09-17 08:00:00');

-- Kategori pemasukan dan pengeluaran milik pengguna demo.
INSERT INTO categories (id, user_id, nama, tipe, created_at) VALUES
(1, 1, 'Gaji', 'pemasukan', '2026-09-17 08:10:00'),
(2, 1, 'Freelance', 'pemasukan', '2026-09-17 08:10:00'),
(3, 1, 'Bonus', 'pemasukan', '2026-09-17 08:10:00'),
(4, 1, 'Makan & Minum', 'pengeluaran', '2026-09-17 08:10:00'),
(5, 1, 'Transportasi', 'pengeluaran', '2026-09-17 08:10:00'),
(6, 1, 'Tagihan', 'pengeluaran', '2026-09-17 08:10:00'),
(7, 1, 'Belanja Rumah', 'pengeluaran', '2026-09-17 08:10:00'),
(8, 1, 'Kesehatan', 'pengeluaran', '2026-09-17 08:10:00'),
(9, 1, 'Hiburan', 'pengeluaran', '2026-09-17 08:10:00'),
(10, 1, 'Pendidikan', 'pengeluaran', '2026-09-17 08:10:00');

-- Anggaran September s.d. Desember 2026. Desember merupakan bulan berjalan.
INSERT INTO budgets (id, user_id, category_id, bulan, tahun, batas, created_at) VALUES
(1, 1, 4, 9, 2026, 600000.00, '2026-09-01 08:00:00'),
(2, 1, 5, 9, 2026, 300000.00, '2026-09-01 08:00:00'),
(3, 1, 6, 9, 2026, 850000.00, '2026-09-01 08:00:00'),
(4, 1, 7, 9, 2026, 650000.00, '2026-09-01 08:00:00'),
(5, 1, 8, 9, 2026, 400000.00, '2026-09-01 08:00:00'),
(6, 1, 9, 9, 2026, 350000.00, '2026-09-01 08:00:00'),
(7, 1, 10, 9, 2026, 500000.00, '2026-09-01 08:00:00'),
(8, 1, 4, 10, 2026, 600000.00, '2026-10-01 08:00:00'),
(9, 1, 5, 10, 2026, 300000.00, '2026-10-01 08:00:00'),
(10, 1, 6, 10, 2026, 850000.00, '2026-10-01 08:00:00'),
(11, 1, 7, 10, 2026, 650000.00, '2026-10-01 08:00:00'),
(12, 1, 8, 10, 2026, 400000.00, '2026-10-01 08:00:00'),
(13, 1, 9, 10, 2026, 350000.00, '2026-10-01 08:00:00'),
(14, 1, 10, 10, 2026, 500000.00, '2026-10-01 08:00:00'),
(15, 1, 4, 11, 2026, 600000.00, '2026-11-01 08:00:00'),
(16, 1, 5, 11, 2026, 300000.00, '2026-11-01 08:00:00'),
(17, 1, 6, 11, 2026, 850000.00, '2026-11-01 08:00:00'),
(18, 1, 7, 11, 2026, 650000.00, '2026-11-01 08:00:00'),
(19, 1, 8, 11, 2026, 400000.00, '2026-11-01 08:00:00'),
(20, 1, 9, 11, 2026, 350000.00, '2026-11-01 08:00:00'),
(21, 1, 10, 11, 2026, 500000.00, '2026-11-01 08:00:00'),
(22, 1, 4, 12, 2026, 600000.00, '2026-12-01 08:00:00'),
(23, 1, 5, 12, 2026, 300000.00, '2026-12-01 08:00:00'),
(24, 1, 6, 12, 2026, 850000.00, '2026-12-01 08:00:00'),
(25, 1, 7, 12, 2026, 650000.00, '2026-12-01 08:00:00'),
(26, 1, 8, 12, 2026, 400000.00, '2026-12-01 08:00:00'),
(27, 1, 9, 12, 2026, 350000.00, '2026-12-01 08:00:00'),
(28, 1, 10, 12, 2026, 500000.00, '2026-12-01 08:00:00');

-- Target tabungan. Setoran tidak dimasukkan ke transactions (BR-14).
INSERT INTO goals (id, user_id, nama, target_nominal, tanggal_target, created_at) VALUES
(1, 1, 'Dana Darurat', 15000000.00, '2027-06-30', '2026-09-20 09:00:00'),
(2, 1, 'Laptop Baru', 12000000.00, '2027-03-31', '2026-09-22 09:00:00'),
(3, 1, 'Liburan', 5000000.00, '2027-01-31', '2026-10-05 09:00:00');

-- Transaksi periode 17 September hingga 17 Desember 2026.
-- tipe pemasukan/pengeluaran ditentukan dari categories.tipe melalui JOIN.
INSERT INTO transactions (id, user_id, category_id, jumlah, tanggal, catatan, created_at) VALUES
(1, 1, 4, 85000.00, '2026-09-18', 'Makan siang dan kopi', '2026-09-18 18:00:00'),
(2, 1, 5, 40000.00, '2026-09-19', 'Transportasi harian', '2026-09-19 18:00:00'),
(3, 1, 6, 650000.00, '2026-09-20', 'Listrik dan internet', '2026-09-20 18:00:00'),
(4, 1, 7, 430000.00, '2026-09-21', 'Belanja kebutuhan rumah', '2026-09-21 18:00:00'),
(5, 1, 1, 8500000.00, '2026-09-22', 'Gaji September', '2026-09-22 18:00:00'),
(6, 1, 4, 95000.00, '2026-09-23', 'Makan bersama teman', '2026-09-23 18:00:00'),
(7, 1, 9, 150000.00, '2026-09-24', 'Nonton bioskop', '2026-09-24 18:00:00'),
(8, 1, 5, 45000.00, '2026-09-26', 'Transportasi harian', '2026-09-26 18:00:00'),
(9, 1, 4, 78000.00, '2026-09-27', 'Sarapan dan makan malam', '2026-09-27 18:00:00'),
(10, 1, 2, 1200000.00, '2026-09-27', 'Proyek desain freelance', '2026-09-27 18:00:00'),
(11, 1, 8, 230000.00, '2026-09-29', 'Obat dan vitamin', '2026-09-29 18:00:00'),
(12, 1, 10, 300000.00, '2026-09-30', 'Buku dan materi belajar', '2026-09-30 18:00:00'),
(13, 1, 1, 8500000.00, '2026-10-01', 'Gaji Oktober', '2026-10-01 18:00:00'),
(14, 1, 4, 90000.00, '2026-10-02', 'Sarapan dan makan siang', '2026-10-02 18:00:00'),
(15, 1, 5, 55000.00, '2026-10-03', 'Transportasi harian', '2026-10-03 18:00:00'),
(16, 1, 6, 700000.00, '2026-10-04', 'Listrik, air, dan internet', '2026-10-04 18:00:00'),
(17, 1, 7, 620000.00, '2026-10-06', 'Belanja bulanan rumah', '2026-10-06 18:00:00'),
(18, 1, 4, 125000.00, '2026-10-08', 'Makan di luar', '2026-10-08 18:00:00'),
(19, 1, 2, 1500000.00, '2026-10-09', 'Proyek website freelance', '2026-10-09 18:00:00'),
(20, 1, 9, 250000.00, '2026-10-10', 'Tiket konser lokal', '2026-10-10 18:00:00'),
(21, 1, 10, 450000.00, '2026-10-12', 'Kursus online', '2026-10-12 18:00:00'),
(22, 1, 8, 180000.00, '2026-10-14', 'Konsultasi kesehatan', '2026-10-14 18:00:00'),
(23, 1, 4, 105000.00, '2026-10-16', 'Makan malam', '2026-10-16 18:00:00'),
(24, 1, 2, 850000.00, '2026-10-17', 'Revisi proyek freelance', '2026-10-17 18:00:00'),
(25, 1, 5, 50000.00, '2026-10-18', 'Transportasi harian', '2026-10-18 18:00:00'),
(26, 1, 7, 350000.00, '2026-10-20', 'Perlengkapan dapur', '2026-10-20 18:00:00'),
(27, 1, 4, 95000.00, '2026-10-23', 'Makan siang', '2026-10-23 18:00:00'),
(28, 1, 9, 180000.00, '2026-10-26', 'Bermain bersama teman', '2026-10-26 18:00:00'),
(29, 1, 6, 250000.00, '2026-10-29', 'Tagihan telepon', '2026-10-29 18:00:00'),
(30, 1, 3, 1000000.00, '2026-10-31', 'Bonus kinerja', '2026-10-31 18:00:00'),
(31, 1, 1, 8500000.00, '2026-11-01', 'Gaji November', '2026-11-01 18:00:00'),
(32, 1, 4, 105000.00, '2026-11-02', 'Makan siang dan kopi', '2026-11-02 18:00:00'),
(33, 1, 5, 55000.00, '2026-11-04', 'Transportasi harian', '2026-11-04 18:00:00'),
(34, 1, 6, 700000.00, '2026-11-05', 'Listrik, air, dan internet', '2026-11-05 18:00:00'),
(35, 1, 2, 2000000.00, '2026-11-07', 'Proyek aplikasi freelance', '2026-11-07 18:00:00'),
(36, 1, 7, 530000.00, '2026-11-08', 'Belanja bulanan rumah', '2026-11-08 18:00:00'),
(37, 1, 8, 320000.00, '2026-11-10', 'Pemeriksaan kesehatan', '2026-11-10 18:00:00'),
(38, 1, 4, 145000.00, '2026-11-12', 'Makan bersama keluarga', '2026-11-12 18:00:00'),
(39, 1, 9, 320000.00, '2026-11-15', 'Acara hiburan akhir pekan', '2026-11-15 18:00:00'),
(40, 1, 10, 350000.00, '2026-11-17', 'Buku dan pelatihan', '2026-11-17 18:00:00'),
(41, 1, 5, 45000.00, '2026-11-19', 'Transportasi harian', '2026-11-19 18:00:00'),
(42, 1, 2, 900000.00, '2026-11-21', 'Pemeliharaan website', '2026-11-21 18:00:00'),
(43, 1, 4, 98000.00, '2026-11-22', 'Makan siang', '2026-11-22 18:00:00'),
(44, 1, 7, 400000.00, '2026-11-25', 'Peralatan rumah', '2026-11-25 18:00:00'),
(45, 1, 6, 180000.00, '2026-11-27', 'Tagihan telepon', '2026-11-27 18:00:00'),
(46, 1, 3, 750000.00, '2026-11-28', 'Bonus proyek', '2026-11-28 18:00:00'),
(47, 1, 9, 150000.00, '2026-11-29', 'Streaming dan hiburan', '2026-11-29 18:00:00'),
(48, 1, 4, 110000.00, '2026-11-30', 'Makan malam', '2026-11-30 18:00:00'),
(49, 1, 1, 8500000.00, '2026-12-01', 'Gaji Desember', '2026-12-01 18:00:00'),
(50, 1, 4, 95000.00, '2026-12-02', 'Makan siang', '2026-12-02 18:00:00'),
(51, 1, 5, 45000.00, '2026-12-03', 'Transportasi harian', '2026-12-03 18:00:00'),
(52, 1, 6, 700000.00, '2026-12-04', 'Listrik, air, dan internet', '2026-12-04 18:00:00'),
(53, 1, 7, 750000.00, '2026-12-05', 'Belanja kebutuhan rumah', '2026-12-05 18:00:00'),
(54, 1, 9, 200000.00, '2026-12-07', 'Acara akhir pekan', '2026-12-07 18:00:00'),
(55, 1, 2, 1100000.00, '2026-12-08', 'Proyek freelance', '2026-12-08 18:00:00'),
(56, 1, 4, 125000.00, '2026-12-09', 'Makan di luar', '2026-12-09 18:00:00'),
(57, 1, 8, 450000.00, '2026-12-11', 'Perawatan kesehatan', '2026-12-11 18:00:00'),
(58, 1, 10, 400000.00, '2026-12-13', 'Biaya pelatihan', '2026-12-13 18:00:00'),
(59, 1, 5, 55000.00, '2026-12-15', 'Transportasi harian', '2026-12-15 18:00:00'),
(60, 1, 4, 105000.00, '2026-12-17', 'Makan dan minum', '2026-12-17 18:00:00');

-- Riwayat setoran target tabungan (terpisah dari transactions).
INSERT INTO goal_savings (id, goal_id, jumlah, tanggal, catatan, created_at) VALUES
(1, 1, 500000.00, '2026-09-28', 'Setoran awal dana darurat', '2026-09-28 19:00:00'),
(2, 2, 1000000.00, '2026-09-30', 'Tabungan laptop September', '2026-09-30 19:00:00'),
(3, 1, 500000.00, '2026-10-15', 'Setoran rutin Oktober', '2026-10-15 19:00:00'),
(4, 3, 1000000.00, '2026-10-20', 'Mulai menabung liburan', '2026-10-20 19:00:00'),
(5, 2, 1500000.00, '2026-10-30', 'Tabungan laptop Oktober', '2026-10-30 19:00:00'),
(6, 1, 750000.00, '2026-11-15', 'Setoran rutin November', '2026-11-15 19:00:00'),
(7, 3, 1500000.00, '2026-11-20', 'Setoran liburan November', '2026-11-20 19:00:00'),
(8, 2, 1000000.00, '2026-11-30', 'Tabungan laptop November', '2026-11-30 19:00:00'),
(9, 1, 500000.00, '2026-12-10', 'Setoran rutin Desember', '2026-12-10 19:00:00'),
(10, 2, 1000000.00, '2026-12-15', 'Tabungan laptop Desember', '2026-12-15 19:00:00'),
(11, 3, 1500000.00, '2026-12-17', 'Setoran liburan Desember', '2026-12-17 19:00:00');

-- ============================================================
-- Contoh query verifikasi (opsional)
-- ============================================================
-- Ringkasan pemasukan/pengeluaran per bulan (FR-22):
-- SELECT DATE_FORMAT(t.tanggal, '%Y-%m') AS periode,
--        SUM(CASE WHEN c.tipe='pemasukan' THEN t.jumlah ELSE 0 END) AS pemasukan,
--        SUM(CASE WHEN c.tipe='pengeluaran' THEN t.jumlah ELSE 0 END) AS pengeluaran,
--        SUM(CASE WHEN c.tipe='pemasukan' THEN t.jumlah ELSE -t.jumlah END) AS arus_kas_bersih
-- FROM transactions t JOIN categories c ON c.id=t.category_id
-- WHERE t.user_id=1 AND t.tanggal BETWEEN '2026-09-17' AND '2026-12-17'
-- GROUP BY DATE_FORMAT(t.tanggal, '%Y-%m') ORDER BY periode;
--
-- Realisasi anggaran per kategori pada Desember 2026 (FR-16):
-- SELECT c.nama, b.batas, COALESCE(SUM(t.jumlah),0) AS realisasi,
--        b.batas-COALESCE(SUM(t.jumlah),0) AS sisa
-- FROM budgets b JOIN categories c ON c.id=b.category_id
-- LEFT JOIN transactions t ON t.category_id=c.id AND t.user_id=b.user_id
--   AND MONTH(t.tanggal)=b.bulan AND YEAR(t.tanggal)=b.tahun
--   AND c.tipe='pengeluaran'
-- WHERE b.user_id=1 AND b.bulan=12 AND b.tahun=2026
-- GROUP BY c.id,c.nama,b.batas ORDER BY c.nama;
--
-- Progres target tabungan (FR-23):
-- SELECT g.nama, g.target_nominal, COALESCE(SUM(gs.jumlah),0) AS terkumpul,
--        LEAST(COALESCE(SUM(gs.jumlah),0)/g.target_nominal*100,100) AS progres_persen
-- FROM goals g LEFT JOIN goal_savings gs ON gs.goal_id=g.id
-- WHERE g.user_id=1 GROUP BY g.id,g.nama,g.target_nominal;
