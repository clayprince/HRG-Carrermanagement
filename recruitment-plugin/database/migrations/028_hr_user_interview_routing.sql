-- Run only after the Oracle owner reviews and approves the target schema.
-- Adds an explicit HR interviewer route and records the User interview actor.
DECLARE
    object_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN ('HRS_DEPARTEMEN', 'HRS_ROLE_AKSES', 'HRS_HASIL_WAWANCARA_HR', 'HRS_HASIL_WAWANCARA_USER');
    IF object_count <> 4 THEN
        RAISE_APPLICATION_ERROR(-20131, 'Apply portal-account and interview-result migrations before migration 028.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'TARGET_DEPARTMENT_ID';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (TARGET_DEPARTMENT_ID NUMBER(19,0))';
        EXECUTE IMMEDIATE '
            UPDATE HRS_HASIL_WAWANCARA_HR h
            SET TARGET_DEPARTMENT_ID = (
                SELECT NVL(
                    (SELECT d.departemen_id
                     FROM HRS_DEPARTEMEN d
                     WHERE UPPER(TRIM(d.nama_departemen)) = UPPER(TRIM(h.nama_departemen_tujuan))
                       AND ROWNUM = 1),
                    (SELECT a.departemen_id
                     FROM HRS_ROLE_AKSES a
                     WHERE a.role_akses_id = h.role_akses_id
                       AND a.peran = ''KEPALA_DEPARTEMEN'')
                )
                FROM DUAL
            )
            WHERE h.target_department_id IS NULL
              AND h.status_hasil = ''LOLOS''';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'USER_INTERVIEW_MODE';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (USER_INTERVIEW_MODE VARCHAR2(20 CHAR) DEFAULT ''DEPARTMENT'' NOT NULL)';
    END IF;
    EXECUTE IMMEDIATE 'UPDATE HRS_HASIL_WAWANCARA_HR SET USER_INTERVIEW_MODE = ''DEPARTMENT'' WHERE USER_INTERVIEW_MODE IS NULL';

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND CONSTRAINT_NAME = 'FK_HR_USER_INTERVIEW_DEPT';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_HASIL_WAWANCARA_HR
            ADD CONSTRAINT FK_HR_USER_INTERVIEW_DEPT
                FOREIGN KEY (TARGET_DEPARTMENT_ID)
                REFERENCES HRS_DEPARTEMEN (DEPARTEMEN_ID)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_USER'
      AND COLUMN_NAME = 'PEWAWANCARA_ROLE_AKSES_ID';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_USER ADD (PEWAWANCARA_ROLE_AKSES_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND CONSTRAINT_NAME = 'CK_HR_USER_INTERVIEW_MODE';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_HASIL_WAWANCARA_HR
            ADD CONSTRAINT CK_HR_USER_INTERVIEW_MODE
                CHECK (USER_INTERVIEW_MODE IN (''DEPARTMENT'', ''HR''))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_USER'
      AND CONSTRAINT_NAME = 'FK_HR_USER_INTERVIEW_ACTOR';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_HASIL_WAWANCARA_USER
            ADD CONSTRAINT FK_HR_USER_INTERVIEW_ACTOR
                FOREIGN KEY (PEWAWANCARA_ROLE_AKSES_ID)
                REFERENCES HRS_ROLE_AKSES (ROLE_AKSES_ID)';
    END IF;
END;
/
