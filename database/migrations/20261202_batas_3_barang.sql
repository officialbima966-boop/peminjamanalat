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

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman` (
    IN `p_id_peminjaman` INT,
    IN `p_id_petugas` INT
)
BEGIN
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

DELIMITER ;
