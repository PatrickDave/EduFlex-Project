<?php
/**
 * EduFlex — bring an existing database up to date without destroying it.
 *
 *     php tools/migrate.php            show what is missing, change nothing
 *     php tools/migrate.php --apply    apply what is missing
 *
 * 01_schema.sql begins with DROP DATABASE. That is right for a first install
 * and for the browser tests, and it is how a working database full of accounts,
 * uploads and mastery scores gets wiped by somebody trying to add one column.
 * This script is the alternative: it looks at what the database already has,
 * reports what is missing, and adds only that.
 *
 * It never drops a table, never drops a column, and never deletes a row. If a
 * future change genuinely needs to remove something, do it by hand and in the
 * open, not from here.
 *
 * Safe to run repeatedly. Running it against a current database reports
 * "nothing to do" and touches nothing.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This script runs from the command line only.\n");
}

require_once __DIR__ . '/../config/database.php';

$apply = in_array('--apply', $argv, true);

/**
 * Does this table hold anything yet?
 *
 * The check for a SEED, not for a structure. Seeds use INSERT IGNORE against a
 * natural key, so re-running one is harmless anyway; this just keeps the
 * report honest about what was already there.
 */
function migrate_has_rows(PDO $pdo, string $table): bool
{
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;   // the table is not there yet; an earlier entry adds it
    }
}

/**
 * Is a named FOREIGN KEY already on this table?
 *
 * Needed because 02_migrations.sql cannot add it: IF NOT EXISTS on a
 * constraint is not portable between MariaDB and MySQL, so the hand-import
 * path adds the column only and this script closes the gap.
 */
