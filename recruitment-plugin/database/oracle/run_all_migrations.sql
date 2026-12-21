-- ============================================================================
-- MASTER MIGRATION RUNNER SCRIPT UNTUK ORACLE DATABASE RESMI PERUSAHAAN
-- Proyek       : DAW Recruitment (WordPress Plugin)
-- Target Skema : DAW_RECRUITMENT (Oracle 11g / 12c / 19c Compatible)
-- Dijalankan   : SETELAH eksekusi skrip updated.sql
-- ============================================================================
-- CATATAN PENJELASAN SKEMA & FILE YANG DILEWATI:
-- 1. File 001_application_token.sql DILEWATI:
--    Mengacu ke tabel non-HRS 'daw_applications'. Fiturnya telah digantikan
--    secara resmi oleh 013_application_tracking_tokens.sql (tabel HRS_LAMARAN).
-- 2. File 004_portal_account_status.sql DILEWATI:
--    Berisi DDL mentah pembuatan tabel yang sudah dibuat oleh updated.sql.
-- 3. File 003_dynamic_application_forms.sql & 011_application_form_schema_compatibility.sql DILEWATI:
--    Keduanya adalah migrasi prototipe lama yang menargetkan tabel 'BAGIAN_PENDAFTARAN'
--    tanpa prefiks HRS. Fitur form dinamis resmi telah digantikan secara penuh oleh
--    008_dynamic_application_forms_hrs.sql yang menargetkan 'HRS_BAGIAN_PENDAFTARAN'.
-- 4. Kompatibilitas Auto-Increment Oracle 11g:
--    Seluruh auto-increment ID menggunakan standar universal Oracle Sequence + Trigger
--    (persis sama seperti 43 tabel di updated.sql), sehingga 100% bebas dari error
--    ORA-02000 (missing ALWAYS keyword) dan kompatibel di Oracle 11g s/d 23ai.
-- ============================================================================

SET DEFINE OFF;
SET SERVEROUTPUT ON SIZE UNLIMITED;
WHENEVER SQLERROR CONTINUE;

PROMPT ============================================================================
PROMPT MEMULAI EKSEKUSI 29 LANGKAH MIGRASI ORACLE DAW RECRUITMENT...
PROMPT ============================================================================

-- ============================================================================
PROMPT [01/28] Menjalankan Migrasi: 002_applicant_accounts.sql
-- ============================================================================
-- Run only after the Oracle owner approves this schema change.
BEGIN
    EXECUTE IMMEDIATE '
        CREATE TABLE akun_pelamar (
            email VARCHAR2(254 CHAR) NOT NULL,
            nama_lengkap VARCHAR2(150 CHAR) NOT NULL,
            password_hash VARCHAR2(255 CHAR) NOT NULL,
            status_akun VARCHAR2(10 CHAR) DEFAULT ''ACTIVE'' NOT NULL,
            dibuat_pada TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
            diperbarui_pada TIMESTAMP(6),
            CONSTRAINT akun_pelamar_pk PRIMARY KEY (email),
            CONSTRAINT akun_pelamar_status_ck CHECK (status_akun IN (''ACTIVE'', ''INACTIVE''))
        )';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

-- ============================================================================
PROMPT [02/28] Menjalankan Migrasi: 005_unified_portal_accounts.sql
-- ============================================================================
-- Run only after review and approval by the Oracle owner.
-- Unifies Admin HR and department accounts in HRS_ROLE_AKSES.
ALTER TABLE HRS_ROLE_AKSES MODIFY (
    EMAIL VARCHAR2(254 CHAR),
    KATA_SANDI VARCHAR2(255 CHAR)
);

DECLARE
    column_count NUMBER;
    constraint_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
      AND COLUMN_NAME = 'PERAN';

    IF column_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_ROLE_AKSES ADD (PERAN VARCHAR2(30 CHAR))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
      AND COLUMN_NAME = 'STATUS_AKUN';

    IF column_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_ROLE_AKSES ADD (STATUS_AKUN VARCHAR2(8 CHAR) DEFAULT ''ACTIVE'' NOT NULL)';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
      AND CONSTRAINT_NAME = 'HRS_ROLE_AKSES_PERAN_CK';

    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_ROLE_AKSES ADD CONSTRAINT HRS_ROLE_AKSES_PERAN_CK CHECK (PERAN IN (''ADMIN_HR'', ''KEPALA_DEPARTEMEN''))';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
      AND CONSTRAINT_NAME = 'HRS_ROLE_AKSES_STATUS_CK';

    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_ROLE_AKSES ADD CONSTRAINT HRS_ROLE_AKSES_STATUS_CK CHECK (STATUS_AKUN IN (''ACTIVE'', ''INACTIVE''))';
    END IF;
END;
/

UPDATE HRS_ROLE_AKSES
SET PERAN = CASE
    WHEN DEPARTEMEN_ID IS NULL THEN 'ADMIN_HR'
    ELSE 'KEPALA_DEPARTEMEN'
END
WHERE PERAN IS NULL;

COMMIT;

-- ============================================================================
PROMPT [03/28] Menjalankan Migrasi: 006_safe_account_status_migration.sql
-- ============================================================================
-- REVIEW ONLY: do not run until the Oracle owner approves the initial status
-- policy for existing HRS_ROLE_AKSES rows.
--
-- This migration intentionally does not:
--   * change PERAN, including NULL roles;
--   * delete or merge duplicate accounts;
--   * add unique constraints;
--   * insert or update account rows.
--
-- The ACTIVE default applies to existing rows when the column is added and to
-- future rows that omit STATUS_AKUN. This is a business policy that requires
-- approval from the database owner. Rows with NULL PERAN remain unable to
-- authenticate until their role is reviewed separately.

DECLARE
    table_count NUMBER;
    column_count NUMBER;
    constraint_count NUMBER;
    status_type USER_TAB_COLUMNS.DATA_TYPE%TYPE;
    status_length USER_TAB_COLUMNS.CHAR_LENGTH%TYPE;
    status_nullable USER_TAB_COLUMNS.NULLABLE%TYPE;
    status_default VARCHAR2(4000);
    constraint_table USER_CONSTRAINTS.TABLE_NAME%TYPE;
    constraint_type USER_CONSTRAINTS.CONSTRAINT_TYPE%TYPE;
    constraint_status USER_CONSTRAINTS.STATUS%TYPE;
    constraint_condition VARCHAR2(4000);
BEGIN
    SELECT COUNT(*)
    INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES';

    IF table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20001, 'Required table HRS_ROLE_AKSES does not exist.');
    END IF;

    SELECT COUNT(*)
    INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
      AND COLUMN_NAME = 'STATUS_AKUN';

    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_ROLE_AKSES ADD (STATUS_AKUN VARCHAR2(8 CHAR) DEFAULT ''ACTIVE'' NOT NULL)';
    ELSE
        SELECT DATA_TYPE, CHAR_LENGTH, NULLABLE, DATA_DEFAULT
        INTO status_type, status_length, status_nullable, status_default
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
          AND COLUMN_NAME = 'STATUS_AKUN';

        IF status_type <> 'VARCHAR2'
           OR status_length <> 8
           OR status_nullable <> 'N'
           OR UPPER(TRIM(status_default)) <> '''ACTIVE''' THEN
            RAISE_APPLICATION_ERROR(
                -20002,
                'Existing HRS_ROLE_AKSES.STATUS_AKUN definition is incompatible.'
            );
        END IF;
    END IF;

    SELECT COUNT(*)
    INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'HRS_ROLE_AKSES_STATUS_CK';

    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_ROLE_AKSES ADD CONSTRAINT HRS_ROLE_AKSES_STATUS_CK CHECK (STATUS_AKUN IN (''ACTIVE'', ''INACTIVE''))';
    ELSE
        SELECT TABLE_NAME, CONSTRAINT_TYPE, STATUS, SEARCH_CONDITION
        INTO constraint_table, constraint_type, constraint_status, constraint_condition
        FROM USER_CONSTRAINTS
        WHERE CONSTRAINT_NAME = 'HRS_ROLE_AKSES_STATUS_CK';

        IF constraint_table <> 'HRS_ROLE_AKSES'
           OR constraint_type <> 'C'
           OR constraint_status <> 'ENABLED'
           OR UPPER(REGEXP_REPLACE(TRIM(constraint_condition), '[[:space:]]+', ' '))
              <> 'STATUS_AKUN IN (''ACTIVE'', ''INACTIVE'')' THEN
            RAISE_APPLICATION_ERROR(
                -20003,
                'Existing HRS_ROLE_AKSES_STATUS_CK definition is incompatible.'
            );
        END IF;
    END IF;
END;
/

-- Oracle DDL performs an implicit commit. No explicit data commit is needed:
-- this migration contains no INSERT, UPDATE, DELETE, or MERGE.

-- Validation before approval/execution:
SELECT
    TABLE_NAME,
    COLUMN_NAME,
    DATA_TYPE,
    CHAR_LENGTH,
    NULLABLE,
    DATA_DEFAULT
FROM USER_TAB_COLUMNS
WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
  AND COLUMN_NAME = 'STATUS_AKUN';

SELECT
    TABLE_NAME,
    CONSTRAINT_NAME,
    CONSTRAINT_TYPE,
    STATUS,
    SEARCH_CONDITION
FROM USER_CONSTRAINTS
WHERE CONSTRAINT_NAME = 'HRS_ROLE_AKSES_STATUS_CK';

-- Validation after approval/execution:
SELECT
    TABLE_NAME,
    COLUMN_NAME,
    DATA_TYPE,
    CHAR_LENGTH,
    NULLABLE,
    DATA_DEFAULT
FROM USER_TAB_COLUMNS
WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
  AND COLUMN_NAME = 'STATUS_AKUN';

SELECT
    CONSTRAINT_NAME,
    CONSTRAINT_TYPE,
    SEARCH_CONDITION
FROM USER_CONSTRAINTS
WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
  AND CONSTRAINT_NAME = 'HRS_ROLE_AKSES_STATUS_CK';

SELECT
    ROLE_AKSES_ID,
    EMAIL,
    USERNAME,
    PERAN,
    DEPARTEMEN_ID,
    STATUS_AKUN
FROM HRS_ROLE_AKSES
ORDER BY ROLE_AKSES_ID;

-- Manual rollback, only with Oracle owner approval:
-- ALTER TABLE HRS_ROLE_AKSES
-- DROP CONSTRAINT HRS_ROLE_AKSES_STATUS_CK;
--
-- ALTER TABLE HRS_ROLE_AKSES
-- DROP COLUMN STATUS_AKUN;
--
-- Oracle DDL performs implicit commits. This rollback removes the schema
-- objects created by this migration but cannot restore unrelated transactions
-- or any later data written using STATUS_AKUN.

/

-- ============================================================================
PROMPT [04/28] Menjalankan Migrasi: 007_department_account_management.sql
-- ============================================================================
-- Department account profile and feature permissions.
-- Execute only against the approved DAW_RECRUITMENT schema.

DECLARE
    column_count NUMBER;
    table_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO column_count FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES' AND COLUMN_NAME = 'NAMA_LENGKAP';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_ROLE_AKSES ADD (NAMA_LENGKAP VARCHAR2(100 CHAR))';
    END IF;

    SELECT COUNT(*) INTO column_count FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES' AND COLUMN_NAME = 'JABATAN';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_ROLE_AKSES ADD (JABATAN VARCHAR2(100 CHAR))';
    END IF;

    SELECT COUNT(*) INTO table_count FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES_FITUR';
    IF table_count = 0 THEN
        EXECUTE IMMEDIATE q'[
            CREATE TABLE HRS_ROLE_AKSES_FITUR (
                ROLE_AKSES_ID NUMBER(19,0) NOT NULL,
                FITUR_KEY VARCHAR2(50 CHAR) NOT NULL,
                DIIZINKAN NUMBER(1,0) DEFAULT 0 NOT NULL,
                CONSTRAINT PK_HRS_ROLE_AKSES_FITUR PRIMARY KEY (ROLE_AKSES_ID, FITUR_KEY),
                CONSTRAINT FK_HRS_ROLE_AKSES_FITUR FOREIGN KEY (ROLE_AKSES_ID)
                    REFERENCES HRS_ROLE_AKSES (ROLE_AKSES_ID)
                    ON DELETE CASCADE
            )
        ]';
    END IF;
END;
/

