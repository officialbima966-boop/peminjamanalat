DROP PROCEDURE IF EXISTS `sp_setujui_peminjaman`;

DELIMITER $$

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