function migrate_constraint_exists(PDO $pdo, string $table, string $constraint): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.table_constraints
          WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = ?'
    );
    $stmt->execute([$table, $constraint]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Every change since the first release, newest last.
 *
 * Each entry names what it adds, how to tell whether it is already there, and
 * the SQL that adds it. The check is what makes this re-runnable, and it is
 * done with information_schema rather than with IF NOT EXISTS so the script
 * behaves the same on MySQL 8, which does not support that clause on ALTER.
 */
$migrations = [
    [
        'name' => 'user.email_verified_at (email ownership)',
        'since' => '2026-10-10',
        'check' => static fn(PDO $pdo): bool => migrate_column_exists($pdo, 'user', 'email_verified_at'),
        'sql' => 'ALTER TABLE user ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL',
    ],
    [
        'name' => 'email_verification table (expiring email codes)',
        'since' => '2026-10-10',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'email_verification'),
        'sql' => 'CREATE TABLE email_verification (
            user_id INT(11) NOT NULL PRIMARY KEY,
            challenge_id CHAR(32) NOT NULL, binding_hash CHAR(64) NOT NULL,
            code_hash VARCHAR(255) NOT NULL, credential_hash CHAR(64) NOT NULL,
            expires_at BIGINT NOT NULL, attempts INT NOT NULL DEFAULT 0,
            last_sent_at BIGINT NOT NULL, send_window_start BIGINT NOT NULL,
            sends_in_window INT NOT NULL DEFAULT 0, blocked_until BIGINT NOT NULL DEFAULT 0,
            consumed TINYINT NOT NULL DEFAULT 0,
            CONSTRAINT fk_verification_user FOREIGN KEY (user_id) REFERENCES user (user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name' => 'trusted_browser table (seven-day browser trust)',
        'since' => '2026-10-10',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'trusted_browser'),
        'sql' => 'CREATE TABLE trusted_browser (
            token_hash CHAR(64) NOT NULL PRIMARY KEY, user_id INT(11) NOT NULL,
            credential_hash CHAR(64) NOT NULL, created_at BIGINT NOT NULL, expires_at BIGINT NOT NULL,
            registration_pending TINYINT NOT NULL DEFAULT 0,
            KEY idx_trust_user_expiry (user_id, expires_at),
            CONSTRAINT fk_trust_user FOREIGN KEY (user_id) REFERENCES user (user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name' => 'trusted_browser.registration_pending (first login)',
        'since' => '2026-10-10',
        'check' => static fn(PDO $pdo): bool => migrate_column_exists($pdo, 'trusted_browser', 'registration_pending'),
        'sql' => 'ALTER TABLE trusted_browser ADD COLUMN registration_pending TINYINT NOT NULL DEFAULT 0',
    ],
    [
        'name'  => 'login_attempt table (login rate limiting)',
        'since' => '2026-09-14',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'login_attempt'),
        'sql'   => "CREATE TABLE login_attempt (
                      attempt_id   INT(11)      NOT NULL AUTO_INCREMENT,
                      email        VARCHAR(255) NOT NULL,
                      ip_address   VARCHAR(45)  NOT NULL,
                      attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                      PRIMARY KEY (attempt_id),
                      KEY idx_login_identity (email, ip_address, attempted_at),
                      KEY idx_login_ip (ip_address, attempted_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ],
    [
        'name'  => 'user.avatar_path (profile pictures)',
        'since' => '2026-09-15',
        'check' => static fn(PDO $pdo): bool => migrate_column_exists($pdo, 'user', 'avatar_path'),
        'sql'   => "ALTER TABLE user
                      ADD COLUMN avatar_path VARCHAR(255) NULL DEFAULT NULL
                      AFTER account_status",
    ],
    [
        'name'  => 'activity_item.topic_progress_id (mock examinations)',
        'since' => '2026-09-16',
        'check' => static fn(PDO $pdo): bool =>
            migrate_column_exists($pdo, 'activity_item', 'topic_progress_id'),
        'sql'   => "ALTER TABLE activity_item
                      ADD COLUMN topic_progress_id INT(11) NULL DEFAULT NULL
                      AFTER explanation",
    ],
    [
        'name'  => 'trusted_browser key covers (token, user)',
        'since' => '2026-11-02',
        'check' => static fn(PDO $pdo): bool =>
            migrate_pk_has_column($pdo, 'trusted_browser', 'user_id'),
        'sql'   => "ALTER TABLE trusted_browser
                      DROP PRIMARY KEY,
                      ADD PRIMARY KEY (token_hash, user_id)",
    ],
    [
        'name'  => 'user.is_admin (the support queue admin view)',
        'since' => '2026-11-01',
        'check' => static fn(PDO $pdo): bool =>
            migrate_column_exists($pdo, 'user', 'is_admin'),
        'sql'   => "ALTER TABLE user
                      ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0
                      AFTER email_verified_at",
    ],
    [
        'name'  => 'activity_item.bloom_level (mock examinations)',
        'since' => '2026-09-16',
        'check' => static fn(PDO $pdo): bool =>
            migrate_column_exists($pdo, 'activity_item', 'bloom_level'),
        'sql'   => "ALTER TABLE activity_item
                      ADD COLUMN bloom_level VARCHAR(20) NULL DEFAULT NULL
                      AFTER topic_progress_id",
    ],
    [
        'name'  => 'support_reply table (replies on support requests)',
        'since' => '2026-11-19',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'support_reply'),
        'sql'   => 'CREATE TABLE support_reply (
            reply_id INT(11) NOT NULL AUTO_INCREMENT,
            request_id INT(11) NOT NULL,
            author_id INT(11) NULL,
            from_team TINYINT(1) NOT NULL DEFAULT 0,
            message TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (reply_id),
            KEY idx_reply_request (request_id, reply_id),
            CONSTRAINT fk_reply_request FOREIGN KEY (request_id)
              REFERENCES support_request (request_id) ON DELETE CASCADE,
            CONSTRAINT fk_reply_author FOREIGN KEY (author_id)
              REFERENCES user (user_id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],

    /* ------------------------------------------------------------------
       2026-12-04 PANEL REVISION. Exam tracks and the business model.
       Ten tables, the plan_id reconciliation on subscription, and the
       seed data. Every CREATE TABLE here was generated from the DDL in
       01_schema.sql rather than retyped, so the two cannot drift.
       ------------------------------------------------------------------ */
    [
        'name'  => 'exam_track table (exam tracks (panel revision))',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'exam_track'),
        'sql'   => 'CREATE TABLE exam_track (
  exam_track_id      INT(11)       NOT NULL AUTO_INCREMENT,
  slug               VARCHAR(80)       NULL,
  name               VARCHAR(160)  NOT NULL,
  category           VARCHAR(40)   NOT NULL,
  governing_body     VARCHAR(160)  NOT NULL DEFAULT \'\',
  description        TEXT              NULL,
  item_format        VARCHAR(40)   NOT NULL DEFAULT \'multiple_choice_4\',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'exam_subject_area table (subject areas within a track)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'exam_subject_area'),
        'sql'   => 'CREATE TABLE exam_subject_area (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'user_exam_track table (a learner target exams)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'user_exam_track'),
        'sql'   => 'CREATE TABLE user_exam_track (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'topic_subject_area table (topic to subject area mapping)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'topic_subject_area'),
        'sql'   => 'CREATE TABLE topic_subject_area (
  topic_progress_id INT(11)     NOT NULL,
  subject_area_id   INT(11)     NOT NULL,
  mapped_by         VARCHAR(10) NOT NULL DEFAULT \'auto\',
  mapped_at         DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (topic_progress_id),
  KEY idx_map_area (subject_area_id),
  CONSTRAINT fk_map_topic FOREIGN KEY (topic_progress_id)
    REFERENCES topic_progress (topic_progress_id) ON DELETE CASCADE,
  CONSTRAINT fk_map_area FOREIGN KEY (subject_area_id)
    REFERENCES exam_subject_area (subject_area_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'plan table (the plan catalogue)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'plan'),
        'sql'   => 'CREATE TABLE plan (
  plan_id        INT(11)       NOT NULL AUTO_INCREMENT,
  code           VARCHAR(20)   NOT NULL,
  label          VARCHAR(60)   NOT NULL,
  summary        VARCHAR(255)  NOT NULL DEFAULT \'\',
  price_php      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  billing_period VARCHAR(20)   NOT NULL DEFAULT \'month\',
  is_available   TINYINT(1)    NOT NULL DEFAULT 1,
  sort_order     INT(11)       NOT NULL DEFAULT 0,
  PRIMARY KEY (plan_id),
  UNIQUE KEY uq_plan_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'plan_limit table (per-plan limits, editable without a deploy)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'plan_limit'),
        'sql'   => 'CREATE TABLE plan_limit (
  plan_id     INT(11)     NOT NULL,
  limit_key   VARCHAR(40) NOT NULL,
  limit_value INT(11)     NOT NULL,
  PRIMARY KEY (plan_id, limit_key),
  CONSTRAINT fk_limit_plan FOREIGN KEY (plan_id)
    REFERENCES plan (plan_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'usage_counter table (what a learner has used this period)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'usage_counter'),
        'sql'   => 'CREATE TABLE usage_counter (
  user_id      INT(11)     NOT NULL,
  limit_key    VARCHAR(40) NOT NULL,
  period_start DATE        NOT NULL,
  used         INT(11)     NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, limit_key, period_start),
  CONSTRAINT fk_usage_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'payment table (simulated checkout, approved by the team)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'payment'),
        'sql'   => 'CREATE TABLE payment (
  payment_id         INT(11)       NOT NULL AUTO_INCREMENT,
  user_id            INT(11)       NOT NULL,
  plan_id            INT(11)       NOT NULL,
  reference_no       VARCHAR(40)   NOT NULL,
  amount_php         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  method             VARCHAR(20)   NOT NULL DEFAULT \'simulated\',
  status             VARCHAR(20)   NOT NULL DEFAULT \'pending\',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'institution table (review centres and schools)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'institution'),
        'sql'   => 'CREATE TABLE institution (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'institution_member table (learners inside an institution)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'institution_member'),
        'sql'   => 'CREATE TABLE institution_member (
  institution_id INT(11)  NOT NULL,
  user_id        INT(11)  NOT NULL,
  joined_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (institution_id, user_id),
  KEY idx_member_user (user_id),
  CONSTRAINT fk_member_institution FOREIGN KEY (institution_id)
    REFERENCES institution (institution_id) ON DELETE CASCADE,
  CONSTRAINT fk_member_user FOREIGN KEY (user_id)
    REFERENCES user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'subscription.plan_id (reconcile with the plan catalogue)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_column_exists($pdo, 'subscription', 'plan_id'),
        'sql'   => 'ALTER TABLE subscription ADD COLUMN plan_id INT(11) NULL DEFAULT NULL',
    ],
    [
        'name'  => 'subscription.plan_id foreign key',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_constraint_exists($pdo, 'subscription', 'fk_subscription_plan'),
        'sql'   => 'ALTER TABLE subscription ADD CONSTRAINT fk_subscription_plan FOREIGN KEY (plan_id) REFERENCES plan (plan_id) ON DELETE SET NULL',
    ],
    [
        'name'  => 'seed: the three plans',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_has_rows($pdo, 'plan'),
        'sql'   => 'INSERT IGNORE INTO plan (code, label, summary, price_php, billing_period, is_available, sort_order) VALUES
  (\'free\', \'Free\',
   \'Enough to prepare for one exam, at no cost.\',
   0.00, \'month\', 1, 1),
  (\'premium\', \'Premium\',
   \'No limits, mock examinations and the readiness report.\',
   199.00, \'month\', 1, 2),
  (\'institutional\', \'Institutional\',
   \'For review centres and schools: a group of learners under one administrator.\',
   0.00, \'quote\', 1, 3)',
    ],
    [
        'name'  => 'seed: per-plan limits',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_has_rows($pdo, 'plan_limit'),
        'sql'   => 'INSERT IGNORE INTO plan_limit (plan_id, limit_key, limit_value)
SELECT p.plan_id, v.limit_key, v.limit_value FROM plan p JOIN (
  SELECT \'free\' AS code, \'uploads_total\'              AS limit_key,  3 AS limit_value UNION ALL
  SELECT \'free\', \'sets_per_day\',                2 UNION ALL
  SELECT \'free\', \'companion_messages_per_day\', 10 UNION ALL
  SELECT \'free\', \'exam_tracks\',                 1 UNION ALL
  SELECT \'free\', \'mock_exam\',                   0 UNION ALL
  SELECT \'free\', \'readiness_report\',            0 UNION ALL
  SELECT \'premium\', \'uploads_total\',              -1 UNION ALL
  SELECT \'premium\', \'sets_per_day\',               -1 UNION ALL
  SELECT \'premium\', \'companion_messages_per_day\', -1 UNION ALL
  SELECT \'premium\', \'exam_tracks\',                -1 UNION ALL
  SELECT \'premium\', \'mock_exam\',                  -1 UNION ALL
  SELECT \'premium\', \'readiness_report\',           -1 UNION ALL
  SELECT \'institutional\', \'uploads_total\',              -1 UNION ALL
  SELECT \'institutional\', \'sets_per_day\',               -1 UNION ALL
  SELECT \'institutional\', \'companion_messages_per_day\', -1 UNION ALL
  SELECT \'institutional\', \'exam_tracks\',                -1 UNION ALL
  SELECT \'institutional\', \'mock_exam\',                  -1 UNION ALL
  SELECT \'institutional\', \'readiness_report\',           -1
) v ON v.code = p.code',
    ],
    [
        'name'  => 'seed: exam tracks (all flagged to_verify)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_has_rows($pdo, 'exam_track'),
        'sql'   => 'INSERT IGNORE INTO exam_track
  (slug, name, category, governing_body, description, item_format, to_verify) VALUES
  (\'csc-professional\', \'Civil Service Exam (Professional)\', \'civil_service\',
   \'Civil Service Commission\',
   \'Career Service Professional eligibility examination.\', \'multiple_choice_4\', 1),
  (\'prc-let\', \'Licensure Examination for Teachers\', \'prc_board\',
   \'Professional Regulation Commission\',
   \'Board examination for teachers.\', \'multiple_choice_4\', 1),
  (\'ic-traditional-life\', \'Insurance Commission: Traditional Life Agent\', \'insurance\',
   \'Insurance Commission\',
   \'Licensing examination for traditional life insurance agents.\', \'multiple_choice_4\', 1),
  (\'cert-generic\', \'Professional Certification\', \'certification\',
   \'Certifying body\',
   \'A generic certification track. Rename the subject areas to match your own certification.\',
   \'multiple_choice_4\', 1),
  (\'upcat\', \'UPCAT\', \'college_entrance\',
   \'University of the Philippines\',
   \'University of the Philippines College Admission Test.\', \'multiple_choice_4\', 1)',
    ],
    [
        'name'  => 'seed: subject areas (weights are placeholders)',
        'since' => '2026-12-04',
        'check' => static fn(PDO $pdo): bool => migrate_has_rows($pdo, 'exam_subject_area'),
        'sql'   => 'INSERT IGNORE INTO exam_subject_area (exam_track_id, name, weight_percent, to_verify, sort_order)
SELECT t.exam_track_id, v.name, v.weight_percent, 1, v.sort_order
FROM exam_track t JOIN (
  SELECT \'csc-professional\' AS slug, \'Verbal Ability\'       AS name, 25.00 AS weight_percent, 1 AS sort_order UNION ALL
  SELECT \'csc-professional\', \'Analytical Ability\',    25.00, 2 UNION ALL
  SELECT \'csc-professional\', \'Numerical Ability\',     25.00, 3 UNION ALL
  SELECT \'csc-professional\', \'General Information\',   25.00, 4 UNION ALL
  SELECT \'prc-let\', \'General Education\',              33.34, 1 UNION ALL
  SELECT \'prc-let\', \'Professional Education\',         33.33, 2 UNION ALL
  SELECT \'prc-let\', \'Area of Specialization\',         33.33, 3 UNION ALL
  SELECT \'ic-traditional-life\', \'Insurance Principles and Practice\', 25.00, 1 UNION ALL
  SELECT \'ic-traditional-life\', \'Life Insurance Products\',           25.00, 2 UNION ALL
  SELECT \'ic-traditional-life\', \'Insurance Code and Regulation\',     25.00, 3 UNION ALL
  SELECT \'ic-traditional-life\', \'Ethics and Professional Conduct\',   25.00, 4 UNION ALL
  SELECT \'cert-generic\', \'Domain Knowledge\',          33.34, 1 UNION ALL
  SELECT \'cert-generic\', \'Applied Practice\',          33.33, 2 UNION ALL
  SELECT \'cert-generic\', \'Standards and Ethics\',      33.33, 3 UNION ALL
  SELECT \'upcat\', \'Language Proficiency\',             25.00, 1 UNION ALL
  SELECT \'upcat\', \'Reading Comprehension\',            25.00, 2 UNION ALL
  SELECT \'upcat\', \'Mathematics\',                      25.00, 3 UNION ALL
  SELECT \'upcat\', \'Science\',                          25.00, 4
) v ON v.slug = t.slug',
    ],
    [
        'name'  => 'backfill subscription.plan_id from plan_type',
        'since' => '2026-12-04',
        /* migrate_table_exists FIRST. PDO runs in ERRMODE_EXCEPTION, so
           querying plan before an earlier entry has created it does not
           return false, it throws and kills the whole report. Caught by
           running this against a throwaway database at the old schema. */
        'check' => static fn(PDO $pdo): bool =>
            migrate_table_exists($pdo, 'plan')
            && migrate_column_exists($pdo, 'subscription', 'plan_id')
            && (int) $pdo->query(
                'SELECT COUNT(*) FROM subscription s JOIN plan p ON p.code = s.plan_type
                  WHERE s.plan_id IS NULL')->fetchColumn() === 0,
        'sql'   => 'UPDATE subscription s JOIN plan p ON p.code = s.plan_type SET s.plan_id = p.plan_id WHERE s.plan_id IS NULL',
    ],
];

/* -------------------------------------------------------------------------
   Introspection
   ------------------------------------------------------------------------- */

function migrate_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
          WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Is $column part of $table's PRIMARY KEY?
 *
 * The existing checks ask whether a column exists. This one asks about the key
 * itself, because the 2026-11-02 change adds no column: it widens the primary
 * key of trusted_browser from (token_hash) to (token_hash, user_id).
 */
function migrate_pk_has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.key_column_usage
          WHERE table_schema = DATABASE() AND table_name = ?
            AND constraint_name = 'PRIMARY' AND column_name = ?"
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function migrate_column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

/* -------------------------------------------------------------------------
   Run
   ------------------------------------------------------------------------- */

try {
    $pdo = db();
    $pdo->query('SELECT 1');
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot reach the database. Is MySQL running in the XAMPP Control Panel?\n");
    exit(2);
}

if (!migrate_table_exists($pdo, 'user')) {
    fwrite(STDERR, <<<TEXT

    This database has no `user` table, so there is nothing to migrate. It looks
    like EduFlex has never been installed here.

    For a FIRST install, import the full schema:

        mysql -u root < database/01_schema.sql

    That drops and recreates the database, which is correct when there is
    nothing in it and destructive when there is. Never run it against a database
    you have been using; run this script instead.


    TEXT);
    exit(3);
}

printf("\nEduFlex database migration\n==========================\n\n");

// Shown up front, because it is the thing worth protecting.
$counts = [];
foreach (['user', 'learning_resource', 'topic_progress', 'activity_attempt'] as $table) {
    $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
}
printf("  Existing data: %d account%s, %d material%s, %d topic%s, %d attempt%s\n\n",
    $counts['user'], $counts['user'] === 1 ? '' : 's',
    $counts['learning_resource'], $counts['learning_resource'] === 1 ? '' : 's',
    $counts['topic_progress'], $counts['topic_progress'] === 1 ? '' : 's',
    $counts['activity_attempt'], $counts['activity_attempt'] === 1 ? '' : 's');

$pending = [];
foreach ($migrations as $migration) {
    $present = ($migration['check'])($pdo);
    printf("  [%s] %-46s %s\n",
        $present ? 'x' : ' ',
        $migration['name'],
        $present ? 'already present' : 'MISSING');
    if (!$present) {
        $pending[] = $migration;
    }
}

if ($pending === []) {
    printf("\nNothing to do. This database is up to date.\n\n");
    exit(0);
}

if (!$apply) {
    printf("\n%d change%s missing. Nothing has been altered.\n",
        count($pending), count($pending) === 1 ? ' is' : 's are');
    printf("Run again with --apply to add %s:\n\n", count($pending) === 1 ? 'it' : 'them');
    printf("    php tools/migrate.php --apply\n\n");
    printf("Nothing here drops a table, drops a column or deletes a row.\n\n");
    exit(0);
}

printf("\nApplying %d change%s...\n\n", count($pending), count($pending) === 1 ? '' : 's');

$applied = 0;
foreach ($pending as $migration) {
    try {
        $pdo->exec($migration['sql']);
        printf("  applied  %s\n", $migration['name']);
        $applied++;
    } catch (Throwable $e) {
        printf("  FAILED   %s\n           %s\n", $migration['name'], $e->getMessage());
        fwrite(STDERR, "\nStopped. Nothing after this point was applied, and nothing was lost.\n");
        exit(4);
    }
}

printf("\n%d change%s applied. Your data is untouched.\n\n",
    $applied, $applied === 1 ? '' : 's');
exit(0);