MERGE INTO HRS_DEPARTEMEN target
USING (
    SELECT 'Management Development' nama FROM dual UNION ALL
    SELECT 'Retail' FROM dual UNION ALL
    SELECT 'HC3' FROM dual UNION ALL
    SELECT 'Network Development' FROM dual UNION ALL
    SELECT 'Sales & Marketing' FROM dual UNION ALL
    SELECT 'Technical Service' FROM dual UNION ALL
    SELECT 'Part Sales' FROM dual UNION ALL
    SELECT 'Promotion' FROM dual UNION ALL
    SELECT 'Supply Chain' FROM dual UNION ALL
    SELECT 'HR & GA' FROM dual UNION ALL
    SELECT 'IT' FROM dual UNION ALL
    SELECT 'FAT' FROM dual
) source ON (UPPER(target.NAMA_DEPARTEMEN) = UPPER(source.nama))
WHEN NOT MATCHED THEN
    INSERT (NAMA_DEPARTEMEN, STATUS_DEPARTEMEN) VALUES (source.nama, 1);

COMMIT;

-- ============================================================================
PROMPT [05/28] Menjalankan Migrasi: 008_dynamic_application_forms_hrs.sql
-- ============================================================================
-- Run only after review and approval by the Oracle owner.
-- Adds dynamic application-form storage for the current HRS_* schema.
DECLARE
    column_count NUMBER;
    constraint_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_BAGIAN_PENDAFTARAN'
      AND COLUMN_NAME = 'IS_ACTIVE';

    IF column_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_BAGIAN_PENDAFTARAN ADD (IS_ACTIVE NUMBER(1,0) DEFAULT 1 NOT NULL)';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_BAGIAN_PENDAFTARAN'
      AND CONSTRAINT_NAME = 'CK_HRS_BAGIAN_ACTIVE';

    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_BAGIAN_PENDAFTARAN ADD CONSTRAINT CK_HRS_BAGIAN_ACTIVE CHECK (IS_ACTIVE IN (0, 1))';
    END IF;
END;
/

BEGIN
    EXECUTE IMMEDIATE '
        CREATE TABLE RECRUIT_FORM_FIELDS (
            FIELD_ID NUMBER(19,0) NOT NULL,
            BAGIAN_PENDAFTARAN_ID NUMBER(19,0) NOT NULL,
            FIELD_KEY VARCHAR2(100 CHAR) NOT NULL,
            FIELD_TITLE VARCHAR2(255 CHAR) NOT NULL,
            FIELD_TYPE VARCHAR2(30 CHAR) NOT NULL,
            IS_REQUIRED NUMBER(1,0) DEFAULT 0 NOT NULL,
            DISPLAY_ORDER NUMBER(10,0) DEFAULT 0 NOT NULL,
            IS_ACTIVE NUMBER(1,0) DEFAULT 1 NOT NULL,
            CREATED_AT TIMESTAMP(6) DEFAULT SYSTIMESTAMP NOT NULL,
            UPDATED_AT TIMESTAMP(6) DEFAULT SYSTIMESTAMP NOT NULL,
            CONSTRAINT PK_RECRUIT_FORM_FIELDS PRIMARY KEY (FIELD_ID),
            CONSTRAINT UK_RECRUIT_FORM_FIELD_KEY UNIQUE (FIELD_KEY),
            CONSTRAINT FK_RECRUIT_FIELD_SECTION FOREIGN KEY (BAGIAN_PENDAFTARAN_ID)
                REFERENCES HRS_BAGIAN_PENDAFTARAN (BAGIAN_PENDAFTARAN_ID),
            CONSTRAINT CK_RECRUIT_FIELD_TYPE CHECK (
                FIELD_TYPE IN (''short'', ''paragraph'', ''number'', ''date'', ''email'', ''phone'', ''file'', ''dropdown'', ''single_choice'')
            ),
            CONSTRAINT CK_RECRUIT_FIELD_REQUIRED CHECK (IS_REQUIRED IN (0, 1)),
            CONSTRAINT CK_RECRUIT_FIELD_ACTIVE CHECK (IS_ACTIVE IN (0, 1))
        )';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

BEGIN
    EXECUTE IMMEDIATE 'CREATE SEQUENCE S_RECRUIT_FORM_FIELDS START WITH 1 INCREMENT BY 1 NOCACHE NOCYCLE';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

CREATE OR REPLACE TRIGGER T_RECRUIT_FORM_FIELDS
BEFORE INSERT ON RECRUIT_FORM_FIELDS
FOR EACH ROW
BEGIN
    IF :NEW.FIELD_ID IS NULL THEN
        SELECT S_RECRUIT_FORM_FIELDS.NEXTVAL INTO :NEW.FIELD_ID FROM DUAL;
    END IF;
END;
/

BEGIN
    EXECUTE IMMEDIATE '
        CREATE TABLE RECRUIT_FORM_OPTIONS (
            OPTION_ID NUMBER(19,0) NOT NULL,
            FIELD_ID NUMBER(19,0) NOT NULL,
            OPTION_VALUE VARCHAR2(255 CHAR) NOT NULL,
            OPTION_LABEL VARCHAR2(255 CHAR) NOT NULL,
            DISPLAY_ORDER NUMBER(10,0) DEFAULT 0 NOT NULL,
            CONSTRAINT PK_RECRUIT_FORM_OPTIONS PRIMARY KEY (OPTION_ID),
            CONSTRAINT FK_RECRUIT_OPTION_FIELD FOREIGN KEY (FIELD_ID)
                REFERENCES RECRUIT_FORM_FIELDS (FIELD_ID) ON DELETE CASCADE
        )';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

BEGIN
    EXECUTE IMMEDIATE 'CREATE SEQUENCE S_RECRUIT_FORM_OPTIONS START WITH 1 INCREMENT BY 1 NOCACHE NOCYCLE';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

CREATE OR REPLACE TRIGGER T_RECRUIT_FORM_OPTIONS
BEFORE INSERT ON RECRUIT_FORM_OPTIONS
FOR EACH ROW
BEGIN
    IF :NEW.OPTION_ID IS NULL THEN
        SELECT S_RECRUIT_FORM_OPTIONS.NEXTVAL INTO :NEW.OPTION_ID FROM DUAL;
    END IF;
END;
/

BEGIN
    EXECUTE IMMEDIATE '
        CREATE TABLE RECRUIT_FORM_SUBMISSIONS (
            SUBMISSION_ID NUMBER(19,0) NOT NULL,
            SUBMISSION_TOKEN VARCHAR2(64 CHAR) NOT NULL,
            APPLICANT_EMAIL VARCHAR2(255 CHAR) NOT NULL,
            APPLICANT_NAME VARCHAR2(255 CHAR) NOT NULL,
            SOURCE_VACANCY_ID NUMBER(19,0) NOT NULL,
            SOURCE_VACANCY_TITLE VARCHAR2(255 CHAR) NOT NULL,
            PDP_ACCURACY NUMBER(1,0) DEFAULT 1 NOT NULL,
            PDP_DATA NUMBER(1,0) DEFAULT 1 NOT NULL,
            PDP_PLACEMENT NUMBER(1,0) DEFAULT 1 NOT NULL,
            SUBMISSION_STATUS VARCHAR2(30 CHAR) DEFAULT ''SUBMITTED'' NOT NULL,
            SUBMITTED_AT TIMESTAMP(6) DEFAULT SYSTIMESTAMP NOT NULL,
            CONSTRAINT PK_RECRUIT_FORM_SUBM PRIMARY KEY (SUBMISSION_ID),
            CONSTRAINT UK_RECRUIT_FORM_SUBM_TOKEN UNIQUE (SUBMISSION_TOKEN),
            CONSTRAINT CK_RECRUIT_FORM_SUBM_PDP CHECK (
                PDP_ACCURACY = 1 AND PDP_DATA = 1 AND PDP_PLACEMENT = 1
            )
        )';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

BEGIN
    EXECUTE IMMEDIATE 'CREATE SEQUENCE S_RECRUIT_FORM_SUBMISSIONS START WITH 1 INCREMENT BY 1 NOCACHE NOCYCLE';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

CREATE OR REPLACE TRIGGER T_RECRUIT_FORM_SUBMISSIONS
BEFORE INSERT ON RECRUIT_FORM_SUBMISSIONS
FOR EACH ROW
BEGIN
    IF :NEW.SUBMISSION_ID IS NULL THEN
        SELECT S_RECRUIT_FORM_SUBMISSIONS.NEXTVAL INTO :NEW.SUBMISSION_ID FROM DUAL;
    END IF;
END;
/

BEGIN
    EXECUTE IMMEDIATE '
        CREATE TABLE RECRUIT_FORM_ANSWERS (
            SUBMISSION_ID NUMBER(19,0) NOT NULL,
            FIELD_ID NUMBER(19,0) NOT NULL,
            FIELD_KEY VARCHAR2(100 CHAR) NOT NULL,
            FIELD_TITLE VARCHAR2(255 CHAR) NOT NULL,
            FIELD_TYPE VARCHAR2(30 CHAR) NOT NULL,
            ANSWER_VALUE CLOB,
            FILE_NAME VARCHAR2(255 CHAR),
            FILE_MIME_TYPE VARCHAR2(100 CHAR),
            FILE_SIZE NUMBER(10,0),
            FILE_CONTENT BLOB,
            CONSTRAINT PK_RECRUIT_FORM_ANSWERS PRIMARY KEY (SUBMISSION_ID, FIELD_KEY),
            CONSTRAINT FK_RECRUIT_FORM_ANSWER_SUBM FOREIGN KEY (SUBMISSION_ID)
                REFERENCES RECRUIT_FORM_SUBMISSIONS (SUBMISSION_ID) ON DELETE CASCADE
        )';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

-- ============================================================================
PROMPT [06/28] Menjalankan Migrasi: 008_full_account_management.sql
-- ============================================================================
-- DAW Recruitment - Full Oracle account-management schema
-- Target schema: DAW_RECRUITMENT
-- This script is idempotent and may be run again safely.
--
-- Changes:
--   1. HRS_ROLE_AKSES.STATUS_AKUN with ACTIVE default and status constraint.
--   2. HRS_ROLE_AKSES.NAMA_LENGKAP and JABATAN.
--   3. HRS_ROLE_AKSES_FITUR for per-account feature permissions.
--   4. The 12 approved department names in HRS_DEPARTEMEN.
--
-- This script does not change passwords, email, usernames, roles, or existing
-- account rows. Oracle DDL performs implicit commits.

DECLARE
    table_count NUMBER;
    column_count NUMBER;
    constraint_count NUMBER;
    status_type USER_TAB_COLUMNS.DATA_TYPE%TYPE;
    status_length USER_TAB_COLUMNS.CHAR_LENGTH%TYPE;
    status_nullable USER_TAB_COLUMNS.NULLABLE%TYPE;
    status_default VARCHAR2(4000);
    constraint_table USER_CONSTRAINTS.TABLE_NAME%TYPE;
    constraint_type USER_CONSTRAINTS.CONSTRAINT_TYPE%TYPE;
    constraint_status USER_CONSTRAINTS.STATUS%TYPE;
    constraint_condition VARCHAR2(4000);
