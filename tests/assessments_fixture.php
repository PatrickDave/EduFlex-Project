<?php
/**
 * EduFlex — fixture helper for tests/assessments_browser_test.py.
 *
 *     php tests/assessments_fixture.php seed    <email>
 *     php tests/assessments_fixture.php keys    <email> <attempt_id>
 *     php tests/assessments_fixture.php calls   <email>
 *     php tests/assessments_fixture.php cleanup <email>
 *
 * The browser suite registers its own account and uploads its own file through
 * the real forms. What it cannot do without spending provider quota is write
 * questions, so `seed` stocks the question bank directly: four topics on the
 * uploaded material, each with 12 multiple-choice and 12 identification items.
 * That is enough for an identification paper AND a 50-question examination
 * with nothing left to generate, so the run makes ZERO provider calls, which
 * `calls` then proves from ai_interaction.
 *
 * `keys` prints an attempt's answer key as JSON, so the suite can answer
 * correctly through the real form. It exists only for testing: the page itself
 * never receives the key before Submit.
 *
 * Every command refuses an address not beginning `assessaudit_`, for the
 * reason modules_fixture.php records: auth_delete_account() removes uploaded
 * files, and a fixture pointed at a real learner would take their work with it.
 * CLAUDE.md rule 16.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This script runs from the command line only.\n");
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/assessments.php';

const ASSESS_FIXTURE_PREFIX = 'assessaudit_';

$command = $argv[1] ?? '';
$email   = $argv[2] ?? '';

if ($command === '' || $email === '') {
    exit("usage: php tests/assessments_fixture.php seed|keys|calls|cleanup <email> [attempt_id]\n");
}
if (!str_starts_with($email, ASSESS_FIXTURE_PREFIX)) {
    fwrite(STDERR, "REFUSED: '$email' is not a fixture account. Only '"
        . ASSESS_FIXTURE_PREFIX . "' addresses are touched.\n");
    exit(2);
}

$stmt = db()->prepare('SELECT user_id FROM user WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$userId = (int) $stmt->fetchColumn();
if ($userId === 0) {
    fwrite(STDERR, "No such fixture account: $email\n");
    exit(3);
}

if ($command === 'seed') {
    // The material the suite uploaded through the real form.
    $stmt = db()->prepare("SELECT resource_id FROM learning_resource
                            WHERE user_id = ? AND processing_status = 'processed'
                         ORDER BY resource_id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $resourceId = (int) $stmt->fetchColumn();
    if ($resourceId === 0) {
        fwrite(STDERR, "The uploaded material is not processed; nothing to seed against.\n");
        exit(4);
    }

    $topics = ['Set Theory Basics', 'Subset Notation', 'Venn Diagrams', 'Set Cardinality'];
    db()->beginTransaction();
    foreach ($topics as $t => $name) {
        db()->prepare('INSERT INTO topic_progress (user_id, resource_id, topic_name) VALUES (?, ?, ?)')
            ->execute([$userId, $resourceId, $name]);
        $topicId = (int) db()->lastInsertId();

        db()->prepare("INSERT INTO learning_activity
                (resource_id, topic_progress_id, activity_type, title, bloom_level, difficulty_level)
                VALUES (?, NULL, 'question_bank', ?, 'Remember', 'foundational')")
            ->execute([$resourceId, $name . ': question bank']);
        $activityId = (int) db()->lastInsertId();

        $insert = db()->prepare('INSERT INTO activity_item
            (activity_id, question_text, item_type, options_json, correct_answer, explanation,
             topic_progress_id, bloom_level, accepted_answers)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        for ($i = 1; $i <= 12; $i++) {
            $insert->execute([
                $activityId,
                "[$name] Which statement $i is correct?",
                'multiple_choice',
                json_encode(["Right answer $t-$i", "Wrong first $t-$i", "Wrong second $t-$i", "Wrong third $t-$i"]),
                "Right answer $t-$i",
                "Statement $i is what the material says about $name.",
                $topicId, 'Remember', null,
            ]);
            $insert->execute([
                $activityId,
                "[$name] Name the term for idea number $i.",
                'identification', null,
                "Keyterm$t$i",
                "The material calls idea $i Keyterm$t$i.",
                $topicId, 'Remember', json_encode(["KT$t$i"]),
            ]);
        }
    }
    db()->commit();
    echo "seeded user $userId resource $resourceId: 4 topics, 48 multiple choice, 48 identification\n";
    exit(0);
}

if ($command === 'keys') {
    $attemptId = (int) ($argv[3] ?? 0);
    $stmt = db()->prepare(
        'SELECT ai.item_id, ai.item_type, ai.correct_answer, ai.accepted_answers, ai.options_json
           FROM activity_item ai
           JOIN activity_attempt aa ON aa.activity_id = ai.activity_id
          WHERE aa.attempt_id = ? AND aa.user_id = ?'
    );
    $stmt->execute([$attemptId, $userId]);
    $out = [];
    foreach ($stmt->fetchAll() as $r) {
        $out[(int) $r['item_id']] = [
            'type'     => $r['item_type'],
            'answer'   => $r['correct_answer'],
            'accepted' => json_decode((string) $r['accepted_answers'], true) ?: [],
            'stored'   => json_decode((string) $r['options_json'], true) ?: [],
        ];
    }
    echo json_encode($out);
    exit(0);
}

if ($command === 'practiceset') {
    // One ordinary practice set of four questions on the seeded material, for
    // the score-history checks. Prints its activity id.
    $stmt = db()->prepare("SELECT tp.topic_progress_id, tp.resource_id FROM topic_progress tp
                            WHERE tp.user_id = ? ORDER BY tp.topic_progress_id LIMIT 1");
    $stmt->execute([$userId]);
    $topic = $stmt->fetch();
    db()->prepare("INSERT INTO learning_activity
            (resource_id, topic_progress_id, activity_type, title, bloom_level, difficulty_level)
            VALUES (?, ?, 'practice_set', 'Score history audit set', 'Remember', 'foundational')")
        ->execute([(int) $topic['resource_id'], (int) $topic['topic_progress_id']]);
    $activityId = (int) db()->lastInsertId();
    $insert = db()->prepare("INSERT INTO activity_item (activity_id, question_text, item_type, options_json, correct_answer, explanation)
                             VALUES (?, ?, 'multiple_choice', ?, ?, 'Because the material says so.')");
    for ($i = 1; $i <= 4; $i++) {
        $insert->execute([$activityId, "History audit question $i?",
                          json_encode(["Correct choice $i", "Other choice A$i", "Other choice B$i", "Other choice C$i"]),
                          "Correct choice $i"]);
    }
    echo $activityId;
    exit(0);
}

if ($command === 'setattempts') {
    $stmt = db()->prepare('SELECT COUNT(*) FROM activity_attempt WHERE user_id = ? AND activity_id = ?');
    $stmt->execute([$userId, (int) ($argv[3] ?? 0)]);
    echo (int) $stmt->fetchColumn();
    exit(0);
}

if ($command === 'calls') {
    $stmt = db()->prepare('SELECT COUNT(*) FROM ai_interaction WHERE user_id = ?');
    $stmt->execute([$userId]);
    echo (int) $stmt->fetchColumn();
    exit(0);
}

if ($command === 'cleanup') {
    // The learner's own withdrawal mechanism, which also removes the upload.
    $result = auth_delete_account($userId, $email);
    echo $result['ok'] ? "deleted $email\n" : 'cleanup failed: ' . ($result['error'] ?? '?') . "\n";
    exit($result['ok'] ? 0 : 5);
}

fwrite(STDERR, "Unknown command: $command\n");
exit(1);
