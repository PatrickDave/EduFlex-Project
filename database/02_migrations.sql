-- ============================================================================
-- EduFlex: schema migrations
--
-- Brings an EXISTING eduflex database up to date WITHOUT destroying anything.
--
-- 01_schema.sql begins with DROP DATABASE. That is correct for a first install
-- and for the browser tests, and catastrophic for a database you have been
-- using: every account, upload, topic and mastery score goes with it. This file
-- exists so a schema change never costs you your data again.
--
-- Import:  phpMyAdmin > eduflex > Import > choose this file > Go
-- Or CLI:  mysql -u root eduflex < database/02_migrations.sql
-- Or:      php tools/migrate.php        (reports what it changed)
--
-- Safe to run more than once. Every statement uses IF NOT EXISTS, so running it
-- against an already-current database changes nothing and reports nothing.
-- MariaDB, which is what XAMPP ships, supports IF NOT EXISTS on ALTER TABLE.
-- MySQL 8 does not; on MySQL use tools/migrate.php, which checks first.
--
-- When you add a column or a table:
--   1. add it to 01_schema.sql, so a fresh install gets it
--   2. add the matching ALTER here, so an existing database gets it too
--   3. add it to database/SCHEMA-NOTES.md with the reason
-- All three, or a teammate's database and yours quietly disagree.
-- ============================================================================

USE eduflex;

