-- ============================================================================
-- EduFlex schema FOR SHARED HOSTING. DERIVED FILE: DO NOT EDIT.
--
-- Regenerate with:  php tools/make_shared_schema.php
-- Source of truth:  database/01_schema.sql
--
-- Identical to 01_schema.sql with DROP DATABASE, CREATE DATABASE and USE
-- removed. A shared host creates the one database you are allowed from its
-- control panel and disables those statements, so importing the original
-- reports an error for the first line even though every table is created.
--
-- HOW TO IMPORT
--   1. Create the database in the hosting control panel first.
--   2. phpMyAdmin, SELECT that database in the left sidebar. This matters:
--      with no database selected every CREATE TABLE fails with
--      "No database selected".
--   3. Import, choose this file, Go.
--
-- Nothing else is needed. A fresh import of this file already contains every
-- change listed in 02_migrations.sql, so do NOT import that afterwards; it is
-- only for a database that already holds data.
-- ============================================================================

CREATE TABLE user (
  user_id        INT(11)      NOT NULL AUTO_INCREMENT,
  full_name      VARCHAR(150) NOT NULL,
  email          VARCHAR(255) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  program        VARCHAR(100) NOT NULL DEFAULT 'BS Information Technology',
  year_level     TINYINT(1)   NOT NULL DEFAULT 1,
  account_status VARCHAR(20)  NOT NULL DEFAULT 'active',
  -- ADDED: path to the learner's uploaded profile picture, relative to the
  -- project root, or NULL when they have not set one. See SCHEMA-NOTES.md 7.
  avatar_path    VARCHAR(255) NULL DEFAULT NULL,
  email_verified_at DATETIME NULL DEFAULT NULL,
  -- ADDED: 1 for a project team member who may read the support queue. Set by
  -- hand in phpMyAdmin; nothing in the interface can grant it, so there is no
  -- path by which a learner could promote themselves. See SCHEMA-NOTES.md 9.
  is_admin       TINYINT(1)   NOT NULL DEFAULT 0,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_user_email (email),
  KEY idx_user_status (account_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 5: SUBSCRIPTION
--
-- Kept because it is in your ERD. Note that Chapter I describes EduFlex as a
-- non-commercial prototype, so every account should be created with
-- plan_type = 'free'. Decide whether this table stays before the defense.
-- ---------------------------------------------------------------------------
CREATE TABLE subscription (
  subscription_id INT(11)     NOT NULL AUTO_INCREMENT,
  user_id         INT(11)     NOT NULL,
  plan_type       VARCHAR(20) NOT NULL DEFAULT 'free',
  status          VARCHAR(20) NOT NULL DEFAULT 'active',
  started_at      DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at      DATETIME        NULL DEFAULT NULL,
  -- ADDED 2026-12-03: how the plan was switched on: team, demo or self.
  -- See SCHEMA-NOTES.md 16.
  activation      VARCHAR(10)     NULL DEFAULT NULL,
  PRIMARY KEY (subscription_id),
  UNIQUE KEY uq_subscription_user (user_id),
  CONSTRAINT fk_subscription_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- PLAN, INSTITUTION, INSTITUTION MEMBER  (ADDED 2026-12-03, not in Chapter III)
--
-- The business model the capstone panel recommended: Free, Premium and
-- Institutional. `plan` holds each plan's live settings so the EduFlex team
-- can change them from the admin dashboard; NULL limits mean unlimited.
-- No payment of any kind: plans are granted by the team. A learner belongs
-- to at most one institution. See SCHEMA-NOTES.md 15.
-- ---------------------------------------------------------------------------
CREATE TABLE plan (
  plan_key           VARCHAR(20)  NOT NULL,
  label              VARCHAR(40)  NOT NULL,
  summary            VARCHAR(255) NOT NULL,
  price_note         VARCHAR(120) NOT NULL DEFAULT '',
  -- Monthly price in Philippine pesos (2026-12-03). Planned pricing only:
  -- no payment is collected in this version. SCHEMA-NOTES.md 16.
  price_monthly      DECIMAL(8,2) NOT NULL DEFAULT 0.00,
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

INSERT INTO plan (plan_key, label, summary, price_note, price_monthly, daily_generations,
                  weekly_mock_exams, advanced_analytics, study_plan, group_access, is_offered, sort_order) VALUES
  ('free', 'Free', 'Every core feature of EduFlex, with a daily allowance of new AI-written questions.',
   'Free for every student, always.', 0.00, 10, 1, 0, 0, 0, 1, 1),
  ('premium', 'Student Premium', 'The best value for most students: four times the questions, weekly mock exams, analytics and a study plan.',
   'Less than a cup of coffee a week.', 49.00, 40, 5, 1, 1, 0, 1, 2),
  ('pro', 'EduFlex Pro', 'For board-exam and heavy reviewers: no limits on questions or mock examinations.',
   'For intensive review seasons.', 99.00, NULL, NULL, 1, 1, 0, 1, 3),
  ('institutional', 'Institutional', 'EduFlex Pro for every student of a partner school, with group progress monitoring.',
   'Priced per school through a partnership agreement.', 0.00, NULL, NULL, 1, 1, 1, 1, 4);

-- ---------------------------------------------------------------------------
-- APP SETTING  (ADDED 2026-12-03, not in Chapter III)
--
-- One row per switch the EduFlex team can flip from the admin dashboard. The
-- only one so far is subscription_demo_mode: when 1, a learner can switch a
-- paid plan on in a clearly labelled demonstration mode, with no payment taken
-- or confirmed. See SCHEMA-NOTES.md 16.
-- ---------------------------------------------------------------------------
CREATE TABLE app_setting (
  setting_key    VARCHAR(50)  NOT NULL,
  setting_value  VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO app_setting (setting_key, setting_value) VALUES ('subscription_demo_mode', '1');

CREATE TABLE institution (
  institution_id INT(11)      NOT NULL AUTO_INCREMENT,
  name           VARCHAR(160) NOT NULL,
  contact_name   VARCHAR(150) NOT NULL DEFAULT '',
  contact_email  VARCHAR(255) NOT NULL DEFAULT '',
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (institution_id),
  UNIQUE KEY uq_institution_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE institution_member (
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
-- TABLE 6: LEARNING RESOURCE
-- ---------------------------------------------------------------------------
CREATE TABLE learning_resource (
  resource_id       INT(11)      NOT NULL AUTO_INCREMENT,
  user_id           INT(11)      NOT NULL,
  title             VARCHAR(255) NOT NULL,
  file_type         VARCHAR(50)  NOT NULL,
  storage_path      VARCHAR(500) NOT NULL,
  processing_status VARCHAR(20)  NOT NULL DEFAULT 'pending',
  -- ADDED: extraction bookkeeping. Chapter III change: add these to Table 6.
  original_name     VARCHAR(255) NOT NULL DEFAULT '',
  file_size         INT(11)      NOT NULL DEFAULT 0,
  char_count        INT(11)      NOT NULL DEFAULT 0,
  chunk_count       INT(11)      NOT NULL DEFAULT 0,
  extract_engine    VARCHAR(40)      NULL DEFAULT NULL,
  extract_message   VARCHAR(500)     NULL DEFAULT NULL,
  processed_at      DATETIME         NULL DEFAULT NULL,
  uploaded_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (resource_id),
  KEY idx_resource_user (user_id),
  KEY idx_resource_status (processing_status),
  CONSTRAINT fk_resource_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 7: AI INTERACTION
-- ---------------------------------------------------------------------------
CREATE TABLE ai_interaction (
  interaction_id INT(11)  NOT NULL AUTO_INCREMENT,
  user_id        INT(11)  NOT NULL,
  resource_id    INT(11)      NULL DEFAULT NULL,
  prompt         TEXT     NOT NULL,
  response       TEXT     NOT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (interaction_id),
  KEY idx_interaction_user (user_id),
  CONSTRAINT fk_interaction_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_interaction_resource FOREIGN KEY (resource_id)
    REFERENCES learning_resource (resource_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 8: NOTIFICATION
-- ---------------------------------------------------------------------------
CREATE TABLE notification (
  notification_id   INT(11)      NOT NULL AUTO_INCREMENT,
  user_id           INT(11)      NOT NULL,
  notification_type VARCHAR(50)  NOT NULL,
  title             VARCHAR(255) NOT NULL,
  message           TEXT         NOT NULL,
  is_read           BOOLEAN      NOT NULL DEFAULT FALSE,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  KEY idx_notification_user_read (user_id, is_read),
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 9: SUPPORT REQUEST
-- ---------------------------------------------------------------------------
CREATE TABLE support_request (
  request_id   INT(11)      NOT NULL AUTO_INCREMENT,
  user_id      INT(11)      NOT NULL,
  request_type VARCHAR(20)  NOT NULL,
  subject      VARCHAR(255) NOT NULL,
  message      TEXT         NOT NULL,
  status       VARCHAR(20)  NOT NULL DEFAULT 'open',
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- Added 2026-12-03: the help desk bell dismissal. NULL = showing in the bell;
  -- otherwise the newest reply_id (0 for none) when it was dismissed. A new
  -- reply changes that id, so the request comes back. SCHEMA-NOTES.md section 12.
  bell_dismissed_reply INT(11) NULL DEFAULT NULL,
  PRIMARY KEY (request_id),
  KEY idx_support_user (user_id),
  KEY idx_support_status (status),
  CONSTRAINT fk_support_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- SUPPORT REPLY  (ADDED 2026-11-19, not in the Chapter III data dictionary)
--
-- The conversation under one support request: the project team's replies and
-- the learner's answers to them. The request's own message stays in
-- support_request and is the first message of the thread.
--
-- from_team is recorded at the moment of writing rather than worked out later
-- from user.is_admin, so the history stays truthful if a team account is later
-- revoked. author_id goes NULL when its account is deleted; the reply stays, so
-- the learner still sees what they were told. Deleting the request (or the
-- learner who sent it) removes the whole thread. See SCHEMA-NOTES.md section 11.
-- ---------------------------------------------------------------------------
CREATE TABLE support_reply (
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
-- RESOURCE CHUNK  (ADDED — not in the Chapter III data dictionary)
--
-- Extraction turns an upload into plain text, which is then split into
-- overlapping chunks. Chunks are the unit sent to the language model: a
-- 40-page reviewer will not fit in one request, and sending the whole
-- document with every chat message would be slow and costly.
--
-- Chapter III change: add this as a new entity related to LEARNING_RESOURCE
-- (one resource has many chunks).
-- ---------------------------------------------------------------------------
CREATE TABLE resource_chunk (
  chunk_id    INT(11)  NOT NULL AUTO_INCREMENT,
  resource_id INT(11)  NOT NULL,
  chunk_index INT(11)  NOT NULL,
  content     TEXT     NOT NULL,
  word_count  INT(11)  NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (chunk_id),
  UNIQUE KEY uq_chunk_position (resource_id, chunk_index),
  KEY idx_chunk_resource (resource_id),
  FULLTEXT KEY ft_chunk_content (content),
  CONSTRAINT fk_chunk_resource FOREIGN KEY (resource_id)
    REFERENCES learning_resource (resource_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 12: TOPIC PROGRESS
--
-- Declared before learning_activity because learning_activity now references
-- it (see the ADDED column note there).
--
-- ADDED: scored_items. The mastery model shows "No data" until a topic has at
-- least 5 scored items. Without this counter every screen would need a COUNT
-- join against attempt_response. Keep it in step with that table.
-- ---------------------------------------------------------------------------
CREATE TABLE topic_progress (
  topic_progress_id INT(11)      NOT NULL AUTO_INCREMENT,
  user_id           INT(11)      NOT NULL,
  resource_id       INT(11)      NOT NULL,
  topic_name        VARCHAR(255) NOT NULL,
  mastery_score     DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  weakness_priority VARCHAR(20)  NOT NULL DEFAULT 'none',
  scored_items      INT(11)      NOT NULL DEFAULT 0,   -- ADDED
  updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                 ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (topic_progress_id),
  UNIQUE KEY uq_topic_per_user_resource (user_id, resource_id, topic_name),
  KEY idx_topic_user_mastery (user_id, mastery_score),
  CONSTRAINT fk_topic_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_topic_resource FOREIGN KEY (resource_id)
    REFERENCES learning_resource (resource_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 10: LEARNING ACTIVITY
--
-- ADDED: topic_progress_id. Your documented schema links an activity only to a
-- resource, so there is no way to tell which TOPIC an activity targets. The
-- entire adaptive loop depends on that link. Without it you cannot roll
-- attempts up into per-topic mastery.
-- ---------------------------------------------------------------------------
CREATE TABLE learning_activity (
  activity_id       INT(11)      NOT NULL AUTO_INCREMENT,
  resource_id       INT(11)      NOT NULL,
  topic_progress_id INT(11)          NULL DEFAULT NULL,   -- ADDED
  activity_type     VARCHAR(30)  NOT NULL,
  title             VARCHAR(255) NOT NULL,
  bloom_level       VARCHAR(20)  NOT NULL,
  difficulty_level  VARCHAR(20)  NOT NULL,
  generated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (activity_id),
  KEY idx_activity_resource (resource_id),
  KEY idx_activity_topic (topic_progress_id),
  CONSTRAINT fk_activity_resource FOREIGN KEY (resource_id)
    REFERENCES learning_resource (resource_id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_topic FOREIGN KEY (topic_progress_id)
    REFERENCES topic_progress (topic_progress_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 14: ACTIVITY ITEM
-- ---------------------------------------------------------------------------
CREATE TABLE activity_item (
  item_id        INT(11)     NOT NULL AUTO_INCREMENT,
  activity_id    INT(11)     NOT NULL,
  question_text  TEXT        NOT NULL,
  item_type      VARCHAR(30) NOT NULL,
  options_json   JSON            NULL DEFAULT NULL,
  correct_answer TEXT        NOT NULL,
  explanation    TEXT            NULL DEFAULT NULL,
  -- ADDED, both nullable. A practice set belongs to one topic at one Bloom
  -- level, so its items leave these NULL and inherit from the activity. A mock
  -- examination spans several topics and several levels, so ITS items carry
  -- their own. Everything that reads them uses
  -- COALESCE(item value, activity value), which is why adding these changed no
  -- existing behaviour. See SCHEMA-NOTES.md 8.
  topic_progress_id INT(11)     NULL DEFAULT NULL,
  bloom_level       VARCHAR(20) NULL DEFAULT NULL,
  -- ADDED 2026-12-03. Identification items only: a JSON list of other ways
  -- to write the answer correctly, written by the model with the question.
  -- NULL for multiple choice. See SCHEMA-NOTES.md 13.
  accepted_answers  TEXT        NULL DEFAULT NULL,
  PRIMARY KEY (item_id),
  KEY idx_item_activity (activity_id),
  KEY idx_item_topic (topic_progress_id),
  CONSTRAINT fk_item_activity FOREIGN KEY (activity_id)
    REFERENCES learning_activity (activity_id) ON DELETE CASCADE,
  CONSTRAINT fk_item_topic FOREIGN KEY (topic_progress_id)
    REFERENCES topic_progress (topic_progress_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 11: ACTIVITY ATTEMPT
-- ---------------------------------------------------------------------------
CREATE TABLE activity_attempt (
  attempt_id   INT(11)      NOT NULL AUTO_INCREMENT,
  user_id      INT(11)      NOT NULL,
  activity_id  INT(11)      NOT NULL,
  score        DECIMAL(5,2)     NULL DEFAULT NULL,
  total_items  INT(11)      NOT NULL,
  started_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME         NULL DEFAULT NULL,
  PRIMARY KEY (attempt_id),
  KEY idx_attempt_user (user_id),
  KEY idx_attempt_activity (activity_id),
  CONSTRAINT fk_attempt_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_attempt_activity FOREIGN KEY (activity_id)
    REFERENCES learning_activity (activity_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 15: ATTEMPT RESPONSE
--
-- This table is the evidence base for the mastery model. Every row is one
-- scored item. Do not delete rows; recency weighting depends on the full
-- history being present.
-- ---------------------------------------------------------------------------
CREATE TABLE attempt_response (
  response_id INT(11)  NOT NULL AUTO_INCREMENT,
  attempt_id  INT(11)  NOT NULL,
  item_id     INT(11)  NOT NULL,
  user_answer TEXT         NULL DEFAULT NULL,
  is_correct  BOOLEAN  NOT NULL DEFAULT FALSE,
  answered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (response_id),
  KEY idx_response_attempt (attempt_id),
  KEY idx_response_item (item_id),
  CONSTRAINT fk_response_attempt FOREIGN KEY (attempt_id)
    REFERENCES activity_attempt (attempt_id) ON DELETE CASCADE,
  CONSTRAINT fk_response_item FOREIGN KEY (item_id)
    REFERENCES activity_item (item_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- RESPONSE CHECK  (ADDED 2026-12-03, not in the Chapter III data dictionary)
--
-- How a typed (identification) answer was accepted or refused: exact, an
-- accepted alternative, judged by the AI checker, or blank. One row per
-- typed response, written when the paper is submitted, read only by the
-- review screen. See SCHEMA-NOTES.md 14.
-- ---------------------------------------------------------------------------
CREATE TABLE response_check (
  response_id  INT(11)      NOT NULL,
  method       VARCHAR(10)  NOT NULL,
  detail       VARCHAR(255)     NULL DEFAULT NULL,
  PRIMARY KEY (response_id),
  CONSTRAINT fk_check_response FOREIGN KEY (response_id)
    REFERENCES attempt_response (response_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- TABLE 13: RECOMMENDATION
-- ---------------------------------------------------------------------------
CREATE TABLE recommendation (
  recommendation_id   INT(11)      NOT NULL AUTO_INCREMENT,
  user_id             INT(11)      NOT NULL,
  topic_progress_id   INT(11)      NOT NULL,
  recommended_level   VARCHAR(20)  NOT NULL,
  recommended_activity VARCHAR(255) NOT NULL,
  reason              TEXT         NOT NULL,
  status              VARCHAR(20)  NOT NULL DEFAULT 'new',
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (recommendation_id),
  KEY idx_reco_user_status (user_id, status),
  CONSTRAINT fk_reco_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_reco_topic FOREIGN KEY (topic_progress_id)
    REFERENCES topic_progress (topic_progress_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------------
-- Reference table for the Bloom weights used by the mastery model.
-- Kept in the database so the formula has one authoritative source and the
-- weights can be cited in Chapter III without hunting through code.
-- ---------------------------------------------------------------------------
CREATE TABLE bloom_level (
  bloom_level VARCHAR(20)  NOT NULL,
  sort_order  TINYINT      NOT NULL,
  weight      DECIMAL(3,1) NOT NULL,
  PRIMARY KEY (bloom_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO bloom_level (bloom_level, sort_order, weight) VALUES
  ('Remember',   1, 1.0),
  ('Understand', 2, 1.2),
  ('Apply',      3, 1.5),
  ('Analyze',    4, 1.8),
  ('Evaluate',   5, 2.0),
  ('Create',     6, 2.2);

-- ---------------------------------------------------------------------------
-- LOGIN ATTEMPT  (ADDED -- not in the Chapter III data dictionary)
--
-- One row per FAILED sign-in attempt. Successful logins are never recorded,
-- and a successful login deletes the rows for that email and address.
--
-- Without this table the login form accepts unlimited guesses at whatever rate
-- the network allows, which is the only thing between a weak password and an
-- account. A counter in the session would not do: an attacker simply does not
-- send the cookie.
--
-- No foreign key to `user` on purpose. Attempts against an email that does not
-- exist must be counted too, otherwise the throttle itself becomes a way to
-- discover which emails are registered.
--
-- Pruned by includes/security.php on each successful login, so it stays small
-- without a scheduled job.
-- ---------------------------------------------------------------------------
CREATE TABLE login_attempt (
  attempt_id   INT(11)      NOT NULL AUTO_INCREMENT,
  email        VARCHAR(255) NOT NULL,
  ip_address   VARCHAR(45)  NOT NULL,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (attempt_id),
  KEY idx_login_identity (email, ip_address, attempted_at),
  KEY idx_login_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Email codes and browser trust: only hashes are stored, never usable secrets.
CREATE TABLE email_verification (
  user_id INT(11) NOT NULL,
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
  PRIMARY KEY (user_id),
  CONSTRAINT fk_verification_user FOREIGN KEY (user_id) REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE trusted_browser (
  token_hash CHAR(64) NOT NULL,
  user_id INT(11) NOT NULL,
  credential_hash CHAR(64) NOT NULL,
  created_at BIGINT NOT NULL,
  expires_at BIGINT NOT NULL,
  registration_pending TINYINT NOT NULL DEFAULT 0,
  -- (token_hash, user_id), NOT token_hash alone. The token identifies the
  -- BROWSER; one browser can hold trust for more than one account, which is
  -- ordinary when a project team member also has a learner account. Keyed on
  -- the token alone, trusting a second account could not store a row at all.
  -- See SCHEMA-NOTES.md 10.
  PRIMARY KEY (token_hash, user_id),
  KEY idx_trust_user_expiry (user_id, expires_at),
  CONSTRAINT fk_trust_user FOREIGN KEY (user_id) REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
CREATE TABLE exam_track (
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

CREATE TABLE exam_subject_area (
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

CREATE TABLE user_exam_track (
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
CREATE TABLE topic_subject_area (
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
CREATE TABLE starter_material (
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

CREATE TABLE starter_chunk (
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
CREATE TABLE starter_topic (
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

-- Which starter material a learner's copy came from, so the picker can say
-- "already added" and adopting twice is refused. NULL for every material a
-- learner uploaded themselves, which is all of them until now.
ALTER TABLE learning_resource
  ADD COLUMN starter_material_id INT(11) NULL DEFAULT NULL,
  ADD CONSTRAINT fk_resource_starter FOREIGN KEY (starter_material_id)
    REFERENCES starter_material (starter_material_id) ON DELETE SET NULL;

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

-- ---------------------------------------------------------------------------
-- STARTER MATERIAL SEED, THE REST OF THE EXAMINATIONS  (7 December 2026)
--
-- The first two seeds covered one subject area each of two examinations, and
-- every other area read "No data". These five cover the remaining areas of
-- every examination EduFlex names, so a learner who chooses one of them has
-- something to practise on in all of its areas.
--
-- Nothing here is copied from a commercial reviewer. Each material carries its
-- own source_note and licence_note, which is what a panelist is shown.
--
-- The three GENERIC tracks (lic-generic, prc-board-review, cert-generic) are
-- deliberately left without a starter. They exist so a learner can pick a
-- shape for an examination EduFlex does not name, and a "generic licensure
-- primer" would be padding rather than revision material.
-- ---------------------------------------------------------------------------

INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT 'csc-verbal-analytical-numerical', t.exam_track_id, 'Civil Service: Verbal, Analytical and Numerical Ability', 'The three reasoning parts of the Career Service Professional Examination, with the question shapes that recur and the traps in each.', 'Written for EduFlex by the project team.', 'Original work of the project team.', 1, 10
  FROM exam_track t WHERE t.slug = 'csc-professional';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, 'Vocabulary and word analogies. Vocabulary questions ask for a synonym, an antonym, or the meaning of a word as it is used in a sentence. The third is the one that catches people out, because a word can carry a different sense in context than the one that comes to mind first. Read the whole sentence before choosing, and prefer the meaning the sentence actually needs. Where a word is unfamiliar, its parts often give it away. The prefix "bene" suggests good, "mal" suggests bad, "ante" before and "post" after. The root "dict" concerns speaking, "scrib" writing, "duc" leading. A suffix usually tells you the part of speech rather than the meaning: "-ous" and "-ful" make adjectives, "-tion" and "-ment" make nouns. An analogy asks you to find the relationship in the first pair and repeat it in the second. State the relationship as a short sentence before looking at the choices: a glove is worn on a hand, so the answer must be something worn on the matching part. Common relationships are part to whole, tool to user, cause to effect, degree of intensity, and item to category. Direction matters. If the first pair runs from small to large, the answer must run small to large too, and a choice that reverses it is wrong however sensible it looks. Where two choices both fit the relationship, the better answer is the one that matches its strength as well as its kind.', 242
  FROM starter_material s WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Vocabulary and Word Analogies', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Verbal Ability'
 WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, 'Grammar and correct usage. A verb agrees with its subject, not with whatever noun happens to sit nearest it. In "the list of applicants is long", the subject is the list, so the verb is singular. Phrases beginning with "along with", "as well as" and "in addition to" do not change the number of the subject. A pronoun must agree with what it refers to and must refer to one thing only. "The supervisor told the clerk that he was late" is ambiguous and a test will offer a rewritten version as the answer. Keep tenses consistent within a sentence unless the meaning requires a change. Mixing "he submitted the report and files it" is wrong; mixing them to show an earlier action, as in "he had submitted the report before the deadline passed", is right. A modifier attaches to the nearest noun, so put it next to what it describes. "Walking to the office, the rain began" says the rain was walking. Parallel structure matters in lists: items joined by "and" or "or" should share a form, so "reading, writing and arithmetic" rather than "reading, writing and to compute". Finally, a handful of pairs appear again and again: affect and effect, principal and principle, their and there, its and it is, lie and lay, fewer for things you can count and less for things you cannot.', 227
  FROM starter_material s WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Grammar and Correct Usage', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Verbal Ability'
 WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, 'Logical reasoning and assumptions. A logical question gives you statements and asks what follows. The rule is to work only from what is written, never from what you happen to know about the world. If the statements say all clerks are employees and all employees are paid, then all clerks are paid, whether or not that matches any office you have seen. Two reversals are the commonest trap. From "all clerks are employees" it does not follow that all employees are clerks. From "if it rains the event is cancelled" it does not follow that if the event was cancelled it rained; something else may have cancelled it. What does follow is the contrapositive: if the event was not cancelled, it did not rain. An assumption is something the argument needs but does not say. To test a candidate assumption, deny it: if the argument collapses once the statement is false, it was an assumption. A conclusion must be supported by the passage and must not go further than it. Words such as always, never, only and all make a choice easy to disprove, so a sweeping option is usually wrong, while a hedged one is usually safer. Where several conditions are given, write them down in short form and work through the possibilities in order rather than holding them in your head.', 223
  FROM starter_material s WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Logical Reasoning and Assumptions', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Analytical Ability'
 WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, 'Number and letter series. A series question gives a sequence and asks what comes next. The method is to find the rule, confirm it against every term you were given, and only then apply it. Start with the differences between consecutive terms. A constant difference means the rule is addition or subtraction: 3, 7, 11, 15 rises by four each time. If the differences are not constant, look at the differences between those differences; a constant second difference means the rule involves squares. If the terms grow quickly, try multiplication or division: 2, 6, 18, 54 is multiplied by three. Some series alternate between two rules, so terms in the odd positions follow one pattern and the even positions another. If nothing works on the whole series, split it in two and test each half. Others are built from familiar sets: squares, cubes, prime numbers, or the Fibonacci rule where each term is the sum of the two before it. Letter series work the same way once letters are replaced by their position in the alphabet, with A as one. A jump of three letters forward is a difference of three, and a series that wraps past Z continues at A. Confirm the rule on at least three terms. A rule that explains only the last two is a guess wearing a disguise.', 215
  FROM starter_material s WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Number and Letter Series', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Analytical Ability'
 WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, 'Basic operations and word problems. Numerical ability questions rarely need difficult mathematics. They need the right operation, applied carefully, in the right order: brackets, then exponents, then multiplication and division left to right, then addition and subtraction left to right. Fractions add only over a common denominator. To multiply, multiply across; to divide, multiply by the reciprocal. A decimal is a fraction with a power of ten underneath, so moving the point one place multiplies or divides by ten. A percentage is a fraction over one hundred, and almost every percentage question is the single relationship part equals rate times whole, rearranged to find whichever term is missing. For a word problem, name the unknown with its unit before writing anything else. Translate each sentence in turn: "is" becomes equals, "of" usually becomes multiply, "more than" becomes add. Then solve, and read the question again to check which quantity it actually asked for, because a common trap is to ask for the total when the working naturally produces one part. Check units before you check arithmetic. A rate given per hour and a time given in minutes is the single most frequent cause of a confidently wrong answer, and it costs nothing to notice.', 204
  FROM starter_material s WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Basic Operations and Word Problems', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Numerical Ability'
 WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, 'Data interpretation: tables and graphs. These questions give a table or a chart and ask you to read it, compare parts of it, or calculate from it. Nothing in them is harder than percentage and proportion; the difficulty is in reading accurately under time pressure. Read the title, the row and column headings, and the units before looking at any number. Figures given in thousands or in millions are a standing trap, and so is a chart whose vertical axis does not begin at zero, because it makes a small difference look large. A bar chart compares amounts. A line graph shows change over time, and the steepness of the line is the rate of that change, not the amount. A pie chart shows parts of one whole, so its slices always sum to one hundred per cent and it cannot be used to compare two different wholes unless you are told their totals. Percentage change is measured against the earlier figure, not the later one. A share of a total is the part divided by that total. The largest percentage increase is not always the largest absolute increase, and a question will often offer both as choices. Answer only from the data. A statement that is true about the world but not shown in the chart is still the wrong answer.', 222
  FROM starter_material s WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Data Interpretation: Tables and Graphs', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Numerical Ability'
 WHERE s.slug = 'csc-verbal-analytical-numerical';

INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT 'csc-subprofessional-reviewer', t.exam_track_id, 'Civil Service Sub-Professional Reviewer', 'Verbal, numerical and clerical ability for the Career Service Sub-Professional Examination, with the government basics it also covers.', 'Written for EduFlex by the project team, with the government sections drawn from the 1987 Constitution and Republic Act 6713.', 'Original work of the project team. Government sections are works of the Government of the Philippines.', 1, 11
  FROM exam_track t WHERE t.slug = 'csc-subprofessional';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, 'Vocabulary and spelling. Sub-professional verbal questions lean more on everyday usage than on rare words. Expect synonyms, antonyms, and words commonly misspelled or confused in office writing. Learn the pairs that cause the most trouble. Stationary means standing still, stationery means writing materials. Complement completes something, compliment praises it. Accept means to receive, except means to leave out. Advice is the noun, advise the verb. Personal means private, personnel means staff. Loose is the opposite of tight, lose is the opposite of win. For spelling, a few rules carry most of the load. I comes before E except after C when the sound is "ee". A final silent E is usually dropped before a suffix beginning with a vowel, so write becomes writing. A final Y after a consonant becomes I before most suffixes, so carry becomes carried. A single final consonant after a single vowel is doubled in a one-syllable word before a vowel suffix, so plan becomes planning. Where a rule does not settle it, say the word slowly and write the syllables separately. Most office misspellings come from a syllable dropped in speech, such as the middle of February or the second R in library.', 198
  FROM starter_material s WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Vocabulary and Spelling', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Verbal Ability'
 WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, 'Reading and paragraph sense. One common question gives four sentences out of order and asks for the sequence that makes a proper paragraph. Another gives a short passage and asks what it is mainly about. For sequencing, find the sentence that can stand alone and introduces the subject. It will not begin with a linking word and it will not use a pronoun for something not yet named. That is your first sentence. Then follow the signals: "however" and "but" mark a contrast with what came immediately before, "therefore" and "so" mark a result, "for example" follows a general statement, "finally" closes. Pronouns point backwards, so a sentence beginning "it was" must follow the sentence that named the thing. For main idea, the answer is the sentence that covers the whole passage, not the most striking detail in it. A choice that is true but covers only one sentence is too narrow; a choice that goes beyond what the passage says is too broad. Watch the difference between what a passage states and what it implies. A question asking what is stated wants words on the page. A question asking what can be inferred wants a conclusion the passage supports but does not spell out, and anything requiring outside knowledge is not an inference.', 214
  FROM starter_material s WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Reading and Paragraph Sense', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Verbal Ability'
 WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, 'Fundamental operations and fractions. Work in the fixed order: brackets, then multiplication and division from left to right, then addition and subtraction from left to right. Most errors here are order errors rather than arithmetic errors. For fractions, a common denominator is needed before adding or subtracting, and the smallest one is the least common multiple of the denominators. Multiplying needs no common denominator: multiply the tops and the bottoms, then simplify. Dividing means multiplying by the reciprocal of the second fraction. Always simplify at the end, and convert an improper fraction to a mixed number only if the answer choices are written that way. Decimals line up by the point when adding or subtracting. When multiplying, ignore the points, multiply as whole numbers, then place the point so the answer has as many decimal places as both factors together. When dividing, move the point in the divisor until it is a whole number and move it the same number of places in the dividend. Estimate before you calculate. Rounding each number to something easy gives you an answer to check against, and it catches a misplaced decimal point immediately, which is the single most expensive slip in a timed test.', 201
  FROM starter_material s WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Fundamental Operations and Fractions', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Numerical Ability'
 WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, 'Percentage and simple word problems. Per cent means per hundred, so twenty-five per cent is twenty-five hundredths, which is one quarter, which is 0.25. Being able to move between the three forms quickly saves more time than any other single skill in this part. Every percentage question is one relationship: the part equals the rate times the whole. Finding the part, the rate or the whole is the same equation rearranged. Increase and decrease are measured against the original amount, so a price rising from 200 to 250 has risen by 50 over 200, which is twenty-five per cent. Discount questions usually need the price after the reduction, so subtract before answering. Two successive discounts do not add: twenty per cent then ten per cent leaves 0.8 times 0.9, which is 72 per cent of the original, a discount of twenty-eight and not thirty. Interest at a simple rate is principal times rate times time, with time in years. For any word problem, name the unknown, write one equation per sentence, solve, then read the question again. Many problems do all the hard work on the way to a quantity the question did not ask for, and the wrong answers are chosen to match exactly that mistake.', 199
  FROM starter_material s WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Percentage and Simple Word Problems', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Numerical Ability'
 WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, 'Alphabetical and numerical filing. Filing questions ask where an item belongs in an ordered list, and they are decided by rules rather than by judgement, so the rules are worth knowing exactly. For personal names, file by surname first, then given name, then middle name. Nothing comes before something: Cruz, A. is filed before Cruz, Ana. A prefix that is part of a surname, such as De la Cruz, is treated as one unit with the prefix included. A title or a degree is used only to separate two otherwise identical names. For organisations, file as written, word by word. The word "the" at the beginning is ignored. A number written as a figure is filed before letters, and a number written as a word is filed as a word. Abbreviations are filed as if spelled out when they stand for a word, and a single letter is treated as a word of one letter. Compare letter by letter from the left, and the first point of difference decides the order. Punctuation and spacing are ignored, so "North West" and "Northwest" file together. Numerical filing is by value, not by the look of the digits, so 9 comes before 10, and a leading zero never changes the value.', 206
  FROM starter_material s WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Alphabetical and Numerical Filing', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Clerical Ability'
 WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, 'Office documents and records. Clerical questions also cover the ordinary handling of paperwork: what a document is for, what has to be on it, and what happens to it afterwards. A communication inside an office is a memorandum, which carries a date, the addressee, the sender, a subject line and the message. A letter leaving the office adds an inside address and a complimentary close. A transmittal slip moves a document from one desk to another and records who handled it. An indorsement forwards a matter to another office with a note of the action taken. Incoming documents are received, stamped with the date and time, recorded in a logbook and routed. Recording receipt before routing is what makes it possible to answer later where a paper went and when. A record is kept for as long as its retention period requires and then disposed of according to the approved schedule, never at the discretion of whoever is tidying up. Accuracy outranks speed in all of it. A transposed digit in a reference number, two documents given the same number, or a file returned to the wrong place each cost far more time to find and correct than the care that would have prevented them.', 205
  FROM starter_material s WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Office Documents and Records', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Clerical Ability'
 WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 6, 'Philippine government at a glance. The 1987 Constitution is the supreme law, and anything that contradicts it is void. It establishes a democratic and republican State in which sovereignty resides in the people and all government authority comes from them. Power is divided among three branches. Congress makes the laws and has two chambers: a Senate of twenty-four members elected nationally for six-year terms, and a House of Representatives elected from districts and through the party-list system for three-year terms. The President carries out the laws, serves a single six-year term and may not be re-elected. The courts interpret the laws, headed by a Supreme Court of a Chief Justice and fourteen Associate Justices. Three constitutional commissions are independent of all of them: the Civil Service Commission, which is the central personnel agency of government, the Commission on Elections and the Commission on Audit. Local government runs through provinces, cities, municipalities and barangays, each with an elected executive and council. Article III, the Bill of Rights, limits what government may do to a person: no deprivation of life, liberty or property without due process, no denial of the equal protection of the laws, and protection for speech, assembly, religion, privacy and the security of one home and papers.', 207
  FROM starter_material s WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Philippine Government at a Glance', a.subject_area_id, 7
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'General Information'
 WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 7, 'Public service conduct. Republic Act 6713, the Code of Conduct and Ethical Standards for Public Officials and Employees, states the standard expected of everyone in government service, beginning from the principle that public office is a public trust. It sets eight norms: commitment to public interest, professionalism, justness and sincerity, political neutrality, responsiveness to the public, nationalism and patriotism, commitment to democracy, and simple living. It also imposes duties specific enough to be examined directly. Letters and requests must be answered within fifteen working days of receipt. Documents must be processed promptly, and anyone wishing to transact business must be attended to during office hours, including the lunch period. A sworn Statement of Assets, Liabilities and Net Worth must be filed every year, together with a disclosure of business interests and of relatives in government within the fourth civil degree. The prohibitions are equally definite. No financial interest in a transaction your office approves. No outside work that conflicts with your duties. No disclosing or using confidential information for private gain. No soliciting or accepting any gift, favour or anything of monetary value in connection with your office. Where a conflict arises, the private interest must be given up within sixty days.', 201
  FROM starter_material s WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Public Service Conduct', a.subject_area_id, 8
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'General Information'
 WHERE s.slug = 'csc-subprofessional-reviewer';

INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT 'upcat-language-reading-science', t.exam_track_id, 'UPCAT Language, Reading and Science Primer', 'English usage, reading comprehension and the science essentials a college entrance test expects you to carry with you.', 'Written for EduFlex by the project team.', 'Original work of the project team.', 1, 12
  FROM exam_track t WHERE t.slug = 'upcat';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, 'English grammar and usage. A sentence needs a subject and a verb that agree in number. The verb follows the true subject, not the nearest noun, so "the box of books is heavy" takes a singular verb because the subject is the box. Collective nouns such as team or family take a singular verb when the group acts as one. Tense should stay consistent unless the meaning requires otherwise. The perfect tenses place one action before another: "she had finished before he arrived" fixes the order in a way "she finished before he arrived" leaves looser. Pronouns must have a clear antecedent and the right case. Use "who" where you would use he or she, and "whom" where you would use him or her. Modifiers belong next to what they modify, and a phrase at the start of a sentence attaches to the subject that follows it. Items in a list must share a grammatical form. Comparisons must be complete and must compare like with like, so "her score is higher than his" rather than "higher than him". Idioms are tested through prepositions: different from, capable of, interested in, responsible for, superior to, consists of. These are not deducible from rules and are worth learning as fixed pairs. Where two choices are both grammatical, the shorter and clearer one is almost always intended.', 223
  FROM starter_material s WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'English Grammar and Usage', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Language Proficiency'
 WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, 'Vocabulary in context. These questions give a sentence or a passage and ask what a word means as it is used there. The word is often common and the tested sense is a secondary one, so the first meaning that comes to mind is frequently the wrong answer. Work from the sentence outwards. Cover the choices, read the sentence, and decide what sort of word must fill the gap: something positive or negative, something large or small, a cause or a result. Then look for the choice that matches that shape. The sentence usually contains a clue. A definition may follow a comma or a dash. A contrast signalled by "although", "however" or "unlike" means the answer is close to the opposite of the contrasted idea. An example introduced by "such as" narrows the category. A repetition in other words, common in explanatory writing, hands you a synonym directly. Word parts help when context does not. Knowing that "circum" means around, "sub" under, "trans" across, "phil" loving and "anthrop" human will get you close to a great many unfamiliar words. Tone matters as much as denotation. Two words can mean roughly the same thing while one is approving and the other critical, and the passage will tell you which the writer intended.', 212
  FROM starter_material s WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Vocabulary in Context', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Language Proficiency'
 WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, 'Reading comprehension strategies. Read the passage before the questions, quickly but properly, and build a sense of its shape: what it is about, what the writer thinks about it, and how the argument moves from paragraph to paragraph. Skipping straight to the questions usually costs more time than it saves, because most questions require the whole. Mark the turns. Words such as however, nevertheless, on the other hand and yet signal a change of direction, and the sentence after a turn almost always carries the writer main point. Words such as moreover, furthermore and in addition signal more of the same, which can be read faster. Notice the difference between the writer own view and a view they are reporting in order to disagree with it. A passage often opens with the opinion it intends to dismantle, and a question will offer that opinion as a tempting wrong answer. Answer from the passage alone. Outside knowledge, however correct, is not evidence here. When two choices both look right, one will usually go slightly too far: it will say always where the passage said often, or best where the passage said useful. Prefer the more cautious statement, because a passage rarely claims more than it can support.', 206
  FROM starter_material s WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Reading Comprehension Strategies', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Reading Comprehension'
 WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, 'Main idea, inference and tone. Three question types account for most of this section, and each wants a different kind of answer. The main idea is what the whole passage is about. It is broad enough to cover every paragraph and no broader. A choice drawn from one vivid paragraph is too narrow; a choice about the general subject rather than this writer treatment of it is too wide. If the passage has a thesis sentence it is often at the end of the first paragraph or the start of the last. An inference is a conclusion the passage supports without stating. The test is whether you could defend it by pointing at lines in the text. If defending it needs a fact from outside, it is not an inference but an assumption of your own. Tone is the writer attitude, carried by word choice. Neutral and informative is the commonest tone in test passages, and extreme labels such as furious or contemptuous are usually wrong because such writing is rarely chosen for an examination. Look for milder, more accurate words: sceptical, admiring, cautious, critical, nostalgic. A question about the purpose of a paragraph is asking what job it does for the argument: to introduce, to give evidence, to concede a point, to answer an objection, or to conclude.', 219
  FROM starter_material s WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Main Idea, Inference and Tone', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Reading Comprehension'
 WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, 'Life science essentials. All living things are made of cells. A plant cell has a cell wall, chloroplasts and a large vacuole; an animal cell has none of these. Inside both, the nucleus holds the genetic material, mitochondria release energy from food, and ribosomes build proteins. Photosynthesis takes carbon dioxide and water and, using light energy captured by chlorophyll, produces glucose and oxygen. Respiration runs the other way: it takes glucose and oxygen and releases energy, carbon dioxide and water. The two together move carbon and oxygen through every ecosystem. Inheritance is carried by genes on chromosomes. Each parent contributes one of each pair, so an offspring has two versions of every gene. A dominant version shows whenever it is present; a recessive one shows only when both copies are recessive. A Punnett square sets out the possible combinations. In an ecosystem, producers make their own food, consumers eat others, and decomposers break down what dies and return the materials to the soil. Energy passes along a food chain and most of it is lost as heat at each step, which is why chains are short and why there are always fewer predators than prey. The human body organises cells into tissues, tissues into organs and organs into systems that circulate, digest, breathe, excrete and coordinate.', 216
  FROM starter_material s WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Life Science Essentials', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Science'
 WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, 'Physical and earth science essentials. Matter exists as solid, liquid or gas, and changes of state absorb or release energy without changing the substance itself. A physical change alters form; a chemical change produces a different substance, and is signalled by a new colour, a gas, a precipitate or a change in temperature. An atom has protons and neutrons in its nucleus and electrons around it. The number of protons is the atomic number and decides which element it is. Elements in the same column of the periodic table behave similarly because they have the same number of outer electrons. In motion, speed is distance over time and velocity is speed with a direction. Acceleration is change in velocity over time. A force changes motion: an object stays still or keeps moving steadily unless a net force acts, force equals mass times acceleration, and every force has an equal and opposite reaction. Energy is conserved. It changes form, from chemical to kinetic to heat, but the total does not change. The Earth has a crust, mantle and core. Plate movement builds mountains and causes earthquakes and volcanoes. Water cycles by evaporation, condensation, precipitation and collection. Weather is the state of the atmosphere now; climate is its pattern over many years.', 210
  FROM starter_material s WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Physical and Earth Science Essentials', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Science'
 WHERE s.slug = 'upcat-language-reading-science';

INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT 'ic-life-insurance-fundamentals', t.exam_track_id, 'Life Insurance Fundamentals', 'How insurance works, what the traditional life products are, what the Insurance Code requires, and what an agent owes a client.', 'Written for EduFlex by the project team, with the regulatory sections drawn from the Insurance Code of the Philippines.', 'Original work of the project team. Regulatory sections are works of the Government of the Philippines.', 1, 10
  FROM exam_track t WHERE t.slug = 'ic-traditional-life';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, 'Risk, pooling and insurable interest. Insurance is a method of handling risk. A large group of people each pay a small, certain amount so that the few who suffer a large, uncertain loss can be paid from the common fund. That is pooling, and it works because the loss is unpredictable for any one person but reasonably predictable across many. Not every risk can be insured. An insurable risk is one where the loss is accidental rather than deliberate, definite in time and amount, measurable, and not so widespread that one event would ruin the fund. A certainty is not a risk, which is why ordinary wear is excluded from most policies. Insurable interest means the person taking out the policy must stand to suffer a genuine loss if the insured event happens. In life insurance a person always has an insurable interest in their own life, and may have one in the life of a spouse, a dependant, or someone on whom they rely financially. Without it, the contract is a wager rather than insurance. In life insurance the interest must exist when the policy is taken out, though it need not still exist at the time of the claim. That is the opposite of the rule in property insurance, where the interest must exist at the time of the loss, and the difference is a favourite examination point.', 230
  FROM starter_material s WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Risk, Pooling and Insurable Interest', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Insurance Principles and Practice'
 WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, 'Underwriting and premiums. Underwriting is the process of deciding whether to accept a risk and on what terms. The insurer gathers information from the application, from medical evidence where required, and sometimes from an inspection, then classifies the applicant as standard, preferred, substandard, or declined. The premium reflects that classification. Three things build it: the cost of the expected claims, the expenses of running the business, and an allowance for interest the insurer expects to earn on the money while it holds it. Mortality rises with age, so a policy taken out later costs more for the same cover. Health, occupation and habits such as smoking move the price for the same reason. Premiums may be paid annually, semi-annually, quarterly or monthly. Paying more often usually costs slightly more in total, because the insurer receives the money later and loses some of the interest it would have earned. A grace period follows each due date, during which a late payment keeps the policy in force. If the premium is still unpaid after it, the policy lapses, though a lapsed policy can often be reinstated within a stated period on proof of insurability and payment of arrears. Utmost good faith runs through all of it: both parties must disclose everything material, and a concealment can void the contract.', 217
  FROM starter_material s WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Underwriting and Premiums', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Insurance Principles and Practice'
 WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, 'Term, whole life and endowment. Traditional life insurance comes in three shapes, and almost every other product is a variation on one of them. Term insurance covers a fixed period, commonly five, ten or twenty years. It pays only if the insured dies within that period, builds no savings, and is therefore the cheapest cover for a given sum. It suits a temporary need, such as a loan to be repaid or children still in school. Renewable term may be continued without new evidence of health, at a higher premium; convertible term may be exchanged for a permanent policy. Whole life covers the insured for life, so a claim is certain eventually. Part of each premium accumulates as cash value, which belongs to the policyholder and can be drawn on. The premium is higher than term for the same sum, and level for life. Endowment pays the sum assured on death during the term, or to the policyholder if they survive to the end of it. Because payment is certain either way and sooner than whole life, it carries the highest premium of the three and is used for a savings goal with a date attached. Choosing between them is a question of need and affordability, not of which is best in the abstract.', 214
  FROM starter_material s WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Term, Whole Life and Endowment', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Life Insurance Products'
 WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, 'Riders, cash value and policy loans. A rider is an addition to a basic policy that provides extra benefit for an extra premium. Common ones include accidental death, which pays more if death results from an accident; waiver of premium, under which the insurer pays the premiums if the insured becomes disabled; and critical illness, which pays on diagnosis of a listed condition. A rider is part of the contract and expires with it. Cash value builds in permanent policies, slowly at first because early premiums carry most of the expenses, then faster. It is the basis of the non-forfeiture options, which exist so that a policyholder who stops paying does not simply lose everything. The usual three are cash surrender, taking the value and ending the policy; extended term, which keeps the same sum assured for as long as the value will buy; and reduced paid-up, which keeps the policy for life at a smaller sum assured with no further premiums. A policy loan lets the policyholder borrow against the cash value. It is not a withdrawal: interest accrues, and any unpaid loan with its interest is deducted from the claim or the surrender value. A loan that grows beyond the cash value will end the policy, which is why an agent should explain the cost rather than present it as free money.', 224
  FROM starter_material s WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Riders, Cash Value and Policy Loans', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Life Insurance Products'
 WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, 'The Insurance Code and the Insurance Commission. Insurance in the Philippines is governed by the Insurance Code, which defines the contract, sets out who may transact insurance business, and establishes the rules that protect policyholders. The Insurance Commission supervises the industry. It is headed by the Insurance Commissioner and its functions include licensing insurers, intermediaries and agents, examining their operations and finances, approving policy forms and rates, and acting on complaints. An insurer must hold a certificate of authority, and an agent must hold a licence, which is issued for a fixed term and must be renewed. A contract of insurance under the Code is an agreement whereby one party, for a consideration, undertakes to indemnify another against loss, damage or liability arising from a contingent or unknown event. Life insurance is treated separately from non-life because the event insured against, death, is certain in fact and uncertain only in timing. Soliciting insurance without a licence is prohibited, and so is acting for an insurer that has no authority to do business. The Commission also administers the licensing examination an agent must pass before being licensed, which is why its own circulars are the authority on what that examination covers and how it is scored.', 205
  FROM starter_material s WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'The Insurance Code and the Insurance Commission', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Insurance Code and Regulation'
 WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, 'Policy provisions and claims. Certain provisions must appear in a life policy, and they recur in examinations because they are the ones that decide disputes. The incontestability clause prevents the insurer from contesting the policy after it has been in force for a stated period during the lifetime of the insured, except for non-payment of premium. Its purpose is to stop an insurer raising an old application error years later, when the insured is no longer there to explain it. The grace period keeps the policy in force for a stated time after a missed premium. The reinstatement provision allows a lapsed policy to be revived on conditions. The misstatement of age provision adjusts the benefit to what the premium would have bought at the true age, rather than voiding the policy. The suicide clause excludes death by suicide within a stated period from the start. A beneficiary may be revocable, in which case the policyholder may change them freely, or irrevocable, in which case the beneficiary consent is needed. On a claim, the beneficiary gives notice and files proof of death. The insurer must act within the period the Code allows, and unreasonable delay carries consequences for the insurer. A claim is paid, reduced where a loan or unpaid premium is outstanding, or denied with reasons.', 217
  FROM starter_material s WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Policy Provisions and Claims', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Insurance Code and Regulation'
 WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 6, 'Duties to the client. An agent sits between the insurer and the public, and the standard expected is higher than simple honesty because the client usually cannot judge the product without help. The first duty is suitability. Recommend cover that fits the client need, their dependants and what they can actually afford to keep paying. A policy that lapses in two years because the premium was never affordable has harmed the client, whatever the illustration looked like at the time. The second is full and accurate disclosure. Explain what is covered, what is excluded, the waiting periods, the surrender value in the early years, and the fact that projected values beyond guaranteed amounts are not promises. Never let an illustration be mistaken for a guarantee. The third is accuracy in the application. The answers must be the client own. An agent who fills in a convenient answer to speed up underwriting has created a concealment that may surface as a denied claim when the family needs the money. Money belonging to a client is held for the insurer and must be remitted promptly and in full, never mixed with the agent own funds. Confidentiality applies to everything learned in the course of the relationship, including health information, and it does not end when the sale does.', 216
  FROM starter_material s WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Duties to the Client', a.subject_area_id, 7
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Ethics and Professional Conduct'
 WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 7, 'Misrepresentation and replacement. Misrepresentation is stating something untrue about a policy, a benefit or a company in order to make a sale. It includes overstating returns, describing a policy as a deposit or a savings account, implying government guarantee where there is none, and comparing products on figures that are not comparable. It is a ground for disciplinary action against the licence and may void the contract. Twisting is persuading a client to drop an existing policy and buy a new one by misrepresenting the facts. Churning is doing the same within the same company to generate new commission. Both are prohibited because the client usually loses: the early years of the old policy carried most of its expenses, a new contestability and suicide period begins, and the premium at the older age is higher. Replacement is not always wrong, but it must be the client interest and not the agent that decides it. Where it is proposed, the comparison should be written down, the disadvantages stated plainly, and the existing insurer notified where the rules require it. Rebating, which is giving part of the commission back to induce a purchase, is likewise prohibited. It distorts the choice of product and the cost eventually falls on the pool of policyholders.', 210
  FROM starter_material s WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Misrepresentation and Replacement', a.subject_area_id, 8
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Ethics and Professional Conduct'
 WHERE s.slug = 'ic-life-insurance-fundamentals';

INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT 'let-reviewer', t.exam_track_id, 'LET Reviewer: General and Professional Education', 'The general education subjects and the professional education core that the Licensure Examination for Teachers is built on.', 'Written for EduFlex by the project team.', 'Original work of the project team.', 1, 11
  FROM exam_track t WHERE t.slug = 'prc-let';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, 'English and communication skills. The general education part expects accurate English rather than literary analysis. A verb agrees with its true subject; tenses stay consistent unless the meaning changes; a pronoun has one clear antecedent; and a modifier sits beside what it modifies. Know the pairs that cause the most errors in professional writing: affect and effect, principal and principle, its and it is, their and there, fewer and less, between and among, who and whom. In reading, distinguish what a passage states from what it implies, and the writer own view from a view they are reporting in order to argue against it. The main idea covers the whole passage; a true detail from one paragraph is too narrow to be the answer. Communication itself is examined as a process: a sender encodes a message, sends it through a channel, and a receiver decodes it and gives feedback, with noise able to interfere at any point. Barriers may be physical, psychological, semantic or cultural. For a teacher this is not abstract. Instructions that are clear to the teacher and unclear to the class are a decoding failure, and checking understanding rather than asking whether there are questions is the usual remedy.', 202
  FROM starter_material s WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'English and Communication Skills', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'General Education'
 WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, 'Mathematics and science fundamentals. The mathematics tested is the arithmetic and elementary algebra a teacher is expected to use and to teach: operations in the correct order, fractions and decimals, ratio and proportion, percentage, simple equations, and the perimeter, area and volume of familiar shapes. Measurement questions usually turn on units. Convert everything to one unit before calculating, and check at the end that the answer is in the unit the question asked for. Basic statistics appears often: the mean is the total divided by the count, the median is the middle value when the data are ordered, and the mode is the most frequent. The median is the better summary when a few extreme values would drag the mean away from the typical case, which is exactly why a question will offer both. In science, expect the essentials rather than specialism: cells and the systems of the body, photosynthesis and respiration, the states and properties of matter, force and motion, energy and its conservation, the water cycle, weather against climate, and the solar system. Scientific method runs through all of it. A hypothesis is a testable prediction, a fair test changes one variable while holding the others constant, and a conclusion must follow from the data collected rather than from what the investigator hoped to find.', 217
  FROM starter_material s WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Mathematics and Science Fundamentals', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'General Education'
 WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, 'Learner development and learning theories. Teaching rests on a view of how people learn, and the major accounts are examined by name. Behaviourism explains learning as a change in observable behaviour produced by its consequences. Reinforcement makes a behaviour more likely and punishment less likely, and the schedule of reinforcement affects how durable the change is. Cognitivism treats the learner as processing information: attention, working memory and long-term memory, with prior knowledge deciding how readily new material is taken in. Working memory is limited, which is why instruction that presents too much at once fails however clear each part is. Constructivism holds that learners build understanding rather than receive it. Piaget described stages of development and the way a learner adapts through assimilation and accommodation. Vygotsky emphasised the social side: the zone of proximal development is the gap between what a learner can do alone and what they can do with help, and scaffolding is the support that is withdrawn as competence grows. Maslow hierarchy is a reminder that a hungry or frightened child is not available for learning. No single theory explains everything, and an examination answer usually turns on which one best fits the situation described.', 198
  FROM starter_material s WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Learner Development and Learning Theories', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Professional Education'
 WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, 'Curriculum, planning and instruction. A curriculum states what learners should know and be able to do. A lesson plan turns a piece of it into a lesson, and the parts are expected to line up: the objective, the activities and the assessment must all point at the same thing. An objective that speaks of analysing, tested by a question that asks only for recall, is the classic misalignment. Objectives are written in terms of what the learner will do, observably, rather than what the teacher will cover. Bloom taxonomy orders them from remembering and understanding through applying and analysing to evaluating and creating, and a good unit moves up it rather than staying at the bottom. Instruction is chosen to fit the objective. Direct instruction suits a procedure to be learned accurately. Inquiry and discovery suit a concept to be understood. Cooperative learning suits work that genuinely needs several people, and it needs individual accountability or it becomes one learner doing the task. Differentiation adjusts content, process or product so that learners at different points can all make progress, without lowering what is expected of any of them. Instructional materials, including technology, are chosen because they serve the objective, not because they are available.', 204
  FROM starter_material s WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Curriculum, Planning and Instruction', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Professional Education'
 WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, 'Assessment of learning. Assessment is examined closely because teachers misuse it most easily. Formative assessment happens during learning and exists to inform teaching: a quick check, a question to the class, a draft looked at before the final version. Summative assessment happens at the end and exists to report achievement. The same instrument can serve either purpose; what differs is what is done with the result. A valid assessment measures what it claims to measure. A reliable one gives consistent results. The two are different: a test can be reliably wrong, measuring reading speed consistently when it meant to measure mathematical reasoning. Validity is established partly through a table of specifications, which maps items against content and against cognitive level so the paper matches what was taught. Item analysis examines a question after use. Difficulty is the proportion who answered correctly. Discrimination is how well it separates stronger from weaker learners, and an item that the strongest learners get wrong more often than the weakest is faulty. Authentic assessment asks for performance in a realistic task, judged against a rubric stating the criteria and the levels in advance. Grading communicates achievement against standards, and mixing behaviour or effort into it makes the grade mean two things and therefore nothing.', 209
  FROM starter_material s WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Assessment of Learning', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Professional Education'
 WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, 'Studying your area of specialization. The specialization part differs for every candidate, so what can be said generally is how to prepare for it rather than what it contains. Begin from the official table of specifications for your field, published by the Professional Regulation Commission. It states the content areas and the share of the paper each carries. Studying in proportion to those weights is the single largest improvement most candidates can make, because the ordinary instinct is to study what is enjoyable rather than what is heavily weighted. Map your own strength against each area honestly. A weak area carrying a fifth of the paper deserves more time than a weak area carrying a twentieth, and a strong area carrying a fifth still needs upkeep. Prefer retrieval to rereading. Answering questions from memory and checking afterwards produces far more durable learning than reading notes again, even though rereading feels more productive at the time. Space the sessions out rather than massing them, and mix topics within a session so you practise choosing a method and not only applying one you were just told to use. Work past questions under time, then review every item you got wrong until you can say why the right answer is right and why yours was not.', 213
  FROM starter_material s WHERE s.slug = 'let-reviewer';

INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, 'Studying Your Area of Specialization', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_subject_area a ON a.exam_track_id = s.exam_track_id AND a.name = 'Area of Specialization'
 WHERE s.slug = 'let-reviewer';

