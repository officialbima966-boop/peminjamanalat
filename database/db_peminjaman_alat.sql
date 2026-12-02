-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 30 Nov 2026 pada 06.01
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_peminjaman_alat`
--

DELIMITER $$
--
-- Prosedur
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman` (IN `p_id_user` INT, IN `p_id_alat` INT, IN `p_jumlah` INT, IN `p_tgl_pinjam` DATE, IN `p_tgl_kembali` DATE)   BEGIN
    DECLARE v_user INT DEFAULT NULL;
    DECLARE v_stok INT DEFAULT NULL;
    DECLARE v_kondisi VARCHAR(20) DEFAULT NULL;
    DECLARE v_jumlah_terpakai INT DEFAULT 0;
    DECLARE v_id_baru INT DEFAULT 0;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_user = NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    -- Mengunci baris user agar dua pengajuan bersamaan tidak melewati batas 3.
    SELECT id_user INTO v_user
    FROM users
    WHERE id_user = p_id_user AND status = 'aktif'
    FOR UPDATE;

    IF v_user IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: akun peminjam tidak ditemukan atau nonaktif';
    END IF;

    IF p_jumlah IS NULL OR p_jumlah <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: jumlah alat harus lebih dari 0';
    END IF;

    SELECT stok, kondisi INTO v_stok, v_kondisi
    FROM alat
    WHERE id_alat = p_id_alat
    FOR UPDATE;

    IF v_stok IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: alat tidak ditemukan';
    ELSEIF v_kondisi = 'rusak berat' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: alat rusak berat tidak dapat dipinjam';
    ELSEIF v_stok < p_jumlah THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: stok alat tidak mencukupi';
    END IF;

    IF p_tgl_kembali < p_tgl_pinjam THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: tanggal kembali harus sama atau setelah tanggal pinjam';
    END IF;

    SELECT COALESCE(SUM(jumlah), 0) INTO v_jumlah_terpakai
    FROM peminjaman
    WHERE id_user = p_id_user
    AND status IN ('menunggu', 'disetujui');

    IF v_jumlah_terpakai + p_jumlah > 3 THEN
        SIGNAL SQLSTATE '45000'
          SET MESSAGE_TEXT = 'Pengajuan gagal: maksimal 3 unit dalam pengajuan menunggu dan pinjaman aktif';
    END IF;

    UPDATE alat
    SET stok = stok - p_jumlah
    WHERE id_alat = p_id_alat;

    INSERT INTO peminjaman (id_user, id_alat, jumlah, tgl_pinjam, tgl_kembali_rencana)
    VALUES (p_id_user, p_id_alat, p_jumlah, p_tgl_pinjam, p_tgl_kembali);

    SET v_id_baru = LAST_INSERT_ID();
    COMMIT;
    SELECT v_id_baru AS id_peminjaman_baru, 'PENGAJUAN BERHASIL' AS hasil;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_pengembalian` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_tgl_kembali` DATE, IN `p_kondisi` VARCHAR(20))   BEGIN
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_rencana DATE DEFAULT NULL;
    DECLARE v_jumlah INT DEFAULT 0;
    DECLARE v_hari INT DEFAULT 0;
    DECLARE v_denda DECIMAL(10,2) DEFAULT 0.00;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status = NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT status, tgl_kembali_rencana, jumlah
      INTO v_status, v_rencana, v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengembalian gagal: data peminjaman tidak ditemukan';
    ELSEIF v_status <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengembalian gagal: status peminjaman harus disetujui';
    ELSE
        SET v_hari = GREATEST(DATEDIFF(p_tgl_kembali, v_rencana), 0);
        SET v_denda = fn_hitung_denda(v_rencana, p_tgl_kembali, v_jumlah);

        INSERT INTO pengembalian (
            id_peminjaman, id_petugas, tgl_kembali,
            kondisi_kembali, hari_terlambat, denda
        ) VALUES (
            p_id_peminjaman, p_id_petugas, p_tgl_kembali,
            p_kondisi, v_hari, v_denda
        );
        -- Trigger AFTER INSERT menambah stok dan mengubah status peminjaman.
        COMMIT;
        SELECT v_hari AS hari_terlambat, v_denda AS denda,
               'PENGEMBALIAN BERHASIL' AS hasil;
    END IF;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_pengembalian` (
    IN `p_id_peminjaman` INT,
    IN `p_id_user` INT,
    IN `p_catatan` VARCHAR(255)
)
BEGIN
    DECLARE v_id_user INT DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_menunggu INT DEFAULT 0;
    DECLARE v_id_baru INT DEFAULT 0;

    DECLARE CONTINUE HANDLER FOR NOT FOUND
    BEGIN
        SET v_id_user = NULL;
        SET v_status = NULL;
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT id_user, status
      INTO v_id_user, v_status
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_id_user IS NULL OR v_id_user <> p_id_user THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan pengembalian gagal: pinjaman tidak ditemukan';
    ELSEIF v_status <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan pengembalian gagal: pinjaman tidak berstatus disetujui';
    END IF;

    SELECT COUNT(*) INTO v_menunggu
    FROM pengajuan_pengembalian
    WHERE id_peminjaman = p_id_peminjaman
      AND status = 'menunggu';

    IF v_menunggu > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan pengembalian masih menunggu pemeriksaan petugas';
    END IF;

    INSERT INTO pengajuan_pengembalian (id_peminjaman, id_user, catatan_peminjam)
    VALUES (p_id_peminjaman, p_id_user, NULLIF(TRIM(p_catatan), ''));
    SET v_id_baru = LAST_INSERT_ID();

    COMMIT;
    SELECT v_id_baru AS id_pengajuan, 'PENGAJUAN BERHASIL' AS hasil;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_pengembalian` (
    IN `p_id_pengajuan` INT,
    IN `p_id_petugas` INT,
    IN `p_tgl_kembali` DATE,
    IN `p_kondisi` VARCHAR(20),
    IN `p_catatan` VARCHAR(255)
)
BEGIN
    DECLARE v_status_pengajuan VARCHAR(20) DEFAULT NULL;
    DECLARE v_status_peminjaman VARCHAR(20) DEFAULT NULL;
    DECLARE v_id_peminjaman INT DEFAULT NULL;
    DECLARE v_id_user_pengajuan INT DEFAULT NULL;
    DECLARE v_id_user_peminjaman INT DEFAULT NULL;
    DECLARE v_tgl_pinjam DATE DEFAULT NULL;
    DECLARE v_rencana DATE DEFAULT NULL;
    DECLARE v_jumlah INT DEFAULT 0;
    DECLARE v_hari INT DEFAULT 0;
    DECLARE v_denda DECIMAL(10,2) DEFAULT 0.00;

    DECLARE CONTINUE HANDLER FOR NOT FOUND
    BEGIN
        SET v_status_pengajuan = NULL;
        SET v_status_peminjaman = NULL;
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT status, id_peminjaman, id_user
      INTO v_status_pengajuan, v_id_peminjaman, v_id_user_pengajuan
    FROM pengajuan_pengembalian
    WHERE id_pengajuan = p_id_pengajuan
    FOR UPDATE;

    IF v_status_pengajuan IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan pengembalian tidak ditemukan';
    ELSEIF v_status_pengajuan <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan pengembalian sudah diproses';
    END IF;

    SELECT status, id_user, tgl_pinjam, tgl_kembali_rencana, jumlah
      INTO v_status_peminjaman, v_id_user_peminjaman, v_tgl_pinjam, v_rencana, v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = v_id_peminjaman
    FOR UPDATE;

    IF v_status_peminjaman IS NULL OR v_id_user_peminjaman <> v_id_user_pengajuan THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Data pinjaman tidak valid';
    ELSEIF v_status_peminjaman <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pinjaman tidak lagi berstatus disetujui';
    ELSEIF p_tgl_kembali IS NULL OR p_tgl_kembali < v_tgl_pinjam OR p_tgl_kembali > CURDATE() THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Tanggal kembali tidak valid';
    ELSEIF p_kondisi IS NULL OR p_kondisi NOT IN ('baik', 'rusak ringan', 'rusak berat') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Kondisi alat saat kembali tidak valid';
    END IF;

    SET v_hari = GREATEST(DATEDIFF(p_tgl_kembali, v_rencana), 0);
    SET v_denda = fn_hitung_denda(v_rencana, p_tgl_kembali, v_jumlah);

    INSERT INTO pengembalian (
        id_peminjaman, id_petugas, tgl_kembali,
        kondisi_kembali, hari_terlambat, denda, catatan
    ) VALUES (
        v_id_peminjaman, p_id_petugas, p_tgl_kembali,
        p_kondisi, v_hari, v_denda, NULLIF(TRIM(p_catatan), '')
    );

    UPDATE pengajuan_pengembalian
    SET status = 'disetujui',
        id_petugas = p_id_petugas,
        catatan_petugas = NULLIF(TRIM(p_catatan), '')
    WHERE id_pengajuan = p_id_pengajuan;

    COMMIT;
    SELECT v_hari AS hari_terlambat, v_denda AS denda,
           'PENGEMBALIAN BERHASIL' AS hasil;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_pengembalian` (
    IN `p_id_pengajuan` INT,
    IN `p_id_petugas` INT,
    IN `p_catatan` VARCHAR(255)
)
BEGIN
    UPDATE pengajuan_pengembalian
    SET status = 'ditolak',
        id_petugas = p_id_petugas,
        catatan_petugas = p_catatan
    WHERE id_pengajuan = p_id_pengajuan
      AND status = 'menunggu';

    IF ROW_COUNT() = 1 THEN
        SELECT 'PENGAJUAN DITOLAK' AS hasil;
    ELSE
        SELECT 'GAGAL: pengajuan tidak ditemukan atau sudah diproses' AS hasil;
    END IF;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT)   BEGIN
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_id_user INT DEFAULT NULL;
    DECLARE v_user_terkunci INT DEFAULT NULL;
    DECLARE v_jumlah_disetujui INT DEFAULT 0;
    DECLARE v_jumlah_pengajuan INT DEFAULT 0;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status = NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT status, id_user, jumlah
      INTO v_status, v_id_user, v_jumlah_pengajuan
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status IS NULL THEN
        ROLLBACK;
        SELECT 'GAGAL: data peminjaman tidak ditemukan' AS hasil;
    ELSEIF v_status <> 'menunggu' THEN
        ROLLBACK;
        SELECT 'GAGAL: status peminjaman bukan menunggu' AS hasil;
    ELSE
        -- Serialisasi persetujuan agar beberapa petugas tidak melewati batas aktif peminjam.
        SELECT id_user INTO v_user_terkunci
        FROM users
        WHERE id_user = v_id_user
        FOR UPDATE;

        SELECT COALESCE(SUM(jumlah), 0) INTO v_jumlah_disetujui
        FROM peminjaman
        WHERE id_user = v_id_user
          AND status = 'disetujui';

        IF v_user_terkunci IS NULL THEN
            ROLLBACK;
            SELECT 'GAGAL: data peminjam tidak ditemukan' AS hasil;
        ELSEIF v_jumlah_disetujui + v_jumlah_pengajuan > 3 THEN
            ROLLBACK;
            SELECT 'GAGAL: persetujuan ini akan melebihi maksimal 3 unit aktif; tolak pengajuan ini atau minta peminjam mengurangi jumlah' AS hasil;
        ELSE
            UPDATE peminjaman
            SET status = 'disetujui', id_petugas = p_id_petugas
            WHERE id_peminjaman = p_id_peminjaman;

            COMMIT;
            SELECT 'BERHASIL: peminjaman disetujui, stok yang dicadangkan dipertahankan' AS hasil;
        END IF;
    END IF;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_catatan` VARCHAR(255))   BEGIN
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_id_alat INT DEFAULT NULL;
    DECLARE v_jumlah INT DEFAULT 0;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status = NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT status, id_alat, jumlah
      INTO v_status, v_id_alat, v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status = 'menunggu' THEN
        UPDATE alat
        SET stok = stok + v_jumlah
        WHERE id_alat = v_id_alat;

        UPDATE peminjaman
        SET status = 'ditolak',
            id_petugas = p_id_petugas,
            catatan = p_catatan
        WHERE id_peminjaman = p_id_peminjaman;

        COMMIT;
        SELECT 'BERHASIL: pengajuan ditolak dan stok dikembalikan' AS hasil;
    ELSE
        ROLLBACK;
        SELECT 'GAGAL: data tidak ditemukan atau status bukan menunggu' AS hasil;
    END IF;
