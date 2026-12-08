-- Run only after the Oracle owner reviews and approves the target schema.
-- Requires HRS_LAMARAN, HRS_ROLE_AKSES, HRS_DEPARTEMEN, and migration 017.
DECLARE
    object_count NUMBER;
    next_sequence_value NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN ('HRS_LAMARAN', 'HRS_ROLE_AKSES', 'HRS_DEPARTEMEN', 'HRS_HASIL_WAWANCARA_HR');
    IF object_count <> 4 THEN
        RAISE_APPLICATION_ERROR(-20101, 'Required recruitment tables are missing from the current schema. Apply migrations 007 and 017 first.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_RIWAYAT_PENUGASAN_USER';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_RIWAYAT_PENUGASAN_USER (
                RIWAYAT_ID NUMBER(19,0) NOT NULL,
                LAMARAN_ID NUMBER(19,0) NOT NULL,
                OLD_ROLE_AKSES_ID NUMBER(19,0),
                OLD_ACCOUNT_NAME VARCHAR2(100 CHAR),
                OLD_DEPARTMENT_ID NUMBER(19,0),
                OLD_DEPARTMENT_NAME VARCHAR2(100 CHAR),
                NEW_ROLE_AKSES_ID NUMBER(19,0) NOT NULL,
                NEW_ACCOUNT_NAME VARCHAR2(100 CHAR) NOT NULL,
                NEW_DEPARTMENT_ID NUMBER(19,0) NOT NULL,
                NEW_DEPARTMENT_NAME VARCHAR2(100 CHAR) NOT NULL,
                ALASAN VARCHAR2(1000 CHAR) NOT NULL,
                DIUBAH_OLEH VARCHAR2(100 CHAR) NOT NULL,
                DIBUAT_PADA TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT PK_HR_USER_ASSIGN PRIMARY KEY (RIWAYAT_ID),
                CONSTRAINT FK_HRUA_LAMARAN FOREIGN KEY (LAMARAN_ID)
                    REFERENCES HRS_LAMARAN (LAMARAN_ID)
            )';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_SEQUENCES
    WHERE SEQUENCE_NAME = 'SEQ_HR_USER_ASSIGN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE
            'SELECT NVL(MAX(RIWAYAT_ID), 0) + 1 FROM HRS_RIWAYAT_PENUGASAN_USER'
            INTO next_sequence_value;
        EXECUTE IMMEDIATE
            'CREATE SEQUENCE SEQ_HR_USER_ASSIGN START WITH '
            || TO_CHAR(next_sequence_value, 'FM9999999999999999999')
            || ' INCREMENT BY 1 NOCYCLE';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HRUA_APP';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE INDEX IX_HRUA_APP
            ON HRS_RIWAYAT_PENUGASAN_USER (LAMARAN_ID, DIBUAT_PADA, RIWAYAT_ID)';
    END IF;
END;
/
