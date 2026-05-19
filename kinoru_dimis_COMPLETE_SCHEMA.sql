-- ============================================================
-- KINORU DISPENSARY INFORMATION MANAGEMENT SYSTEM
-- MySQL Database Schema - COMPLETE PRODUCTION SCHEMA
-- Version: 1.0.0
-- Architect: Senior Healthcare DB Architect
-- ============================================================
-- Encoding & Engine defaults
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- SECTION 1: LOOKUP / REFERENCE TABLES
-- ============================================================

-- ------------------------------------------------------------
-- Table: blood_groups
-- Purpose: Reference table for patient blood groups (ABO + Rh)
-- ------------------------------------------------------------
CREATE TABLE blood_groups (
    id        TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code      VARCHAR(3)       NOT NULL COMMENT 'e.g. A+, O-',
    label     VARCHAR(10)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_blood_groups_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reference: ABO + Rh blood groups';

-- ------------------------------------------------------------
-- Table: marital_statuses
-- Purpose: Reference table for marital status options
-- ------------------------------------------------------------
CREATE TABLE marital_statuses (
    id    TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    label VARCHAR(30)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_marital_statuses_label (label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reference: marital status options';

-- ------------------------------------------------------------
-- Table: counties
-- Purpose: Kenyan counties (47 counties)
-- ------------------------------------------------------------
CREATE TABLE counties (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    county_code VARCHAR(5)       NOT NULL COMMENT 'e.g. 001 = Mombasa',
    county_name VARCHAR(60)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_counties_code (county_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reference: 47 Kenyan counties';

-- ------------------------------------------------------------
-- Table: subcounties
-- Purpose: Kenyan sub-counties linked to county
-- ------------------------------------------------------------
CREATE TABLE subcounties (
    id            SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    county_id     TINYINT UNSIGNED  NOT NULL,
    subcounty_name VARCHAR(80)      NOT NULL,
    PRIMARY KEY (id),
    KEY idx_subcounties_county (county_id),
    CONSTRAINT fk_subcounties_county FOREIGN KEY (county_id)
        REFERENCES counties (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reference: sub-counties keyed to counties';

-- ============================================================
-- SECTION 2: DEPARTMENTS
-- ============================================================

-- ------------------------------------------------------------
-- Table: departments
-- Purpose: Clinical and administrative departments; drives
--          workflow sequencing (workflow_order).
-- ------------------------------------------------------------
CREATE TABLE departments (
    id              TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_code VARCHAR(10)      NOT NULL COMMENT 'Short code e.g. REC, TRI, CON',
    department_name VARCHAR(80)      NOT NULL,
    description     TEXT,
    workflow_order  TINYINT UNSIGNED NOT NULL DEFAULT 99
                        COMMENT 'Lower = earlier in patient flow',
    is_active       TINYINT(1)       NOT NULL DEFAULT 1,
    created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_departments_code (department_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Master list of dispensary departments';

-- ============================================================
-- SECTION 3: RBAC — ROLES, PERMISSIONS, MAPPINGS
-- ============================================================

-- ------------------------------------------------------------
-- Table: roles
-- Purpose: System roles assigned to user accounts
-- ------------------------------------------------------------
CREATE TABLE roles (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_name   VARCHAR(60)      NOT NULL,
    description TEXT,
    is_active   TINYINT(1)       NOT NULL DEFAULT 1,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_name (role_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='RBAC: system roles';

-- ------------------------------------------------------------
-- Table: permissions
-- Purpose: Granular permission codes checked in PHP middleware
-- ------------------------------------------------------------
CREATE TABLE permissions (
    id              SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    permission_code VARCHAR(60)       NOT NULL COMMENT 'e.g. create_patient',
    description     VARCHAR(200),
    module          VARCHAR(40)       NOT NULL COMMENT 'Grouping: patients, lab, pharmacy …',
    PRIMARY KEY (id),
    UNIQUE KEY uq_permissions_code (permission_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='RBAC: granular permission codes';

-- ------------------------------------------------------------
-- Table: role_permissions
-- Purpose: Many-to-many mapping of roles to permissions
-- ------------------------------------------------------------
CREATE TABLE role_permissions (
    role_id       TINYINT UNSIGNED  NOT NULL,
    permission_id SMALLINT UNSIGNED NOT NULL,
    granted_at    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    granted_by    SMALLINT UNSIGNED          COMMENT 'user_id of admin who granted',
    PRIMARY KEY (role_id, permission_id),
    KEY idx_rp_permission (permission_id),
    CONSTRAINT fk_rp_role       FOREIGN KEY (role_id)
        REFERENCES roles       (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id)
        REFERENCES permissions (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='RBAC: role-to-permission mapping';

-- ============================================================
-- SECTION 4: STAFF & USER ACCOUNTS
-- ============================================================

-- ------------------------------------------------------------
-- Table: staff
-- Purpose: Core employment / professional record — persists
--          even when user account is removed or suspended.
-- ------------------------------------------------------------
CREATE TABLE staff (
    id                    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_number          VARCHAR(20)       NOT NULL COMMENT 'e.g. KIN/STAFF/0001',
    first_name            VARCHAR(60)       NOT NULL,
    middle_name           VARCHAR(60),
    last_name             VARCHAR(60)       NOT NULL,
    gender                ENUM('Male','Female','Other') NOT NULL,
    date_of_birth         DATE,
    national_id           VARCHAR(20)       UNIQUE,
    primary_phone         VARCHAR(15)       NOT NULL,
    secondary_phone       VARCHAR(15),
    personal_email        VARCHAR(120),
    professional_license  VARCHAR(60)       COMMENT 'e.g. CON/123456',
    job_title             VARCHAR(80)       NOT NULL,
    department_id         TINYINT UNSIGNED,
    employment_date       DATE              NOT NULL,
    resignation_date      DATE,
    employment_status     ENUM('Active','Resigned','Terminated','On Leave')
                              NOT NULL DEFAULT 'Active',
    emergency_contact_name  VARCHAR(100),
    emergency_contact_phone VARCHAR(15),
    profile_photo         VARCHAR(255)      COMMENT 'Relative path to photo file',
    notes                 TEXT,
    is_deleted            TINYINT(1)        NOT NULL DEFAULT 0,
    deleted_at            DATETIME,
    created_at            DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                              ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_staff_number (staff_number),
    KEY idx_staff_department (department_id),
    KEY idx_staff_name       (last_name, first_name),
    CONSTRAINT fk_staff_department FOREIGN KEY (department_id)
        REFERENCES departments (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Staff employment and professional records';

-- ------------------------------------------------------------
-- Table: staff_departments
-- Purpose: Historical log of staff department assignments
-- ------------------------------------------------------------
CREATE TABLE staff_departments (
    id            INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    staff_id      SMALLINT UNSIGNED NOT NULL,
    department_id TINYINT UNSIGNED  NOT NULL,
    assigned_date DATE              NOT NULL,
    end_date      DATE,
    assigned_by   SMALLINT UNSIGNED COMMENT 'user_id',
    notes         VARCHAR(255),
    PRIMARY KEY (id),
    KEY idx_sd_staff      (staff_id),
    KEY idx_sd_department (department_id),
    CONSTRAINT fk_sd_staff      FOREIGN KEY (staff_id)
        REFERENCES staff       (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_sd_department FOREIGN KEY (department_id)
        REFERENCES departments (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='History of staff department assignments';

-- ------------------------------------------------------------
-- Table: staff_qualifications
-- Purpose: Academic and professional certifications per staff
-- ------------------------------------------------------------
CREATE TABLE staff_qualifications (
    id                  INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    staff_id            SMALLINT UNSIGNED NOT NULL,
    qualification_type  ENUM('Degree','Diploma','Certificate','License','Other')
                            NOT NULL,
    title               VARCHAR(120)      NOT NULL COMMENT 'e.g. Bachelor of Medicine',
    institution         VARCHAR(150),
    year_obtained       YEAR,
    license_number      VARCHAR(60),
    expiry_date         DATE,
    document_path       VARCHAR(255)      COMMENT 'Scanned document path',
    created_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sq_staff (staff_id),
    CONSTRAINT fk_sq_staff FOREIGN KEY (staff_id)
        REFERENCES staff (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Staff academic and professional qualifications';

-- ------------------------------------------------------------
-- Table: users
-- Purpose: Authentication accounts linked to staff records.
--          One staff member → zero or one user account.
-- ------------------------------------------------------------
CREATE TABLE users (
    id                    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id              SMALLINT UNSIGNED NOT NULL,
    username              VARCHAR(60)       NOT NULL,
    email                 VARCHAR(120)      NOT NULL,
    password_hash         VARCHAR(255)      NOT NULL COMMENT 'bcrypt/Argon2 hash',
    role_id               TINYINT UNSIGNED  NOT NULL,
    account_status        ENUM('Active','Suspended','Locked','Inactive')
                              NOT NULL DEFAULT 'Active',
    failed_login_attempts TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    last_failed_login     DATETIME,
    account_locked_until  DATETIME          COMMENT 'NULL = not locked',
    last_login            DATETIME,
    last_login_ip         VARCHAR(45)       COMMENT 'Supports IPv6',
    password_changed_at   DATETIME,
    must_change_password  TINYINT(1)        NOT NULL DEFAULT 0,
    remember_token        VARCHAR(100)      COMMENT 'Hashed remember-me token',
    remember_token_expiry DATETIME,
    is_deleted            TINYINT(1)        NOT NULL DEFAULT 0,
    deleted_at            DATETIME,
    created_at            DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                              ON UPDATE CURRENT_TIMESTAMP,
    created_by            SMALLINT UNSIGNED COMMENT 'user_id of creator',
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email    (email),
    UNIQUE KEY uq_users_staff    (staff_id),
    KEY idx_users_role           (role_id),
    KEY idx_users_status         (account_status),
    CONSTRAINT fk_users_staff FOREIGN KEY (staff_id)
        REFERENCES staff (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_users_role  FOREIGN KEY (role_id)
        REFERENCES roles (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Authentication accounts; one-to-one with staff';

-- ------------------------------------------------------------
-- Table: user_sessions
-- Purpose: Active session tracking; enables admin force-logout
-- ------------------------------------------------------------
CREATE TABLE user_sessions (
    id            INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    user_id       SMALLINT UNSIGNED NOT NULL,
    session_token VARCHAR(255)      NOT NULL COMMENT 'PHP session_id or custom token',
    ip_address    VARCHAR(45)       NOT NULL,
    user_agent    TEXT,
    payload       MEDIUMTEXT        COMMENT 'Optional serialised session data',
    last_activity DATETIME          NOT NULL,
    expires_at    DATETIME          NOT NULL,
    is_active     TINYINT(1)        NOT NULL DEFAULT 1,
    force_logout  TINYINT(1)        NOT NULL DEFAULT 0
                      COMMENT 'Admin flag to invalidate this session',
    created_at    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sessions_token   (session_token(191)),
    KEY idx_sessions_user          (user_id),
    KEY idx_sessions_last_activity (last_activity),
    CONSTRAINT fk_sessions_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Active user sessions; supports force-logout';

-- ------------------------------------------------------------
-- Table: password_reset_tokens
-- Purpose: Single-use, 1-hour expiry tokens for password reset
-- ------------------------------------------------------------
CREATE TABLE password_reset_tokens (
    id         INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    user_id    SMALLINT UNSIGNED NOT NULL,
    token_hash VARCHAR(255)      NOT NULL COMMENT 'SHA-256 hash of token sent to user',
    expires_at DATETIME          NOT NULL,
    used_at    DATETIME          COMMENT 'Set when token consumed; prevents reuse',
    ip_address VARCHAR(45),
    created_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_prt_user  (user_id),
    KEY idx_prt_token (token_hash(64)),
    CONSTRAINT fk_prt_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Single-use password-reset tokens (expire 1 hour)';

-- ============================================================
-- SECTION 5: PATIENT MANAGEMENT
-- ============================================================

-- ------------------------------------------------------------
-- Table: patients
-- Purpose: Master patient register; one record per patient
-- ------------------------------------------------------------
CREATE TABLE patients (
    id                  INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    patient_number      VARCHAR(20)       NOT NULL
                            COMMENT 'Auto-generated: KIN/YYYY/XXXXX',
    first_name          VARCHAR(60)       NOT NULL,
    middle_name         VARCHAR(60),
    last_name           VARCHAR(60)       NOT NULL,
    gender              ENUM('Male','Female','Other') NOT NULL,
    date_of_birth       DATE              NOT NULL,
    national_id         VARCHAR(20)       COMMENT 'Optional; NULL for minors',
    blood_group_id      TINYINT UNSIGNED,
    marital_status_id   TINYINT UNSIGNED,
    primary_phone       VARCHAR(15)       NOT NULL,
    secondary_phone     VARCHAR(15),
    primary_email       VARCHAR(120),
    address             VARCHAR(255),
    village             VARCHAR(80),
    subcounty_id        SMALLINT UNSIGNED,
    county_id           TINYINT UNSIGNED,
    next_of_kin_name    VARCHAR(100),
    next_of_kin_phone   VARCHAR(15),
    next_of_kin_relation VARCHAR(40),
    is_deleted          TINYINT(1)        NOT NULL DEFAULT 0,
    deleted_at          DATETIME,
    created_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                            ON UPDATE CURRENT_TIMESTAMP,
    created_by          SMALLINT UNSIGNED COMMENT 'user_id of records officer',
    updated_by          SMALLINT UNSIGNED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_patient_number (patient_number),
    KEY idx_patients_name        (last_name, first_name),
    KEY idx_patients_phone       (primary_phone),
    KEY idx_patients_national_id (national_id),
    KEY idx_patients_dob         (date_of_birth),
    CONSTRAINT fk_patients_blood_group    FOREIGN KEY (blood_group_id)
        REFERENCES blood_groups    (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_patients_marital_status FOREIGN KEY (marital_status_id)
        REFERENCES marital_statuses(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_patients_subcounty      FOREIGN KEY (subcounty_id)
        REFERENCES subcounties     (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_patients_county         FOREIGN KEY (county_id)
        REFERENCES counties        (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Master patient register';

-- ------------------------------------------------------------
-- Table: patient_contacts
-- Purpose: Additional contact persons for a patient
-- ------------------------------------------------------------
CREATE TABLE patient_contacts (
    id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    patient_id   INT UNSIGNED  NOT NULL,
    contact_name VARCHAR(100)  NOT NULL,
    relationship VARCHAR(40),
    phone        VARCHAR(15),
    email        VARCHAR(120),
    is_primary   TINYINT(1)    NOT NULL DEFAULT 0,
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pc_patient (patient_id),
    CONSTRAINT fk_pc_patient FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Additional patient contacts beyond next-of-kin';

-- ------------------------------------------------------------
-- Table: patient_allergies
-- Purpose: Known drug/food allergies per patient
-- ------------------------------------------------------------
CREATE TABLE patient_allergies (
    id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    patient_id      INT UNSIGNED  NOT NULL,
    allergen        VARCHAR(150)  NOT NULL COMMENT 'Drug name, food, substance',
    allergen_type   ENUM('Drug','Food','Environmental','Other') NOT NULL DEFAULT 'Drug',
    reaction        VARCHAR(255)  COMMENT 'e.g. Anaphylaxis, Rash',
    severity        ENUM('Mild','Moderate','Severe','Unknown') NOT NULL DEFAULT 'Unknown',
    date_identified DATE,
    notes           TEXT,
    recorded_by     SMALLINT UNSIGNED,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pa_patient (patient_id),
    CONSTRAINT fk_pa_patient FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Patient allergy records';

-- ------------------------------------------------------------
-- Table: patient_medical_conditions
-- Purpose: Chronic illnesses / pre-existing conditions
-- ------------------------------------------------------------
CREATE TABLE patient_medical_conditions (
    id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    patient_id      INT UNSIGNED  NOT NULL,
    condition_name  VARCHAR(150)  NOT NULL,
    icd_code        VARCHAR(20)   COMMENT 'ICD-10 code if known',
    diagnosed_date  DATE,
    is_active       TINYINT(1)    NOT NULL DEFAULT 1
                        COMMENT '1 = ongoing, 0 = resolved',
    notes           TEXT,
    recorded_by     SMALLINT UNSIGNED,
    created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pmc_patient (patient_id),
    CONSTRAINT fk_pmc_patient FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Chronic / pre-existing medical conditions per patient';

-- ------------------------------------------------------------
-- Table: patient_documents
-- Purpose: Uploaded documents (referral letters, ID scans, etc.)
-- ------------------------------------------------------------
CREATE TABLE patient_documents (
    id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    patient_id     INT UNSIGNED  NOT NULL,
    document_type  VARCHAR(60)   NOT NULL COMMENT 'e.g. National ID, Referral Letter',
    file_name      VARCHAR(255)  NOT NULL,
    file_path      VARCHAR(500)  NOT NULL,
    file_size_kb   INT UNSIGNED,
    mime_type      VARCHAR(100),
    notes          VARCHAR(255),
    uploaded_by    SMALLINT UNSIGNED,
    uploaded_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pd_patient (patient_id),
    CONSTRAINT fk_pd_patient FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Patient uploaded documents';

-- ============================================================
-- SECTION 6: VISIT MANAGEMENT & QUEUE
-- ============================================================

-- ------------------------------------------------------------
-- Table: visits
-- Purpose: Core visit record — one row per patient attendance.
--          A patient can have many visits over time.
-- ------------------------------------------------------------
CREATE TABLE visits (
    id                       INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    visit_number             VARCHAR(20)       NOT NULL
                                 COMMENT 'e.g. KIN/V/20240101/0001',
    patient_id               INT UNSIGNED      NOT NULL,
    visit_date               DATE              NOT NULL,
    visit_type               ENUM('Outpatient','Emergency','Maternal',
                                  'Child','Follow-up','Other')
                                 NOT NULL DEFAULT 'Outpatient',
    visit_status             ENUM('Registered','Waiting','Triage',
                                  'Consultation','Lab','Pharmacy',
                                  'Completed','Referred','Cancelled')
                                 NOT NULL DEFAULT 'Registered',
    queue_priority           TINYINT UNSIGNED  NOT NULL DEFAULT 5
                                 COMMENT '1=Emergency,2=Maternal,3=Child<5,4=Elderly,5=Normal',
    queue_number             SMALLINT UNSIGNED NOT NULL
                                 COMMENT 'Daily sequential queue number',
    arrival_time             DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    triage_time              DATETIME,
    consultation_start_time  DATETIME,
    consultation_end_time    DATETIME,
    lab_time                 DATETIME,
    pharmacy_time            DATETIME,
    completion_time          DATETIME,
    waiting_time_minutes     SMALLINT UNSIGNED COMMENT 'Calculated: triage - arrival',
    is_return_visit          TINYINT(1)        NOT NULL DEFAULT 0,
    referred_from            VARCHAR(150)      COMMENT 'Facility name if referred in',
    payment_mode             ENUM('NHIF','Cash','Waiver','Other')
                                 NOT NULL DEFAULT 'Cash',
    notes                    TEXT,
    is_deleted               TINYINT(1)        NOT NULL DEFAULT 0,
    deleted_at               DATETIME,
    created_at               DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at               DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                                 ON UPDATE CURRENT_TIMESTAMP,
    created_by               SMALLINT UNSIGNED COMMENT 'Records officer user_id',
    PRIMARY KEY (id),
    UNIQUE KEY uq_visit_number    (visit_number),
    KEY idx_visits_patient        (patient_id),
    KEY idx_visits_date           (visit_date),
    KEY idx_visits_status         (visit_status),
    KEY idx_visits_priority       (queue_priority),
    KEY idx_visits_date_status    (visit_date, visit_status),
    CONSTRAINT fk_visits_patient FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Patient visit (attendance) records — core of workflow';

-- ------------------------------------------------------------
-- Table: visit_department_log
-- Purpose: Tracks patient movement through each department
--          with entry/exit timestamps for waiting-time analysis
-- ------------------------------------------------------------
CREATE TABLE visit_department_log (
    id            INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    visit_id      INT UNSIGNED      NOT NULL,
    department_id TINYINT UNSIGNED  NOT NULL,
    entered_at    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    exited_at     DATETIME,
    handled_by    SMALLINT UNSIGNED COMMENT 'staff_id',
    status_on_exit VARCHAR(40)      COMMENT 'Status when patient left dept',
    notes         VARCHAR(255),
    PRIMARY KEY (id),
    KEY idx_vdl_visit      (visit_id),
    KEY idx_vdl_department (department_id),
    KEY idx_vdl_entered    (entered_at),
    CONSTRAINT fk_vdl_visit      FOREIGN KEY (visit_id)
        REFERENCES visits      (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_vdl_department FOREIGN KEY (department_id)
        REFERENCES departments (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Patient movement log per department per visit';

-- ============================================================
-- SECTION 7: TRIAGE & VITALS
-- ============================================================

-- ------------------------------------------------------------
-- Table: triage
-- Purpose: Nursing vitals and chief complaint captured before
--          consultation. One triage record per visit (typically).
-- ------------------------------------------------------------
CREATE TABLE triage (
    id                       INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    visit_id                 INT UNSIGNED      NOT NULL,
    temperature              DECIMAL(4,1)      COMMENT 'Celsius e.g. 37.5',
    blood_pressure_systolic  SMALLINT UNSIGNED COMMENT 'mmHg',
    blood_pressure_diastolic SMALLINT UNSIGNED COMMENT 'mmHg',
    pulse_rate               SMALLINT UNSIGNED COMMENT 'beats per minute',
    oxygen_saturation        TINYINT UNSIGNED  COMMENT 'SpO2 percentage 0-100',
    respiratory_rate         TINYINT UNSIGNED  COMMENT 'breaths per minute',
    weight                   DECIMAL(5,2)      COMMENT 'kg e.g. 68.50',
    height                   DECIMAL(5,2)      COMMENT 'cm e.g. 170.00',
    bmi                      DECIMAL(4,2)      COMMENT 'Calculated and stored',
    chief_complaint          TEXT              NOT NULL,
    triage_notes             TEXT,
    triage_priority          TINYINT UNSIGNED  NOT NULL DEFAULT 5
                                 COMMENT '1=Emergency … 5=Normal',
    triaged_by               SMALLINT UNSIGNED NOT NULL COMMENT 'staff_id of nurse',
    triaged_at               DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_triage_visit (visit_id),
    CONSTRAINT fk_triage_visit       FOREIGN KEY (visit_id)
        REFERENCES visits (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_triage_triaged_by  FOREIGN KEY (triaged_by)
        REFERENCES staff  (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nursing triage vitals linked to a visit';

-- ============================================================
-- SECTION 8: CONSULTATION
-- ============================================================

-- ------------------------------------------------------------
-- Table: consultations
-- Purpose: Clinical consultation per visit.
--          A visit can have MULTIPLE consultations (re-assessment).
-- ------------------------------------------------------------
CREATE TABLE consultations (
    id                            INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    visit_id                      INT UNSIGNED      NOT NULL,
    consultation_number           TINYINT UNSIGNED  NOT NULL DEFAULT 1
                                      COMMENT 'Sequential per visit',
    clinician_id                  SMALLINT UNSIGNED NOT NULL COMMENT 'staff_id',
    history_of_present_illness    TEXT,
    physical_examination_findings TEXT,
    treatment_plan                TEXT,
    clinical_advice               TEXT,
    follow_up_required            TINYINT(1)        NOT NULL DEFAULT 0,
    follow_up_date                DATE,
    consultation_status           ENUM('In Progress','Completed','Referred')
                                      NOT NULL DEFAULT 'In Progress',
    started_at                    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at                  DATETIME,
    created_at                    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                                      ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_consultations_visit     (visit_id),
    KEY idx_consultations_clinician (clinician_id),
    KEY idx_consultations_date      (started_at),
    CONSTRAINT fk_con_visit     FOREIGN KEY (visit_id)
        REFERENCES visits (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_con_clinician FOREIGN KEY (clinician_id)
        REFERENCES staff  (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Consultation records per visit; multiple allowed';

-- ------------------------------------------------------------
-- Table: diagnoses
-- Purpose: ICD-linked diagnoses attached to a consultation.
--          Supports primary + secondary diagnoses and chronic flags.
-- ------------------------------------------------------------
CREATE TABLE diagnoses (
    id                     INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    consultation_id        INT UNSIGNED      NOT NULL,
    diagnosis_code         VARCHAR(20)       COMMENT 'ICD-10 code if known',
    diagnosis_description  VARCHAR(255)      NOT NULL,
    is_primary             TINYINT(1)        NOT NULL DEFAULT 1
                               COMMENT '1=primary, 0=secondary',
    is_chronic             TINYINT(1)        NOT NULL DEFAULT 0,
    chronic_since          DATE,
    notes                  TEXT,
    created_at             DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_diagnoses_consultation (consultation_id),
    KEY idx_diagnoses_code         (diagnosis_code),
    CONSTRAINT fk_diag_consultation FOREIGN KEY (consultation_id)
        REFERENCES consultations (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Diagnoses (primary & secondary) per consultation';

-- ============================================================
-- SECTION 9: LABORATORY
-- ============================================================

-- ------------------------------------------------------------
-- Table: lab_test_categories
-- Purpose: High-level grouping of laboratory tests
-- ------------------------------------------------------------
CREATE TABLE lab_test_categories (
    id            TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_name VARCHAR(80)      NOT NULL,
    description   VARCHAR(255),
    is_active     TINYINT(1)       NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ltc_name (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reference: lab test category groupings';

-- ------------------------------------------------------------
-- Table: lab_test_types
-- Purpose: Individual test definitions with normal ranges
-- ------------------------------------------------------------
CREATE TABLE lab_test_types (
    id            SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id   TINYINT UNSIGNED  NOT NULL,
    test_name     VARCHAR(120)      NOT NULL,
    test_code     VARCHAR(20)       UNIQUE COMMENT 'Short code e.g. FBC, BS-M',
    description   VARCHAR(255),
    units         VARCHAR(30)       COMMENT 'e.g. g/dL, cells/μL, mg/dL',
    low_normal    DECIMAL(10,3)     COMMENT 'Lower bound of normal range',
    high_normal   DECIMAL(10,3)     COMMENT 'Upper bound of normal range',
    result_type   ENUM('Numeric','Text','Positive/Negative','Range')
                      NOT NULL DEFAULT 'Numeric',
    turnaround_hours TINYINT UNSIGNED COMMENT 'Expected TAT in hours',
    price         DECIMAL(10,2)     COMMENT 'Internal costing (optional)',
    is_active     TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_ltt_category (category_id),
    CONSTRAINT fk_ltt_category FOREIGN KEY (category_id)
        REFERENCES lab_test_categories (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lab test catalogue with normal ranges';

-- ------------------------------------------------------------
-- Table: lab_requests
-- Purpose: Header record for a lab request raised per visit.
--          A visit can have multiple lab requests (different stages).
-- ------------------------------------------------------------
CREATE TABLE lab_requests (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    visit_id       INT UNSIGNED      NOT NULL,
    requested_by   SMALLINT UNSIGNED NOT NULL COMMENT 'clinician staff_id',
    requested_at   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    urgency        ENUM('Routine','Urgent','Stat')
                       NOT NULL DEFAULT 'Routine',
    clinical_info  TEXT              COMMENT 'Brief clinical context for lab tech',
    status         ENUM('Pending','In Progress','Completed','Cancelled')
                       NOT NULL DEFAULT 'Pending',
    cancelled_by   SMALLINT UNSIGNED,
    cancelled_at   DATETIME,
    cancel_reason  VARCHAR(255),
    notes          TEXT,
    PRIMARY KEY (id),
    KEY idx_lr_visit       (visit_id),
    KEY idx_lr_requested   (requested_by),
    KEY idx_lr_status      (status),
    KEY idx_lr_requested_at(requested_at),
    CONSTRAINT fk_lr_visit       FOREIGN KEY (visit_id)
        REFERENCES visits (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_lr_requested_by FOREIGN KEY (requested_by)
        REFERENCES staff  (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lab request header per visit';

-- ------------------------------------------------------------
-- Table: lab_request_items
-- Purpose: Individual tests within a lab request
-- ------------------------------------------------------------
CREATE TABLE lab_request_items (
    id              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    lab_request_id  INT UNSIGNED      NOT NULL,
    test_type_id    SMALLINT UNSIGNED NOT NULL,
    item_status     ENUM('Pending','In Progress','Completed','Cancelled')
                        NOT NULL DEFAULT 'Pending',
    priority_flag   TINYINT(1)        NOT NULL DEFAULT 0
                        COMMENT '1 = stat/critical priority',
    notes           VARCHAR(255),
    PRIMARY KEY (id),
    KEY idx_lri_request   (lab_request_id),
    KEY idx_lri_test_type (test_type_id),
    CONSTRAINT fk_lri_request   FOREIGN KEY (lab_request_id)
        REFERENCES lab_requests  (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_lri_test_type FOREIGN KEY (test_type_id)
        REFERENCES lab_test_types(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Individual test lines within a lab request';

-- ------------------------------------------------------------
-- Table: lab_results
-- Purpose: Result header per lab request — records who performed
--          and who reviewed the tests
-- ------------------------------------------------------------
CREATE TABLE lab_results (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    lab_request_id INT UNSIGNED      NOT NULL,
    performed_by   SMALLINT UNSIGNED NOT NULL COMMENT 'lab tech staff_id',
    performed_at   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by    SMALLINT UNSIGNED COMMENT 'clinician who reviewed',
    reviewed_at    DATETIME,
    overall_status ENUM('Pending','Partial','Completed') NOT NULL DEFAULT 'Pending',
    notes          TEXT,
    PRIMARY KEY (id),
    KEY idx_lres_request     (lab_request_id),
    KEY idx_lres_performed   (performed_by),
    KEY idx_lres_performed_at(performed_at),
    CONSTRAINT fk_lres_request     FOREIGN KEY (lab_request_id)
        REFERENCES lab_requests (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_lres_performed   FOREIGN KEY (performed_by)
        REFERENCES staff        (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_lres_reviewed_by FOREIGN KEY (reviewed_by)
        REFERENCES staff        (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lab result header per request';

-- ------------------------------------------------------------
-- Table: lab_result_items
-- Purpose: Individual test result values; flags critical results
-- ------------------------------------------------------------
CREATE TABLE lab_result_items (
    id                  INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    lab_result_id       INT UNSIGNED      NOT NULL,
    lab_request_item_id INT UNSIGNED      NOT NULL,
    result_value        VARCHAR(255)      COMMENT 'Text or numeric string',
    result_numeric      DECIMAL(12,4)     COMMENT 'Stored separately for calculations',
    unit                VARCHAR(30),
    is_abnormal         TINYINT(1)        NOT NULL DEFAULT 0,
    is_critical         TINYINT(1)        NOT NULL DEFAULT 0
                            COMMENT 'Triggers notification to clinician',
    reference_range     VARCHAR(80)       COMMENT 'e.g. 12.0 - 16.0 g/dL',
    comments            TEXT,
    PRIMARY KEY (id),
    KEY idx_lresi_result      (lab_result_id),
    KEY idx_lresi_request_item(lab_request_item_id),
    KEY idx_lresi_critical    (is_critical),
    CONSTRAINT fk_lresi_result       FOREIGN KEY (lab_result_id)
        REFERENCES lab_results      (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_lresi_request_item FOREIGN KEY (lab_request_item_id)
        REFERENCES lab_request_items(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Individual test result values with critical flags';

-- ============================================================
-- SECTION 10: PHARMACY & INVENTORY
-- ============================================================

-- ------------------------------------------------------------
-- Table: medicine_categories
-- Purpose: High-level drug classification
-- ------------------------------------------------------------
CREATE TABLE medicine_categories (
    id            TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_name VARCHAR(80)      NOT NULL,
    description   VARCHAR(255),
    is_active     TINYINT(1)       NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_med_cat_name (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reference: medicine/drug category groupings';

-- ------------------------------------------------------------
-- Table: medicines
-- Purpose: Drug master catalogue
-- ------------------------------------------------------------
CREATE TABLE medicines (
    id                 INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    category_id        TINYINT UNSIGNED NOT NULL,
    medicine_name      VARCHAR(150)     NOT NULL,
    generic_name       VARCHAR(150),
    formulation        VARCHAR(60)      COMMENT 'Tablet, Capsule, Syrup, Injection …',
    strength           VARCHAR(40)      COMMENT 'e.g. 500mg, 250mg/5ml',
    unit_of_measure    VARCHAR(20)      NOT NULL COMMENT 'Tablet, ml, vial …',
    reorder_level      INT UNSIGNED     NOT NULL DEFAULT 50
                           COMMENT 'Trigger low-stock alert below this',
    maximum_stock      INT UNSIGNED     COMMENT 'Maximum desired stock',
    is_controlled      TINYINT(1)       NOT NULL DEFAULT 0
                           COMMENT 'Controlled substance flag',
    is_active          TINYINT(1)       NOT NULL DEFAULT 1,
    is_deleted         TINYINT(1)       NOT NULL DEFAULT 0,
    deleted_at         DATETIME,
    created_at         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP
                           ON UPDATE CURRENT_TIMESTAMP,
    created_by         SMALLINT UNSIGNED,
    PRIMARY KEY (id),
    KEY idx_medicines_category (category_id),
    KEY idx_medicines_name     (medicine_name),
    CONSTRAINT fk_medicines_category FOREIGN KEY (category_id)
        REFERENCES medicine_categories (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Drug master catalogue';

-- ------------------------------------------------------------
-- Table: suppliers
-- Purpose: Medicine / consumable suppliers
-- ------------------------------------------------------------
CREATE TABLE suppliers (
    id             SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    supplier_name  VARCHAR(150)      NOT NULL,
    contact_person VARCHAR(100),
    phone          VARCHAR(15),
    email          VARCHAR(120),
    address        TEXT,
    is_active      TINYINT(1)        NOT NULL DEFAULT 1,
    created_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_suppliers_name (supplier_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Medicine and consumable suppliers';

-- ------------------------------------------------------------
-- Table: stock_batches
-- Purpose: Individual stock batches per medicine — enables
--          expiry tracking and FEFO (First Expire First Out)
-- ------------------------------------------------------------
CREATE TABLE stock_batches (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    medicine_id    INT UNSIGNED      NOT NULL,
    supplier_id    SMALLINT UNSIGNED,
    batch_number   VARCHAR(60)       NOT NULL,
    received_date  DATE              NOT NULL,
    expiry_date    DATE              NOT NULL,
    purchase_price DECIMAL(10,4)     NOT NULL COMMENT 'Unit purchase cost',
    selling_price  DECIMAL(10,4)     COMMENT 'Unit selling price if applicable',
    quantity_received INT UNSIGNED   NOT NULL,
    quantity_remaining INT UNSIGNED  NOT NULL COMMENT 'Decremented on each dispense',
    is_expired     TINYINT(1)        NOT NULL DEFAULT 0,
    is_quarantined TINYINT(1)        NOT NULL DEFAULT 0
                       COMMENT 'Batch recalled/quarantined flag',
    notes          TEXT,
    created_by     SMALLINT UNSIGNED,
    created_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                       ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_batch_medicine_batch (medicine_id, batch_number),
    KEY idx_sb_medicine   (medicine_id),
    KEY idx_sb_supplier   (supplier_id),
    KEY idx_sb_expiry     (expiry_date),
    KEY idx_sb_remaining  (quantity_remaining),
    CONSTRAINT fk_sb_medicine  FOREIGN KEY (medicine_id)
        REFERENCES medicines  (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_sb_supplier  FOREIGN KEY (supplier_id)
        REFERENCES suppliers  (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Stock batches per medicine with expiry tracking';

-- ------------------------------------------------------------
-- Table: inventory_transactions
-- Purpose: Immutable ledger of all stock movements.
--          Current stock = SUM of all transactions per medicine.
-- ------------------------------------------------------------
CREATE TABLE inventory_transactions (
    id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    medicine_id      INT UNSIGNED      NOT NULL,
    batch_id         INT UNSIGNED,
    transaction_type ENUM('PURCHASE','DISPENSE','ADJUSTMENT',
                          'DAMAGE','EXPIRY','RETURN')
                         NOT NULL,
    quantity         INT              NOT NULL
                         COMMENT 'Positive = stock in; Negative = stock out',
    unit_cost        DECIMAL(10,4),
    reference_id     INT UNSIGNED     COMMENT 'dispensation_id, batch_id etc.',
    reference_table  VARCHAR(60)      COMMENT 'Source table name',
    notes            TEXT,
    transaction_date DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by       SMALLINT UNSIGNED NOT NULL COMMENT 'user_id',
    PRIMARY KEY (id),
    KEY idx_invt_medicine     (medicine_id),
    KEY idx_invt_batch        (batch_id),
    KEY idx_invt_type         (transaction_type),
    KEY idx_invt_date         (transaction_date),
    CONSTRAINT fk_invt_medicine FOREIGN KEY (medicine_id)
        REFERENCES medicines     (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_invt_batch    FOREIGN KEY (batch_id)
        REFERENCES stock_batches (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Immutable inventory transaction ledger';

-- ------------------------------------------------------------
-- Table: prescriptions
-- Purpose: Prescription header per visit (one or more per visit)
-- ------------------------------------------------------------
CREATE TABLE prescriptions (
    id              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    visit_id        INT UNSIGNED      NOT NULL,
    consultation_id INT UNSIGNED,
    prescribed_by   SMALLINT UNSIGNED NOT NULL COMMENT 'clinician staff_id',
    prescribed_at   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    prescription_status ENUM('Pending','Partially Dispensed',
                             'Fully Dispensed','Cancelled')
                        NOT NULL DEFAULT 'Pending',
    notes           TEXT,
    PRIMARY KEY (id),
    KEY idx_presc_visit        (visit_id),
    KEY idx_presc_consultation (consultation_id),
    KEY idx_presc_prescribed   (prescribed_by),
    KEY idx_presc_status       (prescription_status),
    CONSTRAINT fk_presc_visit        FOREIGN KEY (visit_id)
        REFERENCES visits        (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_presc_consultation FOREIGN KEY (consultation_id)
        REFERENCES consultations (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_presc_prescribed   FOREIGN KEY (prescribed_by)
        REFERENCES staff         (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Prescription header per visit';

-- ------------------------------------------------------------
-- Table: prescription_items
-- Purpose: Individual drug lines within a prescription
-- ------------------------------------------------------------
CREATE TABLE prescription_items (
    id                INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    prescription_id   INT UNSIGNED      NOT NULL,
    medicine_id       INT UNSIGNED      NOT NULL,
    dosage            VARCHAR(60)       NOT NULL COMMENT 'e.g. 500mg',
    frequency         VARCHAR(60)       NOT NULL COMMENT 'e.g. BD, TDS, PRN',
    duration_days     TINYINT UNSIGNED  COMMENT 'Number of days',
    quantity_prescribed SMALLINT UNSIGNED NOT NULL,
    quantity_dispensed  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    quantity_pending    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_partial        TINYINT(1)        NOT NULL DEFAULT 0,
    special_instructions TEXT,
    PRIMARY KEY (id),
    KEY idx_pi_prescription (prescription_id),
    KEY idx_pi_medicine     (medicine_id),
    CONSTRAINT fk_pi_prescription FOREIGN KEY (prescription_id)
        REFERENCES prescriptions (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pi_medicine     FOREIGN KEY (medicine_id)
        REFERENCES medicines     (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Drug lines within a prescription; supports partial dispense';

-- ------------------------------------------------------------
-- Table: dispensations
-- Purpose: Dispensation event header (pharmacist action)
-- ------------------------------------------------------------
CREATE TABLE dispensations (
    id              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    prescription_id INT UNSIGNED      NOT NULL,
    visit_id        INT UNSIGNED      NOT NULL,
    dispensed_by    SMALLINT UNSIGNED NOT NULL COMMENT 'pharmacist staff_id',
    dispensed_at    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_partial      TINYINT(1)        NOT NULL DEFAULT 0,
    dispensation_notes TEXT,
    PRIMARY KEY (id),
    KEY idx_disp_prescription (prescription_id),
    KEY idx_disp_visit        (visit_id),
    KEY idx_disp_dispensed    (dispensed_by),
    KEY idx_disp_date         (dispensed_at),
    CONSTRAINT fk_disp_prescription FOREIGN KEY (prescription_id)
        REFERENCES prescriptions (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_disp_visit        FOREIGN KEY (visit_id)
        REFERENCES visits        (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_disp_dispensed    FOREIGN KEY (dispensed_by)
        REFERENCES staff         (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Dispensation event header per prescription';

-- ------------------------------------------------------------
-- Table: dispensation_items
-- Purpose: Individual drug lines dispensed; linked to batch
--          for precise inventory deduction (FEFO)
-- ------------------------------------------------------------
CREATE TABLE dispensation_items (
    id                    INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    dispensation_id       INT UNSIGNED      NOT NULL,
    prescription_item_id  INT UNSIGNED      NOT NULL,
    batch_id              INT UNSIGNED      NOT NULL,
    quantity_dispensed    SMALLINT UNSIGNED NOT NULL,
    unit_cost             DECIMAL(10,4),
    PRIMARY KEY (id),
    KEY idx_di_dispensation       (dispensation_id),
    KEY idx_di_prescription_item  (prescription_item_id),
    KEY idx_di_batch              (batch_id),
    CONSTRAINT fk_di_dispensation      FOREIGN KEY (dispensation_id)
        REFERENCES dispensations       (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_di_prescription_item FOREIGN KEY (prescription_item_id)
        REFERENCES prescription_items  (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_di_batch             FOREIGN KEY (batch_id)
        REFERENCES stock_batches       (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Individual items dispensed, linked to stock batch';

-- ============================================================
-- SECTION 11: REFERRAL MANAGEMENT
-- ============================================================

-- ------------------------------------------------------------
-- Table: referral_facilities
-- Purpose: Master list of receiving health facilities
-- ------------------------------------------------------------
CREATE TABLE referral_facilities (
    id            SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    facility_name VARCHAR(150)      NOT NULL,
    facility_type VARCHAR(60)       COMMENT 'District Hospital, Referral Hospital …',
    county        VARCHAR(60),
    phone         VARCHAR(15),
    email         VARCHAR(120),
    address       TEXT,
    is_active     TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_rf_name (facility_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Receiving health facilities for patient referrals';

-- ------------------------------------------------------------
-- Table: referrals
-- Purpose: Patient referral record linked to a visit
-- ------------------------------------------------------------
CREATE TABLE referrals (
    id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    visit_id         INT UNSIGNED      NOT NULL,
    facility_id      SMALLINT UNSIGNED NOT NULL,
    referred_by      SMALLINT UNSIGNED NOT NULL COMMENT 'clinician staff_id',
    referral_date    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    urgency          ENUM('Routine','Urgent','Emergency')
                         NOT NULL DEFAULT 'Routine',
    referral_reason  TEXT              NOT NULL,
    clinical_summary TEXT,
    referral_notes   TEXT,
    referral_outcome ENUM('Pending','Admitted','Treated and Discharged',
                          'Declined','Follow-up Required','Unknown')
                         NOT NULL DEFAULT 'Pending',
    outcome_notes    TEXT,
    feedback_received_date DATE,
    created_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                         ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_referrals_visit    (visit_id),
    KEY idx_referrals_facility (facility_id),
    KEY idx_referrals_date     (referral_date),
    CONSTRAINT fk_ref_visit     FOREIGN KEY (visit_id)
        REFERENCES visits             (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_ref_facility  FOREIGN KEY (facility_id)
        REFERENCES referral_facilities(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_ref_referred  FOREIGN KEY (referred_by)
        REFERENCES staff              (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Patient referral records';

-- ------------------------------------------------------------
-- Table: referral_feedback
-- Purpose: Structured feedback received from referral facilities
-- ------------------------------------------------------------
CREATE TABLE referral_feedback (
    id           INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    referral_id  INT UNSIGNED      NOT NULL,
    feedback     TEXT              NOT NULL,
    received_by  SMALLINT UNSIGNED COMMENT 'staff_id who logged feedback',
    received_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rfb_referral (referral_id),
    CONSTRAINT fk_rfb_referral FOREIGN KEY (referral_id)
        REFERENCES referrals (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Feedback received from referral facilities';

-- ============================================================
-- SECTION 12: INTERNAL NOTIFICATIONS
-- ============================================================

-- ------------------------------------------------------------
-- Table: notifications
-- Purpose: Internal messaging/alert system between staff
-- ------------------------------------------------------------
CREATE TABLE notifications (
    id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    sender_id        SMALLINT UNSIGNED COMMENT 'staff_id or NULL=system',
    receiver_id      SMALLINT UNSIGNED NOT NULL COMMENT 'staff_id',
    notification_type ENUM('low_stock_alert','urgent_lab_result',
                           'pending_referral','critical_patient_alert',
                           'prescription_ready','lab_result_ready',
                           'system_alert','general')
                         NOT NULL DEFAULT 'general',
    reference_table  VARCHAR(60)       COMMENT 'Source table',
    reference_id     INT UNSIGNED      COMMENT 'ID in source table',
    message          TEXT              NOT NULL,
    is_read          TINYINT(1)        NOT NULL DEFAULT 0,
    read_at          DATETIME,
    created_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notif_receiver (receiver_id),
    KEY idx_notif_is_read  (is_read),
    KEY idx_notif_created  (created_at),
    CONSTRAINT fk_notif_sender   FOREIGN KEY (sender_id)
        REFERENCES staff (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_notif_receiver FOREIGN KEY (receiver_id)
        REFERENCES staff (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Internal staff notifications and system alerts';

-- ============================================================
-- SECTION 13: AUDIT & SECURITY LOGGING
-- ============================================================

-- ------------------------------------------------------------
-- Table: audit_logs
-- Purpose: Full audit trail of data changes (INSERT/UPDATE/DELETE)
-- ------------------------------------------------------------
CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
    user_id     SMALLINT UNSIGNED COMMENT 'NULL if system action',
    action      ENUM('INSERT','UPDATE','DELETE','VIEW') NOT NULL,
    table_name  VARCHAR(80)       NOT NULL,
    record_id   INT UNSIGNED,
    old_value   LONGTEXT          COMMENT 'JSON snapshot before change',
    new_value   LONGTEXT          COMMENT 'JSON snapshot after change',
    ip_address  VARCHAR(45),
    user_agent  TEXT,
    created_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_al_user       (user_id),
    KEY idx_al_table      (table_name),
    KEY idx_al_created    (created_at),
    KEY idx_al_record     (table_name, record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Full audit trail for data changes';

-- ------------------------------------------------------------
-- Table: login_logs
-- Purpose: Authentication event log (success and failure)
-- ------------------------------------------------------------
CREATE TABLE login_logs (
    id          BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
    user_id     SMALLINT UNSIGNED COMMENT 'NULL on failed attempt with unknown user',
    username_attempted VARCHAR(60) COMMENT 'Username typed (for failed attempts)',
    event_type  ENUM('LOGIN_SUCCESS','LOGIN_FAIL','LOGOUT',
                     'PASSWORD_CHANGED','ACCOUNT_LOCKED','FORCE_LOGOUT')
                    NOT NULL,
    ip_address  VARCHAR(45)       NOT NULL,
    user_agent  TEXT,
    created_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ll_user    (user_id),
    KEY idx_ll_event   (event_type),
    KEY idx_ll_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Authentication event log';

-- ------------------------------------------------------------
-- Table: activity_logs
-- Purpose: High-level user activity log (workflow actions)
-- ------------------------------------------------------------
CREATE TABLE activity_logs (
    id          BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
    user_id     SMALLINT UNSIGNED NOT NULL,
    activity    VARCHAR(200)      NOT NULL COMMENT 'Human-readable description',
    module      VARCHAR(60)       COMMENT 'e.g. pharmacy, lab, patients',
    reference_table VARCHAR(80),
    reference_id    INT UNSIGNED,
    ip_address  VARCHAR(45),
    created_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_actlog_user    (user_id),
    KEY idx_actlog_module  (module),
    KEY idx_actlog_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Workflow-level activity log per user';

-- ============================================================
-- SECTION 14: SMS & EMAIL COMMUNICATION LOGS
-- ============================================================

-- ------------------------------------------------------------
-- Table: sms_logs
-- Purpose: Outbound SMS tracking for future integrations
-- ------------------------------------------------------------
CREATE TABLE sms_logs (
    id              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    recipient_phone VARCHAR(15)       NOT NULL,
    message_type    VARCHAR(60)       NOT NULL COMMENT 'appointment_reminder, lab_result …',
    content         TEXT              NOT NULL,
    status          ENUM('Pending','Sent','Failed','Delivered')
                        NOT NULL DEFAULT 'Pending',
    sent_at         DATETIME,
    delivered_at    DATETIME,
    error_message   TEXT,
    related_to_table VARCHAR(80),
    related_to_id   INT UNSIGNED,
    sent_by         SMALLINT UNSIGNED,
    created_at      DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sms_status  (status),
    KEY idx_sms_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Outbound SMS log (future integration ready)';

-- ------------------------------------------------------------
-- Table: email_logs
-- Purpose: Outbound email tracking for future integrations
-- ------------------------------------------------------------
CREATE TABLE email_logs (
    id              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    recipient_email VARCHAR(120)      NOT NULL,
    subject         VARCHAR(255)      NOT NULL,
    message_type    VARCHAR(60)       NOT NULL,
    content         LONGTEXT,
    status          ENUM('Pending','Sent','Failed','Bounced')
                        NOT NULL DEFAULT 'Pending',
    sent_at         DATETIME,
    error_message   TEXT,
    related_to_table VARCHAR(80),
    related_to_id   INT UNSIGNED,
    sent_by         SMALLINT UNSIGNED,
    created_at      DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_email_status  (status),
    KEY idx_email_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Outbound email log (future integration ready)';

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- KINORU DISPENSARY — SEED DATA
-- Run AFTER schema creation
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- SEED: blood_groups
-- ============================================================
INSERT INTO blood_groups (code, label) VALUES
('A+',  'A Positive'),
('A-',  'A Negative'),
('B+',  'B Positive'),
('B-',  'B Negative'),
('O+',  'O Positive'),
('O-',  'O Negative'),
('AB+', 'AB Positive'),
('AB-', 'AB Negative');

-- ============================================================
-- SEED: marital_statuses
-- ============================================================
INSERT INTO marital_statuses (label) VALUES
('Single'),
('Married'),
('Divorced'),
('Widowed'),
('Separated');

-- ============================================================
-- SEED: counties (selected Kenyan counties — extend as needed)
-- ============================================================
INSERT INTO counties (county_code, county_name) VALUES
('001', 'Mombasa'),
('002', 'Kwale'),
('003', 'Kilifi'),
('004', 'Tana River'),
('005', 'Lamu'),
('006', 'Taita-Taveta'),
('007', 'Garissa'),
('008', 'Wajir'),
('009', 'Mandera'),
('010', 'Marsabit'),
('011', 'Isiolo'),
('012', 'Meru'),
('013', 'Tharaka-Nithi'),
('014', 'Embu'),
('015', 'Kitui'),
('016', 'Machakos'),
('017', 'Makueni'),
('018', 'Nyandarua'),
('019', 'Nyeri'),
('020', 'Kirinyaga'),
('021', 'Murang\'a'),
('022', 'Kiambu'),
('023', 'Turkana'),
('024', 'West Pokot'),
('025', 'Samburu'),
('026', 'Trans-Nzoia'),
('027', 'Uasin Gishu'),
('028', 'Elgeyo-Marakwet'),
('029', 'Nandi'),
('030', 'Baringo'),
('031', 'Laikipia'),
('032', 'Nakuru'),
('033', 'Narok'),
('034', 'Kajiado'),
('035', 'Kericho'),
('036', 'Bomet'),
('037', 'Kakamega'),
('038', 'Vihiga'),
('039', 'Bungoma'),
('040', 'Busia'),
('041', 'Siaya'),
('042', 'Kisumu'),
('043', 'Homa Bay'),
('044', 'Migori'),
('045', 'Kisii'),
('046', 'Nyamira'),
('047', 'Nairobi');

-- ============================================================
-- SEED: subcounties (Meru county — extend for all counties)
-- ============================================================
INSERT INTO subcounties (county_id, subcounty_name) VALUES
(12, 'Igembe South'),
(12, 'Igembe Central'),
(12, 'Igembe North'),
(12, 'Tigania West'),
(12, 'Tigania East'),
(12, 'North Imenti'),
(12, 'Buuri'),
(12, 'Central Imenti'),
(12, 'South Imenti');

-- ============================================================
-- SEED: departments
-- ============================================================
INSERT INTO departments (department_code, department_name, description, workflow_order) VALUES
('REC',  'Records',       'Patient registration and records management',          1),
('TRI',  'Triage',        'Nursing triage and vital signs assessment',             2),
('CON',  'Consultation',  'Clinical consultation by medical officer',              3),
('LAB',  'Laboratory',    'Diagnostic laboratory testing',                         4),
('PHA',  'Pharmacy',      'Drug dispensing and inventory management',              5),
('ADM',  'Administration','Management, reporting and system administration',       6);

-- ============================================================
-- SEED: roles
-- ============================================================
INSERT INTO roles (role_name, description) VALUES
('System Administrator', 'Full system access including user management and audit logs'),
('Records Officer',      'Patient registration, visit creation and records management'),
('Clinical Officer',     'Patient consultation, diagnosis, prescriptions and referrals'),
('Lab Technician',       'Laboratory test processing and result entry'),
('Pharmacist',           'Prescription dispensing and inventory management'),
('Dispensary Manager',   'Operational oversight, reporting and staff management');

-- ============================================================
-- SEED: permissions (30 granular permissions)
-- ============================================================
INSERT INTO permissions (permission_code, description, module) VALUES
-- Patient module
('create_patient',         'Register a new patient',                              'patients'),
('edit_patient',           'Edit existing patient details',                       'patients'),
('view_patient',           'View patient records and history',                    'patients'),
('delete_patient',         'Soft-delete a patient record',                        'patients'),
('search_patient',         'Search patient by name/phone/number',                 'patients'),
-- Visit module
('create_visit',           'Register a new patient visit',                        'visits'),
('edit_visit',             'Edit visit details and status',                        'visits'),
('view_visit',             'View visit records',                                   'visits'),
('manage_queue',           'Manage patient queue and priorities',                  'visits'),
-- Triage module
('record_triage',          'Capture patient vitals and triage data',               'triage'),
('view_triage',            'View triage records',                                  'triage'),
-- Consultation module
('create_consultation',    'Initiate and complete a patient consultation',         'consultation'),
('view_consultation',      'View consultation records',                            'consultation'),
('create_prescription',    'Issue a prescription',                                 'consultation'),
('create_referral',        'Issue a patient referral',                             'referrals'),
('view_referral',          'View referral records',                                'referrals'),
-- Lab module
('request_lab',            'Submit a laboratory test request',                     'lab'),
('view_lab_results',       'View laboratory test results',                         'lab'),
('enter_lab_results',      'Enter and submit laboratory results',                  'lab'),
('approve_lab_results',    'Approve/review completed lab results',                 'lab'),
-- Pharmacy module
('dispense_drug',          'Dispense drugs against a prescription',                'pharmacy'),
('manage_inventory',       'Receive stock, adjust inventory and manage batches',   'pharmacy'),
('view_inventory',         'View current stock levels and movements',              'pharmacy'),
-- Reports module
('view_reports',           'Generate and view operational reports',                'reports'),
('export_reports',         'Export reports to PDF/Excel',                          'reports'),
-- Administration module
('manage_users',           'Create, edit and deactivate user accounts',            'administration'),
('manage_staff',           'Manage staff records and assignments',                 'administration'),
('view_audit_logs',        'View system audit and login logs',                     'administration'),
('manage_roles',           'Assign and edit role permissions',                     'administration'),
('system_settings',        'Configure system-wide settings',                      'administration');

-- ============================================================
-- SEED: role_permissions (mapping)
-- Roles: 1=SysAdmin, 2=Records, 3=Clinical Officer, 4=Lab Tech,
--        5=Pharmacist, 6=Manager
-- ============================================================

-- System Administrator — all permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions;

-- Records Officer
INSERT INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions
WHERE permission_code IN (
    'create_patient','edit_patient','view_patient','search_patient',
    'create_visit','edit_visit','view_visit','manage_queue',
    'view_triage','view_consultation','view_lab_results',
    'view_inventory','view_referral'
);

-- Clinical Officer
INSERT INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions
WHERE permission_code IN (
    'view_patient','search_patient','view_visit',
    'record_triage','view_triage',
    'create_consultation','view_consultation',
    'create_prescription','create_referral','view_referral',
    'request_lab','view_lab_results','approve_lab_results',
    'view_inventory','view_reports'
);

-- Lab Technician
INSERT INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions
WHERE permission_code IN (
    'view_patient','search_patient','view_visit',
    'view_triage','view_consultation',
    'view_lab_results','enter_lab_results',
    'view_inventory'
);

-- Pharmacist
INSERT INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions
WHERE permission_code IN (
    'view_patient','search_patient','view_visit',
    'view_consultation','view_triage',
    'dispense_drug','manage_inventory','view_inventory',
    'view_lab_results','view_reports'
);

-- Dispensary Manager
INSERT INTO role_permissions (role_id, permission_id)
SELECT 6, id FROM permissions
WHERE permission_code IN (
    'create_patient','edit_patient','view_patient','search_patient',
    'create_visit','edit_visit','view_visit','manage_queue',
    'view_triage','view_consultation','view_lab_results',
    'view_inventory','manage_inventory',
    'view_referral','view_reports','export_reports',
    'manage_users','manage_staff','view_audit_logs'
);

-- ============================================================
-- SEED: lab_test_categories
-- ============================================================
INSERT INTO lab_test_categories (category_name, description) VALUES
('Haematology',   'Blood count and cell morphology tests'),
('Biochemistry',  'Blood chemistry and metabolic panel tests'),
('Microbiology',  'Bacterial culture, sensitivity and microscopy'),
('Urinalysis',    'Urine physical, chemical and microscopic analysis'),
('Malaria & RDT', 'Malaria rapid diagnostic and microscopy tests'),
('Serology',      'Antigen/antibody based immunological tests');

-- ============================================================
-- SEED: lab_test_types (common dispensary-level tests)
-- ============================================================
INSERT INTO lab_test_types
    (category_id, test_name, test_code, units, low_normal, high_normal,
     result_type, turnaround_hours)
VALUES
-- Haematology
(1, 'Full Blood Count (FBC)',             'FBC',    'cells/μL',  NULL,   NULL,   'Text',              2),
(1, 'Haemoglobin',                        'HGB',    'g/dL',      12.0,   17.5,   'Numeric',           2),
(1, 'White Blood Cell Count',             'WBC',    '×10³/μL',   4.5,    11.0,   'Numeric',           2),
(1, 'Platelet Count',                     'PLT',    '×10³/μL',   150.0,  400.0,  'Numeric',           2),
-- Biochemistry
(2, 'Random Blood Sugar (RBS)',           'RBS',    'mmol/L',    3.9,    7.8,    'Numeric',           1),
(2, 'Fasting Blood Sugar (FBS)',          'FBS',    'mmol/L',    3.9,    6.1,    'Numeric',           1),
(2, 'Creatinine',                         'CREAT',  'μmol/L',    62.0,   115.0,  'Numeric',           4),
(2, 'Total Cholesterol',                  'CHOL',   'mmol/L',    NULL,   5.2,    'Numeric',           4),
(2, 'Urea / BUN',                         'UREA',   'mmol/L',    2.5,    7.1,    'Numeric',           4),
-- Microbiology
(3, 'Urine Culture & Sensitivity',        'UC&S',   NULL,        NULL,   NULL,   'Text',              48),
(3, 'Stool Microscopy',                   'STOOL',  NULL,        NULL,   NULL,   'Text',              4),
-- Urinalysis
(4, 'Urinalysis (Dipstick)',              'UA-DIP', NULL,        NULL,   NULL,   'Text',              1),
(4, 'Urine Microscopy',                   'UA-MIC', NULL,        NULL,   NULL,   'Text',              2),
-- Malaria
(5, 'Malaria RDT (Rapid Test)',           'MAL-RDT','N/A',       NULL,   NULL,   'Positive/Negative', 1),
(5, 'Malaria Blood Slide (BS-M)',         'BS-M',   NULL,        NULL,   NULL,   'Positive/Negative', 2),
-- Serology
(6, 'HIV Rapid Test (1st line)',          'HIV-1',  NULL,        NULL,   NULL,   'Positive/Negative', 1),
(6, 'Hepatitis B Surface Antigen (HBsAg)','HBSAG', NULL,        NULL,   NULL,   'Positive/Negative', 1),
(6, 'Syphilis RPR / VDRL',               'RPR',    NULL,        NULL,   NULL,   'Positive/Negative', 1),
(6, 'Pregnancy Test (Urine hCG)',         'PREG',   NULL,        NULL,   NULL,   'Positive/Negative', 1),
(6, 'Widal Test (Typhoid)',               'WIDAL',  NULL,        NULL,   NULL,   'Text',              2);

-- ============================================================
-- SEED: medicine_categories
-- ============================================================
INSERT INTO medicine_categories (category_name, description) VALUES
('Analgesics & Anti-pyretics', 'Pain relief and fever reducing drugs'),
('Antibiotics',                'Antimicrobial agents'),
('Antimalarials',              'Anti-malarial drugs'),
('Antiretrovirals (ARVs)',     'HIV/AIDS treatment drugs'),
('Vitamins & Supplements',    'Nutritional supplements'),
('Antihypertensives',          'Blood pressure management drugs'),
('Antidiabetics',              'Blood sugar management drugs'),
('IV Fluids & Solutions',      'Intravenous fluids and electrolytes'),
('Dermatological',             'Skin treatment preparations'),
('Gastrointestinal',           'Digestive system medications');

-- ============================================================
-- SEED: referral_facilities
-- ============================================================
INSERT INTO referral_facilities
    (facility_name, facility_type, county, phone, address)
VALUES
('Meru County Referral Hospital',     'County Referral Hospital', 'Meru',    '+254 064 30340', 'Meru Town, Meru County'),
('Chuka Referral Hospital',           'Sub-County Hospital',      'Tharaka-Nithi', '+254 068 22045', 'Chuka Town, Tharaka-Nithi'),
('Nkubu Sub-County Hospital',         'Sub-County Hospital',      'Meru',    '+254 064 52200', 'Nkubu, Meru County'),
('Kenyatta National Hospital (KNH)',  'National Referral Hospital','Nairobi', '+254 020 2726300','Hospital Road, Nairobi'),
('Aga Khan University Hospital',      'Private Referral Hospital', 'Nairobi', '+254 020 3662000','3rd Parklands Avenue, Nairobi');

-- ============================================================
-- SEED: sample users (one per role)
-- NOTE: Replace password_hash values with actual bcrypt hashes
--       generated via PHP: password_hash('Password@123', PASSWORD_BCRYPT)
--       The placeholder below is a valid bcrypt hash of 'Password@123'
-- ============================================================

-- First insert a placeholder staff record for each sample user
INSERT INTO staff
    (staff_number, first_name, last_name, gender, primary_phone,
     job_title, department_id, employment_date)
VALUES
('KIN/STAFF/0001','System','Administrator','Male','+254700000001',
 'System Administrator', 6, CURDATE()),
('KIN/STAFF/0002','Jane','Mwangi','Female','+254700000002',
 'Records Officer', 1, CURDATE()),
('KIN/STAFF/0003','Dr. James','Muriuki','Male','+254700000003',
 'Clinical Officer', 3, CURDATE()),
('KIN/STAFF/0004','Alice','Karimi','Female','+254700000004',
 'Laboratory Technician', 4, CURDATE()),
('KIN/STAFF/0005','Brian','Omondi','Male','+254700000005',
 'Pharmacist', 5, CURDATE()),
('KIN/STAFF/0006','Grace','Njeru','Female','+254700000006',
 'Dispensary Manager', 6, CURDATE());

-- Insert user accounts linked to staff
INSERT INTO users
    (staff_id, username, email, password_hash, role_id,
     account_status, password_changed_at, must_change_password)
VALUES
(1, 'sysadmin',   'sysadmin@kinoru.go.ke',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- Password@123
 1, 'Active', NOW(), 1),
(2, 'j.mwangi',   'j.mwangi@kinoru.go.ke',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 2, 'Active', NOW(), 1),
(3, 'dr.muriuki', 'dr.muriuki@kinoru.go.ke',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 3, 'Active', NOW(), 1),
(4, 'a.karimi',   'a.karimi@kinoru.go.ke',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 4, 'Active', NOW(), 1),
(5, 'b.omondi',   'b.omondi@kinoru.go.ke',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 5, 'Active', NOW(), 1),
(6, 'g.njeru',    'g.njeru@kinoru.go.ke',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 6, 'Active', NOW(), 1);

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- KINORU DISPENSARY — KEY OPERATIONAL QUERIES
-- ============================================================

-- ============================================================
-- Q1. Patient Search
--     Search by patient_number, name, phone, or national ID
-- ============================================================
SELECT
    p.id,
    p.patient_number,
    CONCAT(p.first_name, ' ', COALESCE(p.middle_name,''), ' ', p.last_name) AS full_name,
    p.gender,
    p.date_of_birth,
    TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE())                          AS age,
    p.primary_phone,
    p.national_id,
    bg.code                                                                   AS blood_group,
    ms.label                                                                  AS marital_status,
    c.county_name,
    -- Last visit date
    (SELECT MAX(v.visit_date) FROM visits v
     WHERE v.patient_id = p.id AND v.is_deleted = 0)                         AS last_visit_date,
    -- Total visit count
    (SELECT COUNT(*) FROM visits v
     WHERE v.patient_id = p.id AND v.is_deleted = 0)                         AS total_visits
FROM patients p
LEFT JOIN blood_groups    bg ON bg.id = p.blood_group_id
LEFT JOIN marital_statuses ms ON ms.id = p.marital_status_id
LEFT JOIN counties         c  ON c.id  = p.county_id
WHERE p.is_deleted = 0
  AND (
      p.patient_number   LIKE :search_term   -- e.g. '%KIN/2024%'
   OR p.national_id      LIKE :search_term
   OR p.primary_phone    LIKE :search_term
   OR p.first_name       LIKE :search_term
   OR p.last_name        LIKE :search_term
   OR CONCAT(p.first_name,' ',p.last_name) LIKE :search_term
  )
ORDER BY p.last_name, p.first_name
LIMIT 20;

-- ============================================================
-- Q2. Create New Visit with Auto-Generated Visit Number & Queue
-- ============================================================
-- Step 1: Get next queue number for today
SELECT COALESCE(MAX(queue_number), 0) + 1 AS next_queue
FROM visits
WHERE visit_date = CURDATE();

-- Step 2: Insert new visit (use values from Step 1 in PHP)
INSERT INTO visits (
    visit_number,       -- PHP: 'KIN/V/'.date('Ymd').'/'.str_pad($queue,4,'0',STR_PAD_LEFT)
    patient_id,
    visit_date,
    visit_type,
    visit_status,
    queue_priority,
    queue_number,
    arrival_time,
    is_return_visit,
    payment_mode,
    created_by
) VALUES (
    :visit_number,
    :patient_id,
    CURDATE(),
    :visit_type,
    'Registered',
    :queue_priority,
    :queue_number,
    NOW(),
    :is_return_visit,
    :payment_mode,
    :created_by
);

-- ============================================================
-- Q3. Get Waiting Patients for Consultation (Doctor's Queue)
--     Returns patients sorted by priority then arrival time
-- ============================================================
SELECT
    v.id                                                                   AS visit_id,
    v.visit_number,
    v.queue_number,
    v.queue_priority,
    CASE v.queue_priority
        WHEN 1 THEN 'Emergency'
        WHEN 2 THEN 'Maternal'
        WHEN 3 THEN 'Child < 5'
        WHEN 4 THEN 'Elderly'
        ELSE        'Normal'
    END                                                                    AS priority_label,
    CONCAT(p.first_name,' ',p.last_name)                                   AS patient_name,
    p.gender,
    TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE())                        AS age,
    v.arrival_time,
    TIMESTAMPDIFF(MINUTE, v.arrival_time, NOW())                           AS waiting_minutes,
    t.temperature,
    t.blood_pressure_systolic,
    t.blood_pressure_diastolic,
    t.pulse_rate,
    t.oxygen_saturation,
    t.chief_complaint,
    t.triage_priority
FROM visits v
JOIN patients p ON p.id = v.patient_id
LEFT JOIN triage t ON t.visit_id = v.id
WHERE v.visit_date   = CURDATE()
  AND v.visit_status IN ('Triage','Waiting','Consultation')
  AND v.is_deleted   = 0
ORDER BY v.queue_priority ASC, v.arrival_time ASC;

-- ============================================================
-- Q4. Process Inventory Transaction (Dispense — FEFO batch)
-- ============================================================

-- Step A: Find oldest non-expired batch with remaining stock
SELECT
    sb.id              AS batch_id,
    sb.batch_number,
    sb.expiry_date,
    sb.quantity_remaining,
    sb.selling_price
FROM stock_batches sb
WHERE sb.medicine_id       = :medicine_id
  AND sb.quantity_remaining > 0
  AND sb.expiry_date        >= CURDATE()
  AND sb.is_quarantined     = 0
ORDER BY sb.expiry_date ASC   -- FEFO: First Expire First Out
LIMIT 1;

-- Step B: Deduct from batch
UPDATE stock_batches
SET quantity_remaining = quantity_remaining - :qty_dispensed,
    updated_at         = NOW()
WHERE id = :batch_id
  AND quantity_remaining >= :qty_dispensed;  -- Prevents over-dispense

-- Step C: Record inventory transaction
INSERT INTO inventory_transactions
    (medicine_id, batch_id, transaction_type, quantity,
     reference_id, reference_table, notes, transaction_date, created_by)
VALUES
    (:medicine_id, :batch_id, 'DISPENSE', -:qty_dispensed,
     :dispensation_id, 'dispensations', :notes, NOW(), :user_id);

-- Step D: Update prescription_item quantities
UPDATE prescription_items
SET quantity_dispensed = quantity_dispensed + :qty_dispensed,
    quantity_pending   = quantity_prescribed - (quantity_dispensed + :qty_dispensed),
    is_partial         = CASE WHEN (quantity_dispensed + :qty_dispensed) < quantity_prescribed
                              THEN 1 ELSE 0 END
WHERE id = :prescription_item_id;

-- ============================================================
-- Q5. Daily Patient Statistics Report
-- ============================================================
SELECT
    v.visit_date,
    COUNT(*)                                                               AS total_visits,
    SUM(CASE WHEN v.is_return_visit = 0 THEN 1 ELSE 0 END)               AS new_patients,
    SUM(CASE WHEN v.is_return_visit = 1 THEN 1 ELSE 0 END)               AS returning_patients,
    SUM(CASE WHEN v.queue_priority  = 1 THEN 1 ELSE 0 END)               AS emergency,
    SUM(CASE WHEN v.queue_priority  = 2 THEN 1 ELSE 0 END)               AS maternal,
    SUM(CASE WHEN v.queue_priority  = 3 THEN 1 ELSE 0 END)               AS children_under_5,
    SUM(CASE WHEN v.visit_status    = 'Completed'  THEN 1 ELSE 0 END)    AS completed,
    SUM(CASE WHEN v.visit_status    = 'Referred'   THEN 1 ELSE 0 END)    AS referred,
    SUM(CASE WHEN v.visit_status    = 'Cancelled'  THEN 1 ELSE 0 END)    AS cancelled,
    AVG(v.waiting_time_minutes)                                            AS avg_waiting_mins,
    -- Lab requests count
    (SELECT COUNT(*) FROM lab_requests lr
     JOIN visits lv ON lv.id = lr.visit_id
     WHERE lv.visit_date = v.visit_date)                                  AS lab_requests_total
FROM visits v
WHERE v.visit_date BETWEEN :date_from AND :date_to
  AND v.is_deleted = 0
GROUP BY v.visit_date
ORDER BY v.visit_date DESC;

-- ============================================================
-- Q6. Patient Complete History
--     All visits, consultations, diagnoses, prescriptions & labs
-- ============================================================
SELECT
    -- Visit info
    v.visit_number,
    v.visit_date,
    v.visit_type,
    v.visit_status,
    -- Triage
    t.temperature,
    t.blood_pressure_systolic,
    t.blood_pressure_diastolic,
    t.pulse_rate,
    t.oxygen_saturation,
    t.weight,
    t.chief_complaint,
    -- Consultation
    con.consultation_number,
    CONCAT(s.first_name,' ',s.last_name)  AS clinician,
    con.history_of_present_illness,
    con.physical_examination_findings,
    con.treatment_plan,
    con.follow_up_required,
    con.follow_up_date,
    -- Diagnoses (concatenated)
    (SELECT GROUP_CONCAT(
                CONCAT(d.diagnosis_description,
                       IF(d.diagnosis_code IS NOT NULL,
                          CONCAT(' [',d.diagnosis_code,']'),''))
                ORDER BY d.is_primary DESC SEPARATOR '; ')
     FROM diagnoses d WHERE d.consultation_id = con.id)                   AS diagnoses,
    -- Prescriptions
    (SELECT GROUP_CONCAT(
                CONCAT(m.medicine_name,' ',pi2.dosage,' ',pi2.frequency,
                       ' x ',pi2.duration_days,' days')
                ORDER BY pi2.id SEPARATOR '; ')
     FROM prescription_items pi2
     JOIN prescriptions pr ON pr.id = pi2.prescription_id
     JOIN medicines m       ON m.id  = pi2.medicine_id
     WHERE pr.visit_id = v.id)                                            AS prescriptions,
    -- Lab results summary
    (SELECT GROUP_CONCAT(
                CONCAT(ltt.test_name,': ',lri.result_value,
                       IF(lri.is_critical=1,' ⚠ CRITICAL',''))
                ORDER BY lri.id SEPARATOR '; ')
     FROM lab_result_items  lri
     JOIN lab_request_items lrit ON lrit.id = lri.lab_request_item_id
     JOIN lab_test_types    ltt  ON ltt.id  = lrit.test_type_id
     JOIN lab_results       lr   ON lr.id   = lri.lab_result_id
     JOIN lab_requests      lreq ON lreq.id = lr.lab_request_id
     WHERE lreq.visit_id = v.id)                                          AS lab_results
FROM visits v
LEFT JOIN triage       t   ON t.visit_id       = v.id
LEFT JOIN consultations con ON con.visit_id    = v.id
LEFT JOIN staff        s   ON s.id             = con.clinician_id
WHERE v.patient_id = :patient_id
  AND v.is_deleted  = 0
ORDER BY v.visit_date DESC, con.consultation_number ASC;

-- ============================================================
-- Q7. Current Stock Levels with Expiry Alerts
-- ============================================================
SELECT
    mc.category_name,
    m.id                                                                    AS medicine_id,
    m.medicine_name,
    m.formulation,
    m.strength,
    m.unit_of_measure,
    m.reorder_level,
    -- Current total stock
    COALESCE(SUM(sb.quantity_remaining), 0)                                AS current_stock,
    -- Stock valuation
    COALESCE(SUM(sb.quantity_remaining * sb.purchase_price), 0)           AS stock_value_ksh,
    -- Expiry alerts
    SUM(CASE WHEN sb.expiry_date BETWEEN CURDATE()
             AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)
             THEN sb.quantity_remaining ELSE 0 END)                        AS expiring_90_days,
    SUM(CASE WHEN sb.expiry_date BETWEEN CURDATE()
             AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
             THEN sb.quantity_remaining ELSE 0 END)                        AS expiring_30_days,
    MIN(sb.expiry_date)                                                    AS earliest_expiry,
    -- Stock status flag
    CASE
        WHEN COALESCE(SUM(sb.quantity_remaining),0) = 0           THEN 'OUT OF STOCK'
        WHEN COALESCE(SUM(sb.quantity_remaining),0) <= m.reorder_level THEN 'LOW STOCK'
        ELSE 'ADEQUATE'
    END                                                                    AS stock_status
FROM medicines m
JOIN medicine_categories mc ON mc.id = m.category_id
LEFT JOIN stock_batches  sb ON sb.medicine_id      = m.id
                            AND sb.quantity_remaining > 0
                            AND sb.expiry_date        >= CURDATE()
                            AND sb.is_quarantined      = 0
WHERE m.is_active  = 1
  AND m.is_deleted = 0
GROUP BY m.id, mc.category_name, m.medicine_name,
         m.formulation, m.strength, m.unit_of_measure, m.reorder_level
ORDER BY
    FIELD(stock_status,'OUT OF STOCK','LOW STOCK','ADEQUATE'),
    mc.category_name,
    m.medicine_name;