END$$

--
-- Fungsi
--
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda` (`p_rencana` DATE, `p_kembali` DATE, `p_jumlah` INT) RETURNS DECIMAL(10,2) DETERMINISTIC NO SQL BEGIN
    DECLARE v_hari INT DEFAULT 0;
    SET v_hari = DATEDIFF(p_kembali, p_rencana);
    IF v_hari > 0 THEN
        RETURN v_hari * p_jumlah * 2000.00;
    END IF;
    RETURN 0.00;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif` (`p_id_user` INT) RETURNS INT(11) READS SQL DATA BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM peminjaman
    WHERE id_user = p_id_user
      AND status = 'disetujui';
    RETURN v_total;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `alat`
--

CREATE TABLE `alat` (
  `id_alat` int(11) NOT NULL,
  `id_kategori` int(11) NOT NULL,
  `kode_alat` varchar(20) NOT NULL,
  `barcode` varchar(30) DEFAULT NULL,
  `nama_alat` varchar(100) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `keterangan` varchar(255) DEFAULT NULL
) ;

--
-- Dumping data untuk tabel `alat`
--

INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `barcode`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES
(1, 1, 'ALT-001', 'ALT-001', 'Laptop Praktik', 10, 'baik', NULL),
(2, 1, 'ALT-002', 'ALT-002', 'Mouse USB', 15, 'baik', NULL),
(3, 2, 'ALT-003', 'ALT-003', 'Router MikroTik', 5, 'baik', NULL),
(4, 2, 'ALT-004', 'ALT-004', 'Switch 8 Port', 6, 'baik', NULL),
(5, 2, 'ALT-005', 'ALT-005', 'Crimping Tool', 8, 'baik', NULL),
(6, 3, 'ALT-006', 'ALT-006', 'Multimeter Digital', 6, 'baik', NULL),
(7, 3, 'ALT-007', 'ALT-007', 'Solder Set', 5, 'rusak ringan', NULL),
(8, 4, 'ALT-008', 'ALT-008', 'Proyektor', 3, 'baik', NULL),
(9, 1, 'ALT-009', 'ALT-009', 'Keyboard USB', 12, 'baik', NULL);