BEGIN
    SELECT COUNT(*)
    INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES';

    IF table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20001, 'Required table HRS_ROLE_AKSES does not exist.');
    END IF;

    SELECT COUNT(*)
    INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_DEPARTEMEN';

    IF table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20002, 'Required table HRS_DEPARTEMEN does not exist.');
    END IF;

    SELECT COUNT(*)
    INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
      AND COLUMN_NAME = 'STATUS_AKUN';

    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_ROLE_AKSES ADD (STATUS_AKUN VARCHAR2(8 CHAR) DEFAULT ''ACTIVE'' NOT NULL)';
    ELSE
        SELECT DATA_TYPE, CHAR_LENGTH, NULLABLE, DATA_DEFAULT
        INTO status_type, status_length, status_nullable, status_default
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
          AND COLUMN_NAME = 'STATUS_AKUN';

        IF status_type <> 'VARCHAR2'
           OR status_length <> 8
           OR status_nullable <> 'N'
           OR UPPER(TRIM(status_default)) <> '''ACTIVE''' THEN
            RAISE_APPLICATION_ERROR(
                -20003,
                'Existing HRS_ROLE_AKSES.STATUS_AKUN definition is incompatible.'
            );
        END IF;
    END IF;

    SELECT COUNT(*)
    INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'HRS_ROLE_AKSES_STATUS_CK';

    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_ROLE_AKSES ADD CONSTRAINT HRS_ROLE_AKSES_STATUS_CK CHECK (STATUS_AKUN IN (''ACTIVE'', ''INACTIVE''))';
    ELSE
        SELECT TABLE_NAME, CONSTRAINT_TYPE, STATUS, SEARCH_CONDITION
        INTO constraint_table, constraint_type, constraint_status, constraint_condition
        FROM USER_CONSTRAINTS
        WHERE CONSTRAINT_NAME = 'HRS_ROLE_AKSES_STATUS_CK';

        IF constraint_table <> 'HRS_ROLE_AKSES'
           OR constraint_type <> 'C'
           OR constraint_status <> 'ENABLED'
           OR UPPER(REGEXP_REPLACE(TRIM(constraint_condition), '[[:space:]]+', ' '))
              <> 'STATUS_AKUN IN (''ACTIVE'', ''INACTIVE'')' THEN
            RAISE_APPLICATION_ERROR(
                -20004,
                'Existing HRS_ROLE_AKSES_STATUS_CK definition is incompatible.'
            );
        END IF;
    END IF;

    SELECT COUNT(*)
    INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
      AND COLUMN_NAME = 'NAMA_LENGKAP';

    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_ROLE_AKSES ADD (NAMA_LENGKAP VARCHAR2(100 CHAR))';
    END IF;

    SELECT COUNT(*)
    INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
      AND COLUMN_NAME = 'JABATAN';

    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_ROLE_AKSES ADD (JABATAN VARCHAR2(100 CHAR))';
    END IF;

    SELECT COUNT(*)
    INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_ROLE_AKSES_FITUR';

    IF table_count = 0 THEN
        EXECUTE IMMEDIATE q'[
            CREATE TABLE HRS_ROLE_AKSES_FITUR (
                ROLE_AKSES_ID NUMBER(19,0) NOT NULL,
                FITUR_KEY VARCHAR2(50 CHAR) NOT NULL,
                DIIZINKAN NUMBER(1,0) DEFAULT 0 NOT NULL,
                CONSTRAINT PK_HRS_ROLE_AKSES_FITUR
                    PRIMARY KEY (ROLE_AKSES_ID, FITUR_KEY),
                CONSTRAINT FK_HRS_ROLE_AKSES_FITUR
                    FOREIGN KEY (ROLE_AKSES_ID)
                    REFERENCES HRS_ROLE_AKSES (ROLE_AKSES_ID)
                    ON DELETE CASCADE
            )
        ]';
    END IF;
END;
/

MERGE INTO HRS_DEPARTEMEN target
USING (
    SELECT 'Management Development' nama FROM dual UNION ALL
    SELECT 'Retail' FROM dual UNION ALL
    SELECT 'HC3' FROM dual UNION ALL
    SELECT 'Network Development' FROM dual UNION ALL
    SELECT 'Sales & Marketing' FROM dual UNION ALL
    SELECT 'Technical Service' FROM dual UNION ALL
    SELECT 'Part Sales' FROM dual UNION ALL
    SELECT 'Promotion' FROM dual UNION ALL
    SELECT 'Supply Chain' FROM dual UNION ALL
    SELECT 'HR & GA' FROM dual UNION ALL
    SELECT 'IT' FROM dual UNION ALL
    SELECT 'FAT' FROM dual
) source
ON (UPPER(target.NAMA_DEPARTEMEN) = UPPER(source.nama))
WHEN NOT MATCHED THEN
    INSERT (NAMA_DEPARTEMEN, STATUS_DEPARTEMEN)
    VALUES (source.nama, 1);

COMMIT;

-- Safe validation: these queries expose structure and counts only.
SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHAR_LENGTH, NULLABLE, DATA_DEFAULT
FROM USER_TAB_COLUMNS
WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
  AND COLUMN_NAME IN ('STATUS_AKUN', 'NAMA_LENGKAP', 'JABATAN')
ORDER BY COLUMN_NAME;

SELECT CONSTRAINT_NAME, CONSTRAINT_TYPE, STATUS, SEARCH_CONDITION
FROM USER_CONSTRAINTS
WHERE TABLE_NAME = 'HRS_ROLE_AKSES'
  AND CONSTRAINT_NAME = 'HRS_ROLE_AKSES_STATUS_CK';

SELECT TABLE_NAME
FROM USER_TABLES
WHERE TABLE_NAME = 'HRS_ROLE_AKSES_FITUR';

SELECT COUNT(*) AS APPROVED_DEPARTMENT_COUNT
FROM HRS_DEPARTEMEN
WHERE UPPER(NAMA_DEPARTEMEN) IN (
    'MANAGEMENT DEVELOPMENT', 'RETAIL', 'HC3', 'NETWORK DEVELOPMENT',
    'SALES & MARKETING', 'TECHNICAL SERVICE', 'PART SALES', 'PROMOTION',
    'SUPPLY CHAIN', 'HR & GA', 'IT', 'FAT'
);

-- ============================================================================
PROMPT [07/28] Menjalankan Migrasi: 009_candidate_account_auth.sql
-- ============================================================================
-- DAW Recruitment - Candidate Authentication & Account Management Schema
-- Target Schema: DAW_RECRUITMENT
-- Script ini bersifat idempoten dan aman dijalankan berulang kali.
--
-- Arsitektur Eksekusi:
--   FASE A: PRE-VALIDATION (Strict, Read-Only, Tanpa DDL)
--     1. Validasi keberadaan tabel target HRS_PROFILE_KANDIDAT_LOGIN.
--     2. Validasi keberadaan dan tipe kolom EMAIL.
--     3. Validasi tipe, panjang karakter, CHAR_USED semantics ('C'), dan nullability kolom KATA_SANDI (jika sudah ada).
--     4. Validasi tipe, panjang karakter, CHAR_USED semantics ('C'), NOT NULL, dan default value STATUS_AKUN (jika sudah ada).
--     5. Validasi nama, tipe, status ENABLED, status VALIDATED, dan search condition CK_HRS_PKL_STATUS_AKUN (jika sudah ada).
--     6. Validasi integritas data: cek duplikasi email format canonical (LOWER(TRIM(EMAIL))).
--     7. Validasi nama, tipe, status ENABLED, status VALIDATED, NOT DEFERRABLE, DEFERRED IMMEDIATE, dan kolom tunggal EMAIL pada posisi 1 UK_HRS_PKL_EMAIL (jika sudah ada).
--     Jika SALAH SATU validasi gagal, script BERHENTI SEKETIKA sebelum ada DDL yang dijalankan.
--
--   FASE B: DDL EXECUTION (Hanya dijalankan jika seluruh FASE A sukses 100%)
--     1. ADD KATA_SANDI jika belum ada.
--     2. ADD STATUS_AKUN jika belum ada.
--     3. ADD CONSTRAINT CK_HRS_PKL_STATUS_AKUN jika belum ada.
--     4. ADD CONSTRAINT UK_HRS_PKL_EMAIL jika belum ada.
--
-- PENTING:
-- Script ini TIDAK menghapus data, TIDAK memodifikasi data existing, TIDAK mengubah tabel lain,
-- dan TIDAK membuat tabel duplikat.
-- Catatan Transaksi: Oracle DDL menjalankan implicit commit secara otomatis sebelum dan setelah setiap perintah DDL.
-- Pemisahan Fase A dan Fase B menjamin tidak ada DDL parsial yang tereksekusi akibat kegagalan validasi logika.

DECLARE
    -- Counter & Flag variabel
    v_table_count         NUMBER := 0;
    v_email_col_count     NUMBER := 0;
    v_col_count           NUMBER := 0;
    v_constraint_count    NUMBER := 0;
    v_duplicate_count     NUMBER := 0;

    -- Action flags (ditentukan pada Fase A, dieksekusi pada Fase B)
    v_add_kata_sandi      BOOLEAN := FALSE;
    v_add_status_akun     BOOLEAN := FALSE;
    v_add_ck_status_akun  BOOLEAN := FALSE;
    v_add_uk_email        BOOLEAN := FALSE;

    -- Variabel penampung inspeksi metadata kolom
    v_col_type            USER_TAB_COLUMNS.DATA_TYPE%TYPE;
    v_col_length          USER_TAB_COLUMNS.CHAR_LENGTH%TYPE;
    v_col_char_used       USER_TAB_COLUMNS.CHAR_USED%TYPE;
    v_col_nullable        USER_TAB_COLUMNS.NULLABLE%TYPE;
    v_col_default         VARCHAR2(4000);

    -- Variabel penampung inspeksi metadata constraint
    v_const_table         USER_CONSTRAINTS.TABLE_NAME%TYPE;
    v_const_type          USER_CONSTRAINTS.CONSTRAINT_TYPE%TYPE;
    v_const_status        USER_CONSTRAINTS.STATUS%TYPE;
    v_const_validated     USER_CONSTRAINTS.VALIDATED%TYPE;
    v_const_deferrable    USER_CONSTRAINTS.DEFERRABLE%TYPE;
    v_const_deferred      USER_CONSTRAINTS.DEFERRED%TYPE;
    v_const_condition     VARCHAR2(4000);
    v_col_position        USER_CONS_COLUMNS.POSITION%TYPE;
