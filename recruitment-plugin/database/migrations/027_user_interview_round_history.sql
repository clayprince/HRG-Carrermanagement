-- Run only after the Oracle owner approves this schema change.
-- Keeps completed User interview results when a candidate is transferred.
DECLARE
    object_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN (
        'HRS_LAMARAN',
        'HRS_HASIL_WAWANCARA_USER',
        'HRS_RIWAYAT_PENUGASAN_USER',
        'HRS_INTERVIEW_BOOKING'
    );
    IF object_count <> 4 THEN
        RAISE_APPLICATION_ERROR(-20111, 'Apply migrations 019, 024, and the User interview schema before migration 027.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_USER'
      AND COLUMN_NAME IN ('HASIL_USER', 'LAMARAN_ID', 'NAMA_DEPARTEMEN');
    IF object_count <> 3 THEN
        RAISE_APPLICATION_ERROR(-20113, 'HRS_HASIL_WAWANCARA_USER is missing columns required to archive interview results.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_RIWAYAT_WAWANCARA_USER';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_RIWAYAT_WAWANCARA_USER AS
            SELECT w.*,
                   CAST(NULL AS TIMESTAMP(6)) AS DIPINDAHKAN_PADA,
                   CAST(NULL AS VARCHAR2(100 CHAR)) AS DIPINDAHKAN_OLEH,
                   CAST(NULL AS VARCHAR2(1000 CHAR)) AS ALASAN_PEMINDAHAN
            FROM HRS_HASIL_WAWANCARA_USER w
            WHERE 1 = 0';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_RIWAYAT_WAWANCARA_USER'
      AND COLUMN_NAME IN (
          'HASIL_USER',
          'LAMARAN_ID',
          'NAMA_DEPARTEMEN',
          'DIPINDAHKAN_PADA',
          'DIPINDAHKAN_OLEH',
          'ALASAN_PEMINDAHAN'
      );
    IF object_count <> 6 THEN
        RAISE_APPLICATION_ERROR(-20112, 'HRS_RIWAYAT_WAWANCARA_USER exists with an incompatible schema.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'UX_HR_RWU_RESULT';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE UNIQUE INDEX UX_HR_RWU_RESULT ON HRS_RIWAYAT_WAWANCARA_USER (HASIL_USER)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HR_RWU_LAMARAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE INDEX IX_HR_RWU_LAMARAN ON HRS_RIWAYAT_WAWANCARA_USER (LAMARAN_ID, HASIL_USER)';
    END IF;
END;
/