--
-- Trigger `alat`
--
DELIMITER $$
CREATE TRIGGER `trg_alat_bi_barcode` BEFORE INSERT ON `alat` FOR EACH ROW BEGIN
    IF NEW.barcode IS NULL OR NEW.barcode = '' THEN
        SET NEW.barcode = NEW.kode_alat;
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_alat_bu_cek_stok` BEFORE UPDATE ON `alat` FOR EACH ROW BEGIN
    IF NEW.stok < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Stok alat tidak boleh negatif';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `kategori`
--

CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL,
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `kategori`
--

INSERT INTO `kategori` (`id_kategori`, `nama_kategori`, `deskripsi`) VALUES
(1, 'Komputer', 'Peralatan komputer dan periferal'),
(2, 'Jaringan', 'Peralatan jaringan komputer'),
(3, 'Elektronika', 'Peralatan praktik elektronika'),
(4, 'Presentasi', 'Peralatan presentasi dan tampilan');

-- --------------------------------------------------------

--
-- Struktur dari tabel `log_aktivitas`
--

CREATE TABLE `log_aktivitas` (
  `id_log` int(11) NOT NULL,
  `id_user` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `log_aktivitas`
--

INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES
(1, 4, 'PENGAJUAN PEMINJAMAN', 'Pengajuan ID 1 dengan jumlah 2 unit alat ID 3', '2026-11-30 04:02:34'),
(2, 2, 'STATUS DISETUJUI', 'Peminjaman ID 1 berubah dari menunggu menjadi disetujui', '2026-11-30 04:03:02'),
(3, 2, 'STATUS DIKEMBALIKAN', 'Peminjaman ID 1 berubah dari disetujui menjadi dikembalikan', '2026-11-30 04:03:40'),
(4, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan ID 2 dengan jumlah 5 unit alat ID 8', '2026-11-30 04:07:52'),
(5, 2, 'STATUS DITOLAK', 'Peminjaman ID 2 berubah dari menunggu menjadi ditolak', '2026-11-30 04:08:17'),
(6, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan ID 3 dengan jumlah 1 unit alat ID 1', '2026-11-30 04:19:59'),
(7, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan ID 4 dengan jumlah 1 unit alat ID 2', '2026-11-30 04:19:59'),
(8, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan ID 5 dengan jumlah 1 unit alat ID 4', '2026-11-30 04:19:59'),
(9, 4, 'PENGAJUAN PEMINJAMAN', 'Pengajuan ID 6 dengan jumlah 1 unit alat ID 6', '2026-11-30 04:47:23');

-- --------------------------------------------------------

--
-- Struktur dari tabel `peminjaman`
--

CREATE TABLE `peminjaman` (
  `id_peminjaman` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_alat` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  `catatan` varchar(255) DEFAULT NULL
) ;

