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


-- ---------------------------------------------------------------------------
-- 2026-12-03  Dismissing a request from the help desk bell.
--
-- NULL means the request shows in the bell when it needs a reply. Otherwise it
-- holds the newest reply_id (0 when there were none) at the moment the team
-- dismissed it; a later reply changes that id and the request comes back.
-- Nothing is dropped. See SCHEMA-NOTES.md section 12.
-- MySQL 8 has no ADD COLUMN IF NOT EXISTS; tools/migrate.php checks first.
-- ---------------------------------------------------------------------------
ALTER TABLE support_request
  ADD COLUMN bell_dismissed_reply INT(11) NULL DEFAULT NULL AFTER created_at;


-- ---------------------------------------------------------------------------
-- 2026-12-03  Identification Practice and the full Mock Examination.
--
-- accepted_answers: other correct ways to write an identification answer,
-- written by the model with the question. NULL for multiple choice.
-- response_check: how each typed answer was accepted (exact, alternative,
-- AI checker, blank), for the review screen. Nothing is dropped.
-- See SCHEMA-NOTES.md sections 13 and 14.
-- MySQL 8 has no ADD COLUMN IF NOT EXISTS; tools/migrate.php checks first.
-- ---------------------------------------------------------------------------
ALTER TABLE activity_item
  ADD COLUMN accepted_answers TEXT NULL DEFAULT NULL AFTER bloom_level;

