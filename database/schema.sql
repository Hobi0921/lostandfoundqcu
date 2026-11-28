-- ==========================================================
-- iFind QCU | database/schema.sql  (draft)
-- MariaDB 10.4+ / MySQL 8, InnoDB, utf8mb4
--
-- Matches the ERD with two changes agreed during drafting:
--   * ITEM_REPORT has location_details (the exact spot, typed by the reporter)
--   * CAMPUS_LOCATION has no floor_or_room (buildings only)
--
-- Contains tables and reference data only. No accounts or items.
-- Run:  npm run db:reset  (creates the database, runs this file, then seeds)
-- reset.php splits this file on `;` and `//`, so keep both out of string literals.
-- ==========================================================

-- ---------- Lookup tables ----------

CREATE TABLE role (
  role_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_name    VARCHAR(50)  NOT NULL UNIQUE,
  description  TEXT
) ENGINE=InnoDB;

CREATE TABLE item_category (
  category_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_name  VARCHAR(80) NOT NULL UNIQUE,
  description    TEXT
) ENGINE=InnoDB;

CREATE TABLE campus_location (
  location_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_name  VARCHAR(100) NOT NULL UNIQUE,
  location_type  VARCHAR(30)  NOT NULL DEFAULT 'building'
) ENGINE=InnoDB;

-- ---------- People ----------