--
-- Dumping data untuk tabel `peminjaman`
--

INSERT INTO `peminjaman` (`id_peminjaman`, `id_user`, `id_alat`, `id_petugas`, `jumlah`, `tgl_pengajuan`, `tgl_pinjam`, `tgl_kembali_rencana`, `status`, `catatan`) VALUES
(1, 4, 3, 2, 2, '2026-11-30 11:02:34', '2026-11-30', '2026-12-02', 'dikembalikan', NULL),
(2, 3, 8, 2, 5, '2026-11-30 11:07:52', '2026-11-30', '2026-12-02', 'ditolak', 'Stok tidak mencukupi'),
(3, 3, 1, NULL, 1, '2026-11-30 11:19:59', '2026-11-30', '2026-12-03', 'menunggu', NULL),
(4, 3, 2, NULL, 1, '2026-11-30 11:19:59', '2026-11-30', '2026-12-03', 'menunggu', NULL),
(5, 3, 4, NULL, 1, '2026-11-30 11:19:59', '2026-11-30', '2026-12-03', 'menunggu', NULL),
(6, 4, 6, 2, 1, '2026-11-30 11:47:23', '2026-11-20', '2026-11-25', 'disetujui', NULL);

UPDATE alat a
JOIN (
    SELECT id_alat, SUM(jumlah) AS jumlah_dicadangkan
    FROM peminjaman
    WHERE status = 'menunggu'
    GROUP BY id_alat
) AS pengajuan ON pengajuan.id_alat = a.id_alat
SET a.stok = a.stok - pengajuan.jumlah_dicadangkan;

