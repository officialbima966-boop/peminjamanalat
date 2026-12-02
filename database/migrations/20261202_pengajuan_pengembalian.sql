CREATE TABLE IF NOT EXISTS `pengajuan_pengembalian` (
  `id_pengajuan` int(11) NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `catatan_peminjam` varchar(255) DEFAULT NULL,
  `status` enum('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  `id_petugas` int(11) DEFAULT NULL,
  `catatan_petugas` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_pengajuan`),
  KEY `idx_pengajuan_pengembalian_status` (`status`, `tgl_pengajuan`),
  KEY `fk_pengajuan_pengembalian_peminjaman` (`id_peminjaman`),
  KEY `fk_pengajuan_pengembalian_user` (`id_user`),
  KEY `fk_pengajuan_pengembalian_petugas` (`id_petugas`),
  CONSTRAINT `fk_pengajuan_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE,
  CONSTRAINT `fk_pengajuan_pengembalian_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  CONSTRAINT `fk_pengajuan_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP PROCEDURE IF EXISTS `sp_ajukan_pengembalian`;
DROP PROCEDURE IF EXISTS `sp_setujui_pengembalian`;
DROP PROCEDURE IF EXISTS `sp_tolak_pengembalian`;

DELIMITER $$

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

DELIMITER ;