CREATE TABLE `user` (
  user_id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id              INT UNSIGNED NOT NULL,
  institutional_email  VARCHAR(255) NOT NULL UNIQUE,
  password_hash        VARCHAR(255) NULL,
  school_id_no         VARCHAR(30)  NULL,
  last_name            VARCHAR(100) NOT NULL,
  first_name           VARCHAR(100) NOT NULL,
  department           VARCHAR(150) NULL,
  contact_no           VARCHAR(20)  NULL,
  school_id_photo      VARCHAR(255) NULL, -- sign-up request only; the administrator compares it with the details
  account_status       VARCHAR(20)  NOT NULL DEFAULT 'active',
  must_change_password TINYINT(1)   NOT NULL DEFAULT 0, -- set by an administrator reset; cleared when the user picks their own
  date_registered      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_user_email  CHECK (institutional_email LIKE '%@qcu.edu.ph'),
  CONSTRAINT chk_user_status CHECK (account_status IN ('active', 'suspended', 'pending')),
  CONSTRAINT fk_user_role FOREIGN KEY (role_id) REFERENCES role (role_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- Reports ----------

CREATE TABLE item_report (
  report_id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_id           INT UNSIGNED NOT NULL,
  category_id           INT UNSIGNED NOT NULL,
  location_id           INT UNSIGNED NOT NULL,
  location_details      VARCHAR(200) NULL,
  report_type           VARCHAR(10)  NOT NULL,
  item_name             VARCHAR(120) NOT NULL,
  item_description      TEXT,
  distinguishing_marks  TEXT,
  date_occurred         DATETIME     NOT NULL,
  date_reported         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  item_status           VARCHAR(30)  NOT NULL,
  is_archived           BOOLEAN      NOT NULL DEFAULT FALSE,
  CONSTRAINT chk_report_type CHECK (report_type IN ('lost', 'found')),
  CONSTRAINT chk_report_status CHECK (item_status IN (
    'open', 'resolved',                                        -- lost reports
    'pending_surrender', 'in_custody', 'claim_pending',        -- found reports
    'awaiting_release', 'returned', 'disposed')),
  CONSTRAINT fk_report_reporter FOREIGN KEY (reporter_id) REFERENCES `user` (user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_report_category FOREIGN KEY (category_id) REFERENCES item_category (category_id) ON DELETE RESTRICT,
  CONSTRAINT fk_report_location FOREIGN KEY (location_id) REFERENCES campus_location (location_id) ON DELETE RESTRICT,
  INDEX idx_report_status_date (item_status, date_reported),
  INDEX idx_report_type_status (report_type, item_status),
  FULLTEXT INDEX ftx_report_text (item_name, item_description, location_details)
) ENGINE=InnoDB;

CREATE TABLE verification_question (
  question_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id        INT UNSIGNED NOT NULL,
  question_text    TEXT         NOT NULL,
  expected_answer  VARCHAR(120) NOT NULL,
  is_required      BOOLEAN      NOT NULL DEFAULT TRUE,
  CONSTRAINT fk_question_report FOREIGN KEY (report_id) REFERENCES item_report (report_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE item_photo (
  photo_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id    INT UNSIGNED NOT NULL,
  file_path    VARCHAR(255) NOT NULL,           -- e.g. /uploads/items/<uuid>.jpg
  uploaded_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_photo_report FOREIGN KEY (report_id) REFERENCES item_report (report_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- Custody and matching ----------

CREATE TABLE custody_record (
  custody_id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id           INT UNSIGNED NOT NULL UNIQUE,
  received_by         INT UNSIGNED NOT NULL,
  storage_location    VARCHAR(100) NOT NULL,   -- e.g. storage locker, New Academic Building
  date_deposited      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  retention_deadline  DATE         NOT NULL,
  disposal_status     VARCHAR(20)  NOT NULL DEFAULT 'retained',
  approved_by_one     INT UNSIGNED NULL,
  approved_by_two     INT UNSIGNED NULL,
  date_disposed       DATETIME     NULL,
  CONSTRAINT chk_custody_status CHECK (disposal_status IN ('retained', 'pending_disposal', 'disposed', 'released')),
  CONSTRAINT fk_custody_report   FOREIGN KEY (report_id)       REFERENCES item_report (report_id) ON DELETE RESTRICT,
  CONSTRAINT fk_custody_receiver FOREIGN KEY (received_by)     REFERENCES `user` (user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_custody_appr_one FOREIGN KEY (approved_by_one) REFERENCES `user` (user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_custody_appr_two FOREIGN KEY (approved_by_two) REFERENCES `user` (user_id) ON DELETE RESTRICT,
  INDEX idx_custody_deadline (disposal_status, retention_deadline),
  INDEX idx_custody_location (storage_location)
) ENGINE=InnoDB;

CREATE TABLE match_suggestion (
  match_id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lost_report_id   INT UNSIGNED NOT NULL,
  found_report_id  INT UNSIGNED NOT NULL,
  match_score      DECIMAL(3,2) NOT NULL,
  match_status     VARCHAR(20)  NOT NULL DEFAULT 'suggested',
  generated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_match_score  CHECK (match_score BETWEEN 0 AND 1),
  CONSTRAINT chk_match_status CHECK (match_status IN ('suggested', 'confirmed', 'dismissed')),
  CONSTRAINT uq_match_pair UNIQUE (lost_report_id, found_report_id),
  CONSTRAINT fk_match_lost  FOREIGN KEY (lost_report_id)  REFERENCES item_report (report_id) ON DELETE RESTRICT,
  CONSTRAINT fk_match_found FOREIGN KEY (found_report_id) REFERENCES item_report (report_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- Claims ----------

CREATE TABLE claim (
  claim_id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_id            INT UNSIGNED NOT NULL,
  claimant_id          INT UNSIGNED NOT NULL,
  date_filed           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  claim_status         VARCHAR(20)  NOT NULL DEFAULT 'pending',
  ownership_statement  TEXT         NOT NULL,
  reviewed_by          INT UNSIGNED NULL,
  date_reviewed        DATETIME     NULL,
  admin_remarks        TEXT         NULL,
  CONSTRAINT chk_claim_status CHECK (claim_status IN ('pending', 'approved', 'rejected', 'released')),
  CONSTRAINT fk_claim_report   FOREIGN KEY (report_id)   REFERENCES item_report (report_id) ON DELETE RESTRICT,
  CONSTRAINT fk_claim_claimant FOREIGN KEY (claimant_id) REFERENCES `user` (user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_claim_reviewer FOREIGN KEY (reviewed_by) REFERENCES `user` (user_id) ON DELETE RESTRICT,
  INDEX idx_claim_status_date (claim_status, date_filed)
) ENGINE=InnoDB;

CREATE TABLE claim_answer (
  answer_id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id          INT UNSIGNED NOT NULL,
  question_id       INT UNSIGNED NOT NULL,
  submitted_answer  VARCHAR(120) NOT NULL,
  is_correct        BOOLEAN      NOT NULL DEFAULT FALSE,
  CONSTRAINT uq_answer UNIQUE (claim_id, question_id),
  CONSTRAINT fk_answer_claim    FOREIGN KEY (claim_id)    REFERENCES claim (claim_id) ON DELETE RESTRICT,
  CONSTRAINT fk_answer_question FOREIGN KEY (question_id) REFERENCES verification_question (question_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE claim_proof (
  proof_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id     INT UNSIGNED NOT NULL,
  proof_type   VARCHAR(30)  NOT NULL DEFAULT 'photo',
  file_path    VARCHAR(255) NOT NULL,
  uploaded_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_proof_claim FOREIGN KEY (claim_id) REFERENCES claim (claim_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE retrieval_log (
  retrieval_id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id             INT UNSIGNED NOT NULL UNIQUE,
  released_by          INT UNSIGNED NOT NULL,
  claimant_full_name   VARCHAR(120) NOT NULL,
  claimant_age         TINYINT UNSIGNED NOT NULL,
  claimant_school_id   VARCHAR(30)  NOT NULL,
  digital_signature    TEXT         NOT NULL,   -- path to /uploads/signatures/<uuid>.svg
  date_released        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_retrieval_claim    FOREIGN KEY (claim_id)    REFERENCES claim (claim_id) ON DELETE RESTRICT,
  CONSTRAINT fk_retrieval_releaser FOREIGN KEY (released_by) REFERENCES `user` (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- Logs and messages ----------

CREATE TABLE notification (
  notification_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL,
  report_id        INT UNSIGNED NULL,
  claim_id         INT UNSIGNED NULL,
  notif_type       VARCHAR(30)  NOT NULL,   -- match, claim, turnover, release
  channel          VARCHAR(20)  NOT NULL DEFAULT 'in_app',   -- in_app or email
  message          TEXT         NOT NULL,
  is_read          BOOLEAN      NOT NULL DEFAULT FALSE,
  date_sent        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_user   FOREIGN KEY (user_id)   REFERENCES `user` (user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_notif_report FOREIGN KEY (report_id) REFERENCES item_report (report_id) ON DELETE RESTRICT,
  CONSTRAINT fk_notif_claim  FOREIGN KEY (claim_id)  REFERENCES claim (claim_id) ON DELETE RESTRICT,
  INDEX idx_notif_inbox (user_id, is_read, date_sent)
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  audit_id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id           INT UNSIGNED NULL,       -- NULL = system
  entity_name       VARCHAR(50)  NOT NULL,
  entity_id         INT UNSIGNED NOT NULL,
  action_type       VARCHAR(10)  NOT NULL,
  old_value         TEXT         NULL,       -- JSON
  new_value         TEXT         NULL,       -- JSON
  ip_address        VARCHAR(45)  NULL,
  action_timestamp  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_audit_action CHECK (action_type IN ('INSERT', 'UPDATE', 'DELETE')),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES `user` (user_id) ON DELETE RESTRICT,
  INDEX idx_audit_entity (entity_name, entity_id),
  INDEX idx_audit_time (action_timestamp)
) ENGINE=InnoDB;

CREATE TABLE offline_sync_log (
  sync_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  device_id    VARCHAR(64)  NOT NULL,
  payload      TEXT         NOT NULL,       -- JSON, without photo data
  sync_status  VARCHAR(20)  NOT NULL DEFAULT 'queued',
  queued_at    DATETIME     NOT NULL,
  synced_at    DATETIME     NULL,
  CONSTRAINT chk_sync_status CHECK (sync_status IN ('queued', 'synced', 'failed')),
  CONSTRAINT fk_sync_user FOREIGN KEY (user_id) REFERENCES `user` (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE sign_in_attempt (
  attempt_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(255) NOT NULL,
  attempted_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempt (email, attempted_at)
) ENGINE=InnoDB;

-- ==========================================================
-- Triggers
-- The app sets these per connection before each write:
--   SET @app_user_id = <signed-in user_id>, @app_ip = '<client IP>';
-- ==========================================================

DELIMITER //

-- Audit: item reports
CREATE TRIGGER trg_item_report_ai AFTER INSERT ON item_report FOR EACH ROW
BEGIN
  INSERT INTO audit_log (user_id, entity_name, entity_id, action_type, new_value, ip_address)
  VALUES (@app_user_id, 'item_report', NEW.report_id, 'INSERT',
          JSON_OBJECT('report_type', NEW.report_type, 'item_name', NEW.item_name, 'item_status', NEW.item_status),
          @app_ip);
END//

CREATE TRIGGER trg_item_report_au AFTER UPDATE ON item_report FOR EACH ROW
BEGIN
  IF NOT (OLD.item_status <=> NEW.item_status) OR NOT (OLD.is_archived <=> NEW.is_archived) THEN
    INSERT INTO audit_log (user_id, entity_name, entity_id, action_type, old_value, new_value, ip_address)
    VALUES (@app_user_id, 'item_report', NEW.report_id, 'UPDATE',
            JSON_OBJECT('item_status', OLD.item_status, 'is_archived', OLD.is_archived),
            JSON_OBJECT('item_status', NEW.item_status, 'is_archived', NEW.is_archived),
            @app_ip);
  END IF;
END//

-- Audit: claims
CREATE TRIGGER trg_claim_ai AFTER INSERT ON claim FOR EACH ROW
BEGIN
  INSERT INTO audit_log (user_id, entity_name, entity_id, action_type, new_value, ip_address)
  VALUES (@app_user_id, 'claim', NEW.claim_id, 'INSERT',
          JSON_OBJECT('report_id', NEW.report_id, 'claimant_id', NEW.claimant_id, 'claim_status', NEW.claim_status),
          @app_ip);
END//

CREATE TRIGGER trg_claim_au AFTER UPDATE ON claim FOR EACH ROW
BEGIN
  INSERT INTO audit_log (user_id, entity_name, entity_id, action_type, old_value, new_value, ip_address)
  VALUES (@app_user_id, 'claim', NEW.claim_id, 'UPDATE',
          JSON_OBJECT('claim_status', OLD.claim_status),
          JSON_OBJECT('claim_status', NEW.claim_status, 'reviewed_by', NEW.reviewed_by, 'admin_remarks', NEW.admin_remarks),
          @app_ip);
END//

-- Audit: custody
CREATE TRIGGER trg_custody_ai AFTER INSERT ON custody_record FOR EACH ROW
BEGIN
  INSERT INTO audit_log (user_id, entity_name, entity_id, action_type, new_value, ip_address)
  VALUES (@app_user_id, 'custody_record', NEW.custody_id, 'INSERT',
          JSON_OBJECT('report_id', NEW.report_id, 'storage_location', NEW.storage_location, 'retention_deadline', NEW.retention_deadline),
          @app_ip);
END//

-- Dual approval: disposal needs two different approvers, after the deadline
CREATE TRIGGER trg_custody_bu BEFORE UPDATE ON custody_record FOR EACH ROW
BEGIN
  IF NEW.approved_by_two IS NOT NULL AND NEW.approved_by_two = NEW.approved_by_one THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A different custodian must give the second approval.';
  END IF;
  IF NEW.disposal_status = 'disposed' AND (NEW.approved_by_one IS NULL OR NEW.approved_by_two IS NULL) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Disposal needs two approvals.';
  END IF;
  IF NEW.disposal_status = 'disposed' AND NEW.retention_deadline >= CURDATE() THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The retention period has not ended.';
  END IF;
END//

CREATE TRIGGER trg_custody_au AFTER UPDATE ON custody_record FOR EACH ROW
BEGIN
  INSERT INTO audit_log (user_id, entity_name, entity_id, action_type, old_value, new_value, ip_address)
  VALUES (@app_user_id, 'custody_record', NEW.custody_id, 'UPDATE',
          JSON_OBJECT('disposal_status', OLD.disposal_status, 'approved_by_one', OLD.approved_by_one),
          JSON_OBJECT('disposal_status', NEW.disposal_status, 'approved_by_one', NEW.approved_by_one, 'approved_by_two', NEW.approved_by_two),
          @app_ip);
END//

-- Audit: releases
CREATE TRIGGER trg_retrieval_ai AFTER INSERT ON retrieval_log FOR EACH ROW
BEGIN
  INSERT INTO audit_log (user_id, entity_name, entity_id, action_type, new_value, ip_address)
  VALUES (@app_user_id, 'retrieval_log', NEW.retrieval_id, 'INSERT',
          JSON_OBJECT('claim_id', NEW.claim_id, 'released_by', NEW.released_by, 'claimant_school_id', NEW.claimant_school_id),
          @app_ip);
END//

DELIMITER ;

-- ==========================================================
-- Reference data (same order as seedReferenceData() in js/app.js)
-- ==========================================================

INSERT INTO role (role_name, description) VALUES
  ('Student',        'Can report, search, and claim items.'),
  ('Faculty/Staff',  'Can report, search, and claim items.'),
  ('Custodian',      'Manages custody, reviews claims, approves disposal.'),
  ('Security Guard', 'Receives turnovers and releases items.'),
  ('Administrator',  'Full access, including the activity log.');

INSERT INTO item_category (category_name) VALUES
  ('Electronics'), ('IDs and cards'), ('Bags'), ('Books and notes'), ('Clothing'),
  ('Keys'), ('Tumblers and bottles'), ('Accessories'), ('Umbrellas'), ('Others');

INSERT INTO campus_location (building_name, location_type) VALUES
  ('Bautista Building',     'building'),
  ('New Academic Building', 'building'),
  ('Belmonte Building',     'building'),
  ('Open Grounds (OG)',     'open area'),
  ('Admin Building',        'building'),
  ('Korphil Building',      'building');
