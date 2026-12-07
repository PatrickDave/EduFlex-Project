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
 * Is a named FOREIGN KEY already on this table?
 *
 * Needed because 02_migrations.sql cannot add one: IF NOT EXISTS on a
 * constraint is not portable between MariaDB and MySQL, so the hand-import
 * path adds the column only and this script closes the gap. A database
 * brought up to date either way then has the same shape.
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
    [
        'name'  => 'support_request.bell_dismissed_reply (help desk bell)',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool =>
            migrate_column_exists($pdo, 'support_request', 'bell_dismissed_reply'),
        'sql'   => 'ALTER TABLE support_request
                      ADD COLUMN bell_dismissed_reply INT(11) NULL DEFAULT NULL
                      AFTER created_at',
    ],
    [
        'name'  => 'activity_item.accepted_answers (identification)',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool =>
            migrate_column_exists($pdo, 'activity_item', 'accepted_answers'),
        'sql'   => 'ALTER TABLE activity_item
                      ADD COLUMN accepted_answers TEXT NULL DEFAULT NULL
                      AFTER bloom_level',
    ],
    [
        'name'  => 'response_check table (how typed answers were marked)',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'response_check'),
        'sql'   => 'CREATE TABLE response_check (
            response_id INT(11) NOT NULL,
            method VARCHAR(10) NOT NULL,
            detail VARCHAR(255) NULL DEFAULT NULL,
            PRIMARY KEY (response_id),
            CONSTRAINT fk_check_response FOREIGN KEY (response_id)
              REFERENCES attempt_response (response_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],
    [
        'name'  => 'plan table, seeded (Free, Premium, Institutional)',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'plan'),
        // A list: create, then seed. Each statement runs on its own.
        'sql'   => [
            "CREATE TABLE plan (
                plan_key VARCHAR(20) NOT NULL, label VARCHAR(40) NOT NULL,
                summary VARCHAR(255) NOT NULL, price_note VARCHAR(120) NOT NULL DEFAULT '',
                daily_generations INT(11) NULL DEFAULT NULL, weekly_mock_exams INT(11) NULL DEFAULT NULL,
                advanced_analytics TINYINT(1) NOT NULL DEFAULT 0, study_plan TINYINT(1) NOT NULL DEFAULT 0,
                group_access TINYINT(1) NOT NULL DEFAULT 0, is_offered TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT(11) NOT NULL DEFAULT 0, updated_at DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (plan_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "INSERT IGNORE INTO plan (plan_key, label, summary, price_note, daily_generations,
                weekly_mock_exams, advanced_analytics, study_plan, group_access, is_offered, sort_order) VALUES
              ('free', 'Free', 'Every core feature of EduFlex, with a daily allowance of new AI-written questions.',
               'Free for every learner.', 10, 1, 0, 0, 0, 1, 1),
              ('premium', 'Premium', 'For learners preparing seriously: no allowances, deeper analytics and a study plan.',
               'Granted by the EduFlex team. No payment is taken in this version.', NULL, NULL, 1, 1, 0, 1, 2),
              ('institutional', 'Institutional', 'Premium for every student of a partner school, with group progress monitoring.',
               'Through a partnership agreement with a school.', NULL, NULL, 1, 1, 1, 1, 3)",
        ],
    ],
    [
        'name'  => 'institution table (partner schools)',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'institution'),
        'sql'   => "CREATE TABLE institution (
            institution_id INT(11) NOT NULL AUTO_INCREMENT, name VARCHAR(160) NOT NULL,
            contact_name VARCHAR(150) NOT NULL DEFAULT '', contact_email VARCHAR(255) NOT NULL DEFAULT '',
            is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (institution_id), UNIQUE KEY uq_institution_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ],
    [
        'name'  => 'plan.price_monthly, the pro plan, Student Premium',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool => migrate_column_exists($pdo, 'plan', 'price_monthly'),
        // Only rows the team never edited (updated_at IS NULL) are re-described.
        'sql'   => [
            'ALTER TABLE plan ADD COLUMN price_monthly DECIMAL(8,2) NOT NULL DEFAULT 0.00 AFTER price_note',
            "UPDATE plan SET label = 'Student Premium', price_monthly = 49.00, daily_generations = 40,
                    weekly_mock_exams = 5,
                    summary = 'The best value for most students: four times the questions, weekly mock exams, analytics and a study plan.',
                    price_note = 'Less than a cup of coffee a week.'
              WHERE plan_key = 'premium' AND updated_at IS NULL",
            "UPDATE plan SET sort_order = 4,
                    summary = 'EduFlex Pro for every student of a partner school, with group progress monitoring.',
                    price_note = 'Priced per school through a partnership agreement.'
              WHERE plan_key = 'institutional' AND updated_at IS NULL",
            "UPDATE plan SET price_note = 'Free for every student, always.' WHERE plan_key = 'free' AND updated_at IS NULL",
            "INSERT IGNORE INTO plan (plan_key, label, summary, price_note, price_monthly, daily_generations,
                    weekly_mock_exams, advanced_analytics, study_plan, group_access, is_offered, sort_order) VALUES
              ('pro', 'EduFlex Pro', 'For board-exam and heavy reviewers: no limits on questions or mock examinations.',
               'For intensive review seasons.', 99.00, NULL, NULL, 1, 1, 0, 1, 3)",
        ],
    ],
    [
        'name'  => 'subscription.activation (team, demo or self)',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool => migrate_column_exists($pdo, 'subscription', 'activation'),
        'sql'   => 'ALTER TABLE subscription ADD COLUMN activation VARCHAR(10) NULL DEFAULT NULL AFTER expires_at',
    ],
    [
        'name'  => 'app_setting table (demonstration mode switch)',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'app_setting'),
        'sql'   => [
            "CREATE TABLE app_setting (
                setting_key VARCHAR(50) NOT NULL, setting_value VARCHAR(255) NOT NULL DEFAULT '',
                PRIMARY KEY (setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "INSERT IGNORE INTO app_setting (setting_key, setting_value) VALUES ('subscription_demo_mode', '1')",
        ],
    ],
    [
        'name'  => 'institution_member table (who belongs where)',
        'since' => '2026-12-03',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'institution_member'),
        'sql'   => 'CREATE TABLE institution_member (
            user_id INT(11) NOT NULL, institution_id INT(11) NOT NULL,
            joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id), KEY idx_member_institution (institution_id),
            CONSTRAINT fk_member_user FOREIGN KEY (user_id) REFERENCES user (user_id) ON DELETE CASCADE,
            CONSTRAINT fk_member_institution FOREIGN KEY (institution_id)
              REFERENCES institution (institution_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ],

    /* ------------------------------------------------------------------
       2026-12-07 Revision sheet item 1 (FEROLINO): guide the learner
       for licensing exams, CSC, Insurance Commission, certifications,
       UPCAT and board reviews. Generated from the DDL in
       01_schema.sql, not retyped.
       ------------------------------------------------------------------ */
    [
        'name'  => 'exam_track table (licensing and qualifying exams, seeded)',
        'since' => '2026-12-07',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'exam_track'),
        'sql'   => [
            'CREATE TABLE exam_track (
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
            'INSERT IGNORE INTO exam_track
  (slug, name, category, governing_body, description, item_format, to_verify) VALUES
  (\'lic-generic\', \'Licensure Examination\', \'licensure\',
   \'Professional Regulatory Board or licensing authority\',
   \'A general licensure track. Rename the subject areas to match your own licence examination.\',
   \'multiple_choice_4\', 1),
  (\'csc-professional\', \'Civil Service Exam (Professional)\', \'civil_service\',
   \'Civil Service Commission\',
   \'Career Service Professional eligibility examination.\', \'multiple_choice_4\', 1),
  (\'csc-subprofessional\', \'Civil Service Exam (Sub-Professional)\', \'civil_service\',
   \'Civil Service Commission\',
   \'Career Service Sub-Professional eligibility examination.\', \'multiple_choice_4\', 1),
  (\'ic-traditional-life\', \'Insurance Commission: Traditional Life Agent\', \'insurance\',
   \'Insurance Commission\',
   \'Licensing examination for traditional life insurance agents.\', \'multiple_choice_4\', 1),
  (\'cert-generic\', \'Professional Certification\', \'certification\',
   \'Certifying body\',
   \'A general certification track. Rename the subject areas to match your own certification.\',
   \'multiple_choice_4\', 1),
  (\'upcat\', \'UPCAT\', \'college_entrance\',
   \'University of the Philippines\',
   \'University of the Philippines College Admission Test.\', \'multiple_choice_4\', 1),
  (\'prc-board-review\', \'Board Examination Review\', \'prc_board\',
   \'Professional Regulation Commission\',
   \'A general board review track. Rename the subject areas to match your own board examination.\',
   \'multiple_choice_4\', 1),
  (\'prc-let\', \'Licensure Examination for Teachers\', \'prc_board\',
   \'Professional Regulation Commission\',
   \'Board examination for teachers.\', \'multiple_choice_4\', 1)',
        ],
    ],
    [
        'name'  => 'exam_subject_area table (subject areas, seeded with placeholder weights)',
        'since' => '2026-12-07',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'exam_subject_area'),
        'sql'   => [
            'CREATE TABLE exam_subject_area (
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
            'INSERT IGNORE INTO exam_subject_area (exam_track_id, name, weight_percent, to_verify, sort_order)
SELECT t.exam_track_id, v.name, v.weight_percent, 1, v.sort_order
FROM exam_track t JOIN (
  SELECT \'lic-generic\' AS slug, \'General Knowledge\' AS name, 33.34 AS weight_percent, 1 AS sort_order UNION ALL
  SELECT \'lic-generic\', \'Professional Practice\',                33.33, 2 UNION ALL
  SELECT \'lic-generic\', \'Law and Ethics\',                       33.33, 3 UNION ALL
  SELECT \'csc-professional\', \'Verbal Ability\',                  25.00, 1 UNION ALL
  SELECT \'csc-professional\', \'Analytical Ability\',              25.00, 2 UNION ALL
  SELECT \'csc-professional\', \'Numerical Ability\',               25.00, 3 UNION ALL
  SELECT \'csc-professional\', \'General Information\',             25.00, 4 UNION ALL
  SELECT \'csc-subprofessional\', \'Verbal Ability\',               25.00, 1 UNION ALL
  SELECT \'csc-subprofessional\', \'Numerical Ability\',            25.00, 2 UNION ALL
  SELECT \'csc-subprofessional\', \'Clerical Ability\',             25.00, 3 UNION ALL
  SELECT \'csc-subprofessional\', \'General Information\',          25.00, 4 UNION ALL
  SELECT \'ic-traditional-life\', \'Insurance Principles and Practice\', 25.00, 1 UNION ALL
  SELECT \'ic-traditional-life\', \'Life Insurance Products\',           25.00, 2 UNION ALL
  SELECT \'ic-traditional-life\', \'Insurance Code and Regulation\',     25.00, 3 UNION ALL
  SELECT \'ic-traditional-life\', \'Ethics and Professional Conduct\',   25.00, 4 UNION ALL
  SELECT \'cert-generic\', \'Domain Knowledge\',                    33.34, 1 UNION ALL
  SELECT \'cert-generic\', \'Applied Practice\',                    33.33, 2 UNION ALL
  SELECT \'cert-generic\', \'Standards and Ethics\',                33.33, 3 UNION ALL
  SELECT \'upcat\', \'Language Proficiency\',                       25.00, 1 UNION ALL
  SELECT \'upcat\', \'Reading Comprehension\',                      25.00, 2 UNION ALL
  SELECT \'upcat\', \'Mathematics\',                                25.00, 3 UNION ALL
  SELECT \'upcat\', \'Science\',                                    25.00, 4 UNION ALL
  SELECT \'prc-board-review\', \'Core Subjects\',                   33.34, 1 UNION ALL
  SELECT \'prc-board-review\', \'Major Subjects\',                  33.33, 2 UNION ALL
  SELECT \'prc-board-review\', \'Professional Practice and Ethics\', 33.33, 3 UNION ALL
  SELECT \'prc-let\', \'General Education\',                        33.34, 1 UNION ALL
  SELECT \'prc-let\', \'Professional Education\',                   33.33, 2 UNION ALL
  SELECT \'prc-let\', \'Area of Specialization\',                   33.33, 3
) v ON v.slug = t.slug',
        ],
    ],
    [
        'name'  => 'user_exam_track table (the exams a learner is preparing for)',
        'since' => '2026-12-07',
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
        'since' => '2026-12-07',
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

    /* ------------------------------------------------------------------
       2026-12-07 Starter materials. Ready-made reviewers so a learner can
       practise on the day they sign up. Generated from the DDL and seed in
       01_schema.sql rather than retyped.
       ------------------------------------------------------------------ */
    [
        'name'  => 'starter_material table (ready-made reviewers, seeded)',
        'since' => '2026-12-07',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'starter_material'),
        'sql'   => [
            'CREATE TABLE starter_material (
  starter_material_id INT(11)      NOT NULL AUTO_INCREMENT,
  slug                VARCHAR(80)  NOT NULL,
  exam_track_id       INT(11)      NOT NULL,
  title               VARCHAR(255) NOT NULL,
  summary             VARCHAR(500) NOT NULL DEFAULT \'\',
  source_note         VARCHAR(500) NOT NULL DEFAULT \'\',
  licence_note        VARCHAR(255) NOT NULL DEFAULT \'\',
  to_verify           TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order          INT(11)      NOT NULL DEFAULT 0,
  PRIMARY KEY (starter_material_id),
  UNIQUE KEY uq_starter_slug (slug),
  KEY idx_starter_track (exam_track_id),
  CONSTRAINT fk_starter_track FOREIGN KEY (exam_track_id)
    REFERENCES exam_track (exam_track_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT \'csc-general-information\', t.exam_track_id, \'Civil Service: General Information Primer\', \'The 1987 Constitution and the Code of Conduct for Public Officials, which is what the General Information part of the Career Service Examination draws on.\', \'Written from the 1987 Constitution of the Republic of the Philippines and Republic Act 6713, the Code of Conduct and Ethical Standards for Public Officials and Employees.\', \'Works of the Government of the Philippines. Confirm agency approval before any commercial use.\', 1, 1
  FROM exam_track t WHERE t.slug = \'csc-professional\'',
            'INSERT IGNORE INTO starter_material
  (slug, exam_track_id, title, summary, source_note, licence_note, to_verify, sort_order)
SELECT \'upcat-mathematics\', t.exam_track_id, \'UPCAT Mathematics Primer\', \'Arithmetic, algebra and plane geometry, written as a refresher for the Mathematics part of a college entrance test.\', \'Written for EduFlex by the project team. No text is reproduced from any published reviewer.\', \'Original work of the project team.\', 1, 2
  FROM exam_track t WHERE t.slug = \'upcat\'',
        ],
    ],
    [
        'name'  => 'starter_chunk table (their text, seeded)',
        'since' => '2026-12-07',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'starter_chunk'),
        'sql'   => [
            'CREATE TABLE starter_chunk (
  starter_chunk_id    INT(11) NOT NULL AUTO_INCREMENT,
  starter_material_id INT(11) NOT NULL,
  chunk_index         INT(11) NOT NULL,
  content             TEXT    NOT NULL,
  word_count          INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (starter_chunk_id),
  UNIQUE KEY uq_starter_chunk (starter_material_id, chunk_index),
  CONSTRAINT fk_starter_chunk_material FOREIGN KEY (starter_material_id)
    REFERENCES starter_material (starter_material_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, \'The 1987 Constitution and why it comes first. The Constitution of the Republic of the Philippines, ratified in 1987, is the supreme law of the land. Every statute, executive order, local ordinance and administrative rule takes its authority from it, and anything that contradicts it is void. That single idea, constitutional supremacy, is the reason questions about government so often begin here. The document opens with a Preamble, which states the aims of the Filipino people but creates no enforceable rights by itself. Article I defines the national territory. Article II sets out the Declaration of Principles and State Policies: that the Philippines is a democratic and republican State, that sovereignty resides in the people and all government authority emanates from them, that civilian authority is at all times supreme over the military, and that the State shall maintain honesty and integrity in the public service. A principle differs from a policy in how a court treats it. Principles in Article II are generally treated as self-executing statements of the character of the State; many of the policies are not, and need implementing legislation before anyone can sue on them. The distinction matters whenever a question asks whether a provision can be enforced directly or only through a law passed by Congress.\', 210
  FROM starter_material s WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, \'The Bill of Rights. Article III is the part of the Constitution that limits what government may do to a person. It protects life, liberty and property, and no person may be deprived of any of them without due process of law, nor denied the equal protection of the laws. Due process has two faces. Procedural due process asks whether a fair method was followed: notice, an opportunity to be heard, and an impartial decision maker. Substantive due process asks whether the rule itself is reasonable and serves a lawful purpose. A penalty imposed without a hearing fails the first; a rule that is arbitrary on its face fails the second. Other guarantees follow. Searches and seizures require a warrant issued on probable cause, personally determined by a judge, describing the place and the persons or things with particularity. The privacy of communication is protected. Speech, expression, the press, assembly and petition are protected. No law may be made respecting an establishment of religion or prohibiting its free exercise. A person accused of a crime is presumed innocent, must be informed of the accusation, and may not be compelled to testify against themselves. Excessive fines and cruel, degrading or inhuman punishment are forbidden, and no person may be imprisoned for debt or for non-payment of a poll tax.\', 218
  FROM starter_material s WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, \'The three branches of government. Power is separated so that no single office holds all of it, and each branch checks the others. Legislative power is vested in Congress, which has two chambers. The Senate has twenty-four senators elected at large for six-year terms, with a limit of two consecutive terms. The House of Representatives has members elected from legislative districts together with party-list representatives, serving three-year terms, limited to three consecutive terms. A bill becomes law when both chambers pass it and the President signs it, or when Congress overrides a veto by two-thirds of each chamber voting separately. Executive power is vested in the President, elected for a single six-year term and not eligible for re-election. The Vice-President is elected separately and may serve two consecutive terms. The President appoints department heads, commands the armed forces, and may grant reprieves and pardons after conviction, except in impeachment. Judicial power is vested in the Supreme Court and in lower courts established by law. The Supreme Court is composed of a Chief Justice and fourteen Associate Justices. Judicial power includes the duty to settle actual controversies and to determine whether any branch of government has acted with grave abuse of discretion amounting to lack or excess of jurisdiction.\', 208
  FROM starter_material s WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, \'Republic Act 6713 and the eight norms of conduct. The Code of Conduct and Ethical Standards for Public Officials and Employees, enacted in 1989, states the standard expected of everyone in government service. It declares that public office is a public trust, and sets out eight norms that every official and employee is expected to observe. Commitment to public interest means acting with the highest degree of excellence and loyalty to the public, and always putting the public interest above personal interest. Professionalism means performing duties with skill and dedication, and discouraging wrong perceptions of one role as a means of personal gain. Justness and sincerity means remaining true to the people, acting with justice, and refraining from doing acts contrary to law, good morals and public policy. Political neutrality means providing service to everyone without unfair discrimination and regardless of party affiliation. Responsiveness to the public means extending prompt, courteous and adequate service and providing information on policies in understandable terms. Nationalism and patriotism means being loyal to the Republic and to the Filipino people. Commitment to democracy means upholding the Constitution and putting loyalty to country above loyalty to persons or party. Simple living means leading modest lives appropriate to one position and income.\', 204
  FROM starter_material s WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, \'Duties, prohibitions and accountability under RA 6713. Beyond the norms, the law imposes concrete duties that appear often in examinations because they are specific and checkable. Officials and employees must act promptly on letters and requests, replying within fifteen working days from receipt. They must process documents and papers expeditiously, and must attend to anyone who wants to transact business during office hours, including at lunch. They must submit annually a sworn Statement of Assets, Liabilities and Net Worth, together with a disclosure of business interests and financial connections, and identify relatives in government within the fourth civil degree. The prohibitions are equally concrete. An official may not have a financial or material interest in any transaction requiring the approval of their office. They may not engage in outside employment or private practice that conflicts with their functions. They may not disclose or misuse confidential information to further a private interest. They may not solicit or accept, directly or indirectly, any gift, gratuity, favour, loan or anything of monetary value in the course of official duties, or in connection with any transaction affected by their office. Where a conflict of interest arises, the official is required to resign the private position or divest the holding within sixty days of assuming office.\', 210
  FROM starter_material s WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, \'The civil service and public accountability. Article IX of the Constitution creates three independent constitutional commissions: the Civil Service Commission, the Commission on Elections and the Commission on Audit. The Civil Service Commission is the central personnel agency of the government. Appointments in the civil service are made only according to merit and fitness, to be determined as far as practicable by competitive examination, except for positions that are policy-determining, primarily confidential or highly technical. The civil service embraces all branches, subdivisions, instrumentalities and agencies of the government, including government-owned or controlled corporations with original charters. No officer or employee in the civil service may be removed or suspended except for cause provided by law. Officers and employees may not engage directly or indirectly in any electioneering or partisan political activity, and the right to self-organisation is recognised. Article XI states that public office is a public trust, and that public officers must at all times be accountable to the people, serve them with utmost responsibility, integrity, loyalty and efficiency, act with patriotism and justice, and lead modest lives. The President, Vice-President, members of the Supreme Court, members of the constitutional commissions and the Ombudsman may be removed from office on impeachment for, and conviction of, culpable violation of the Constitution, treason, bribery, graft and corruption, other high crimes or betrayal of public trust.\', 224
  FROM starter_material s WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 0, \'Operations on real numbers. The real numbers include the counting numbers, zero, the negative whole numbers, fractions, and numbers such as the square root of two that cannot be written as a fraction. Arithmetic on them follows a fixed order: brackets first, then exponents and roots, then multiplication and division from left to right, then addition and subtraction from left to right. Changing that order changes the answer, which is why most careless mistakes in an entrance test are order-of-operations mistakes rather than mistakes of understanding. Signs follow simple rules. A negative times a negative is positive; a negative times a positive is negative. Subtracting a negative is the same as adding. When adding two numbers of opposite sign, subtract the smaller absolute value from the larger and keep the sign of the larger. Fractions add only when their denominators match, so find a common denominator first. To multiply fractions, multiply the numerators and the denominators. To divide by a fraction, multiply by its reciprocal. Exponents obey their own rules: multiplying powers of the same base adds the exponents, dividing subtracts them, and raising a power to a power multiplies them. Any non-zero number raised to the power zero is one, and a negative exponent means the reciprocal of the positive power.\', 212
  FROM starter_material s WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 1, \'Ratio, proportion and percentage. A ratio compares two quantities of the same kind, written three to four or as the fraction three over four. A proportion states that two ratios are equal. The cross products of a true proportion are equal, which is what lets an unknown term be found: if a over b equals c over d, then a times d equals b times c. A percentage is a ratio whose second term is one hundred. To convert a decimal to a percentage, multiply by one hundred; to go the other way, divide. Three questions cover almost every percentage problem: what is a given percentage of a number, what percentage one number is of another, and what the whole is when a part and its percentage are known. Each is the same equation, part equals rate times whole, rearranged. Percentage increase and decrease are measured against the original amount, not the new one. A price that rises from eighty to one hundred has risen by twenty over eighty, which is twenty-five per cent, while the same price falling from one hundred to eighty has fallen by twenty per cent. The two are not the same, and a test will exploit the assumption that they are. Successive changes multiply rather than add: a ten per cent rise followed by a ten per cent fall leaves ninety-nine per cent of the original, not one hundred.\', 234
  FROM starter_material s WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 2, \'Linear equations and inequalities. An equation states that two expressions are equal, and solving one means finding the values that make the statement true. The method is to keep the equation balanced: whatever is done to one side must be done to the other. Collect the unknown on one side, collect the constants on the other, then divide by the coefficient. A linear equation in one unknown has at most one solution. If simplifying leaves a statement that is always true, such as five equals five, every number is a solution. If it leaves a statement that is never true, such as five equals six, there is no solution at all. Both cases appear in entrance tests precisely because they look like mistakes. An inequality is solved the same way with one extra rule: multiplying or dividing both sides by a negative number reverses the direction of the inequality. The solution is a range rather than a point, and is often written in interval form or drawn on a number line, with a hollow circle for a strict inequality and a filled circle when the endpoint is included. The graph of a linear equation in two unknowns is a straight line. Its slope is the change in y divided by the change in x between any two points on it. A positive slope rises from left to right, a negative slope falls, a horizontal line has slope zero, and a vertical line has no defined slope.\', 246
  FROM starter_material s WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 3, \'Systems of equations and word problems. Two linear equations in two unknowns can be solved by substitution, by elimination, or by graphing. Substitution expresses one unknown in terms of the other and puts it into the second equation. Elimination adds or subtracts multiples of the equations so that one unknown cancels. Graphing finds the point where the two lines cross. Three outcomes are possible. The lines cross at one point and there is one solution. The lines are parallel, never meet, and there is no solution. The two equations describe the same line, and every point on it is a solution. Recognising the second and third cases from the coefficients alone saves time. Word problems become algebra once the unknown is named. Write down what the letter stands for, including its unit, then translate each sentence into an equation. Age problems usually need an expression for the same person at a different time. Work problems add rates rather than times: if one worker finishes in six hours and another in three, their combined rate is one sixth plus one third of the job per hour. Mixture problems track the amount of the pure substance, not the volume of the mixture. Distance problems rest on distance equals rate times time, and the usual trap is a question that gives two of the three in different units.\', 225
  FROM starter_material s WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 4, \'Plane geometry: angles, triangles and circles. Two angles are complementary when they sum to ninety degrees and supplementary when they sum to one hundred and eighty. When two lines cross, the opposite angles are equal. When a line crosses two parallel lines, corresponding angles are equal, alternate interior angles are equal, and co-interior angles are supplementary. The angles of any triangle sum to one hundred and eighty degrees, and an exterior angle equals the sum of the two interior angles not next to it. A triangle is equilateral when all three sides are equal, isosceles when two are, and scalene when none are. The longest side lies opposite the largest angle. Any two sides together must be longer than the third, which is the triangle inequality. In a right triangle the square on the hypotenuse equals the sum of the squares on the other two sides. Certain whole-number triples recur often enough to memorise, including three-four-five and five-twelve-thirteen, along with their multiples. A circle is the set of points at a fixed distance, the radius, from a centre. A diameter is twice the radius. A chord joins two points on the circle, a tangent touches at exactly one point and is perpendicular to the radius at that point. An angle at the centre is twice the angle at the circumference standing on the same arc, and any angle in a semicircle is a right angle.\', 235
  FROM starter_material s WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_chunk (starter_material_id, chunk_index, content, word_count)
SELECT s.starter_material_id, 5, \'Perimeter, area and volume. Perimeter is the distance around a flat shape, area is the surface it covers, and volume is the space a solid occupies. Perimeter is measured in units, area in square units and volume in cubic units, and an answer in the wrong kind of unit is wrong however good the arithmetic. The area of a rectangle is length times width, and of a square the side squared. The area of a triangle is one half the base times the perpendicular height, where the height is measured at a right angle to the chosen base and may fall outside the triangle. The area of a parallelogram is base times perpendicular height; of a trapezium, one half the sum of the parallel sides times the distance between them. For a circle, the circumference is two times pi times the radius and the area is pi times the radius squared. For solids, the volume of a rectangular box is length times width times height, of a cylinder the area of the circular base times the height, and of a cone or pyramid one third of the base area times the height. The volume of a sphere is four thirds pi times the radius cubed. Scaling is a common trap. Doubling every length of a shape multiplies its area by four and its volume by eight, because area grows with the square of the scale factor and volume with the cube.\', 241
  FROM starter_material s WHERE s.slug = \'upcat-mathematics\'',
        ],
    ],
    [
        'name'  => 'starter_topic table (their topics and subject areas, seeded)',
        'since' => '2026-12-07',
        'check' => static fn(PDO $pdo): bool => migrate_table_exists($pdo, 'starter_topic'),
        'sql'   => [
            'CREATE TABLE starter_topic (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'Constitutional Supremacy and State Policies\', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'General Information\'
 WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'The Bill of Rights and Due Process\', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'General Information\'
 WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'The Three Branches of Government\', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'General Information\'
 WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'RA 6713: The Eight Norms of Conduct\', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'General Information\'
 WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'RA 6713: Duties, Prohibitions and Divestment\', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'General Information\'
 WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'The Civil Service and Public Accountability\', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'General Information\'
 WHERE s.slug = \'csc-general-information\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'Operations on Real Numbers\', a.subject_area_id, 1
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'Mathematics\'
 WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'Ratio, Proportion and Percentage\', a.subject_area_id, 2
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'Mathematics\'
 WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'Linear Equations and Inequalities\', a.subject_area_id, 3
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'Mathematics\'
 WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'Systems of Equations and Word Problems\', a.subject_area_id, 4
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'Mathematics\'
 WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'Plane Geometry: Angles, Triangles and Circles\', a.subject_area_id, 5
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'Mathematics\'
 WHERE s.slug = \'upcat-mathematics\'',
            'INSERT IGNORE INTO starter_topic
  (starter_material_id, topic_name, subject_area_id, sort_order)
SELECT s.starter_material_id, \'Perimeter, Area and Volume\', a.subject_area_id, 6
  FROM starter_material s
  JOIN exam_track t ON t.exam_track_id = s.exam_track_id
  JOIN exam_subject_area a ON a.exam_track_id = t.exam_track_id AND a.name = \'Mathematics\'
 WHERE s.slug = \'upcat-mathematics\'',
        ],
    ],
    [
        'name'  => 'learning_resource.starter_material_id (which starter it came from)',
        'since' => '2026-12-07',
        'check' => static fn(PDO $pdo): bool =>
            migrate_column_exists($pdo, 'learning_resource', 'starter_material_id'),
        'sql'   => 'ALTER TABLE learning_resource ADD COLUMN starter_material_id INT(11) NULL DEFAULT NULL',
    ],
    [
        'name'  => 'learning_resource.starter_material_id foreign key',
        'since' => '2026-12-07',
        /* NO "table does not exist yet" guard here. Every check is
           evaluated BEFORE anything is applied, so a guard reading
           !migrate_table_exists('starter_material') is true on the first
           pass, the entry reports "already present", and the foreign key
           is skipped for that whole run. It only appeared on a second
           run, which is exactly the kind of half-applied schema this
           script exists to prevent.

           information_schema answers 0 for a table that is not there, so
           no guard is needed: the check is simply false until the entries
           above have created the table and the column. */
        'check' => static fn(PDO $pdo): bool =>
            migrate_constraint_exists($pdo, 'learning_resource', 'fk_resource_starter'),
        'sql'   => 'ALTER TABLE learning_resource ADD CONSTRAINT fk_resource_starter FOREIGN KEY (starter_material_id) REFERENCES starter_material (starter_material_id) ON DELETE SET NULL',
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
        // An entry may carry several statements, run in order (create, seed).
        foreach ((array) $migration['sql'] as $statement) {
            $pdo->exec($statement);
        }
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
