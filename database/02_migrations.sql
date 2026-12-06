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