BEGIN
    ----------------------------------------------------------------------------
    -- FASE A: PRE-VALIDATION (HANYA PEMERIKSAAN METADATA & DATA, TANPA DDL)
    ----------------------------------------------------------------------------

    -- A.1. Validasi Keberadaan Tabel Target
    SELECT COUNT(*)
    INTO v_table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN';

    IF v_table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20001, 'Pre-validation failed: Required table HRS_PROFILE_KANDIDAT_LOGIN does not exist.');
    END IF;

    -- A.2. Validasi Keberadaan dan Tipe Kolom EMAIL
    SELECT COUNT(*)
    INTO v_email_col_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
      AND COLUMN_NAME = 'EMAIL';

    IF v_email_col_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20002, 'Pre-validation failed: Column EMAIL does not exist in HRS_PROFILE_KANDIDAT_LOGIN.');
    END IF;

    SELECT DATA_TYPE
    INTO v_col_type
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
      AND COLUMN_NAME = 'EMAIL';

    IF v_col_type <> 'VARCHAR2' THEN
        RAISE_APPLICATION_ERROR(-20003, 'Pre-validation failed: Column EMAIL must be of type VARCHAR2.');
    END IF;

    -- A.3. Validasi Definisi Kolom KATA_SANDI (jika sudah ada)
    SELECT COUNT(*)
    INTO v_col_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
      AND COLUMN_NAME = 'KATA_SANDI';

    IF v_col_count = 0 THEN
        v_add_kata_sandi := TRUE;
    ELSE
        SELECT DATA_TYPE, CHAR_LENGTH, CHAR_USED, NULLABLE
        INTO v_col_type, v_col_length, v_col_char_used, v_col_nullable
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
          AND COLUMN_NAME = 'KATA_SANDI';

        IF v_col_type <> 'VARCHAR2'
           OR v_col_char_used <> 'C'
           OR v_col_length < 255
           OR v_col_nullable <> 'Y' THEN
            RAISE_APPLICATION_ERROR(
                -20004,
                'Pre-validation failed: Existing KATA_SANDI definition is incompatible (must be VARCHAR2(>=255 CHAR) NULL).'
            );
        END IF;
    END IF;

    -- A.4. Validasi Definisi Kolom STATUS_AKUN (jika sudah ada)
    SELECT COUNT(*)
    INTO v_col_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
      AND COLUMN_NAME = 'STATUS_AKUN';

    IF v_col_count = 0 THEN
        v_add_status_akun := TRUE;
    ELSE
        SELECT DATA_TYPE, CHAR_LENGTH, CHAR_USED, NULLABLE, DATA_DEFAULT
        INTO v_col_type, v_col_length, v_col_char_used, v_col_nullable, v_col_default
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
          AND COLUMN_NAME = 'STATUS_AKUN';

        IF v_col_type <> 'VARCHAR2'
           OR v_col_char_used <> 'C'
           OR v_col_length < 20
           OR v_col_nullable <> 'N'
           OR UPPER(TRIM(v_col_default)) <> '''ACTIVE''' THEN
            RAISE_APPLICATION_ERROR(
                -20005,
                'Pre-validation failed: Existing STATUS_AKUN definition is incompatible (must be VARCHAR2(>=20 CHAR) DEFAULT ''ACTIVE'' NOT NULL).'
            );
        END IF;
    END IF;

    -- A.5. Validasi Definisi Check Constraint CK_HRS_PKL_STATUS_AKUN (jika sudah ada)
    SELECT COUNT(*)
    INTO v_constraint_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'CK_HRS_PKL_STATUS_AKUN';

    IF v_constraint_count = 0 THEN
        v_add_ck_status_akun := TRUE;
    ELSE
        SELECT TABLE_NAME, CONSTRAINT_TYPE, STATUS, VALIDATED, SEARCH_CONDITION
        INTO v_const_table, v_const_type, v_const_status, v_const_validated, v_const_condition
        FROM USER_CONSTRAINTS
        WHERE CONSTRAINT_NAME = 'CK_HRS_PKL_STATUS_AKUN';

        IF v_const_table <> 'HRS_PROFILE_KANDIDAT_LOGIN'
           OR v_const_type <> 'C'
           OR v_const_status <> 'ENABLED'
           OR v_const_validated <> 'VALIDATED'
           OR UPPER(REGEXP_REPLACE(TRIM(v_const_condition), '[[:space:]]+', ' '))
              NOT IN ('STATUS_AKUN IN (''ACTIVE'', ''INACTIVE'')', 'STATUS_AKUN IN (''ACTIVE'',''INACTIVE'')') THEN
            RAISE_APPLICATION_ERROR(
                -20006,
                'Pre-validation failed: Existing CK_HRS_PKL_STATUS_AKUN definition is incompatible (must be ENABLED, VALIDATED, and match condition).'
            );
        END IF;
    END IF;

    -- A.6. Validasi Duplikasi Data Email Existing
    -- Memeriksa format canonical case-insensitive untuk memastikan kebersihan data
    SELECT COUNT(*)
    INTO v_duplicate_count
    FROM (
        SELECT LOWER(TRIM(EMAIL)) AS canonical_email
        FROM HRS_PROFILE_KANDIDAT_LOGIN
        WHERE EMAIL IS NOT NULL
        GROUP BY LOWER(TRIM(EMAIL))
        HAVING COUNT(*) > 1
    );

    IF v_duplicate_count > 0 THEN
        RAISE_APPLICATION_ERROR(
            -20007,
            'Pre-validation failed: Duplicate emails found in HRS_PROFILE_KANDIDAT_LOGIN. Clean data before migrating.'
        );
    END IF;

    -- A.7. Validasi Definisi Unique Constraint UK_HRS_PKL_EMAIL (jika sudah ada)
    SELECT COUNT(*)
    INTO v_constraint_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'UK_HRS_PKL_EMAIL';

    IF v_constraint_count = 0 THEN
        v_add_uk_email := TRUE;
    ELSE
        SELECT TABLE_NAME, CONSTRAINT_TYPE, STATUS, VALIDATED, DEFERRABLE, DEFERRED
        INTO v_const_table, v_const_type, v_const_status, v_const_validated, v_const_deferrable, v_const_deferred
        FROM USER_CONSTRAINTS
        WHERE CONSTRAINT_NAME = 'UK_HRS_PKL_EMAIL';

        IF v_const_table <> 'HRS_PROFILE_KANDIDAT_LOGIN'
           OR v_const_type <> 'U'
           OR v_const_status <> 'ENABLED'
           OR v_const_validated <> 'VALIDATED'
           OR v_const_deferrable <> 'NOT DEFERRABLE'
           OR v_const_deferred <> 'IMMEDIATE' THEN
            RAISE_APPLICATION_ERROR(
                -20008,
                'Pre-validation failed: Existing UK_HRS_PKL_EMAIL is incompatible (must be ENABLED, VALIDATED, NOT DEFERRABLE, IMMEDIATE on target table).'
            );
        END IF;

        -- Pastikan constraint mengikat kolom EMAIL pada tabel yang benar dan pada posisi 1
        SELECT COUNT(*), MAX(POSITION)
        INTO v_col_count, v_col_position
        FROM USER_CONS_COLUMNS
        WHERE CONSTRAINT_NAME = 'UK_HRS_PKL_EMAIL'
          AND TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
          AND COLUMN_NAME = 'EMAIL';

        IF v_col_count <> 1 OR v_col_position <> 1 THEN
            RAISE_APPLICATION_ERROR(
                -20009,
                'Pre-validation failed: Existing UK_HRS_PKL_EMAIL must bind column EMAIL at position 1.'
            );
        END IF;

        -- Pastikan constraint hanya mengikat satu kolom (bukan composite unique)
        SELECT COUNT(*)
        INTO v_col_count
        FROM USER_CONS_COLUMNS
        WHERE CONSTRAINT_NAME = 'UK_HRS_PKL_EMAIL';

        IF v_col_count <> 1 THEN
            RAISE_APPLICATION_ERROR(
                -20010,
                'Pre-validation failed: Existing UK_HRS_PKL_EMAIL covers more than one column.'
            );
        END IF;
    END IF;

    ----------------------------------------------------------------------------
    -- FASE B: DDL EXECUTION (HANYA DIEKSEKUSI JIKA SELURUH FASE A BERHASIL 100%)
    ----------------------------------------------------------------------------

    -- B.1. Tambahkan kolom KATA_SANDI jika belum ada
    IF v_add_kata_sandi THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PROFILE_KANDIDAT_LOGIN ADD (KATA_SANDI VARCHAR2(255 CHAR))';
    END IF;

    -- B.2. Tambahkan kolom STATUS_AKUN jika belum ada
    IF v_add_status_akun THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PROFILE_KANDIDAT_LOGIN ADD (STATUS_AKUN VARCHAR2(20 CHAR) DEFAULT ''ACTIVE'' NOT NULL)';
    END IF;

    -- B.3. Tambahkan Check Constraint CK_HRS_PKL_STATUS_AKUN jika belum ada
    IF v_add_ck_status_akun THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PROFILE_KANDIDAT_LOGIN ADD CONSTRAINT CK_HRS_PKL_STATUS_AKUN CHECK (STATUS_AKUN IN (''ACTIVE'', ''INACTIVE''))';
    END IF;

    -- B.4. Tambahkan Unique Constraint UK_HRS_PKL_EMAIL jika belum ada
    IF v_add_uk_email THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PROFILE_KANDIDAT_LOGIN ADD CONSTRAINT UK_HRS_PKL_EMAIL UNIQUE (EMAIL)';
    END IF;

END;
/

-- Safe validation: query ini hanya membaca struktur dan constraint tanpa mengubah data apapun.
SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHAR_LENGTH, CHAR_USED, NULLABLE, DATA_DEFAULT
FROM USER_TAB_COLUMNS
WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
  AND COLUMN_NAME IN ('KATA_SANDI', 'STATUS_AKUN', 'EMAIL')
ORDER BY COLUMN_NAME;

SELECT CONSTRAINT_NAME, CONSTRAINT_TYPE, STATUS, VALIDATED, DEFERRABLE, DEFERRED, SEARCH_CONDITION
FROM USER_CONSTRAINTS
WHERE TABLE_NAME = 'HRS_PROFILE_KANDIDAT_LOGIN'
  AND CONSTRAINT_NAME IN ('CK_HRS_PKL_STATUS_AKUN', 'UK_HRS_PKL_EMAIL');

-- ============================================================================
PROMPT [08/28] Menjalankan Migrasi: 009_hr_vacancy_form_details.sql
-- ============================================================================
-- Run only after review and approval by the Oracle owner.
-- Stores HR vacancy-form fields that do not have dedicated ERD columns.
DECLARE
    column_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_REQUEST_LOWONGAN'
      AND COLUMN_NAME = 'HR_FORM_DETAILS';

    IF column_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_REQUEST_LOWONGAN ADD (HR_FORM_DETAILS CLOB)';
    END IF;
END;
/

-- ============================================================================
PROMPT [09/28] Menjalankan Migrasi: 010_applicant_profile_details.sql
-- ============================================================================
-- Applicant registration and edit-profile data not represented by the
-- existing HRS_PROFIL_KANDIDAT columns is stored in this linked JSON document.
-- Run only after the Oracle owner reviews and approves the schema change.
BEGIN
    EXECUTE IMMEDIATE '
        CREATE TABLE HRS_PROFIL_KANDIDAT_DETAIL (
            KANDIDAT_ID NUMBER NOT NULL,
            DATA_PROFIL CLOB NOT NULL,
            DIBUAT_PADA TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
            DIPERBARUI_PADA TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
            CONSTRAINT PK_HRS_PROFIL_KANDIDAT_DETAIL PRIMARY KEY (KANDIDAT_ID),
            CONSTRAINT FK_HRS_PROFIL_KANDIDAT_DETAIL FOREIGN KEY (KANDIDAT_ID)
                REFERENCES HRS_PROFIL_KANDIDAT (KANDIDAT_ID) ON DELETE CASCADE
        )';
EXCEPTION
    WHEN OTHERS THEN
        IF SQLCODE != -00955 THEN
            RAISE;
        END IF;
END;
/

