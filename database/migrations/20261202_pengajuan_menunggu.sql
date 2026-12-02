DROP FUNCTION IF EXISTS `fn_pinjam_aktif`;
DROP PROCEDURE IF EXISTS `sp_ajukan_peminjaman`;
DROP PROCEDURE IF EXISTS `sp_setujui_peminjaman`;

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

    IF p_tgl_kembali < p_tgl_pinjam THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: tanggal kembali harus sama atau setelah tanggal pinjam';
    END IF;

    SELECT COUNT(*) INTO v_aktif
    FROM peminjaman
    WHERE id_user = p_id_user
      AND status = 'disetujui';

    IF v_aktif >= 3 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan gagal: maksimal 3 pinjaman yang sudah disetujui per peminjam';
    END IF;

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
    DECLARE v_id_alat INT DEFAULT NULL;
    DECLARE v_id_user INT DEFAULT NULL;
    DECLARE v_user_terkunci INT DEFAULT NULL;
    DECLARE v_jumlah INT DEFAULT 0;
    DECLARE v_stok INT DEFAULT NULL;
    DECLARE v_aktif INT DEFAULT 0;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status = NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT status, id_alat, jumlah, id_user
      INTO v_status, v_id_alat, v_jumlah, v_id_user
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
            SELECT stok INTO v_stok
            FROM alat
            WHERE id_alat = v_id_alat
            FOR UPDATE;

            IF v_stok IS NULL OR v_stok < v_jumlah THEN
                ROLLBACK;
                SELECT 'GAGAL: stok alat tidak mencukupi' AS hasil;
            ELSE
                UPDATE alat
                SET stok = stok - v_jumlah
                WHERE id_alat = v_id_alat;

                UPDATE peminjaman
                SET status = 'disetujui', id_petugas = p_id_petugas
                WHERE id_peminjaman = p_id_peminjaman;

                COMMIT;
                SELECT 'BERHASIL: peminjaman disetujui dan stok dikurangi' AS hasil;
            END IF;
        END IF;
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
