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
  PRIMARY KEY (subscription_id),
  UNIQUE KEY uq_subscription_user (user_id),
  CONSTRAINT fk_subscription_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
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
CREATE TABLE plan (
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

CREATE TABLE plan_limit (
  plan_id     INT(11)     NOT NULL,
  limit_key   VARCHAR(40) NOT NULL,
  limit_value INT(11)     NOT NULL,
  PRIMARY KEY (plan_id, limit_key),
  CONSTRAINT fk_limit_plan FOREIGN KEY (plan_id)
    REFERENCES plan (plan_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- period_start is the day for a per-day allowance, and a fixed sentinel date
-- for a lifetime one, so both shapes share one table and one primary key.
CREATE TABLE usage_counter (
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
CREATE TABLE payment (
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

CREATE TABLE institution (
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

CREATE TABLE institution_member (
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

-- The SUBSCRIPTION table predates the plan catalogue. It is RECONCILED rather
-- than replaced: plan_type stays as the code string every existing caller and
-- test reads, and plan_id points at the catalogue row that carries the limits.
-- Nothing was dropped. See SCHEMA-NOTES.md 17.
ALTER TABLE subscription
  ADD COLUMN plan_id INT(11) NULL DEFAULT NULL,
  ADD CONSTRAINT fk_subscription_plan FOREIGN KEY (plan_id)
    REFERENCES plan (plan_id) ON DELETE SET NULL;

UPDATE subscription s
  JOIN plan p ON p.code = s.plan_type
   SET s.plan_id = p.plan_id
 WHERE s.plan_id IS NULL;