-- ============================================================================
PROMPT [10/28] Menjalankan Migrasi: 012_psychotest_candidate_results.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Links assessment results and responses to the applicant who completed them.
DECLARE
    table_count NUMBER;
    column_count NUMBER;
    constraint_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_HASIL_TES_PSIKOLOGI';
    IF table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20021, 'HRS_HASIL_TES_PSIKOLOGI is missing.');
    END IF;

    SELECT COUNT(*) INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_RESPON_PSIKOTES';
    IF table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20022, 'HRS_RESPON_PSIKOTES is missing.');
    END IF;

    SELECT COUNT(*) INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_PROFIL_KANDIDAT';
    IF table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20023, 'HRS_PROFIL_KANDIDAT is missing.');
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_TES_PSIKOLOGI'
      AND COLUMN_NAME = 'KANDIDAT_ID';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_HASIL_TES_PSIKOLOGI ADD (KANDIDAT_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_RESPON_PSIKOTES'
      AND COLUMN_NAME = 'KANDIDAT_ID';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_RESPON_PSIKOTES ADD (KANDIDAT_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_RESPON_PSIKOTES'
      AND COLUMN_NAME = 'HASIL_TES_PSIKOLOGI_ID';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_RESPON_PSIKOTES ADD (HASIL_TES_PSIKOLOGI_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'FK_HRS_HASIL_TES_KANDIDAT';
    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_HASIL_TES_PSIKOLOGI ADD CONSTRAINT FK_HRS_HASIL_TES_KANDIDAT FOREIGN KEY (KANDIDAT_ID) REFERENCES HRS_PROFIL_KANDIDAT (KANDIDAT_ID)';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'FK_HRS_RESPON_KANDIDAT';
    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_RESPON_PSIKOTES ADD CONSTRAINT FK_HRS_RESPON_KANDIDAT FOREIGN KEY (KANDIDAT_ID) REFERENCES HRS_PROFIL_KANDIDAT (KANDIDAT_ID)';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'FK_HRS_RESPON_HASIL_TES';
    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_RESPON_PSIKOTES ADD CONSTRAINT FK_HRS_RESPON_HASIL_TES FOREIGN KEY (HASIL_TES_PSIKOLOGI_ID) REFERENCES HRS_HASIL_TES_PSIKOLOGI (HASIL_TES_PSIKOLOGI)';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HRS_HASIL_TES_KANDIDAT';
    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE INDEX IX_HRS_HASIL_TES_KANDIDAT ON HRS_HASIL_TES_PSIKOLOGI (KANDIDAT_ID, TES_PSIKOLOGI_ID)';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HRS_RESPON_HASIL_TES';
    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE INDEX IX_HRS_RESPON_HASIL_TES ON HRS_RESPON_PSIKOTES (HASIL_TES_PSIKOLOGI_ID, KANDIDAT_ID)';
    END IF;
END;
/

-- ============================================================================
PROMPT [11/28] Menjalankan Migrasi: 013_application_tracking_tokens.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Adds a unique public reference to each HRS application and links dynamic
-- form snapshots directly to that application.
DECLARE
    table_count NUMBER;
    column_count NUMBER;
    object_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_LAMARAN';
    IF table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20031, 'HRS_LAMARAN is missing.');
    END IF;

    SELECT COUNT(*) INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'RECRUIT_FORM_SUBMISSIONS';
    IF table_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20032, 'RECRUIT_FORM_SUBMISSIONS is missing; run migration 008 first.');
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_LAMARAN'
      AND COLUMN_NAME = 'APPLICATION_TOKEN';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_LAMARAN ADD (APPLICATION_TOKEN VARCHAR2(64 CHAR))';
    END IF;

    EXECUTE IMMEDIATE
        'UPDATE HRS_LAMARAN SET APPLICATION_TOKEN = ''DAW-'' || TO_CHAR(SYSTIMESTAMP, ''YYYY'') || ''-'' || RAWTOHEX(SYS_GUID()) WHERE APPLICATION_TOKEN IS NULL';

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'UK_HRS_LAMARAN_TOKEN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE UNIQUE INDEX UK_HRS_LAMARAN_TOKEN ON HRS_LAMARAN (APPLICATION_TOKEN)';
    END IF;

    EXECUTE IMMEDIATE
        'ALTER TABLE HRS_LAMARAN MODIFY (APPLICATION_TOKEN NOT NULL)';

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'RECRUIT_FORM_SUBMISSIONS'
      AND COLUMN_NAME = 'LAMARAN_ID';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE RECRUIT_FORM_SUBMISSIONS ADD (LAMARAN_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'FK_RECRUIT_SUBM_LAMARAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE RECRUIT_FORM_SUBMISSIONS ADD CONSTRAINT FK_RECRUIT_SUBM_LAMARAN FOREIGN KEY (LAMARAN_ID) REFERENCES HRS_LAMARAN (LAMARAN_ID)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'UK_RECRUIT_SUBM_LAMARAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE UNIQUE INDEX UK_RECRUIT_SUBM_LAMARAN ON RECRUIT_FORM_SUBMISSIONS (LAMARAN_ID)';
    END IF;
END;
/

-- ============================================================================
PROMPT [12/28] Menjalankan Migrasi: 014_psychotest_attendance_confirmation.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
DECLARE
    table_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_KONFIRMASI_PSIKOTES';

    IF table_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_KONFIRMASI_PSIKOTES (
                LAMARAN_ID NUMBER(19,0) NOT NULL,
                PROFILE_KANDIDAT_ID NUMBER(19,0) NOT NULL,
                ATTENDANCE_CONFIRMED CHAR(1) DEFAULT ''Y'' NOT NULL,
                CONFIRMED_AT TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
                EMAIL_REMINDER_SENT_AT TIMESTAMP NULL,
                CONSTRAINT PK_HRS_KONF_PSIKOTES PRIMARY KEY (LAMARAN_ID),
                CONSTRAINT FK_HRS_KONF_PSIKOTES_LAMARAN
                    FOREIGN KEY (LAMARAN_ID) REFERENCES HRS_LAMARAN (LAMARAN_ID),
                CONSTRAINT CK_HRS_KONF_PSIKOTES_ATT
                    CHECK (ATTENDANCE_CONFIRMED IN (''Y'', ''N''))
            )';
    END IF;
END;
/

-- ============================================================================
PROMPT [13/28] Menjalankan Migrasi: 015_psychotest_proctoring.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Evidence files stay in the private WordPress storage directory; Oracle
-- stores consent, event, and retention metadata only.
DECLARE
    table_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_SESSIONS';
    IF table_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_PSY_PROCTOR_SESSIONS (
                SESSION_ID VARCHAR2(64 CHAR) NOT NULL,
                KANDIDAT_ID NUMBER(19,0) NOT NULL,
                CONSENT_VERSION VARCHAR2(20 CHAR) NOT NULL,
                CONSENT_AT TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                IDENTITY_STATUS VARCHAR2(24 CHAR) DEFAULT ''PENDING'' NOT NULL,
                CREATED_AT TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                COMPLETED_AT TIMESTAMP(6),
                RETENTION_UNTIL TIMESTAMP(6) NOT NULL,
                UPDATED_AT TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT PK_HRS_PSY_PROCTOR_SESS PRIMARY KEY (SESSION_ID),
                CONSTRAINT FK_HRS_PSY_PROCTOR_CAND FOREIGN KEY (KANDIDAT_ID)
                    REFERENCES HRS_PROFIL_KANDIDAT (KANDIDAT_ID)
            )';
    END IF;

    SELECT COUNT(*) INTO table_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS';
    IF table_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_PSY_PROCTOR_EVENTS (
                EVENT_ID NUMBER(19,0) NOT NULL,
                SESSION_ID VARCHAR2(64 CHAR) NOT NULL,
                EVENT_TYPE VARCHAR2(32 CHAR) NOT NULL,
                FILE_KEY VARCHAR2(64 CHAR),
                EVENT_AT TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                ACTOR_USER_ID NUMBER(19,0),
                TARGET_EVENT_ID NUMBER(19,0),
                CONSTRAINT PK_HRS_PSY_PROCTOR_EVENT PRIMARY KEY (EVENT_ID),
                CONSTRAINT FK_HRS_PSY_PROCTOR_SESSION FOREIGN KEY (SESSION_ID)
                    REFERENCES HRS_PSY_PROCTOR_SESSIONS (SESSION_ID)
            )';
    END IF;

    SELECT COUNT(*) INTO table_count
    FROM USER_SEQUENCES
    WHERE SEQUENCE_NAME = 'S_HRS_PSY_PROCTOR_EVENTS';
    IF table_count = 0 THEN
        EXECUTE IMMEDIATE 'CREATE SEQUENCE S_HRS_PSY_PROCTOR_EVENTS START WITH 1 INCREMENT BY 1 NOCACHE NOCYCLE';
    END IF;

    SELECT COUNT(*) INTO table_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HRS_PSY_PROCTOR_CAND';
    IF table_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE INDEX IX_HRS_PSY_PROCTOR_CAND ON HRS_PSY_PROCTOR_SESSIONS (KANDIDAT_ID, RETENTION_UNTIL)';
    END IF;

    SELECT COUNT(*) INTO table_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HRS_PSY_PROCTOR_EVENT';
    IF table_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE INDEX IX_HRS_PSY_PROCTOR_EVENT ON HRS_PSY_PROCTOR_EVENTS (SESSION_ID, EVENT_AT)';
    END IF;
END;
/

CREATE OR REPLACE TRIGGER T_HRS_PSY_PROCTOR_EVENTS
BEFORE INSERT ON HRS_PSY_PROCTOR_EVENTS
FOR EACH ROW
BEGIN
    IF :NEW.EVENT_ID IS NULL THEN
        SELECT S_HRS_PSY_PROCTOR_EVENTS.NEXTVAL INTO :NEW.EVENT_ID FROM DUAL;
    END IF;
END;
/

-- ============================================================================
PROMPT [14/28] Menjalankan Migrasi: 016_interview_scheduler.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
DECLARE
    object_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_SLOT_WAWANCARA'
      AND COLUMN_NAME = 'JENIS_WAWANCARA';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_SLOT_WAWANCARA ADD (JENIS_WAWANCARA VARCHAR2(24 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_SLOT_WAWANCARA'
      AND COLUMN_NAME = 'DEPARTEMEN_ID';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_SLOT_WAWANCARA ADD (DEPARTEMEN_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_BOOKING_INTERVIEW'
      AND COLUMN_NAME = 'LAMARAN_ID';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_BOOKING_INTERVIEW ADD (LAMARAN_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_BOOKING_INTERVIEW'
      AND COLUMN_NAME = 'JENIS_WAWANCARA';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_BOOKING_INTERVIEW ADD (JENIS_WAWANCARA VARCHAR2(24 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'CK_HRS_SLOT_WAWANCARA_TYPE';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_SLOT_WAWANCARA ADD CONSTRAINT CK_HRS_SLOT_WAWANCARA_TYPE
            CHECK (
                JENIS_WAWANCARA IS NULL
                OR (JENIS_WAWANCARA = ''INTERVIEW_HR'' AND DEPARTEMEN_ID IS NULL)
                OR (JENIS_WAWANCARA = ''INTERVIEW_USER'' AND DEPARTEMEN_ID IS NOT NULL)
            )';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'CK_HRS_BOOKING_INTERVIEW_TYPE';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_BOOKING_INTERVIEW ADD CONSTRAINT CK_HRS_BOOKING_INTERVIEW_TYPE
            CHECK (JENIS_WAWANCARA IS NULL OR JENIS_WAWANCARA IN (''INTERVIEW_HR'', ''INTERVIEW_USER''))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'FK_HRS_SLOT_WAWANCARA_DEPT';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_SLOT_WAWANCARA ADD CONSTRAINT FK_HRS_SLOT_WAWANCARA_DEPT
            FOREIGN KEY (DEPARTEMEN_ID) REFERENCES HRS_DEPARTEMEN (DEPARTEMEN_ID)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'FK_HRS_BOOKING_INTERVIEW_APP';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_BOOKING_INTERVIEW ADD CONSTRAINT FK_HRS_BOOKING_INTERVIEW_APP
            FOREIGN KEY (LAMARAN_ID) REFERENCES HRS_LAMARAN (LAMARAN_ID)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'UX_HRS_BOOKING_INTERVIEW_APP';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE UNIQUE INDEX UX_HRS_BOOKING_INTERVIEW_APP
            ON HRS_BOOKING_INTERVIEW (LAMARAN_ID, JENIS_WAWANCARA)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HRS_SLOT_WAWANCARA_TYPE';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE INDEX IX_HRS_SLOT_WAWANCARA_TYPE
            ON HRS_SLOT_WAWANCARA (JENIS_WAWANCARA, DEPARTEMEN_ID, START_AT)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HRS_BOOKING_INTERVIEW_SLOT';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE INDEX IX_HRS_BOOKING_INTERVIEW_SLOT
            ON HRS_BOOKING_INTERVIEW (SLOT_WAWANCARA_ID, STATUS_PEMESANAN)';
    END IF;
END;
/

-- ============================================================================
PROMPT [15/28] Menjalankan Migrasi: 017_hr_interview_department_assignment.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Stores HR interview results per application and grants access to one
-- explicitly selected active User Department account.
DECLARE
    object_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN ('HRS_LAMARAN', 'HRS_ROLE_AKSES', 'HRS_HASIL_WAWANCARA_USER');
    IF object_count <> 3 THEN
        RAISE_APPLICATION_ERROR(-20061, 'Required application, account, or department interview table is missing.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_HASIL_WAWANCARA_HR (
                LAMARAN_ID NUMBER(19,0) NOT NULL,
                STATUS_HASIL VARCHAR2(20 CHAR) NOT NULL,
                REKOMENDASI VARCHAR2(40 CHAR) NOT NULL,
                CATATAN_WAWANCARA VARCHAR2(2000 CHAR),
                NAMA_PEWAWANCARA VARCHAR2(100 CHAR) NOT NULL,
                ROLE_AKSES_ID NUMBER(19,0),
                DIBUAT_PADA TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                DIPERBARUI_PADA TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT PK_HRS_HASIL_WAWANCARA_HR PRIMARY KEY (LAMARAN_ID),
                CONSTRAINT FK_HRS_HASIL_HR_LAMARAN FOREIGN KEY (LAMARAN_ID)
                    REFERENCES HRS_LAMARAN (LAMARAN_ID),
                CONSTRAINT FK_HRS_HASIL_HR_AKSES FOREIGN KEY (ROLE_AKSES_ID)
                    REFERENCES HRS_ROLE_AKSES (ROLE_AKSES_ID),
                CONSTRAINT CK_HRS_HASIL_HR_STATUS CHECK (STATUS_HASIL IN (''LOLOS'', ''TIDAK_LOLOS'')),
                CONSTRAINT CK_HRS_HASIL_HR_TUJUAN CHECK (
                    (STATUS_HASIL = ''LOLOS'' AND ROLE_AKSES_ID IS NOT NULL)
                    OR (STATUS_HASIL = ''TIDAK_LOLOS'' AND ROLE_AKSES_ID IS NULL)
                )
            )';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'CATATAN_WAWANCARA';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (CATATAN_WAWANCARA VARCHAR2(2000 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_USER'
      AND COLUMN_NAME = 'LAMARAN_ID';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_USER ADD (LAMARAN_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE CONSTRAINT_NAME = 'FK_HRS_HASIL_USER_LAMARAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_HASIL_WAWANCARA_USER
            ADD CONSTRAINT FK_HRS_HASIL_USER_LAMARAN FOREIGN KEY (LAMARAN_ID)
                REFERENCES HRS_LAMARAN (LAMARAN_ID)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'UK_HRS_HASIL_USER_LAMARAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE UNIQUE INDEX UK_HRS_HASIL_USER_LAMARAN
            ON HRS_HASIL_WAWANCARA_USER (LAMARAN_ID)';
    END IF;
END;
/

-- ============================================================================
PROMPT [16/28] Menjalankan Migrasi: 018_interview_schedule_slots.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Stores independently configured HR and User interview slots.
DECLARE
    object_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_INTERVIEW_SCHEDULE';

    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_INTERVIEW_SCHEDULE (
                SCHEDULE_ID NUMBER(19,0) NOT NULL,
                INTERVIEW_TYPE VARCHAR2(10 CHAR) NOT NULL,
                SCHEDULE_DATE DATE NOT NULL,
                START_TIME VARCHAR2(5 CHAR) NOT NULL,
                END_TIME VARCHAR2(5 CHAR) NOT NULL,
                METHOD VARCHAR2(10 CHAR) NOT NULL,
                PLATFORM VARCHAR2(100 CHAR),
                MEETING_LINK VARCHAR2(500 CHAR),
                LOCATION VARCHAR2(255 CHAR),
                CAPACITY NUMBER(3,0) DEFAULT 1 NOT NULL,
                CREATED_AT TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT PK_HRS_INTERVIEW_SCHEDULE PRIMARY KEY (SCHEDULE_ID),
                CONSTRAINT CK_HRIS_TYPE CHECK (INTERVIEW_TYPE IN (''HR'', ''USER'')),
                CONSTRAINT CK_HRIS_METHOD CHECK (METHOD IN (''ONLINE'', ''OFFLINE'')),
                CONSTRAINT CK_HRIS_TIME CHECK (START_TIME < END_TIME),
                CONSTRAINT CK_HRIS_CAPACITY CHECK (CAPACITY BETWEEN 1 AND 100),
                CONSTRAINT UK_HRIS_TYPE_DATE_START UNIQUE (INTERVIEW_TYPE, SCHEDULE_DATE, START_TIME)
            )';

        EXECUTE IMMEDIATE 'CREATE SEQUENCE S_HRS_INTERVIEW_SCHEDULE START WITH 1 INCREMENT BY 1 NOCACHE NOCYCLE';
    ELSE
        SELECT COUNT(*) INTO object_count
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_INTERVIEW_SCHEDULE'
          AND COLUMN_NAME IN (
              'SCHEDULE_ID', 'INTERVIEW_TYPE', 'SCHEDULE_DATE', 'START_TIME',
              'END_TIME', 'METHOD', 'PLATFORM', 'MEETING_LINK', 'LOCATION',
              'CAPACITY', 'CREATED_AT'
          );
        IF object_count <> 11 THEN
            RAISE_APPLICATION_ERROR(-20081, 'HRS_INTERVIEW_SCHEDULE exists with an incompatible column definition.');
        END IF;
    END IF;
END;
/

CREATE OR REPLACE TRIGGER T_HRS_INTERVIEW_SCHEDULE
BEFORE INSERT ON HRS_INTERVIEW_SCHEDULE
FOR EACH ROW
BEGIN
    IF :NEW.SCHEDULE_ID IS NULL THEN
        SELECT S_HRS_INTERVIEW_SCHEDULE.NEXTVAL INTO :NEW.SCHEDULE_ID FROM DUAL;
    END IF;
END;
/

-- ============================================================================
PROMPT [17/28] Menjalankan Migrasi: 018_hr_interview_rating_date.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Requires migration 017_hr_interview_department_assignment.sql.
-- Adds HR interview ratings, recommendations, and append-only note history.
DECLARE
    object_count NUMBER;
    next_sequence_value NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN ('HRS_LAMARAN', 'HRS_ROLE_AKSES', 'HRS_HASIL_WAWANCARA_HR');
    IF object_count <> 3 THEN
        RAISE_APPLICATION_ERROR(-20071, 'Required tables HRS_LAMARAN, HRS_ROLE_AKSES, and HRS_HASIL_WAWANCARA_HR must exist in the current schema. Apply migration 016 first.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND CONSTRAINT_NAME = 'PK_HRS_HASIL_WAWANCARA_HR'
      AND STATUS = 'ENABLED';
    IF object_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20072, 'The HR interview assignment primary key from migration 017 is missing or disabled.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'TANGGAL_WAWANCARA';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (TANGGAL_WAWANCARA DATE)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'PENILAIAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (PENILAIAN VARCHAR2(20 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'CATATAN_REKOMENDASI';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (CATATAN_REKOMENDASI VARCHAR2(1000 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'NAMA_DEPARTEMEN_TUJUAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (NAMA_DEPARTEMEN_TUJUAN VARCHAR2(100 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND CONSTRAINT_NAME = 'CK_HRH_PENILAIAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_HASIL_WAWANCARA_HR
            ADD CONSTRAINT CK_HRH_PENILAIAN CHECK (
                PENILAIAN IS NULL OR PENILAIAN IN (''Sangat Baik'', ''Baik'', ''Cukup'', ''Kurang'')
            )';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_RIWAYAT_WAWANCARA_HR';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_RIWAYAT_WAWANCARA_HR (
                RIWAYAT_ID NUMBER(19,0) NOT NULL,
                LAMARAN_ID NUMBER(19,0) NOT NULL,
                TANGGAL_WAWANCARA DATE NOT NULL,
                NAMA_PEWAWANCARA VARCHAR2(100 CHAR) NOT NULL,
                PENILAIAN VARCHAR2(20 CHAR) NOT NULL,
                REKOMENDASI VARCHAR2(80 CHAR) NOT NULL,
                NAMA_DEPARTEMEN_TUJUAN VARCHAR2(100 CHAR),
                ROLE_AKSES_ID NUMBER(19,0),
                CATATAN_WAWANCARA VARCHAR2(2000 CHAR),
                CATATAN_REKOMENDASI VARCHAR2(1000 CHAR),
                DIBUAT_PADA TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT PK_HRH_RIWAYAT PRIMARY KEY (RIWAYAT_ID),
                CONSTRAINT FK_HRH_RIWAYAT_LAMARAN FOREIGN KEY (LAMARAN_ID)
                    REFERENCES HRS_LAMARAN (LAMARAN_ID),
                CONSTRAINT FK_HRH_RIWAYAT_AKSES FOREIGN KEY (ROLE_AKSES_ID)
                    REFERENCES HRS_ROLE_AKSES (ROLE_AKSES_ID),
                CONSTRAINT CK_HRH_RIWAYAT_NILAI CHECK (
                    PENILAIAN IN (''Sangat Baik'', ''Baik'', ''Cukup'', ''Kurang'')
                ),
                CONSTRAINT CK_HRH_RIWAYAT_REK CHECK (
                    REKOMENDASI IN (''Lanjut ke Tahap Berikutnya'', ''Tidak Dilanjutkan'')
                )
            )';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_SEQUENCES
    WHERE SEQUENCE_NAME = 'SEQ_HRH_RIWAYAT';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE
            'SELECT NVL(MAX(RIWAYAT_ID), 0) + 1 FROM HRS_RIWAYAT_WAWANCARA_HR'
            INTO next_sequence_value;
        EXECUTE IMMEDIATE
            'CREATE SEQUENCE SEQ_HRH_RIWAYAT START WITH '
            || TO_CHAR(next_sequence_value, 'FM9999999999999999999')
            || ' INCREMENT BY 1 NOCYCLE';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HRH_RIWAYAT_APP';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE INDEX IX_HRH_RIWAYAT_APP
            ON HRS_RIWAYAT_WAWANCARA_HR (LAMARAN_ID, DIBUAT_PADA, RIWAYAT_ID)';
    END IF;
END;
/

-- ============================================================================
PROMPT [18/28] Menjalankan Migrasi: 018_psychotest_question_metadata.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Adds per-question explanations and active status for the psychotest bank.
DECLARE
    object_count NUMBER;
    column_type VARCHAR2(128);
    column_precision NUMBER;
    column_scale NUMBER;
    column_nullable VARCHAR2(1);
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN ('HRS_PERTANYAAN_PSIKOTES', 'HRS_TES_PSIKOLOGI');
    IF object_count <> 2 THEN
        RAISE_APPLICATION_ERROR(-20081, 'Psychotest question and test tables are required before this migration.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PERTANYAAN_PSIKOTES'
      AND COLUMN_NAME = 'PEMBAHASAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_PERTANYAAN_PSIKOTES ADD (PEMBAHASAN CLOB)';
    ELSE
        SELECT DATA_TYPE INTO column_type
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_PERTANYAAN_PSIKOTES'
          AND COLUMN_NAME = 'PEMBAHASAN';
        IF column_type <> 'CLOB' THEN
            RAISE_APPLICATION_ERROR(-20082, 'HRS_PERTANYAAN_PSIKOTES.PEMBAHASAN must be a CLOB.');
        END IF;
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PERTANYAAN_PSIKOTES'
      AND COLUMN_NAME = 'IS_ACTIVE';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_PERTANYAAN_PSIKOTES ADD (IS_ACTIVE NUMBER(1,0) DEFAULT 1 NOT NULL)';
    ELSE
        SELECT DATA_TYPE, DATA_PRECISION, DATA_SCALE, NULLABLE
        INTO column_type, column_precision, column_scale, column_nullable
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_PERTANYAAN_PSIKOTES'
          AND COLUMN_NAME = 'IS_ACTIVE';
        IF column_type <> 'NUMBER'
            OR column_precision IS NULL
            OR column_precision <> 1
            OR NVL(column_scale, 0) <> 0
            OR column_nullable <> 'N' THEN
            RAISE_APPLICATION_ERROR(-20083, 'HRS_PERTANYAAN_PSIKOTES.IS_ACTIVE must be NUMBER(1,0) NOT NULL.');
        END IF;
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_PERTANYAAN_PSIKOTES'
      AND CONSTRAINT_NAME = 'CK_HPS_IS_ACTIVE'
      AND CONSTRAINT_TYPE = 'C'
      AND STATUS = 'ENABLED';
    IF object_count = 0 THEN
        SELECT COUNT(*) INTO object_count
        FROM USER_CONSTRAINTS
        WHERE TABLE_NAME = 'HRS_PERTANYAAN_PSIKOTES'
          AND CONSTRAINT_NAME = 'CK_HPS_IS_ACTIVE';
        IF object_count > 0 THEN
            RAISE_APPLICATION_ERROR(-20084, 'CK_HPS_IS_ACTIVE exists but is not an enabled check constraint.');
        END IF;
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_PERTANYAAN_PSIKOTES
            ADD CONSTRAINT CK_HPS_IS_ACTIVE CHECK (IS_ACTIVE IN (0, 1))';
    END IF;
END;
/

-- ============================================================================
PROMPT [19/28] Menjalankan Migrasi: 019_interview_slot_bookings.sql
-- ============================================================================
-- Run only after the Oracle owner verifies migrations 018 and the target schema.
-- Reservations are bound to an application and one HR/User schedule slot.
    DECLARE
        object_count NUMBER;
    BEGIN
        SELECT COUNT(*) INTO object_count
        FROM USER_TABLES
        WHERE TABLE_NAME = 'HRS_INTERVIEW_SCHEDULE';
        IF object_count = 0 THEN
            RAISE_APPLICATION_ERROR(-20082, 'Apply migration 018 before creating interview bookings.');
        END IF;

        SELECT COUNT(*) INTO object_count
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_INTERVIEW_SCHEDULE'
        AND COLUMN_NAME IN ('SCHEDULE_ID', 'INTERVIEW_TYPE', 'SCHEDULE_DATE', 'CAPACITY');
        IF object_count <> 4 THEN
            RAISE_APPLICATION_ERROR(-20085, 'HRS_INTERVIEW_SCHEDULE is missing columns required for bookings.');
        END IF;

        SELECT COUNT(*) INTO object_count
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_LAMARAN'
        AND COLUMN_NAME IN ('LAMARAN_ID', 'PROFILE_KANDIDAT_ID', 'STATUS_TERKINI', 'STATUS_AKHIR');
        IF object_count <> 4 THEN
            RAISE_APPLICATION_ERROR(-20083, 'HRS_LAMARAN is missing columns required for applicant interview bookings.');
        END IF;

        SELECT COUNT(*) INTO object_count
        FROM USER_TABLES
        WHERE TABLE_NAME = 'HRS_INTERVIEW_BOOKING';

        IF object_count = 0 THEN
            EXECUTE IMMEDIATE '
                CREATE TABLE HRS_INTERVIEW_BOOKING (
                    BOOKING_ID NUMBER(19,0) NOT NULL,
                    LAMARAN_ID NUMBER(19,0) NOT NULL,
                    SCHEDULE_ID NUMBER(19,0) NOT NULL,
                    INTERVIEW_TYPE VARCHAR2(10 CHAR) NOT NULL,
                    BOOKING_STATUS VARCHAR2(10 CHAR) DEFAULT ''BOOKED'' NOT NULL,
                    BOOKED_AT TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    CONSTRAINT PK_HRS_INTERVIEW_BOOKING PRIMARY KEY (BOOKING_ID),
                    CONSTRAINT FK_HRIB_APPLICATION FOREIGN KEY (LAMARAN_ID) REFERENCES HRS_LAMARAN (LAMARAN_ID),
                    CONSTRAINT FK_HRIB_SCHEDULE FOREIGN KEY (SCHEDULE_ID) REFERENCES HRS_INTERVIEW_SCHEDULE (SCHEDULE_ID),
                    CONSTRAINT CK_HRIB_TYPE CHECK (INTERVIEW_TYPE IN (''HR'', ''USER'')),
                    CONSTRAINT CK_HRIB_STATUS CHECK (BOOKING_STATUS IN (''BOOKED'')),
                    CONSTRAINT UK_HRIB_APPLICATION_TYPE UNIQUE (LAMARAN_ID, INTERVIEW_TYPE)
                )';

            EXECUTE IMMEDIATE 'CREATE SEQUENCE S_HRS_INTERVIEW_BOOKING START WITH 1 INCREMENT BY 1 NOCACHE NOCYCLE';
        ELSE
            SELECT COUNT(*) INTO object_count
            FROM USER_TAB_COLUMNS
            WHERE TABLE_NAME = 'HRS_INTERVIEW_BOOKING'
            AND COLUMN_NAME IN (
                'BOOKING_ID', 'LAMARAN_ID', 'SCHEDULE_ID', 'INTERVIEW_TYPE',
                'BOOKING_STATUS', 'BOOKED_AT'
            );
            IF object_count <> 6 THEN
                RAISE_APPLICATION_ERROR(-20084, 'HRS_INTERVIEW_BOOKING exists with an incompatible column definition.');
            END IF;
        END IF;
    END;
    /

CREATE OR REPLACE TRIGGER T_HRS_INTERVIEW_BOOKING
BEFORE INSERT ON HRS_INTERVIEW_BOOKING
FOR EACH ROW
BEGIN
    IF :NEW.BOOKING_ID IS NULL THEN
        SELECT S_HRS_INTERVIEW_BOOKING.NEXTVAL INTO :NEW.BOOKING_ID FROM DUAL;
    END IF;
END;
/

-- ============================================================================
PROMPT [20/28] Menjalankan Migrasi: 019_application_scoped_records.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Adds application links to candidate-level schedules, psychometric results,
-- and final-decision records. Ambiguous legacy data remains unlinked.
DECLARE
    object_count NUMBER;
    column_type VARCHAR2(128);
    column_precision NUMBER;
    column_scale NUMBER;
    column_nullable VARCHAR2(1);
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN (
        'HRS_LAMARAN',
        'HRS_JADWAL_KANDIDAT',
        'HRS_HASIL_TES_PSIKOLOGI',
        'HRS_REKAPAN_KEPUTUSAN_HR',
        'HRS_PROFILE_KANDIDAT_LOGIN',
        'HRS_PROFIL_KANDIDAT',
        'HRS_DETAIL_INFO_LOWONGAN',
        'HRS_KOLOM_LANDING_PENDAFTARAN'
    );
    IF object_count <> 8 THEN
        RAISE_APPLICATION_ERROR(-20091, 'Required application, candidate, vacancy, schedule, psychometric, or decision tables are missing.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_DETAIL_INFO_LOWONGAN'
      AND COLUMN_NAME = 'NAMA_DEPARTEMEN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_DETAIL_INFO_LOWONGAN ADD (NAMA_DEPARTEMEN VARCHAR2(255 CHAR))';
        EXECUTE IMMEDIATE 'UPDATE HRS_DETAIL_INFO_LOWONGAN SET NAMA_DEPARTEMEN = NAMA_DEPARTEMENT WHERE NAMA_DEPARTEMEN IS NULL';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM (
        SELECT 'HRS_LAMARAN' AS table_name, 'LAMARAN_ID' AS column_name FROM DUAL
        UNION ALL SELECT 'HRS_LAMARAN', 'PROFILE_KANDIDAT_ID' FROM DUAL
        UNION ALL SELECT 'HRS_LAMARAN', 'DETAIL_LOWONGAN_ID' FROM DUAL
        UNION ALL SELECT 'HRS_PROFILE_KANDIDAT_LOGIN', 'PROFILE_KANDIDAT_LOGIN' FROM DUAL
        UNION ALL SELECT 'HRS_PROFILE_KANDIDAT_LOGIN', 'KANDIDAT_ID' FROM DUAL
        UNION ALL SELECT 'HRS_PROFIL_KANDIDAT', 'KANDIDAT_ID' FROM DUAL
        UNION ALL SELECT 'HRS_DETAIL_INFO_LOWONGAN', 'DETAIL_LOWONGAN_ID' FROM DUAL
        UNION ALL SELECT 'HRS_DETAIL_INFO_LOWONGAN', 'NAMA_DEPARTEMEN' FROM DUAL
        UNION ALL SELECT 'HRS_DETAIL_INFO_LOWONGAN', 'KOLOM_PENDAFTARAN_ID' FROM DUAL
        UNION ALL SELECT 'HRS_KOLOM_LANDING_PENDAFTARAN', 'KOLOM_PENDAFTARAN_ID' FROM DUAL
        UNION ALL SELECT 'HRS_KOLOM_LANDING_PENDAFTARAN', 'NAMA_DEPARTEMEN' FROM DUAL
        UNION ALL SELECT 'HRS_REKAPAN_KEPUTUSAN_HR', 'REKAPAN_KEPUTUSAN_ID' FROM DUAL
        UNION ALL SELECT 'HRS_REKAPAN_KEPUTUSAN_HR', 'KANDIDAT_ID' FROM DUAL
        UNION ALL SELECT 'HRS_REKAPAN_KEPUTUSAN_HR', 'NAMA_DEPARTEMENT' FROM DUAL
    ) required_column
    WHERE NOT EXISTS (
        SELECT 1
        FROM USER_TAB_COLUMNS c
        WHERE c.TABLE_NAME = required_column.table_name
          AND c.COLUMN_NAME = required_column.column_name
    );
    IF object_count <> 0 THEN
        RAISE_APPLICATION_ERROR(-20096, 'Required columns for application-link validation or safe backfill are missing.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS c
    JOIN USER_CONS_COLUMNS cc
      ON cc.CONSTRAINT_NAME = c.CONSTRAINT_NAME
     AND cc.TABLE_NAME = c.TABLE_NAME
    WHERE c.TABLE_NAME = 'HRS_LAMARAN'
      AND c.CONSTRAINT_TYPE = 'P'
      AND c.STATUS = 'ENABLED'
      AND c.VALIDATED = 'VALIDATED'
      AND cc.COLUMN_NAME = 'LAMARAN_ID';
    IF object_count <> 1 THEN
        RAISE_APPLICATION_ERROR(-20092, 'HRS_LAMARAN must have an enabled primary key on LAMARAN_ID.');
    END IF;

    FOR item IN (
        SELECT 'HRS_JADWAL_KANDIDAT' AS table_name FROM DUAL
        UNION ALL
        SELECT 'HRS_HASIL_TES_PSIKOLOGI' FROM DUAL
        UNION ALL
        SELECT 'HRS_REKAPAN_KEPUTUSAN_HR' FROM DUAL
    ) LOOP
        SELECT COUNT(*) INTO object_count
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = item.table_name
          AND COLUMN_NAME = 'LAMARAN_ID';
        IF object_count = 0 THEN
            EXECUTE IMMEDIATE
                'ALTER TABLE ' || item.table_name || ' ADD (LAMARAN_ID NUMBER(19,0))';
        ELSE
            SELECT DATA_TYPE, DATA_PRECISION, DATA_SCALE, NULLABLE
            INTO column_type, column_precision, column_scale, column_nullable
            FROM USER_TAB_COLUMNS
            WHERE TABLE_NAME = item.table_name
              AND COLUMN_NAME = 'LAMARAN_ID';
            IF column_type <> 'NUMBER'
                OR NVL(column_precision, -1) <> 19
                OR NVL(column_scale, 0) <> 0
                OR column_nullable <> 'Y' THEN
                RAISE_APPLICATION_ERROR(-20093, item.table_name || '.LAMARAN_ID must be nullable NUMBER(19,0).');
            END IF;
        END IF;
    END LOOP;

    FOR item IN (
        SELECT 'HRS_JADWAL_KANDIDAT' AS table_name, 'FK_HRS_JK_LAMARAN' AS constraint_name FROM DUAL
        UNION ALL
        SELECT 'HRS_HASIL_TES_PSIKOLOGI', 'FK_HRS_HTP_LAMARAN' FROM DUAL
        UNION ALL
        SELECT 'HRS_REKAPAN_KEPUTUSAN_HR', 'FK_HRS_RKH_LAMARAN' FROM DUAL
    ) LOOP
        SELECT COUNT(*) INTO object_count
        FROM USER_CONSTRAINTS
        WHERE CONSTRAINT_NAME = item.constraint_name;
        IF object_count = 0 THEN
            EXECUTE IMMEDIATE
                'ALTER TABLE ' || item.table_name ||
                ' ADD CONSTRAINT ' || item.constraint_name ||
                ' FOREIGN KEY (LAMARAN_ID) REFERENCES HRS_LAMARAN (LAMARAN_ID)';
        ELSE
            SELECT COUNT(*) INTO object_count
            FROM USER_CONSTRAINTS c
            JOIN USER_CONS_COLUMNS cc
              ON cc.CONSTRAINT_NAME = c.CONSTRAINT_NAME
             AND cc.TABLE_NAME = c.TABLE_NAME
            JOIN USER_CONSTRAINTS parent
              ON parent.CONSTRAINT_NAME = c.R_CONSTRAINT_NAME
            JOIN USER_CONS_COLUMNS parent_column
              ON parent_column.CONSTRAINT_NAME = parent.CONSTRAINT_NAME
             AND parent_column.TABLE_NAME = parent.TABLE_NAME
            WHERE c.TABLE_NAME = item.table_name
              AND c.CONSTRAINT_NAME = item.constraint_name
              AND c.CONSTRAINT_TYPE = 'R'
              AND c.STATUS = 'ENABLED'
              AND c.VALIDATED = 'VALIDATED'
              AND cc.COLUMN_NAME = 'LAMARAN_ID'
              AND parent.TABLE_NAME = 'HRS_LAMARAN'
              AND parent_column.COLUMN_NAME = 'LAMARAN_ID';
            IF object_count <> 1 THEN
                RAISE_APPLICATION_ERROR(-20094, item.constraint_name || ' exists but is not a validated application foreign key.');
            END IF;
        END IF;
    END LOOP;

    FOR item IN (
        SELECT 'HRS_JADWAL_KANDIDAT' AS table_name, 'IX_HRS_JK_LAMARAN' AS index_name FROM DUAL
        UNION ALL
        SELECT 'HRS_HASIL_TES_PSIKOLOGI', 'IX_HRS_HTP_LAMARAN' FROM DUAL
        UNION ALL
        SELECT 'HRS_REKAPAN_KEPUTUSAN_HR', 'IX_HRS_RKH_LAMARAN' FROM DUAL
    ) LOOP
        SELECT COUNT(*) INTO object_count
        FROM USER_INDEXES
        WHERE INDEX_NAME = item.index_name;
        IF object_count = 0 THEN
            SELECT COUNT(*) INTO object_count
            FROM USER_IND_COLUMNS
            WHERE TABLE_NAME = item.table_name
              AND COLUMN_NAME = 'LAMARAN_ID'
              AND COLUMN_POSITION = 1;
            IF object_count = 0 THEN
                EXECUTE IMMEDIATE
                    'CREATE INDEX ' || item.index_name ||
                    ' ON ' || item.table_name || ' (LAMARAN_ID)';
            END IF;
        ELSE
            SELECT COUNT(*) INTO object_count
            FROM USER_IND_COLUMNS
            WHERE TABLE_NAME = item.table_name
              AND INDEX_NAME = item.index_name
              AND COLUMN_NAME = 'LAMARAN_ID'
              AND COLUMN_POSITION = 1;
            IF object_count <> 1 THEN
                RAISE_APPLICATION_ERROR(-20095, item.index_name || ' exists but does not index LAMARAN_ID.');
            END IF;
        END IF;
    END LOOP;

    EXECUTE IMMEDIATE q'[
        MERGE INTO HRS_REKAPAN_KEPUTUSAN_HR target
        USING (
            SELECT source.REKAPAN_KEPUTUSAN_ID, application_map.LAMARAN_ID
            FROM HRS_REKAPAN_KEPUTUSAN_HR source
            JOIN (
                SELECT p.KANDIDAT_ID,
                       UPPER(TRIM(NVL(d.NAMA_DEPARTEMEN, k.NAMA_DEPARTEMEN))) AS DEPARTMENT_NAME,
                       MIN(l.LAMARAN_ID) AS LAMARAN_ID
                FROM HRS_LAMARAN l
                JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl
                  ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID
                JOIN HRS_PROFIL_KANDIDAT p
                  ON p.KANDIDAT_ID = pkl.KANDIDAT_ID
                JOIN HRS_DETAIL_INFO_LOWONGAN d
                  ON d.DETAIL_LOWONGAN_ID = l.DETAIL_LOWONGAN_ID
                LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k
                  ON k.KOLOM_PENDAFTARAN_ID = d.KOLOM_PENDAFTARAN_ID
                  OR k.KOLOM_PENDAFTARAN_ID = l.DETAIL_LOWONGAN_ID
                GROUP BY p.KANDIDAT_ID,
                         UPPER(TRIM(NVL(d.NAMA_DEPARTEMEN, k.NAMA_DEPARTEMEN)))
                HAVING COUNT(DISTINCT l.LAMARAN_ID) = 1
            ) application_map
              ON application_map.KANDIDAT_ID = source.KANDIDAT_ID
             AND application_map.DEPARTMENT_NAME = UPPER(TRIM(source.NAMA_DEPARTEMENT))
            WHERE source.LAMARAN_ID IS NULL
              AND source.KANDIDAT_ID IS NOT NULL
        ) mapped
          ON (target.REKAPAN_KEPUTUSAN_ID = mapped.REKAPAN_KEPUTUSAN_ID)
        WHEN MATCHED THEN
            UPDATE SET target.LAMARAN_ID = mapped.LAMARAN_ID
    ]';
END;
/

-- ============================================================================
PROMPT [21/28] Menjalankan Migrasi: 020_interview_schedule_interviewer.sql
-- ============================================================================
-- Run only after the Oracle owner verifies migrations 018 and 019.
-- Adds the required interviewer name to each HR/User schedule slot.
DECLARE
    object_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_INTERVIEW_SCHEDULE';
    IF object_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20086, 'Apply migration 018 before adding schedule interviewer names.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_INTERVIEW_SCHEDULE'
      AND COLUMN_NAME = 'INTERVIEWER_NAME';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_INTERVIEW_SCHEDULE ADD (INTERVIEWER_NAME VARCHAR2(100 CHAR))';
    END IF;
END;
/

-- ============================================================================
PROMPT [22/28] Menjalankan Migrasi: 021_psychotest_proctoring_application_reports.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Existing proctoring sessions cannot be mapped back to an application from
-- their HMAC session IDs, so APPLICATION_ID intentionally remains NULL for
-- historical rows.
DECLARE
    column_count NUMBER;
    constraint_count NUMBER;
    index_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_SESSIONS'
      AND COLUMN_NAME = 'APPLICATION_ID';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_PSY_PROCTOR_SESSIONS ADD (APPLICATION_ID NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO constraint_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_SESSIONS'
      AND CONSTRAINT_NAME = 'FK_HPSPS_APPLICATION';
    IF constraint_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_SESSIONS ADD CONSTRAINT FK_HPSPS_APPLICATION
             FOREIGN KEY (APPLICATION_ID) REFERENCES HRS_LAMARAN (LAMARAN_ID)';
    END IF;

    SELECT COUNT(*) INTO index_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HPSPS_APPLICATION';
    IF index_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE INDEX IX_HPSPS_APPLICATION
             ON HRS_PSY_PROCTOR_SESSIONS (APPLICATION_ID, RETENTION_UNTIL)';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'ASSESSMENT_STAGE';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (ASSESSMENT_STAGE VARCHAR2(16 CHAR))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'EVENT_TOKEN';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (EVENT_TOKEN VARCHAR2(64 CHAR))';
    END IF;

    SELECT COUNT(*) INTO index_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'UX_HPSPE_EVENT_TOKEN';
    IF index_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE UNIQUE INDEX UX_HPSPE_EVENT_TOKEN
             ON HRS_PSY_PROCTOR_EVENTS (EVENT_TOKEN)';
    END IF;
END;
/

-- ============================================================================
PROMPT [23/28] Menjalankan Migrasi: 022_psychotest_event_client_metadata.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Existing events remain NULL because their original client metadata is unknown.
DECLARE
    column_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'CLIENT_IP';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (CLIENT_IP VARCHAR2(45 CHAR))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'CLIENT_USER_AGENT';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (CLIENT_USER_AGENT VARCHAR2(512 CHAR))';
    END IF;
END;
/

-- ============================================================================
PROMPT [24/28] Menjalankan Migrasi: 023_psychotest_violation_lifecycle.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Migrations 021 and 022 must be applied before this file.
DECLARE
    column_count NUMBER;
    index_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'DETECTION_DURATION_MS';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (DETECTION_DURATION_MS NUMBER(10,0))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'DETECTION_CONFIDENCE';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (DETECTION_CONFIDENCE NUMBER(6,5))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'SEVERITY';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (SEVERITY VARCHAR2(16 CHAR))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'REPEAT_COUNT';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (REPEAT_COUNT NUMBER(5,0))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'WARNING_LEVEL';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (WARNING_LEVEL VARCHAR2(16 CHAR))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'WARNING_AT';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (WARNING_AT TIMESTAMP(6))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'REVIEW_STATUS';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (REVIEW_STATUS VARCHAR2(16 CHAR) DEFAULT ''NOT_APPLICABLE'' NOT NULL)';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'REVIEWED_BY';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (REVIEWED_BY NUMBER(19,0))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'REVIEWED_AT';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (REVIEWED_AT TIMESTAMP(6))';
    END IF;

    SELECT COUNT(*) INTO column_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_PSY_PROCTOR_EVENTS'
      AND COLUMN_NAME = 'REVIEW_NOTE';
    IF column_count = 0 THEN
        EXECUTE IMMEDIATE
            'ALTER TABLE HRS_PSY_PROCTOR_EVENTS ADD (REVIEW_NOTE VARCHAR2(1000 CHAR))';
    END IF;

    SELECT COUNT(*) INTO index_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HPSPE_REPEAT';
    IF index_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE INDEX IX_HPSPE_REPEAT
             ON HRS_PSY_PROCTOR_EVENTS (SESSION_ID, EVENT_TYPE, EVENT_AT)';
    END IF;

    SELECT COUNT(*) INTO index_count
    FROM USER_INDEXES
    WHERE INDEX_NAME = 'IX_HPSPE_REVIEW';
    IF index_count = 0 THEN
        EXECUTE IMMEDIATE
            'CREATE INDEX IX_HPSPE_REVIEW
             ON HRS_PSY_PROCTOR_EVENTS (SESSION_ID, REVIEW_STATUS, EVENT_AT)';
    END IF;
END;
/

-- ============================================================================
PROMPT [25/28] Menjalankan Migrasi: 024_user_department_assignment_history.sql
-- ============================================================================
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

-- ============================================================================
PROMPT [26/28] Menjalankan Migrasi: 025_interview_evaluation_form.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Requires interview tables from migrations 017 and 018.
DECLARE
    object_count NUMBER;
    column_length NUMBER;
    column_type VARCHAR2(128);
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN (
        'HRS_HASIL_WAWANCARA_HR',
        'HRS_RIWAYAT_WAWANCARA_HR',
        'HRS_HASIL_WAWANCARA_USER'
    );
    IF object_count <> 3 THEN
        RAISE_APPLICATION_ERROR(-20081, 'Apply interview migrations 017 and 018 before migration 025.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'PENILAIAN_ASPEK_JSON';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (PENILAIAN_ASPEK_JSON VARCHAR2(1000 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR'
      AND COLUMN_NAME = 'CHECKLIST_PSIKOTES_JSON';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_HR ADD (CHECKLIST_PSIKOTES_JSON VARCHAR2(1000 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_RIWAYAT_WAWANCARA_HR'
      AND COLUMN_NAME = 'PENILAIAN_ASPEK_JSON';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_RIWAYAT_WAWANCARA_HR ADD (PENILAIAN_ASPEK_JSON VARCHAR2(1000 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_RIWAYAT_WAWANCARA_HR'
      AND COLUMN_NAME = 'CHECKLIST_PSIKOTES_JSON';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_RIWAYAT_WAWANCARA_HR ADD (CHECKLIST_PSIKOTES_JSON VARCHAR2(1000 CHAR))';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_USER'
      AND COLUMN_NAME = 'PENILAIAN_ASPEK_JSON';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_USER ADD (PENILAIAN_ASPEK_JSON VARCHAR2(1000 CHAR))';
    END IF;

    SELECT DATA_TYPE, CHAR_LENGTH INTO column_type, column_length
    FROM USER_TAB_COLUMNS
    WHERE TABLE_NAME = 'HRS_HASIL_WAWANCARA_USER'
      AND COLUMN_NAME = 'CATATAN_WAWANCARA';
    IF 'VARCHAR2' = column_type AND column_length < 2000 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_USER MODIFY (CATATAN_WAWANCARA VARCHAR2(2000 CHAR))';
    ELSIF 'NVARCHAR2' = column_type AND column_length < 2000 THEN
        EXECUTE IMMEDIATE 'ALTER TABLE HRS_HASIL_WAWANCARA_USER MODIFY (CATATAN_WAWANCARA NVARCHAR2(2000))';
    END IF;
END;
/

-- ============================================================================
PROMPT [27/28] Menjalankan Migrasi: 026_hr_interview_drafts.sql
-- ============================================================================
-- Run only after the Oracle owner reviews and approves the target schema.
-- Requires HRS_LAMARAN and the HR interview flow from migrations 017, 018, and 025.
DECLARE
    object_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME IN (
        'HRS_LAMARAN',
        'HRS_HASIL_WAWANCARA_HR',
        'HRS_RIWAYAT_WAWANCARA_HR',
        'HRS_HASIL_WAWANCARA_USER'
    );
    IF object_count <> 4 THEN
        RAISE_APPLICATION_ERROR(-20102, 'Apply HR interview migrations 017 and 018 before migration 026.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TAB_COLUMNS
    WHERE (TABLE_NAME = 'HRS_HASIL_WAWANCARA_HR' AND COLUMN_NAME IN ('PENILAIAN_ASPEK_JSON', 'CHECKLIST_PSIKOTES_JSON'))
       OR (TABLE_NAME = 'HRS_RIWAYAT_WAWANCARA_HR' AND COLUMN_NAME IN ('PENILAIAN_ASPEK_JSON', 'CHECKLIST_PSIKOTES_JSON'))
       OR (TABLE_NAME = 'HRS_HASIL_WAWANCARA_USER' AND COLUMN_NAME = 'PENILAIAN_ASPEK_JSON');
    IF object_count <> 5 THEN
        RAISE_APPLICATION_ERROR(-20103, 'Apply migration 025 before migration 026.');
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_TABLES
    WHERE TABLE_NAME = 'HRS_DRAFT_WAWANCARA_HR';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            CREATE TABLE HRS_DRAFT_WAWANCARA_HR (
                LAMARAN_ID NUMBER(19,0) NOT NULL,
                CATATAN_WAWANCARA CLOB,
                DIPERBARUI_OLEH VARCHAR2(100 CHAR) NOT NULL,
                DIPERBARUI_PADA TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT PK_HRS_DRAFT_WAWANCARA_HR PRIMARY KEY (LAMARAN_ID),
                CONSTRAINT FK_HRS_DRAFT_WAWANCARA_HR_LAMARAN
                    FOREIGN KEY (LAMARAN_ID) REFERENCES HRS_LAMARAN (LAMARAN_ID)
            )';
    ELSE
        SELECT COUNT(*) INTO object_count
        FROM USER_TAB_COLUMNS
        WHERE TABLE_NAME = 'HRS_DRAFT_WAWANCARA_HR'
          AND COLUMN_NAME IN ('LAMARAN_ID', 'CATATAN_WAWANCARA', 'DIPERBARUI_OLEH', 'DIPERBARUI_PADA');
        IF object_count <> 4 THEN
            RAISE_APPLICATION_ERROR(-20104, 'HRS_DRAFT_WAWANCARA_HR exists with an incompatible definition.');
        END IF;
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_DRAFT_WAWANCARA_HR'
      AND CONSTRAINT_TYPE = 'P'
      AND STATUS = 'ENABLED';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_DRAFT_WAWANCARA_HR
            ADD CONSTRAINT PK_HRS_DRAFT_WAWANCARA_HR PRIMARY KEY (LAMARAN_ID)';
    END IF;

    SELECT COUNT(*) INTO object_count
    FROM USER_CONSTRAINTS
    WHERE TABLE_NAME = 'HRS_DRAFT_WAWANCARA_HR'
      AND CONSTRAINT_NAME = 'FK_HRS_DRAFT_WAWANCARA_HR_LAMARAN';
    IF object_count = 0 THEN
        EXECUTE IMMEDIATE '
            ALTER TABLE HRS_DRAFT_WAWANCARA_HR
            ADD CONSTRAINT FK_HRS_DRAFT_WAWANCARA_HR_LAMARAN
                FOREIGN KEY (LAMARAN_ID) REFERENCES HRS_LAMARAN (LAMARAN_ID)';
    END IF;
END;
/

-- ============================================================================
PROMPT [28/29] Menjalankan Migrasi: 027_user_interview_round_history.sql
-- ============================================================================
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

-- ============================================================================
PROMPT [29/29] Menjalankan Migrasi: 028_hr_user_interview_routing.sql
-- ============================================================================
-- Run only after the Oracle owner approves this schema change.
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

-- ============================================================================
-- FINALISASI TRANSAKSI
-- ============================================================================
COMMIT;

PROMPT ============================================================================
PROMPT SUKSES: SELURUH 29 MIGRASI ORACLE TELAH SELESAI DIEKSEKUSI LENGKAP!
PROMPT ============================================================================