-- 2026-10-10 Email verification. tools/migrate.php is portable across MySQL/MariaDB.
ALTER TABLE user ADD COLUMN IF NOT EXISTS email_verified_at DATETIME NULL DEFAULT NULL;
CREATE TABLE IF NOT EXISTS email_verification (
  user_id INT(11) NOT NULL PRIMARY KEY,
  challenge_id CHAR(32) NOT NULL,
  binding_hash CHAR(64) NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  credential_hash CHAR(64) NOT NULL,
  expires_at BIGINT NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  last_sent_at BIGINT NOT NULL,
  send_window_start BIGINT NOT NULL,
  sends_in_window INT NOT NULL DEFAULT 0,
  blocked_until BIGINT NOT NULL DEFAULT 0,
  consumed TINYINT NOT NULL DEFAULT 0,
  CONSTRAINT fk_verification_user FOREIGN KEY (user_id) REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS trusted_browser (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  user_id INT(11) NOT NULL,
  credential_hash CHAR(64) NOT NULL,
  created_at BIGINT NOT NULL,
  expires_at BIGINT NOT NULL,
  registration_pending TINYINT NOT NULL DEFAULT 0,
  KEY idx_trust_user_expiry (user_id, expires_at),
  CONSTRAINT fk_trust_user FOREIGN KEY (user_id) REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE trusted_browser ADD COLUMN IF NOT EXISTS registration_pending TINYINT NOT NULL DEFAULT 0;


-- ---------------------------------------------------------------------------
-- 2026-09-14  Login rate limiting.
--
-- One row per FAILED sign-in attempt. Without it the login form accepts
-- unlimited password guesses. See SCHEMA-NOTES.md section 6.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempt (
  attempt_id   INT(11)      NOT NULL AUTO_INCREMENT,
  email        VARCHAR(255) NOT NULL,
  ip_address   VARCHAR(45)  NOT NULL,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (attempt_id),
  KEY idx_login_identity (email, ip_address, attempted_at),
  KEY idx_login_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- 2026-09-15  Profile pictures.
--
-- Path to the learner's uploaded picture, relative to the project root, or
-- NULL when they have not set one. See SCHEMA-NOTES.md section 7.
-- ---------------------------------------------------------------------------
ALTER TABLE user
  ADD COLUMN IF NOT EXISTS avatar_path VARCHAR(255) NULL DEFAULT NULL
  AFTER account_status;


-- ---------------------------------------------------------------------------
-- 2026-09-16  Mock examinations.
--
-- An examination spans several topics and several Bloom levels, and until now
-- an item's topic and level came only from its activity. These two nullable
-- columns let an item carry its own. A practice set leaves them NULL and
-- behaves exactly as before. See SCHEMA-NOTES.md section 8.
-- ---------------------------------------------------------------------------
ALTER TABLE activity_item
  ADD COLUMN IF NOT EXISTS topic_progress_id INT(11) NULL DEFAULT NULL
  AFTER explanation;

ALTER TABLE activity_item
  ADD COLUMN IF NOT EXISTS bloom_level VARCHAR(20) NULL DEFAULT NULL
  AFTER topic_progress_id;


-- ---------------------------------------------------------------------------
-- 2026-11-01  The support queue, and who may read it.
--
-- Module 7 recorded a learner's request and then nobody could see it: the
-- status column was written as 'open' at creation and no code anywhere changed
-- it, so "View Request Status" showed "Recorded" forever. The adviser asked for
-- an admin view at the second consultation.
--
-- One flag, set by hand in phpMyAdmin. Nothing in the interface grants it, so
-- there is no path by which a learner could promote themselves. Default 0 means
-- every existing account stays a plain learner. See SCHEMA-NOTES.md section 9.
--
--     UPDATE user SET is_admin = 1 WHERE email = 'patrickcagas123@gmail.com';
-- ---------------------------------------------------------------------------
ALTER TABLE user
  ADD COLUMN IF NOT EXISTS is_admin TINYINT(1) NOT NULL DEFAULT 0
  AFTER email_verified_at;


-- ---------------------------------------------------------------------------
-- 2026-11-02  One browser, more than one account.
--
-- trusted_browser was keyed on token_hash alone, so a browser token could
-- belong to exactly one account. The cookie holds one token, so trusting a
-- second account minted a new token and overwrote the cookie: the first
-- account's row stayed in the table but the browser no longer held its token,
-- and every later sign-in as that account demanded a code again.
--
-- Patrick hit this switching between his learner account and
-- eduflex54@gmail.com in the same browser. Reproduced with two accounts in one
-- cookie jar: the first was challenged on every login, the second never.
--
-- Keying on (token_hash, user_id) lets one browser carry a row per account.
-- Nothing is dropped and no row is lost; only the key changes.
-- ---------------------------------------------------------------------------
ALTER TABLE trusted_browser
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (token_hash, user_id);


-- ---------------------------------------------------------------------------
-- 2026-11-19  Replies on support requests.
--
-- The team could change a request's status but could not say anything back, so
-- a learner saw "Being looked at" and never learned what was found. One row per
-- message under a request; the learner can answer back. Nothing is dropped.
-- See SCHEMA-NOTES.md section 11.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS support_reply (
  reply_id     INT(11)      NOT NULL AUTO_INCREMENT,
  request_id   INT(11)      NOT NULL,
  author_id    INT(11)      NULL,
  from_team    TINYINT(1)   NOT NULL DEFAULT 0,
  message      TEXT         NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (reply_id),
  KEY idx_reply_request (request_id, reply_id),
  CONSTRAINT fk_reply_request FOREIGN KEY (request_id)
    REFERENCES support_request (request_id) ON DELETE CASCADE,
  CONSTRAINT fk_reply_author FOREIGN KEY (author_id)
    REFERENCES user (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2026-12-04 Panel revision: exam tracks and the business model.

-- ---------------------------------------------------------------------------
-- EXAM TRACKS  (ADDED -- panel revision, oral defense December 2026)
--
-- The panel asked for EduFlex to guide people preparing for licensing and
-- qualifying exams: Civil Service, Insurance Commission, certifications,
-- college entrance and PRC board reviews. A "track" is one such exam, and its
-- subject areas are what a readiness score is weighted by.
--
-- to_verify is on every seeded row ON PURPOSE. EduFlex does not know the real
-- table of specifications for any of these exams, and a weight or a passing
-- score invented by a developer and shown as fact is exactly what a panelist
-- who knows the exam will catch. The flag is surfaced in the interface until
-- the team confirms the figures against the governing body's own published
-- table. See SCHEMA-NOTES.md 12.
--
-- created_by_user_id is what keeps learner data scoped: NULL means a seeded
-- track, shared and read only; a value means one learner's Custom track.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS exam_track (
  exam_track_id      INT(11)       NOT NULL AUTO_INCREMENT,
  -- Stable name for seeded rows, so a re-run of the seed cannot duplicate
  -- them. NULL for a learner's Custom track; MySQL allows many NULLs in a
  -- UNIQUE index, which is what makes that work.
  slug               VARCHAR(80)       NULL,
  name               VARCHAR(160)  NOT NULL,
  category           VARCHAR(40)   NOT NULL,
  governing_body     VARCHAR(160)  NOT NULL DEFAULT '',
  description        TEXT              NULL,
  item_format        VARCHAR(40)   NOT NULL DEFAULT 'multiple_choice_4',
  time_limit_minutes INT(11)           NULL,
  passing_score      DECIMAL(5,2)      NULL,
  to_verify          TINYINT(1)    NOT NULL DEFAULT 1,
  created_by_user_id INT(11)           NULL,
  created_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (exam_track_id),
  UNIQUE KEY uq_exam_track_slug (slug),
  KEY idx_exam_track_category (category),
  KEY idx_exam_track_owner (created_by_user_id),
  CONSTRAINT fk_exam_track_owner FOREIGN KEY (created_by_user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS exam_subject_area (
  subject_area_id INT(11)      NOT NULL AUTO_INCREMENT,
  exam_track_id   INT(11)      NOT NULL,
  name            VARCHAR(160) NOT NULL,
  weight_percent  DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  to_verify       TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order      INT(11)      NOT NULL DEFAULT 0,
  PRIMARY KEY (subject_area_id),
  UNIQUE KEY uq_area_per_track (exam_track_id, name),
  CONSTRAINT fk_area_track FOREIGN KEY (exam_track_id)
    REFERENCES exam_track (exam_track_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_exam_track (
  user_exam_track_id INT(11)    NOT NULL AUTO_INCREMENT,
  user_id            INT(11)    NOT NULL,
  exam_track_id      INT(11)    NOT NULL,
  target_exam_date   DATE           NULL,
  is_active          TINYINT(1) NOT NULL DEFAULT 0,
  created_at         DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_exam_track_id),
  UNIQUE KEY uq_user_track (user_id, exam_track_id),
  KEY idx_user_track_active (user_id, is_active),
  CONSTRAINT fk_user_track_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_user_track_track FOREIGN KEY (exam_track_id)
    REFERENCES exam_track (exam_track_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One subject area per detected topic, which is why topic_progress_id is the
-- PRIMARY KEY rather than half of a composite: correcting a mapping is then a
-- replace, not a delete and an insert. Learner scoping is inherited through
-- topic_progress, which is already keyed on user_id.
CREATE TABLE IF NOT EXISTS topic_subject_area (
  topic_progress_id INT(11)     NOT NULL,
  subject_area_id   INT(11)     NOT NULL,
  mapped_by         VARCHAR(10) NOT NULL DEFAULT 'auto',
  mapped_at         DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (topic_progress_id),
  KEY idx_map_area (subject_area_id),
  CONSTRAINT fk_map_topic FOREIGN KEY (topic_progress_id)
    REFERENCES topic_progress (topic_progress_id) ON DELETE CASCADE,
  CONSTRAINT fk_map_area FOREIGN KEY (subject_area_id)
    REFERENCES exam_subject_area (subject_area_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- PLANS AND LIMITS  (ADDED -- panel revision, oral defense December 2026)
--
-- The panel also asked for a business model. The limits live in a table and
-- not in PHP so the team can change them without a deploy, which is what the
-- revision brief asked for.
--
-- limit_value: -1 unlimited, 0 not allowed on this plan, any other number is
-- the allowance. One column carries both an allowance and a feature flag on
-- purpose; a separate feature table would be a second place to look.
-- See SCHEMA-NOTES.md 16.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS plan (
  plan_id        INT(11)       NOT NULL AUTO_INCREMENT,
  code           VARCHAR(20)   NOT NULL,
  label          VARCHAR(60)   NOT NULL,
  summary        VARCHAR(255)  NOT NULL DEFAULT '',
  price_php      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  billing_period VARCHAR(20)   NOT NULL DEFAULT 'month',
  is_available   TINYINT(1)    NOT NULL DEFAULT 1,
  sort_order     INT(11)       NOT NULL DEFAULT 0,
  PRIMARY KEY (plan_id),
  UNIQUE KEY uq_plan_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS plan_limit (
  plan_id     INT(11)     NOT NULL,
  limit_key   VARCHAR(40) NOT NULL,
  limit_value INT(11)     NOT NULL,
  PRIMARY KEY (plan_id, limit_key),
  CONSTRAINT fk_limit_plan FOREIGN KEY (plan_id)
    REFERENCES plan (plan_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- period_start is the day for a per-day allowance, and a fixed sentinel date
-- for a lifetime one, so both shapes share one table and one primary key.
CREATE TABLE IF NOT EXISTS usage_counter (
  user_id      INT(11)     NOT NULL,
  limit_key    VARCHAR(40) NOT NULL,
  period_start DATE        NOT NULL,
  used         INT(11)     NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, limit_key, period_start),
  CONSTRAINT fk_usage_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Simulated checkout. No payment gateway is integrated and none is pretended:
-- a learner records a reference number, and a team member approves or rejects
-- it in the help desk. The hook where GCash or PayMongo would connect is
-- marked in includes/payments.php. See SCHEMA-NOTES.md 18.
CREATE TABLE IF NOT EXISTS payment (
  payment_id         INT(11)       NOT NULL AUTO_INCREMENT,
  user_id            INT(11)       NOT NULL,
  plan_id            INT(11)       NOT NULL,
  reference_no       VARCHAR(40)   NOT NULL,
  amount_php         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  method             VARCHAR(20)   NOT NULL DEFAULT 'simulated',
  status             VARCHAR(20)   NOT NULL DEFAULT 'pending',
  note               VARCHAR(255)      NULL,
  submitted_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at         DATETIME          NULL,
  decided_by_user_id INT(11)           NULL,
  PRIMARY KEY (payment_id),
  UNIQUE KEY uq_payment_reference (reference_no),
  KEY idx_payment_user (user_id, payment_id),
  KEY idx_payment_status (status, payment_id),
  CONSTRAINT fk_payment_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_payment_plan FOREIGN KEY (plan_id)
    REFERENCES plan (plan_id),
  CONSTRAINT fk_payment_decider FOREIGN KEY (decided_by_user_id)
    REFERENCES user (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS institution (
  institution_id INT(11)      NOT NULL AUTO_INCREMENT,
  name           VARCHAR(160) NOT NULL,
  admin_user_id  INT(11)      NOT NULL,
  plan_id        INT(11)          NULL,
  seats          INT(11)      NOT NULL DEFAULT 0,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (institution_id),
  KEY idx_institution_admin (admin_user_id),
  CONSTRAINT fk_institution_admin FOREIGN KEY (admin_user_id)
    REFERENCES user (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_institution_plan FOREIGN KEY (plan_id)
    REFERENCES plan (plan_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS institution_member (
  institution_id INT(11)  NOT NULL,
  user_id        INT(11)  NOT NULL,
  joined_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (institution_id, user_id),
  KEY idx_member_user (user_id),
  CONSTRAINT fk_member_institution FOREIGN KEY (institution_id)
    REFERENCES institution (institution_id) ON DELETE CASCADE,
  CONSTRAINT fk_member_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- SEEDS
--
-- INSERT IGNORE against a UNIQUE natural key (plan.code, exam_track.slug,
-- exam_subject_area name within a track) so re-running this file, or running
-- tools/migrate.php twice, cannot duplicate a row.
--
-- EVERY exam figure below is a PLACEHOLDER carrying to_verify = 1. The subject
-- area NAMES are the published components of each exam; the WEIGHTS are split
-- evenly because EduFlex does not know the real table of specifications, and
-- the interface says so until the team confirms them with the governing body.
-- Do not remove the flag by guessing. See SCHEMA-NOTES.md 12.
-- ---------------------------------------------------------------------------

INSERT IGNORE INTO plan (code, label, summary, price_php, billing_period, is_available, sort_order) VALUES
  ('free', 'Free',
   'Enough to prepare for one exam, at no cost.',
   0.00, 'month', 1, 1),
  ('premium', 'Premium',
   'No limits, mock examinations and the readiness report.',
   199.00, 'month', 1, 2),
  ('institutional', 'Institutional',
   'For review centres and schools: a group of learners under one administrator.',
   0.00, 'quote', 1, 3);

-- -1 unlimited, 0 not allowed, anything else an allowance.
INSERT IGNORE INTO plan_limit (plan_id, limit_key, limit_value)
SELECT p.plan_id, v.limit_key, v.limit_value FROM plan p JOIN (
  SELECT 'free' AS code, 'uploads_total'              AS limit_key,  3 AS limit_value UNION ALL
  SELECT 'free', 'sets_per_day',                2 UNION ALL
  SELECT 'free', 'companion_messages_per_day', 10 UNION ALL
  SELECT 'free', 'exam_tracks',                 1 UNION ALL
  SELECT 'free', 'mock_exam',                   0 UNION ALL
  SELECT 'free', 'readiness_report',            0 UNION ALL
  SELECT 'premium', 'uploads_total',              -1 UNION ALL
  SELECT 'premium', 'sets_per_day',               -1 UNION ALL
  SELECT 'premium', 'companion_messages_per_day', -1 UNION ALL
  SELECT 'premium', 'exam_tracks',                -1 UNION ALL
  SELECT 'premium', 'mock_exam',                  -1 UNION ALL
  SELECT 'premium', 'readiness_report',           -1 UNION ALL
  SELECT 'institutional', 'uploads_total',              -1 UNION ALL
  SELECT 'institutional', 'sets_per_day',               -1 UNION ALL
  SELECT 'institutional', 'companion_messages_per_day', -1 UNION ALL
  SELECT 'institutional', 'exam_tracks',                -1 UNION ALL
  SELECT 'institutional', 'mock_exam',                  -1 UNION ALL
  SELECT 'institutional', 'readiness_report',           -1
) v ON v.code = p.code;

INSERT IGNORE INTO exam_track
  (slug, name, category, governing_body, description, item_format, to_verify) VALUES
  ('csc-professional', 'Civil Service Exam (Professional)', 'civil_service',
   'Civil Service Commission',
   'Career Service Professional eligibility examination.', 'multiple_choice_4', 1),
  ('prc-let', 'Licensure Examination for Teachers', 'prc_board',
   'Professional Regulation Commission',
   'Board examination for teachers.', 'multiple_choice_4', 1),
  ('ic-traditional-life', 'Insurance Commission: Traditional Life Agent', 'insurance',
   'Insurance Commission',
   'Licensing examination for traditional life insurance agents.', 'multiple_choice_4', 1),
  ('cert-generic', 'Professional Certification', 'certification',
   'Certifying body',
   'A generic certification track. Rename the subject areas to match your own certification.',
   'multiple_choice_4', 1),
  ('upcat', 'UPCAT', 'college_entrance',
   'University of the Philippines',
   'University of the Philippines College Admission Test.', 'multiple_choice_4', 1);

INSERT IGNORE INTO exam_subject_area (exam_track_id, name, weight_percent, to_verify, sort_order)
SELECT t.exam_track_id, v.name, v.weight_percent, 1, v.sort_order
FROM exam_track t JOIN (
  SELECT 'csc-professional' AS slug, 'Verbal Ability'       AS name, 25.00 AS weight_percent, 1 AS sort_order UNION ALL
  SELECT 'csc-professional', 'Analytical Ability',    25.00, 2 UNION ALL
  SELECT 'csc-professional', 'Numerical Ability',     25.00, 3 UNION ALL
  SELECT 'csc-professional', 'General Information',   25.00, 4 UNION ALL
  SELECT 'prc-let', 'General Education',              33.34, 1 UNION ALL
  SELECT 'prc-let', 'Professional Education',         33.33, 2 UNION ALL
  SELECT 'prc-let', 'Area of Specialization',         33.33, 3 UNION ALL
  SELECT 'ic-traditional-life', 'Insurance Principles and Practice', 25.00, 1 UNION ALL
  SELECT 'ic-traditional-life', 'Life Insurance Products',           25.00, 2 UNION ALL
  SELECT 'ic-traditional-life', 'Insurance Code and Regulation',     25.00, 3 UNION ALL
  SELECT 'ic-traditional-life', 'Ethics and Professional Conduct',   25.00, 4 UNION ALL
  SELECT 'cert-generic', 'Domain Knowledge',          33.34, 1 UNION ALL
  SELECT 'cert-generic', 'Applied Practice',          33.33, 2 UNION ALL
  SELECT 'cert-generic', 'Standards and Ethics',      33.33, 3 UNION ALL
  SELECT 'upcat', 'Language Proficiency',             25.00, 1 UNION ALL
  SELECT 'upcat', 'Reading Comprehension',            25.00, 2 UNION ALL
  SELECT 'upcat', 'Mathematics',                      25.00, 3 UNION ALL
  SELECT 'upcat', 'Science',                          25.00, 4
) v ON v.slug = t.slug;

-- plan_id on SUBSCRIPTION. The FOREIGN KEY is added by
-- tools/migrate.php, not here: IF NOT EXISTS on a constraint is not
-- portable between MariaDB and MySQL, and a hand import must not stop
-- halfway. See SCHEMA-NOTES.md 17.
ALTER TABLE subscription ADD COLUMN IF NOT EXISTS plan_id INT(11) NULL DEFAULT NULL;

UPDATE subscription s JOIN plan p ON p.code = s.plan_type
   SET s.plan_id = p.plan_id WHERE s.plan_id IS NULL;