--
-- Trigger `peminjaman`
--
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_ai_log` AFTER INSERT ON `peminjaman` FOR EACH ROW BEGIN
    INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
    VALUES (
        NEW.id_user,
        'PENGAJUAN PEMINJAMAN',
        CONCAT('Pengajuan ID ', NEW.id_peminjaman, ' dengan jumlah ', NEW.jumlah, ' unit alat ID ', NEW.id_alat)
    );
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_au_log` AFTER UPDATE ON `peminjaman` FOR EACH ROW BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
        VALUES (
            COALESCE(NEW.id_petugas, NEW.id_user),
            CONCAT('STATUS ', UPPER(NEW.status)),
            CONCAT('Peminjaman ID ', NEW.id_peminjaman, ' berubah dari ', OLD.status, ' menjadi ', NEW.status)
        );
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengembalian`
--

CREATE TABLE `pengembalian` (
  `id_pengembalian` int(11) NOT NULL,
  `id_peminjaman` int(11) NOT NULL,
  `id_petugas` int(11) NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `hari_terlambat` int(11) NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(255) DEFAULT NULL
) ;

--
-- Struktur dari tabel `pengajuan_pengembalian`
--

CREATE TABLE `pengajuan_pengembalian` (
  `id_pengajuan` int(11) NOT NULL,
  `id_peminjaman` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `catatan_peminjam` varchar(255) DEFAULT NULL,
  `status` enum('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  `id_petugas` int(11) DEFAULT NULL,
  `catatan_petugas` varchar(255) DEFAULT NULL
) ;

--
-- Dumping data untuk tabel `pengembalian`
--

INSERT INTO `pengembalian` (`id_pengembalian`, `id_peminjaman`, `id_petugas`, `tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`, `catatan`) VALUES
(1, 1, 2, '2026-12-06', 'baik', 4, 16000.00, NULL);

--
-- Trigger `pengembalian`
--
DELIMITER $$
CREATE TRIGGER `trg_pengembalian_ai` AFTER INSERT ON `pengembalian` FOR EACH ROW BEGIN
    DECLARE v_id_alat INT;
    DECLARE v_jumlah INT;

    SELECT id_alat, jumlah
      INTO v_id_alat, v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = NEW.id_peminjaman;

    UPDATE alat
    SET stok = stok + v_jumlah
    WHERE id_alat = v_id_alat;

    UPDATE peminjaman
    SET status = 'dikembalikan'
    WHERE id_peminjaman = NEW.id_peminjaman;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL COMMENT 'Menyimpan password hash, bukan teks biasa',
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(15) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id_user`, `nama_lengkap`, `username`, `password`, `role`, `no_telp`, `status`, `created_at`) VALUES
(1, 'Administrator', 'admin', '240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9', 'admin', '081200000001', 'aktif', '2026-11-30 03:49:45'),
(2, 'Budi Petugas', 'petugas1', '2dad904f71aa0dcf6ea1addaa084a5865ffe448e4d3f900668e1cc7e7b6153d7', 'petugas', '081200000002', 'aktif', '2026-11-30 03:49:45'),
(3, 'Siti Aminah', 'siswa1', 'ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9', 'peminjam', '081200000003', 'aktif', '2026-11-30 03:49:45'),
(4, 'Andi Pratama', 'siswa2', 'ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9', 'peminjam', '081200000004', 'aktif', '2026-11-30 03:49:45');

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_inventaris_alat`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_inventaris_alat` (
`id_alat` int(11)
,`kode_alat` varchar(20)
,`barcode` varchar(30)
,`nama_alat` varchar(100)
,`nama_kategori` varchar(50)
,`kondisi` enum('baik','rusak ringan','rusak berat')
,`stok_tersedia` int(11)
,`menunggu_persetujuan` decimal(32,0)
,`sedang_dipinjam` decimal(32,0)
,`total_aset` decimal(33,0)
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_laporan_peminjaman`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_laporan_peminjaman` (
`id_peminjaman` int(11)
,`peminjam` varchar(100)
,`nama_alat` varchar(100)
,`nama_kategori` varchar(50)
,`jumlah` int(11)
,`tgl_pinjam` date
,`tgl_kembali_rencana` date
,`tgl_kembali` date
,`denda` decimal(10,2)
,`status` enum('menunggu','disetujui','ditolak','dikembalikan')
);

-- --------------------------------------------------------

--
-- Struktur untuk view `v_inventaris_alat`
--
DROP TABLE IF EXISTS `v_inventaris_alat`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_inventaris_alat` AS
SELECT a.id_alat, a.kode_alat, a.barcode, a.nama_alat, k.nama_kategori,
       a.kondisi, a.stok AS stok_tersedia,
       COALESCE(pengajuan.menunggu_persetujuan, 0) AS menunggu_persetujuan,
       COALESCE(pinjam.sedang_dipinjam, 0) AS sedang_dipinjam,
       a.stok + COALESCE(pengajuan.menunggu_persetujuan, 0) + COALESCE(pinjam.sedang_dipinjam, 0) AS total_aset
FROM alat a
JOIN kategori k ON k.id_kategori = a.id_kategori
LEFT JOIN (
    SELECT id_alat, SUM(jumlah) AS menunggu_persetujuan
    FROM peminjaman
    WHERE status = 'menunggu'
    GROUP BY id_alat
) AS pengajuan ON pengajuan.id_alat = a.id_alat
LEFT JOIN (
    SELECT id_alat, SUM(jumlah) AS sedang_dipinjam
    FROM peminjaman
    WHERE status = 'disetujui'
    GROUP BY id_alat
) AS pinjam ON pinjam.id_alat = a.id_alat;

-- --------------------------------------------------------

--
-- Struktur untuk view `v_laporan_peminjaman`
--
DROP TABLE IF EXISTS `v_laporan_peminjaman`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_laporan_peminjaman`  AS SELECT `p`.`id_peminjaman` AS `id_peminjaman`, `u`.`nama_lengkap` AS `peminjam`, `a`.`nama_alat` AS `nama_alat`, `k`.`nama_kategori` AS `nama_kategori`, `p`.`jumlah` AS `jumlah`, `p`.`tgl_pinjam` AS `tgl_pinjam`, `p`.`tgl_kembali_rencana` AS `tgl_kembali_rencana`, `pg`.`tgl_kembali` AS `tgl_kembali`, coalesce(`pg`.`denda`,0.00) AS `denda`, `p`.`status` AS `status` FROM ((((`peminjaman` `p` join `users` `u` on(`u`.`id_user` = `p`.`id_user`)) join `alat` `a` on(`a`.`id_alat` = `p`.`id_alat`)) join `kategori` `k` on(`k`.`id_kategori` = `a`.`id_kategori`)) left join `pengembalian` `pg` on(`pg`.`id_peminjaman` = `p`.`id_peminjaman`)) ;

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `alat`
--
ALTER TABLE `alat`
  ADD PRIMARY KEY (`id_alat`),
  ADD UNIQUE KEY `uq_alat_kode` (`kode_alat`),
  ADD UNIQUE KEY `uq_alat_barcode` (`barcode`),
  ADD KEY `idx_alat_nama_alat` (`nama_alat`),
  ADD KEY `fk_alat_kategori` (`id_kategori`);

--
-- Indeks untuk tabel `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id_kategori`),
  ADD UNIQUE KEY `uq_kategori_nama` (`nama_kategori`);

