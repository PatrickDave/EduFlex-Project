<?php
/**
 * EduFlex — seed and clean up for tests/tracks_browser_test.py.
 *
 *     php tests/tracks_fixture.php seed    trackaudit_...@example.com
 *     php tests/tracks_fixture.php cleanup trackaudit_...@example.com
 *
 * Writes the one thing a browser cannot without spending quota: detected
 * topics with mastery scores on them. Everything else in that suite goes
 * through the real interface.
 *
 * EVERY command refuses an address that is not one of this suite's own, for
 * the reason tests/modules_fixture.php records: auth_delete_account() removes
 * uploaded files from disk, so a typo here would take a real learner's
 * material with it.
 *
 * The mastery figures are chosen so the readiness arithmetic on screen is a
 * round number the browser suite can assert exactly:
 *
 *   Mathematics           80.00 over 10 answers
 *   Reading Comprehension 60.00 over 10 answers
 *   Language Proficiency  40.00 over 10 answers
 *   Science               no topics at all, so "No data"
 *
 *   readiness = (25*80 + 25*60 + 25*40) / (25+25+25) = 4500 / 75 = 60.00
 *   coverage  = 75% of the paper, because Science is left out rather than
 *               counted as zero
 *
 * Plus one topic that matches no UPCAT subject area, so the suite can check
 * that the matcher leaves it alone instead of guessing.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This script runs from the command line only.\n");
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracks.php';

/** Every account this suite creates starts with this. Nothing else is touchable. */
const TRACKS_FIXTURE_PREFIX = 'trackaudit_';

/** topic name => [mastery, scored answers]. See the docblock for the sums. */
const TRACKS_FIXTURE_TOPICS = [
    'Mathematics of Sets'             => [80.0, 10],
    'Reading Comprehension Strategies' => [60.0, 10],
    'Language Proficiency Drills'      => [40.0, 10],
    // Matches no UPCAT subject area. The suite checks it is left unassigned.
    'Photosynthesis in Plants'         => [90.0, 10],
];

$command = $argv[1] ?? '';
$email   = $argv[2] ?? '';

if ($command === '' || $email === '') {
    exit("usage: php tests/tracks_fixture.php seed|cleanup <email>\n");
}

if (!str_starts_with($email, TRACKS_FIXTURE_PREFIX)) {
    fwrite(STDERR, sprintf(
        "REFUSED: '%s' is not a fixture account.\n"
        . "This script only touches addresses beginning '%s'.\n",
        $email, TRACKS_FIXTURE_PREFIX
    ));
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
    /* The resource row. No file is written: this suite never uploads one, and
       a storage_path under the fixture prefix keeps auth_delete_account()
       away from anything real even if one existed. */
    $stmt = db()->prepare(
        'INSERT INTO learning_resource
             (user_id, title, file_type, file_size, storage_path, processing_status)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId,
        'Track Audit Reviewer',
        'txt',
        1024,
        'storage/uploads/' . TRACKS_FIXTURE_PREFIX . $userId . '.txt',
        'processed',
    ]);
    $resourceId = (int) db()->lastInsertId();

    $insert = db()->prepare(
        'INSERT INTO topic_progress
             (user_id, resource_id, topic_name, mastery_score, weakness_priority, scored_items)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach (TRACKS_FIXTURE_TOPICS as $name => [$mastery, $scored]) {
        $insert->execute([$userId, $resourceId, $name, $mastery, 'none', $scored]);
    }

    printf("seeded %d topics on resource %d for %s\n",
        count(TRACKS_FIXTURE_TOPICS), $resourceId, $email);
    exit(0);
}

if ($command === 'cleanup') {
    /* auth_delete_account() is the learner's own withdrawal mechanism, so the
       suite proves that path works as well as tidying up after itself. */
    $result = auth_delete_account($userId, $email);
    if (!$result['ok']) {
        fwrite(STDERR, "cleanup failed: " . (string) $result['error'] . "\n");
        exit(4);
    }
    echo "removed $email\n";
    exit(0);
}

fwrite(STDERR, "unknown command: $command\n");
exit(1);