CREATE TABLE IF NOT EXISTS response_check (
  response_id  INT(11)      NOT NULL,
  method       VARCHAR(10)  NOT NULL,
  detail       VARCHAR(255)     NULL DEFAULT NULL,
  PRIMARY KEY (response_id),
  CONSTRAINT fk_check_response FOREIGN KEY (response_id)
    REFERENCES attempt_response (response_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- 2026-12-03  The business model: Free, Premium and Institutional plans.
--
-- plan: each plan's live settings, edited from Plans and Institutions in the
-- admin dashboard. NULL limits mean unlimited. institution and
-- institution_member: partner schools and which learners belong to them.
-- No payment of any kind. Nothing is dropped; existing subscription rows are
-- untouched and stay on whatever plan they had (every one is 'free').
-- See SCHEMA-NOTES.md section 15.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS plan (
  plan_key           VARCHAR(20)  NOT NULL,
  label              VARCHAR(40)  NOT NULL,
  summary            VARCHAR(255) NOT NULL,
  price_note         VARCHAR(120) NOT NULL DEFAULT '',
  daily_generations  INT(11)          NULL DEFAULT NULL,
  weekly_mock_exams  INT(11)          NULL DEFAULT NULL,
  advanced_analytics TINYINT(1)   NOT NULL DEFAULT 0,
  study_plan         TINYINT(1)   NOT NULL DEFAULT 0,
  group_access       TINYINT(1)   NOT NULL DEFAULT 0,
  is_offered         TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order         INT(11)      NOT NULL DEFAULT 0,
  updated_at         DATETIME         NULL DEFAULT NULL,
  PRIMARY KEY (plan_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO plan (plan_key, label, summary, price_note, daily_generations, weekly_mock_exams,
                         advanced_analytics, study_plan, group_access, is_offered, sort_order) VALUES
  ('free', 'Free', 'Every core feature of EduFlex, with a daily allowance of new AI-written questions.',
   'Free for every learner.', 10, 1, 0, 0, 0, 1, 1),
  ('premium', 'Premium', 'For learners preparing seriously: no allowances, deeper analytics and a study plan.',
   'Granted by the EduFlex team. No payment is taken in this version.', NULL, NULL, 1, 1, 0, 1, 2),
  ('institutional', 'Institutional', 'Premium for every student of a partner school, with group progress monitoring.',
   'Through a partnership agreement with a school.', NULL, NULL, 1, 1, 1, 1, 3);

CREATE TABLE IF NOT EXISTS institution (
  institution_id INT(11)      NOT NULL AUTO_INCREMENT,
  name           VARCHAR(160) NOT NULL,
  contact_name   VARCHAR(150) NOT NULL DEFAULT '',
  contact_email  VARCHAR(255) NOT NULL DEFAULT '',
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (institution_id),
  UNIQUE KEY uq_institution_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS institution_member (
  user_id        INT(11)  NOT NULL,
  institution_id INT(11)  NOT NULL,
  joined_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  KEY idx_member_institution (institution_id),
  CONSTRAINT fk_member_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_member_institution FOREIGN KEY (institution_id)
    REFERENCES institution (institution_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- 2026-12-03  Subscription and pricing: Free, Student Premium, EduFlex Pro.
--
-- plan.price_monthly: the planned monthly price in pesos. Nothing is charged.
-- plan row 'pro' added. The 'premium' row is renamed Student Premium and given
-- its price and limits ONLY if the team never edited it (updated_at IS NULL),
-- so a choice someone made on the admin screen is never overwritten.
-- subscription.activation: how a plan was switched on (team, demo, self).
-- app_setting: the demonstration-mode switch, on by default.
-- Nothing is dropped. See SCHEMA-NOTES.md section 16.
-- MySQL 8 has no ADD COLUMN IF NOT EXISTS; tools/migrate.php checks first.
-- ---------------------------------------------------------------------------
ALTER TABLE plan ADD COLUMN price_monthly DECIMAL(8,2) NOT NULL DEFAULT 0.00 AFTER price_note;

UPDATE plan SET label = 'Student Premium', price_monthly = 49.00, daily_generations = 40, weekly_mock_exams = 5,
       summary = 'The best value for most students: four times the questions, weekly mock exams, analytics and a study plan.',
       price_note = 'Less than a cup of coffee a week.'
 WHERE plan_key = 'premium' AND updated_at IS NULL;
UPDATE plan SET sort_order = 4, summary = 'EduFlex Pro for every student of a partner school, with group progress monitoring.',
       price_note = 'Priced per school through a partnership agreement.'
 WHERE plan_key = 'institutional' AND updated_at IS NULL;
UPDATE plan SET price_note = 'Free for every student, always.' WHERE plan_key = 'free' AND updated_at IS NULL;

INSERT IGNORE INTO plan (plan_key, label, summary, price_note, price_monthly, daily_generations,
                         weekly_mock_exams, advanced_analytics, study_plan, group_access, is_offered, sort_order) VALUES
  ('pro', 'EduFlex Pro', 'For board-exam and heavy reviewers: no limits on questions or mock examinations.',
   'For intensive review seasons.', 99.00, NULL, NULL, 1, 1, 0, 1, 3);

ALTER TABLE subscription ADD COLUMN activation VARCHAR(10) NULL DEFAULT NULL AFTER expires_at;

CREATE TABLE IF NOT EXISTS app_setting (
  setting_key    VARCHAR(50)  NOT NULL,
  setting_value  VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO app_setting (setting_key, setting_value) VALUES ('subscription_demo_mode', '1');

-- 2026-12-07 Revision sheet item 1 (FEROLINO): exam tracks.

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
-- SEEDED TRACKS
--
-- One or more track for every line of the adviser's revision sheet, so the
-- revision can be checked against it item by item:
--
--   "licensing exam"        -> category licensure
--   "CSC exams"             -> category civil_service
--   "Insurance commission"  -> category insurance
--   "certification exam"    -> category certification
--   "UPCAT"                 -> category college_entrance
--   "Board Exam Reviewer"   -> category prc_board
--   "etc."                  -> category custom, which a learner creates
--
-- INSERT IGNORE against the UNIQUE slug, so re-running cannot duplicate.
--
-- EVERY WEIGHT BELOW IS A PLACEHOLDER, split evenly, carrying to_verify = 1.
-- The subject area NAMES are the published components of each examination.
-- The WEIGHTS are not known: EduFlex does not hold the Table of
-- Specifications for any of these, and the screens say so until the team
-- confirms each one with the governing body. Do not clear the flag by
-- guessing. See SCHEMA-NOTES.md 12.
-- ---------------------------------------------------------------------------

INSERT IGNORE INTO exam_track
  (slug, name, category, governing_body, description, item_format, to_verify) VALUES
  ('lic-generic', 'Licensure Examination', 'licensure',
   'Professional Regulatory Board or licensing authority',
   'A general licensure track. Rename the subject areas to match your own licence examination.',
   'multiple_choice_4', 1),
  ('csc-professional', 'Civil Service Exam (Professional)', 'civil_service',
   'Civil Service Commission',
   'Career Service Professional eligibility examination.', 'multiple_choice_4', 1),
  ('csc-subprofessional', 'Civil Service Exam (Sub-Professional)', 'civil_service',
   'Civil Service Commission',
   'Career Service Sub-Professional eligibility examination.', 'multiple_choice_4', 1),
  ('ic-traditional-life', 'Insurance Commission: Traditional Life Agent', 'insurance',
   'Insurance Commission',
   'Licensing examination for traditional life insurance agents.', 'multiple_choice_4', 1),
  ('cert-generic', 'Professional Certification', 'certification',
   'Certifying body',
   'A general certification track. Rename the subject areas to match your own certification.',
   'multiple_choice_4', 1),
  ('upcat', 'UPCAT', 'college_entrance',
   'University of the Philippines',
   'University of the Philippines College Admission Test.', 'multiple_choice_4', 1),
  ('prc-board-review', 'Board Examination Review', 'prc_board',
   'Professional Regulation Commission',
   'A general board review track. Rename the subject areas to match your own board examination.',
   'multiple_choice_4', 1),
  ('prc-let', 'Licensure Examination for Teachers', 'prc_board',
   'Professional Regulation Commission',
   'Board examination for teachers.', 'multiple_choice_4', 1);

INSERT IGNORE INTO exam_subject_area (exam_track_id, name, weight_percent, to_verify, sort_order)
SELECT t.exam_track_id, v.name, v.weight_percent, 1, v.sort_order
FROM exam_track t JOIN (
  SELECT 'lic-generic' AS slug, 'General Knowledge' AS name, 33.34 AS weight_percent, 1 AS sort_order UNION ALL
  SELECT 'lic-generic', 'Professional Practice',                33.33, 2 UNION ALL
  SELECT 'lic-generic', 'Law and Ethics',                       33.33, 3 UNION ALL
  SELECT 'csc-professional', 'Verbal Ability',                  25.00, 1 UNION ALL
  SELECT 'csc-professional', 'Analytical Ability',              25.00, 2 UNION ALL
  SELECT 'csc-professional', 'Numerical Ability',               25.00, 3 UNION ALL
  SELECT 'csc-professional', 'General Information',             25.00, 4 UNION ALL
  SELECT 'csc-subprofessional', 'Verbal Ability',               25.00, 1 UNION ALL
  SELECT 'csc-subprofessional', 'Numerical Ability',            25.00, 2 UNION ALL
  SELECT 'csc-subprofessional', 'Clerical Ability',             25.00, 3 UNION ALL
  SELECT 'csc-subprofessional', 'General Information',          25.00, 4 UNION ALL
  SELECT 'ic-traditional-life', 'Insurance Principles and Practice', 25.00, 1 UNION ALL
  SELECT 'ic-traditional-life', 'Life Insurance Products',           25.00, 2 UNION ALL
  SELECT 'ic-traditional-life', 'Insurance Code and Regulation',     25.00, 3 UNION ALL
  SELECT 'ic-traditional-life', 'Ethics and Professional Conduct',   25.00, 4 UNION ALL
  SELECT 'cert-generic', 'Domain Knowledge',                    33.34, 1 UNION ALL
  SELECT 'cert-generic', 'Applied Practice',                    33.33, 2 UNION ALL
  SELECT 'cert-generic', 'Standards and Ethics',                33.33, 3 UNION ALL
  SELECT 'upcat', 'Language Proficiency',                       25.00, 1 UNION ALL
  SELECT 'upcat', 'Reading Comprehension',                      25.00, 2 UNION ALL
  SELECT 'upcat', 'Mathematics',                                25.00, 3 UNION ALL
  SELECT 'upcat', 'Science',                                    25.00, 4 UNION ALL
  SELECT 'prc-board-review', 'Core Subjects',                   33.34, 1 UNION ALL
  SELECT 'prc-board-review', 'Major Subjects',                  33.33, 2 UNION ALL
  SELECT 'prc-board-review', 'Professional Practice and Ethics', 33.33, 3 UNION ALL
  SELECT 'prc-let', 'General Education',                        33.34, 1 UNION ALL
  SELECT 'prc-let', 'Professional Education',                   33.33, 2 UNION ALL
  SELECT 'prc-let', 'Area of Specialization',                   33.33, 3
) v ON v.slug = t.slug;

-- 2026-12-07 Starter materials, so a new learner can practise at once.

-- ---------------------------------------------------------------------------
-- STARTER MATERIALS  (ADDED 7 December 2026)
--
-- Patrick's suggestion: ship a reviewer or two for each kind of examination so
-- a learner can start practising on the day they sign up, instead of meeting
-- "No data" on every subject area until they find a document of their own.
--
-- THE TEXT LIVES IN THESE TABLES, NOT IN A FILE. resource_chunk.content is
-- already how EduFlex stores what it extracted, so a starter material is just
-- those rows written ahead of time. Three consequences, all good:
--
--   - Adopting one costs ZERO provider calls. No upload, no extraction, no
--     topic detection. Practising on it afterwards costs the same one call
--     per set of eight that any material does.
--   - There is no file, so InfinityFree's 10 MB per-file cap is irrelevant.
--   - The topics come with their subject area already attached, so a learner
--     who adopts one sees a readiness figure immediately.
--
-- WHAT MAY BE SHIPPED HERE. Nothing copied from a commercial reviewer, ever.
-- Only text the project may lawfully distribute: works of the Government of
-- the Philippines, openly licensed material with attribution, or prose the
-- team wrote. source_note and licence_note are NOT decoration; they are shown
-- on screen and they are the answer when a panelist asks where this came from.
-- See SCHEMA-NOTES.md 18.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS starter_material (
  starter_material_id INT(11)      NOT NULL AUTO_INCREMENT,
  slug                VARCHAR(80)  NOT NULL,
  exam_track_id       INT(11)      NOT NULL,
  title               VARCHAR(255) NOT NULL,
  summary             VARCHAR(500) NOT NULL DEFAULT '',
  -- Where the words came from, shown to the learner.
  source_note         VARCHAR(500) NOT NULL DEFAULT '',
  -- Why EduFlex may distribute them. Read this before adding a row.
  licence_note        VARCHAR(255) NOT NULL DEFAULT '',
  to_verify           TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order          INT(11)      NOT NULL DEFAULT 0,
  PRIMARY KEY (starter_material_id),
  UNIQUE KEY uq_starter_slug (slug),
  KEY idx_starter_track (exam_track_id),
  CONSTRAINT fk_starter_track FOREIGN KEY (exam_track_id)
    REFERENCES exam_track (exam_track_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS starter_chunk (
  starter_chunk_id    INT(11) NOT NULL AUTO_INCREMENT,
  starter_material_id INT(11) NOT NULL,
  chunk_index         INT(11) NOT NULL,
  content             TEXT    NOT NULL,
  word_count          INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (starter_chunk_id),
  UNIQUE KEY uq_starter_chunk (starter_material_id, chunk_index),
  CONSTRAINT fk_starter_chunk_material FOREIGN KEY (starter_material_id)
    REFERENCES starter_material (starter_material_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The topics a learner gets on adoption, with their subject area already
-- decided. Written by hand rather than detected, which is the whole reason
-- adopting one spends no quota.
CREATE TABLE IF NOT EXISTS starter_topic (
  starter_topic_id    INT(11)      NOT NULL AUTO_INCREMENT,
  starter_material_id INT(11)      NOT NULL,
  topic_name          VARCHAR(255) NOT NULL,
  subject_area_id     INT(11)          NULL,
  sort_order          INT(11)      NOT NULL DEFAULT 0,
  PRIMARY KEY (starter_topic_id),
  UNIQUE KEY uq_starter_topic (starter_material_id, topic_name),
  KEY idx_starter_topic_area (subject_area_id),
  CONSTRAINT fk_starter_topic_material FOREIGN KEY (starter_material_id)
    REFERENCES starter_material (starter_material_id) ON DELETE CASCADE,
  CONSTRAINT fk_starter_topic_area FOREIGN KEY (subject_area_id)
    REFERENCES exam_subject_area (subject_area_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- starter_material_id on LEARNING_RESOURCE. The FOREIGN KEY is added by
-- tools/migrate.php, not here, for the reason SCHEMA-NOTES.md 17 gives.
ALTER TABLE learning_resource
  ADD COLUMN IF NOT EXISTS starter_material_id INT(11) NULL DEFAULT NULL;

-- ---------------------------------------------------------------------------
-- STARTER MATERIAL SEED
--
-- Two materials, both of which EduFlex may lawfully distribute. Read the
-- licence_note on each before adding a third. INSERT IGNORE against the
-- UNIQUE slug, so re-running cannot duplicate.
-- ---------------------------------------------------------------------------

INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT 'csc-general-information', t.exam_track_id, 'Civil Service: General Information Primer', 'The 1987 Constitution and the Code of Conduct for Public Officials, which is what the General Information part of the Career Service Examination draws on.', 'Written from the 1987 Constitution of the Republic of the Philippines and Republic Act 6713, the Code of Conduct and Ethical Standards for Public Officials and Employees.', 'Works of the Government of the Philippines. Confirm agency approval before any commercial use.', 1, 1
  FROM exam_track t WHERE t.slug = 'csc-professional';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, 'The 1987 Constitution and why it comes first. The Constitution of the Republic of the Philippines, ratified in 1987, is the supreme law of the land. Every statute, executive order, local ordinance and administrative rule takes its authority from it, and anything that contradicts it is void. That single idea, constitutional supremacy, is the reason questions about government so often begin here. The document opens with a Preamble, which states the aims of the Filipino people but creates no enforceable rights by itself. Article I defines the national territory. Article II sets out the Declaration of Principles and State Policies: that the Philippines is a democratic and republican State, that sovereignty resides in the people and all government authority emanates from them, that civilian authority is at all times supreme over the military, and that the State shall maintain honesty and integrity in the public service. A principle differs from a policy in how a court treats it. Principles in Article II are generally treated as self-executing statements of the character of the State; many of the policies are not, and need implementing legislation before anyone can sue on them. The distinction matters whenever a question asks whether a provision can be enforced directly or only through a law passed by Congress.', 210
  FROM starter_material s WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, 'The Bill of Rights. Article III is the part of the Constitution that limits what government may do to a person. It protects life, liberty and property, and no person may be deprived of any of them without due process of law, nor denied the equal protection of the laws. Due process has two faces. Procedural due process asks whether a fair method was followed: notice, an opportunity to be heard, and an impartial decision maker. Substantive due process asks whether the rule itself is reasonable and serves a lawful purpose. A penalty imposed without a hearing fails the first; a rule that is arbitrary on its face fails the second. Other guarantees follow. Searches and seizures require a warrant issued on probable cause, personally determined by a judge, describing the place and the persons or things with particularity. The privacy of communication is protected. Speech, expression, the press, assembly and petition are protected. No law may be made respecting an establishment of religion or prohibiting its free exercise. A person accused of a crime is presumed innocent, must be informed of the accusation, and may not be compelled to testify against themselves. Excessive fines and cruel, degrading or inhuman punishment are forbidden, and no person may be imprisoned for debt or for non-payment of a poll tax.', 218
  FROM starter_material s WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, 'The three branches of government. Power is separated so that no single office holds all of it, and each branch checks the others. Legislative power is vested in Congress, which has two chambers. The Senate has twenty-four senators elected at large for six-year terms, with a limit of two consecutive terms. The House of Representatives has members elected from legislative districts together with party-list representatives, serving three-year terms, limited to three consecutive terms. A bill becomes law when both chambers pass it and the President signs it, or when Congress overrides a veto by two-thirds of each chamber voting separately. Executive power is vested in the President, elected for a single six-year term and not eligible for re-election. The Vice-President is elected separately and may serve two consecutive terms. The President appoints department heads, commands the armed forces, and may grant reprieves and pardons after conviction, except in impeachment. Judicial power is vested in the Supreme Court and in lower courts established by law. The Supreme Court is composed of a Chief Justice and fourteen Associate Justices. Judicial power includes the duty to settle actual controversies and to determine whether any branch of government has acted with grave abuse of discretion amounting to lack or excess of jurisdiction.', 208
  FROM starter_material s WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, 'Republic Act 6713 and the eight norms of conduct. The Code of Conduct and Ethical Standards for Public Officials and Employees, enacted in 1989, states the standard expected of everyone in government service. It declares that public office is a public trust, and sets out eight norms that every official and employee is expected to observe. Commitment to public interest means acting with the highest degree of excellence and loyalty to the public, and always putting the public interest above personal interest. Professionalism means performing duties with skill and dedication, and discouraging wrong perceptions of one role as a means of personal gain. Justness and sincerity means remaining true to the people, acting with justice, and refraining from doing acts contrary to law, good morals and public policy. Political neutrality means providing service to everyone without unfair discrimination and regardless of party affiliation. Responsiveness to the public means extending prompt, courteous and adequate service and providing information on policies in understandable terms. Nationalism and patriotism means being loyal to the Republic and to the Filipino people. Commitment to democracy means upholding the Constitution and putting loyalty to country above loyalty to persons or party. Simple living means leading modest lives appropriate to one position and income.', 204
  FROM starter_material s WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, 'Duties, prohibitions and accountability under RA 6713. Beyond the norms, the law imposes concrete duties that appear often in examinations because they are specific and checkable. Officials and employees must act promptly on letters and requests, replying within fifteen working days from receipt. They must process documents and papers expeditiously, and must attend to anyone who wants to transact business during office hours, including at lunch. They must submit annually a sworn Statement of Assets, Liabilities and Net Worth, together with a disclosure of business interests and financial connections, and identify relatives in government within the fourth civil degree. The prohibitions are equally concrete. An official may not have a financial or material interest in any transaction requiring the approval of their office. They may not engage in outside employment or private practice that conflicts with their functions. They may not disclose or misuse confidential information to further a private interest. They may not solicit or accept, directly or indirectly, any gift, gratuity, favour, loan or anything of monetary value in the course of official duties, or in connection with any transaction affected by their office. Where a conflict of interest arises, the official is required to resign the private position or divest the holding within sixty days of assuming office.', 210
  FROM starter_material s WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, 'The civil service and public accountability. Article IX of the Constitution creates three independent constitutional commissions: the Civil Service Commission, the Commission on Elections and the Commission on Audit. The Civil Service Commission is the central personnel agency of the government. Appointments in the civil service are made only according to merit and fitness, to be determined as far as practicable by competitive examination, except for positions that are policy-determining, primarily confidential or highly technical. The civil service embraces all branches, subdivisions, instrumentalities and agencies of the government, including government-owned or controlled corporations with original charters. No officer or employee in the civil service may be removed or suspended except for cause provided by law. Officers and employees may not engage directly or indirectly in any electioneering or partisan political activity, and the right to self-organisation is recognised. Article XI states that public office is a public trust, and that public officers must at all times be accountable to the people, serve them with utmost responsibility, integrity, loyalty and efficiency, act with patriotism and justice, and lead modest lives. The President, Vice-President, members of the Supreme Court, members of the constitutional commissions and the Ombudsman may be removed from office on impeachment for, and conviction of, culpable violation of the Constitution, treason, bribery, graft and corruption, other high crimes or betrayal of public trust.', 224
  FROM starter_material s WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Constitutional Supremacy and State Policies', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'General Information'
 WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'The Bill of Rights and Due Process', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'General Information'
 WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'The Three Branches of Government', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'General Information'
 WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'RA 6713: The Eight Norms of Conduct', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'General Information'
 WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'RA 6713: Duties, Prohibitions and Divestment', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'General Information'
 WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'The Civil Service and Public Accountability', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'General Information'
 WHERE s.slug = 'csc-general-information';

INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT 'upcat-mathematics', t.exam_track_id, 'UPCAT Mathematics Primer', 'Arithmetic, algebra and plane geometry, written as a refresher for the Mathematics part of a college entrance test.', 'Written for EduFlex by the project team. No text is reproduced from any published reviewer.', 'Original work of the project team.', 1, 2
  FROM exam_track t WHERE t.slug = 'upcat';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, 'Operations on real numbers. The real numbers include the counting numbers, zero, the negative whole numbers, fractions, and numbers such as the square root of two that cannot be written as a fraction. Arithmetic on them follows a fixed order: brackets first, then exponents and roots, then multiplication and division from left to right, then addition and subtraction from left to right. Changing that order changes the answer, which is why most careless mistakes in an entrance test are order-of-operations mistakes rather than mistakes of understanding. Signs follow simple rules. A negative times a negative is positive; a negative times a positive is negative. Subtracting a negative is the same as adding. When adding two numbers of opposite sign, subtract the smaller absolute value from the larger and keep the sign of the larger. Fractions add only when their denominators match, so find a common denominator first. To multiply fractions, multiply the numerators and the denominators. To divide by a fraction, multiply by its reciprocal. Exponents obey their own rules: multiplying powers of the same base adds the exponents, dividing subtracts them, and raising a power to a power multiplies them. Any non-zero number raised to the power zero is one, and a negative exponent means the reciprocal of the positive power.', 212
  FROM starter_material s WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, 'Ratio, proportion and percentage. A ratio compares two quantities of the same kind, written three to four or as the fraction three over four. A proportion states that two ratios are equal. The cross products of a true proportion are equal, which is what lets an unknown term be found: if a over b equals c over d, then a times d equals b times c. A percentage is a ratio whose second term is one hundred. To convert a decimal to a percentage, multiply by one hundred; to go the other way, divide. Three questions cover almost every percentage problem: what is a given percentage of a number, what percentage one number is of another, and what the whole is when a part and its percentage are known. Each is the same equation, part equals rate times whole, rearranged. Percentage increase and decrease are measured against the original amount, not the new one. A price that rises from eighty to one hundred has risen by twenty over eighty, which is twenty-five per cent, while the same price falling from one hundred to eighty has fallen by twenty per cent. The two are not the same, and a test will exploit the assumption that they are. Successive changes multiply rather than add: a ten per cent rise followed by a ten per cent fall leaves ninety-nine per cent of the original, not one hundred.', 234
  FROM starter_material s WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, 'Linear equations and inequalities. An equation states that two expressions are equal, and solving one means finding the values that make the statement true. The method is to keep the equation balanced: whatever is done to one side must be done to the other. Collect the unknown on one side, collect the constants on the other, then divide by the coefficient. A linear equation in one unknown has at most one solution. If simplifying leaves a statement that is always true, such as five equals five, every number is a solution. If it leaves a statement that is never true, such as five equals six, there is no solution at all. Both cases appear in entrance tests precisely because they look like mistakes. An inequality is solved the same way with one extra rule: multiplying or dividing both sides by a negative number reverses the direction of the inequality. The solution is a range rather than a point, and is often written in interval form or drawn on a number line, with a hollow circle for a strict inequality and a filled circle when the endpoint is included. The graph of a linear equation in two unknowns is a straight line. Its slope is the change in y divided by the change in x between any two points on it. A positive slope rises from left to right, a negative slope falls, a horizontal line has slope zero, and a vertical line has no defined slope.', 246
  FROM starter_material s WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, 'Systems of equations and word problems. Two linear equations in two unknowns can be solved by substitution, by elimination, or by graphing. Substitution expresses one unknown in terms of the other and puts it into the second equation. Elimination adds or subtracts multiples of the equations so that one unknown cancels. Graphing finds the point where the two lines cross. Three outcomes are possible. The lines cross at one point and there is one solution. The lines are parallel, never meet, and there is no solution. The two equations describe the same line, and every point on it is a solution. Recognising the second and third cases from the coefficients alone saves time. Word problems become algebra once the unknown is named. Write down what the letter stands for, including its unit, then translate each sentence into an equation. Age problems usually need an expression for the same person at a different time. Work problems add rates rather than times: if one worker finishes in six hours and another in three, their combined rate is one sixth plus one third of the job per hour. Mixture problems track the amount of the pure substance, not the volume of the mixture. Distance problems rest on distance equals rate times time, and the usual trap is a question that gives two of the three in different units.', 225
  FROM starter_material s WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, 'Plane geometry: angles, triangles and circles. Two angles are complementary when they sum to ninety degrees and supplementary when they sum to one hundred and eighty. When two lines cross, the opposite angles are equal. When a line crosses two parallel lines, corresponding angles are equal, alternate interior angles are equal, and co-interior angles are supplementary. The angles of any triangle sum to one hundred and eighty degrees, and an exterior angle equals the sum of the two interior angles not next to it. A triangle is equilateral when all three sides are equal, isosceles when two are, and scalene when none are. The longest side lies opposite the largest angle. Any two sides together must be longer than the third, which is the triangle inequality. In a right triangle the square on the hypotenuse equals the sum of the squares on the other two sides. Certain whole-number triples recur often enough to memorise, including three-four-five and five-twelve-thirteen, along with their multiples. A circle is the set of points at a fixed distance, the radius, from a centre. A diameter is twice the radius. A chord joins two points on the circle, a tangent touches at exactly one point and is perpendicular to the radius at that point. An angle at the centre is twice the angle at the circumference standing on the same arc, and any angle in a semicircle is a right angle.', 235
  FROM starter_material s WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, 'Perimeter, area and volume. Perimeter is the distance around a flat shape, area is the surface it covers, and volume is the space a solid occupies. Perimeter is measured in units, area in square units and volume in cubic units, and an answer in the wrong kind of unit is wrong however good the arithmetic. The area of a rectangle is length times width, and of a square the side squared. The area of a triangle is one half the base times the perpendicular height, where the height is measured at a right angle to the chosen base and may fall outside the triangle. The area of a parallelogram is base times perpendicular height; of a trapezium, one half the sum of the parallel sides times the distance between them. For a circle, the circumference is two times pi times the radius and the area is pi times the radius squared. For solids, the volume of a rectangular box is length times width times height, of a cylinder the area of the circular base times the height, and of a cone or pyramid one third of the base area times the height. The volume of a sphere is four thirds pi times the radius cubed. Scaling is a common trap. Doubling every length of a shape multiplies its area by four and its volume by eight, because area grows with the square of the scale factor and volume with the cube.', 241
  FROM starter_material s WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Operations on Real Numbers', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'Mathematics'
 WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Ratio, Proportion and Percentage', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'Mathematics'
 WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Linear Equations and Inequalities', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'Mathematics'
 WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Systems of Equations and Word Problems', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'Mathematics'
 WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Plane Geometry: Angles, Triangles and Circles', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'Mathematics'
 WHERE s.slug = 'upcat-mathematics';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Perimeter, Area and Volume', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = 'Mathematics'
 WHERE s.slug = 'upcat-mathematics';

