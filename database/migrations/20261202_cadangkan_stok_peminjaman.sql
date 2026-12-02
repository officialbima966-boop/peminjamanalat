DROP PROCEDURE IF EXISTS `sp_migrasi_cadangkan_stok_peminjaman`;

DELIMITER $$

CREATE PROCEDURE `sp_migrasi_cadangkan_stok_peminjaman`()
BEGIN
    DECLARE v_kekurangan INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT COUNT(*) INTO v_kekurangan
    FROM (
        SELECT a.id_alat
        FROM alat a
        JOIN (
            SELECT id_alat, SUM(jumlah) AS jumlah_dicadangkan
            FROM peminjaman
            WHERE status = 'menunggu'
            GROUP BY id_alat
        ) AS pengajuan ON pengajuan.id_alat = a.id_alat
        WHERE a.stok < pengajuan.jumlah_dicadangkan
    ) AS stok_kurang;

    IF v_kekurangan > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi batal: stok tidak cukup untuk mencadangkan semua pengajuan yang sedang menunggu';
    END IF;

    UPDATE alat a
    JOIN (
        SELECT id_alat, SUM(jumlah) AS jumlah_dicadangkan
        FROM peminjaman
        WHERE status = 'menunggu'
        GROUP BY id_alat
    ) AS pengajuan ON pengajuan.id_alat = a.id_alat
    SET a.stok = a.stok - pengajuan.jumlah_dicadangkan;

    COMMIT;
END$$

DELIMITER ;

CALL `sp_migrasi_cadangkan_stok_peminjaman`();
DROP PROCEDURE `sp_migrasi_cadangkan_stok_peminjaman`;

DROP FUNCTION IF EXISTS `fn_pinjam_aktif`;
DROP PROCEDURE IF EXISTS `sp_ajukan_peminjaman`;
DROP PROCEDURE IF EXISTS `sp_setujui_peminjaman`;
DROP PROCEDURE IF EXISTS `sp_tolak_peminjaman`;

DELIMITER $$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman` (
    IN `p_id_user` INT,
    IN `p_id_alat` INT,
    IN `p_jumlah` INT,
    IN `p_tgl_pinjam` DATE,
    IN `p_tgl_kembali` DATE
)
BEGIN
    DECLARE v_user INT DEFAULT NULL;
    DECLARE v_stok INT DEFAULT NULL;
    DECLARE v_kondisi VARCHAR(20) DEFAULT NULL;
    DECLARE v_aktif INT DEFAULT 0;
    DECLARE v_id_baru INT DEFAULT 0;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_user = NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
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

    IF p_tgl_pinjam IS NULL OR p_tgl_kembali IS NULL OR p_tgl_kembali < p_tgl_pinjam THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: tanggal peminjaman tidak valid';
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

    SELECT COUNT(*) INTO v_aktif
    FROM peminjaman
    WHERE id_user = p_id_user
      AND status = 'disetujui';

    IF v_aktif >= 3 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: maksimal 3 pinjaman yang sudah disetujui per peminjam';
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

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman` (
    IN `p_id_peminjaman` INT,
    IN `p_id_petugas` INT
)
BEGIN
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_id_user INT DEFAULT NULL;
    DECLARE v_user_terkunci INT DEFAULT NULL;
    DECLARE v_aktif INT DEFAULT 0;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status = NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT status, id_user
      INTO v_status, v_id_user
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
        SELECT id_user INTO v_user_terkunci
        FROM users
        WHERE id_user = v_id_user
        FOR UPDATE;

        SELECT COUNT(*) INTO v_aktif
        FROM peminjaman
        WHERE id_user = v_id_user
          AND status = 'disetujui';

        IF v_user_terkunci IS NULL THEN
            ROLLBACK;
            SELECT 'GAGAL: data peminjam tidak ditemukan' AS hasil;
        ELSEIF v_aktif >= 3 THEN
            ROLLBACK;
            SELECT 'GAGAL: peminjam sudah mencapai maksimal 3 pinjaman aktif' AS hasil;
        ELSE
            UPDATE peminjaman
            SET status = 'disetujui', id_petugas = p_id_petugas
            WHERE id_peminjaman = p_id_peminjaman;

            COMMIT;
            SELECT 'BERHASIL: peminjaman disetujui, stok yang dicadangkan dipertahankan' AS hasil;
        END IF;
    END IF;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman` (
    IN `p_id_peminjaman` INT,
    IN `p_id_petugas` INT,
    IN `p_catatan` VARCHAR(255)
)
BEGIN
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

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif` (
    `p_id_user` INT
)
RETURNS INT(11)
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM peminjaman
    WHERE id_user = p_id_user
      AND status = 'disetujui';
    RETURN v_total;
END$$

DELIMITER ;

CREATE OR REPLACE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_inventaris_alat` AS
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
