-- ============================================================================
--  Digitalized Health Card System  -  Office of the City Health
--  MySQL 5.7+/8.x or MariaDB 10.4+ (XAMPP)   |   Import via phpMyAdmin or CLI
-- ============================================================================

CREATE DATABASE IF NOT EXISTS healthcard
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE healthcard;

-- ----------------------------------------------------------------------------
-- Users (front-desk Staff and Admin)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Users (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username           VARCHAR(50)  NOT NULL,
    name               VARCHAR(100) NOT NULL,
    email              VARCHAR(190) NOT NULL,
    role               ENUM('Staff','Admin') NOT NULL DEFAULT 'Staff',
    password_hash      VARCHAR(255) NOT NULL,
    otp_code           VARCHAR(255) NULL,                 -- bcrypt hash of the 6-digit code
    otp_purpose        ENUM('login','profile') NULL,
    otp_expires_at     DATETIME NULL,                     -- valid for 10 minutes
    otp_attempts       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    otp_sent_at        DATETIME NULL,
    is_verified        TINYINT(1) NOT NULL DEFAULT 0,
    theme_color        ENUM('BLUE','GREEN','RED','YELLOW') NOT NULL DEFAULT 'GREEN',
    dark_mode          TINYINT(1) NOT NULL DEFAULT 0,
    sidebar_collapsed  TINYINT(1) NOT NULL DEFAULT 0,
    failed_logins      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until       DATETIME NULL,
    last_login_at      DATETIME NULL,
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Application (one row per health card application, encoded by front-desk staff)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Application (
    id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    OR_Number              VARCHAR(30) NOT NULL,
    HealthCard_Number      VARCHAR(30) NULL,               -- assigned when ready for release
    card_color             ENUM('GREEN','YELLOW','GRAY') NOT NULL,
    full_name              VARCHAR(120) NOT NULL,
    age                    TINYINT UNSIGNED NOT NULL,
    gender                 ENUM('Male','Female') NOT NULL,
    occupation             VARCHAR(100) NULL,               -- not collected for GRAY cards
    workplace              VARCHAR(150) NULL,               -- not collected for GRAY cards
    barangay               VARCHAR(100) NOT NULL,           -- must exist in Barangay (masterlist)
    contact_number         VARCHAR(30)  NULL,               -- collected only when booking a seminar
    status                 ENUM('Processing','In Progress','Pending','Claimed') NOT NULL DEFAULT 'Processing',
    status_before_pending  ENUM('Processing','In Progress','Claimed') NULL,
    pending_reason         TEXT NULL,
    pending_colors         VARCHAR(40) NULL,                -- e.g. 'GREEN,YELLOW' (multi-select on the Pending form)
    pending_at             DATETIME NULL,
    encoded_by             INT UNSIGNED NULL,
    claimed_at             DATETIME NULL,
    created_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- shown as the "Processed Date"
    updated_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_application_or (OR_Number),
    UNIQUE KEY uq_application_hc (HealthCard_Number),
    KEY idx_application_color_status (card_color, status),
    KEY idx_application_name (full_name),
    KEY idx_application_created (created_at),
    KEY idx_application_claimed (claimed_at),
    CONSTRAINT fk_application_user FOREIGN KEY (encoded_by)
        REFERENCES Users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Uploaded lab documents.  ON DELETE CASCADE: removing an application removes
-- its document rows.  Validity: X-ray = 6 months, Fecalysis = 2 weeks.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS UploadedDocument (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id BIGINT UNSIGNED NOT NULL,
    doc_type       ENUM('XRAY','FECALYSIS') NOT NULL,
    original_name  VARCHAR(255) NOT NULL,
    stored_name    VARCHAR(80)  NOT NULL,
    mime_type      VARCHAR(100) NOT NULL,
    file_size      INT UNSIGNED NOT NULL,
    uploaded_at    DATETIME NOT NULL,
    expires_at     DATETIME NULL,                           -- filled by trigger
    uploaded_by    INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_document_stored (stored_name),
    KEY idx_document_app_type (application_id, doc_type, expires_at),
    CONSTRAINT fk_document_application FOREIGN KEY (application_id)
        REFERENCES Application (id) ON DELETE CASCADE,
    CONSTRAINT fk_document_user FOREIGN KEY (uploaded_by)
        REFERENCES Users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Which requirements each card colour needs
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS LabRequirement (
    card_color  ENUM('GREEN','YELLOW','GRAY') NOT NULL,
    requirement ENUM('XRAY','FECALYSIS','SEMINAR') NOT NULL,
    PRIMARY KEY (card_color, requirement)
) ENGINE=InnoDB;

INSERT IGNORE INTO LabRequirement (card_color, requirement) VALUES
    ('GREEN',  'XRAY'),
    ('YELLOW', 'SEMINAR'),
    ('YELLOW', 'XRAY'),
    ('YELLOW', 'FECALYSIS'),
    ('GRAY',   'XRAY');

-- ----------------------------------------------------------------------------
-- Food Safety Seminar bookings (YELLOW only).  Wednesdays and Fridays only:
-- enforced in PHP (schedule_seminar.php) AND by this CHECK constraint
-- (DAYOFWEEK: Sunday=1 ... Wednesday=4 ... Friday=6).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS SeminarBooking (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id BIGINT UNSIGNED NOT NULL,
    seminar_date   DATE NOT NULL,
    status         ENUM('Scheduled','Attended') NOT NULL DEFAULT 'Scheduled',
    scheduled_by   INT UNSIGNED NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_seminar_application (application_id),
    KEY idx_seminar_date (seminar_date),
    CONSTRAINT fk_seminar_application FOREIGN KEY (application_id)
        REFERENCES Application (id) ON DELETE CASCADE,
    CONSTRAINT fk_seminar_user FOREIGN KEY (scheduled_by)
        REFERENCES Users (id) ON DELETE SET NULL,
    CONSTRAINT chk_seminar_wed_fri CHECK (DAYOFWEEK(seminar_date) IN (4, 6))
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Audit trail
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS TrackingLog (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id BIGINT UNSIGNED NOT NULL,
    action         VARCHAR(255) NOT NULL,
    performed_by   INT UNSIGNED NULL,
    logged_at      DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_log_application (application_id, logged_at),
    CONSTRAINT fk_log_application FOREIGN KEY (application_id)
        REFERENCES Application (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Barangay masterlist (used by the form dropdowns and filters)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Barangay (
    id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_barangay_name (name)
) ENGINE=InnoDB;

INSERT IGNORE INTO Barangay (name) VALUES
    ('Arena Blanco'),
    ('Ayala'),
    ('Baliwasan'),
    ('Baluno'),
    ('Boalan'),
    ('Bolong'),
    ('Buenavista'),
    ('Bunguiao'),
    ('Busay'),
    ('Cabaluay'),
    ('Cabatangan'),
    ('Cacao'),
    ('Calabasa'),
    ('Calarian'),
    ('Camino Nuevo'),
    ('Campo Islam'),
    ('Canelar'),
    ('Capisan'),
    ('Cawit'),
    ('Culianan'),
    ('Curuan'),
    ('Dita'),
    ('Divisoria'),
    ('Dulian (Upper Bunguiao)'),
    ('Dulian (Upper Pasonanca)'),
    ('Guisao'),
    ('Guiwan'),
    ('Kasanyangan'),
    ('La Paz'),
    ('Labuan'),
    ('Lamisahan'),
    ('Landang Gua'),
    ('Landang Laum'),
    ('Lanzones'),
    ('Lapakan'),
    ('Latuan (Curuan)'),
    ('Licomo'),
    ('Limaong'),
    ('Limpapa'),
    ('Lubigan'),
    ('Lumayang'),
    ('Lumbangan'),
    ('Lunzuran'),
    ('Maasin'),
    ('Malagutay'),
    ('Mampang'),
    ('Manalipa'),
    ('Mangusu'),
    ('Manicahan'),
    ('Mariki'),
    ('Mercedes'),
    ('Muti'),
    ('Pamucutan'),
    ('Pangapuyan'),
    ('Panubigan'),
    ('Pasilmanta'),
    ('Pasobolong'),
    ('Pasonanca'),
    ('Patalon'),
    ('Putik'),
    ('Quiniput'),
    ('Recodo'),
    ('Rio Hondo'),
    ('Salaan'),
    ('San Jose Cawa-Cawa'),
    ('San Jose Gusu'),
    ('San Ramon'),
    ('San Roque'),
    ('Sangali'),
    ('Santa Barbara'),
    ('Santa Catalina'),
    ('Santa Maria'),
    ('Santo Niño'),
    ('Sibulao'),
    ('Sinubung'),
    ('Sinunoc'),
    ('Tagasilay'),
    ('Taguiti'),
    ('Talabaan'),
    ('Talisayan'),
    ('Talon-Talon'),
    ('Taluksangay'),
    ('Tetuan'),
    ('Tictapul'),
    ('Tigbalabag'),
    ('Tigtabon'),
    ('Tolosa'),
    ('Tugbungan'),
    ('Tulungatung'),
    ('Tumaga'),
    ('Tumalutab'),
    ('Tumitus'),
    ('Victoria'),
    ('Vitali'),
    ('Zambowood'),
    ('Zone I'),
    ('Zone II'),
    ('Zone III'),
    ('Zone IV');

-- ----------------------------------------------------------------------------
-- Record of deleted accounts (who, why, by whom)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS AccountLog (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_name    VARCHAR(100) NOT NULL,
    user_email   VARCHAR(190) NOT NULL,
    user_role    VARCHAR(20)  NOT NULL,
    reason       VARCHAR(255) NOT NULL,
    deleted_by   INT UNSIGNED NULL,
    deleted_at   DATETIME NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Triggers
-- The PHP layer runs  SET @app_user_id = <id>  on its connection so the trigger
-- can record who made the change.
-- ----------------------------------------------------------------------------
DELIMITER $$

DROP TRIGGER IF EXISTS trg_application_after_insert$$
CREATE TRIGGER trg_application_after_insert
AFTER INSERT ON Application
FOR EACH ROW
BEGIN
    INSERT INTO TrackingLog (application_id, action, performed_by, logged_at)
    VALUES (NEW.id, CONCAT('Application encoded (OR ', NEW.OR_Number, ', ', NEW.card_color, ')'),
            @app_user_id, CURRENT_TIMESTAMP());
END$$

DROP TRIGGER IF EXISTS trg_application_after_update$$
CREATE TRIGGER trg_application_after_update
AFTER UPDATE ON Application
FOR EACH ROW
BEGIN
    IF NOT (OLD.status <=> NEW.status) THEN
        INSERT INTO TrackingLog (application_id, action, performed_by, logged_at)
        VALUES (NEW.id,
                CONCAT('Status changed: ', OLD.status, ' -> ', NEW.status),
                @app_user_id, CURRENT_TIMESTAMP());
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_document_before_insert$$
CREATE TRIGGER trg_document_before_insert
BEFORE INSERT ON UploadedDocument
FOR EACH ROW
BEGIN
    IF NEW.expires_at IS NULL THEN
        IF NEW.doc_type = 'XRAY' THEN
            SET NEW.expires_at = DATE_ADD(NEW.uploaded_at, INTERVAL 6 MONTH);
        ELSEIF NEW.doc_type = 'FECALYSIS' THEN
            SET NEW.expires_at = DATE_ADD(NEW.uploaded_at, INTERVAL 14 DAY);
        END IF;
    END IF;
END$$

DELIMITER ;

-- ----------------------------------------------------------------------------
-- Seeded administrators (added automatically on import; re-importing resets them).
--   Delima    djoncrisczar@gmail.com   (username: delima)
--   Reindrix  creindrix@gmail.com      (username: reindrix)
-- Sign in with the username or the e-mail. Change the passwords after first login.
-- ----------------------------------------------------------------------------
INSERT INTO Users (username, name, email, role, password_hash, is_verified, theme_color) VALUES
    ('delima',   'Delima',   'djoncrisczar@gmail.com', 'Admin', '$2y$10$MR4vp6DB36C3bmLG/pxI5.H96mo2Fk/SHFeGE36Y5skSjzvS8nDRK', 1, 'GREEN'),
    ('reindrix', 'Reindrix', 'creindrix@gmail.com',    'Admin', '$2y$10$7cHyTy92ikaanWt/l/nptuWs2H3t3hhWW9PRcCMgOCdbj7/epL36m', 1, 'GREEN')
ON DUPLICATE KEY UPDATE
    name = VALUES(name), role = 'Admin', is_verified = 1,
    password_hash = VALUES(password_hash), failed_logins = 0, locked_until = NULL;