--
-- Indeks untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD PRIMARY KEY (`id_log`),
  ADD KEY `idx_log_aktivitas_waktu` (`waktu`),
  ADD KEY `fk_log_user` (`id_user`);

--
-- Indeks untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD PRIMARY KEY (`id_peminjaman`),
  ADD KEY `idx_peminjaman_status` (`status`),
  ADD KEY `fk_peminjaman_user` (`id_user`),
  ADD KEY `fk_peminjaman_alat` (`id_alat`),
  ADD KEY `fk_peminjaman_petugas` (`id_petugas`);

--
-- Indeks untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`id_pengembalian`),
  ADD UNIQUE KEY `uq_pengembalian_peminjaman` (`id_peminjaman`),
  ADD KEY `fk_pengembalian_petugas` (`id_petugas`);

--
-- Indeks untuk tabel `pengajuan_pengembalian`
--
ALTER TABLE `pengajuan_pengembalian`
  ADD PRIMARY KEY (`id_pengajuan`),
  ADD KEY `idx_pengajuan_pengembalian_status` (`status`, `tgl_pengajuan`),
  ADD KEY `fk_pengajuan_pengembalian_peminjaman` (`id_peminjaman`),
  ADD KEY `fk_pengajuan_pengembalian_user` (`id_user`),
  ADD KEY `fk_pengajuan_pengembalian_petugas` (`id_petugas`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `uq_users_username` (`username`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `alat`
--
ALTER TABLE `alat`
  MODIFY `id_alat` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id_kategori` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  MODIFY `id_log` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  MODIFY `id_peminjaman` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  MODIFY `id_pengembalian` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pengajuan_pengembalian`
--
ALTER TABLE `pengajuan_pengembalian`
  MODIFY `id_pengajuan` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `alat`
--
ALTER TABLE `alat`
  ADD CONSTRAINT `fk_alat_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD CONSTRAINT `fk_peminjaman_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_peminjaman_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_peminjaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD CONSTRAINT `fk_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pengajuan_pengembalian`
--
ALTER TABLE `pengajuan_pengembalian`
  ADD CONSTRAINT `fk_pengajuan_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengajuan_pengembalian_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengajuan_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
