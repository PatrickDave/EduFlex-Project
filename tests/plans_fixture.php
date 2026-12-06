<?php
/**
 * EduFlex — fixture helper for tests/plans_browser_test.py.
 *
 *     php tests/plans_fixture.php snapshot            print the plan table as JSON
 *     php tests/plans_fixture.php restore  <json>     put it back exactly
 *     php tests/plans_fixture.php seed     <email>    give a learner topics and answers
 *     php tests/plans_fixture.php cleanup  <prefix>   delete this run's accounts and institutions
 *
 * The suite edits a LIVE plan setting through the real admin form, because
 * that is the thing being tested, so it snapshots the plan table first and
 * restores it at the end, whether the run passed or not.
 *
 * Every account and institution command refuses anything not beginning
 * `plansaudit_` / `Plans Audit School`, for the reason modules_fixture.php
 * records (CLAUDE.md rule 16): a fixture pointed at a real learner would take
 * their work with it.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This script runs from the command line only.\n");
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/subscription.php';

const PLANS_FIXTURE_PREFIX = 'plansaudit_';
const PLANS_FIXTURE_SCHOOL = 'Plans Audit School';

$command = $argv[1] ?? '';

/* The snapshot holds every plan row AND the demonstration-mode switch, because
   the suite changes both through the real admin forms. */
if ($command === 'snapshot') {
    echo json_encode([
        'plans' => db()->query('SELECT * FROM plan')->fetchAll(),
        'demo'  => subscription_demo_mode(),
    ]);
    exit(0);
}

if ($command === 'restore') {
    $snap = json_decode((string) ($argv[2] ?? ''), true);
    $rows = $snap['plans'] ?? null;
    if (!is_array($rows) || count($rows) < 3) {
        fwrite(STDERR, "restore needs the snapshot JSON of every plan\n");
        exit(2);
    }
    $stmt = db()->prepare('UPDATE plan SET label = ?, summary = ?, price_note = ?, price_monthly = ?,
                             daily_generations = ?, weekly_mock_exams = ?, advanced_analytics = ?,
                             study_plan = ?, group_access = ?, is_offered = ?, sort_order = ?, updated_at = ?
                           WHERE plan_key = ?');
    foreach ($rows as $r) {
        $stmt->execute([$r['label'], $r['summary'], $r['price_note'], $r['price_monthly'] ?? 0,
                        $r['daily_generations'], $r['weekly_mock_exams'], $r['advanced_analytics'],
                        $r['study_plan'], $r['group_access'], $r['is_offered'], $r['sort_order'],
                        $r['updated_at'], $r['plan_key']]);
    }
    subscription_set_demo_mode((bool) ($snap['demo'] ?? false));
    echo 'restored ' . count($rows) . " plans and demonstration mode\n";
    exit(0);
}

$arg = (string) ($argv[2] ?? '');
if (!str_starts_with($arg, PLANS_FIXTURE_PREFIX)) {
    fwrite(STDERR, "REFUSED: '$arg' is not a fixture account or prefix.\n");
    exit(2);
}

if ($command === 'seed') {
    $stmt = db()->prepare('SELECT user_id FROM user WHERE email = ? LIMIT 1');
    $stmt->execute([$arg]);
    $uid = (int) $stmt->fetchColumn();
    if ($uid === 0) {
        fwrite(STDERR, "No such account\n");
        exit(3);
    }
    // A resource with no file on disk, two topics with mastery, and a finished
    // practice attempt, so the dashboard leaves its empty state and the study
    // plan and analytics have something to show. No provider involved.
    /* storage_path names a file that does not exist, never an empty string or
       a real upload: auth_delete_account() unlinks whatever this points at. */
    db()->prepare("INSERT INTO learning_resource (user_id, title, original_name, file_type, storage_path, processing_status)
                   VALUES (?, 'Plans audit material', 'none.txt', 'txt', 'storage/uploads/plansaudit-does-not-exist.txt', 'processed')")
        ->execute([$uid]);
    $rid = (int) db()->lastInsertId();
    db()->prepare("INSERT INTO topic_progress (user_id, resource_id, topic_name, mastery_score, scored_items)
                   VALUES (?, ?, 'Weak Audit Topic', 40, 8), (?, ?, 'Close Audit Topic', 78, 9)")
        ->execute([$uid, $rid, $uid, $rid]);
    $tid = (int) db()->lastInsertId();
    db()->prepare("INSERT INTO learning_activity (resource_id, topic_progress_id, activity_type, title, bloom_level, difficulty_level)
                   VALUES (?, ?, 'practice_set', 'Audit set', 'Remember', 'foundational')")->execute([$rid, $tid]);
    $aid = (int) db()->lastInsertId();
    db()->prepare("INSERT INTO activity_item (activity_id, question_text, item_type, options_json, correct_answer)
                   VALUES (?, 'Audit question?', 'multiple_choice', '[\"a\",\"b\",\"c\",\"d\"]', 'a')")->execute([$aid]);
    $item = (int) db()->lastInsertId();
    db()->prepare("INSERT INTO activity_attempt (user_id, activity_id, score, total_items, completed_at)
                   VALUES (?, ?, 100, 1, CURRENT_TIMESTAMP)")->execute([$uid, $aid]);   // the DB clock, like started_at
    $att = (int) db()->lastInsertId();
    db()->prepare("INSERT INTO attempt_response (attempt_id, item_id, user_answer, is_correct) VALUES (?, ?, 'a', 1)")
        ->execute([$att, $item]);
    echo "seeded user $uid\n";
    exit(0);
}

if ($command === 'cleanup') {
    $stmt = db()->prepare('SELECT user_id, email FROM user WHERE email LIKE ?');
    $stmt->execute([$arg . '%']);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        // Take team access away first; auth_delete_account() is the learner's
        // own mechanism and works on any account.
        db()->prepare('UPDATE user SET is_admin = 0 WHERE user_id = ?')->execute([(int) $row['user_id']]);
        $r = auth_delete_account((int) $row['user_id'], (string) $row['email']);
        $out[] = ($r['ok'] ? 'deleted ' : 'FAILED ') . $row['email'];
    }
    $n = db()->prepare('DELETE FROM institution WHERE name LIKE ?');
    $n->execute([PLANS_FIXTURE_SCHOOL . '%']);
    $out[] = 'deleted ' . $n->rowCount() . ' audit institution(s)';
    echo implode("\n  ", $out), "\n";
    exit(0);
}

fwrite(STDERR, "Unknown command\n");
exit(1);
