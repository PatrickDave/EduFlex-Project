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
