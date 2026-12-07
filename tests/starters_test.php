<?php
/**
 * EduFlex — starter material test suite.
 *
 *     php tests/starters_test.php
 *
 * No database server, no API key, no network.
 *
 * Four things matter here:
 *
 *   Adopting one costs NOTHING. No provider call, and the suite greps the
 *   module to prove it rather than trusting the comment at the top.
 *
 *   The copy is complete or it does not happen. A material with chunks but no
 *   topics would look exactly like a broken upload, so the whole thing is one
 *   transaction and the suite forces a failure to check the rollback.
 *
 *   One copy each. Two would double every topic towards mastery and the
 *   learner would have no idea why their readiness moved.
 *
 *   The copy belongs to the learner. Deleting it must not disturb the starter
 *   that everybody else adopts from.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/starters.php';
require_once __DIR__ . '/../includes/tracks.php';

$passed = 0;
$failed = 0;

function check(string $label, bool $condition): void
{
    global $passed, $failed;
    if ($condition) { $passed++; echo "  PASS  $label\n"; }
    else            { $failed++; echo "  FAIL  $label\n"; }
}
function section(string $name): void { echo "\n$name\n"; }

echo "EduFlex starter material suite\n==============================\n";

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec("
CREATE TABLE user (user_id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL);
CREATE TABLE exam_track (
  exam_track_id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT NULL UNIQUE,
  name TEXT NOT NULL, category TEXT NOT NULL, governing_body TEXT NOT NULL DEFAULT '',
  description TEXT NULL, item_format TEXT NOT NULL DEFAULT 'multiple_choice_4',
  time_limit_minutes INTEGER NULL, passing_score REAL NULL,
  to_verify INTEGER NOT NULL DEFAULT 1, created_by_user_id INTEGER NULL,
  created_at TEXT NOT NULL);
CREATE TABLE exam_subject_area (
  subject_area_id INTEGER PRIMARY KEY AUTOINCREMENT,
  exam_track_id INTEGER NOT NULL REFERENCES exam_track(exam_track_id) ON DELETE CASCADE,
  name TEXT NOT NULL, weight_percent REAL NOT NULL DEFAULT 0,
  to_verify INTEGER NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 0);
CREATE TABLE user_exam_track (
  user_exam_track_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL, exam_track_id INTEGER NOT NULL,
  target_exam_date TEXT NULL, is_active INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL, UNIQUE (user_id, exam_track_id));
CREATE TABLE starter_material (
  starter_material_id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT NOT NULL UNIQUE,
  exam_track_id INTEGER NOT NULL REFERENCES exam_track(exam_track_id) ON DELETE CASCADE,
  title TEXT NOT NULL, summary TEXT NOT NULL DEFAULT '',
  source_note TEXT NOT NULL DEFAULT '', licence_note TEXT NOT NULL DEFAULT '',
  to_verify INTEGER NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 0);
CREATE TABLE starter_chunk (
  starter_chunk_id INTEGER PRIMARY KEY AUTOINCREMENT,
  starter_material_id INTEGER NOT NULL REFERENCES starter_material(starter_material_id) ON DELETE CASCADE,
  chunk_index INTEGER NOT NULL, content TEXT NOT NULL, word_count INTEGER NOT NULL DEFAULT 0,
  UNIQUE (starter_material_id, chunk_index));
CREATE TABLE starter_topic (
  starter_topic_id INTEGER PRIMARY KEY AUTOINCREMENT,
  starter_material_id INTEGER NOT NULL REFERENCES starter_material(starter_material_id) ON DELETE CASCADE,
  topic_name TEXT NOT NULL, subject_area_id INTEGER NULL, sort_order INTEGER NOT NULL DEFAULT 0,
  UNIQUE (starter_material_id, topic_name));
CREATE TABLE learning_resource (
  resource_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES user(user_id) ON DELETE CASCADE,
  title TEXT NOT NULL, file_type TEXT NOT NULL, storage_path TEXT NOT NULL,
  processing_status TEXT NOT NULL DEFAULT 'pending', original_name TEXT NOT NULL DEFAULT '',
  file_size INTEGER NOT NULL DEFAULT 0, char_count INTEGER NOT NULL DEFAULT 0,
  chunk_count INTEGER NOT NULL DEFAULT 0, extract_engine TEXT NULL,
  extract_message TEXT NULL, processed_at TEXT NULL, uploaded_at TEXT NULL,
  starter_material_id INTEGER NULL REFERENCES starter_material(starter_material_id) ON DELETE SET NULL);
CREATE TABLE resource_chunk (
  chunk_id INTEGER PRIMARY KEY AUTOINCREMENT,
  resource_id INTEGER NOT NULL REFERENCES learning_resource(resource_id) ON DELETE CASCADE,
  chunk_index INTEGER NOT NULL, content TEXT NOT NULL,
  word_count INTEGER NOT NULL DEFAULT 0, created_at TEXT NULL);
CREATE TABLE topic_progress (
  topic_progress_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES user(user_id) ON DELETE CASCADE,
  resource_id INTEGER NOT NULL REFERENCES learning_resource(resource_id) ON DELETE CASCADE,
  topic_name TEXT NOT NULL, mastery_score REAL NOT NULL DEFAULT 0,
  weakness_priority TEXT NOT NULL DEFAULT 'none', scored_items INTEGER NOT NULL DEFAULT 0);
CREATE TABLE topic_subject_area (
  topic_progress_id INTEGER PRIMARY KEY REFERENCES topic_progress(topic_progress_id) ON DELETE CASCADE,
  subject_area_id INTEGER NOT NULL REFERENCES exam_subject_area(subject_area_id) ON DELETE CASCADE,
  mapped_by TEXT NOT NULL DEFAULT 'auto', mapped_at TEXT NOT NULL);
");
db_set_connection($pdo);

$pdo->exec("INSERT INTO user (user_id, email) VALUES (1, 'a@test'), (2, 'b@test')");
$pdo->exec("INSERT INTO exam_track (exam_track_id, slug, name, category, created_by_user_id, created_at)
            VALUES (10, 'upcat', 'UPCAT', 'college_entrance', NULL, '2026-12-07 09:00:00'),
                   (11, 'other', 'Another Exam', 'certification', NULL, '2026-12-07 09:00:00')");
$pdo->exec("INSERT INTO exam_subject_area (subject_area_id, exam_track_id, name, weight_percent, sort_order)
            VALUES (101, 10, 'Mathematics', 50.0, 1), (102, 10, 'Science', 50.0, 2)");
$pdo->exec("INSERT INTO starter_material
            (starter_material_id, slug, exam_track_id, title, summary, source_note, licence_note, sort_order)
            VALUES (1, 'upcat-maths', 10, 'UPCAT Mathematics Primer', 'A refresher.',
                    'Written by the project team.', 'Original work of the project team.', 1),
                   (2, 'other-one', 11, 'Another Primer', '', '', '', 1)");
$pdo->exec("INSERT INTO starter_chunk (starter_material_id, chunk_index, content, word_count) VALUES
            (1, 0, 'Operations on real numbers follow a fixed order.', 8),
            (1, 1, 'A ratio compares two quantities of the same kind.', 9),
            (1, 2, 'The angles of a triangle sum to 180 degrees.', 9)");
$pdo->exec("INSERT INTO starter_topic (starter_material_id, topic_name, subject_area_id, sort_order) VALUES
            (1, 'Operations on Real Numbers', 101, 1),
            (1, 'Ratio and Proportion', 101, 2),
            (1, 'Plane Geometry', 102, 3)");

/* ------------------------------------------------------------- the offer */

section('What is offered, and for which examination');

$offered = starters_for_track(10, 1);
check('the track\'s starter material is offered', count($offered) === 1);
check('with its chunk count', (int) $offered[0]['chunk_count'] === 3);
check('and its topic count', (int) $offered[0]['topic_count'] === 3);
check('nothing is adopted yet', $offered[0]['adopted_resource_id'] === null);
check('a different examination offers a different material',
    count(starters_for_track(11, 1)) === 1
    && starters_for_track(11, 1)[0]['slug'] === 'other-one');

/* A panelist will ask where the words came from. The answer must be stored,
   not improvised, so the screen can show it. */
check('every starter says where its text came from',
    trim((string) $offered[0]['source_note']) !== '');
check('and why EduFlex may distribute it',
    trim((string) $offered[0]['licence_note']) !== '');

/* ----------------------------------------------------------- adopting one */

section('Adopting one is a complete copy');

$r = starter_adopt(1, 1);
check('it succeeds', $r['ok'] === true);
check('and reports the topics it made', $r['topics'] === 3);

$resourceId = (int) $r['resource_id'];
$resource = (function () use ($pdo, $resourceId) {
    $s = $pdo->prepare('SELECT * FROM learning_resource WHERE resource_id = ?');
    $s->execute([$resourceId]);
    return $s->fetch();
})();

check('the material belongs to the learner', (int) $resource['user_id'] === 1);
check('it is marked processed, so the screens list it',
    $resource['processing_status'] === 'processed');
check('it remembers which starter it came from',
    (int) $resource['starter_material_id'] === 1);
check('it is identifiable as a starter copy in SQL',
    $resource['extract_engine'] === STARTER_ENGINE);
check('and starter_is_copy() agrees', starter_is_copy($resource) === true);

/* storage_path is NOT NULL and there is no file. An empty string would
   resolve to the project root, which both deletion sites skip only because
   they guard with is_file(). The marker says why instead. */
check('its storage path is a marker, not an empty string',
    $resource['storage_path'] === STARTER_NO_FILE);
check('and no real path could ever match it',
    !is_file(__DIR__ . '/../' . $resource['storage_path']));

check('the chunk count on the row matches the chunks copied',
    (int) $resource['chunk_count'] === 3
    && (int) $pdo->query("SELECT COUNT(*) FROM resource_chunk WHERE resource_id = $resourceId")->fetchColumn() === 3);
check('the text came with it', (function () use ($pdo, $resourceId) {
    $s = $pdo->prepare('SELECT content FROM resource_chunk WHERE resource_id = ? ORDER BY chunk_index');
    $s->execute([$resourceId]);
    return str_contains((string) $s->fetchColumn(), 'Operations on real numbers');
})());
check('char_count is the length of that text, not zero',
    (int) $resource['char_count'] > 0);

section('The topics arrive already placed, which is the point');

check('three topics were created for the learner',
    (int) $pdo->query('SELECT COUNT(*) FROM topic_progress WHERE user_id = 1')->fetchColumn() === 3);
check('each starts at zero mastery, unearned',
    (int) $pdo->query('SELECT COUNT(*) FROM topic_progress
                        WHERE user_id = 1 AND (mastery_score != 0 OR scored_items != 0)')->fetchColumn() === 0);
check('all three are mapped to a subject area',
    (int) $pdo->query('SELECT COUNT(*) FROM topic_subject_area')->fetchColumn() === 3);
check('and the mapping records that a starter placed them, not the matcher',
    (int) $pdo->query("SELECT COUNT(*) FROM topic_subject_area WHERE mapped_by = 'starter'")->fetchColumn() === 3);
check('two sit under Mathematics and one under Science',
    (int) $pdo->query('SELECT COUNT(*) FROM topic_subject_area WHERE subject_area_id = 101')->fetchColumn() === 2
    && (int) $pdo->query('SELECT COUNT(*) FROM topic_subject_area WHERE subject_area_id = 102')->fetchColumn() === 1);

/* The mapping is per TOPIC, and each topic row is a different learner's. The
   bug this guards against is binding every copy to the first learner's rows. */
check('the mapped topics are the ones just created, not somebody else\'s',
    (int) $pdo->query('SELECT COUNT(*) FROM topic_subject_area m
                        JOIN topic_progress tp ON tp.topic_progress_id = m.topic_progress_id
                       WHERE tp.user_id = 1')->fetchColumn() === 3);

section('One copy each');

$again = starter_adopt(1, 1);
check('adopting the same one twice is refused', $again['ok'] === false);
check('and nothing extra was created',
    (int) $pdo->query('SELECT COUNT(*) FROM learning_resource WHERE user_id = 1')->fetchColumn() === 1);
check('the offer now shows it as adopted',
    starters_for_track(10, 1)[0]['adopted_resource_id'] !== null);
check('but another learner may still take their own',
    starter_adopt(2, 1)['ok'] === true);
check('and they get their own topic rows, not a share of the first learner\'s',
    (int) $pdo->query('SELECT COUNT(*) FROM topic_progress WHERE user_id = 2')->fetchColumn() === 3);
check('the offer is still open for the second learner only where it should be',
    starters_for_track(10, 1)[0]['adopted_resource_id'] !== null
    && starters_for_track(10, 2)[0]['adopted_resource_id'] !== null);

section('A starter that is not there, or has no text');

check('an id that does not exist is refused',
    starter_adopt(1, 999)['ok'] === false);
check('one with no chunks is refused rather than copied empty',
    starter_adopt(1, 2)['ok'] === false);
check('and nothing was left behind by that refusal',
    (int) $pdo->query('SELECT COUNT(*) FROM learning_resource WHERE starter_material_id = 2')->fetchColumn() === 0);

section('The copy is the learner\'s, the starter is not');

$before = (int) $pdo->query('SELECT COUNT(*) FROM starter_chunk WHERE starter_material_id = 1')->fetchColumn();
$pdo->exec("DELETE FROM learning_resource WHERE resource_id = $resourceId");
check('deleting the copy leaves the starter untouched',
    (int) $pdo->query('SELECT COUNT(*) FROM starter_chunk WHERE starter_material_id = 1')->fetchColumn() === $before
    && starter_get(1) !== null);
check('and takes the learner\'s own chunks and topics with it',
    (int) $pdo->query("SELECT COUNT(*) FROM resource_chunk WHERE resource_id = $resourceId")->fetchColumn() === 0
    && (int) $pdo->query('SELECT COUNT(*) FROM topic_progress WHERE user_id = 1')->fetchColumn() === 0);
check('so they may adopt it again afterwards', starter_adopt(1, 1)['ok'] === true);

section('It costs nothing');

check('nothing in starters.php calls a provider', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../includes/starters.php');
    foreach (['ai_provider(', 'chat_ask(', 'questions_generate(', 'topics_detect(',
              '->complete('] as $call) {
        if (str_contains($src, $call)) { return false; }
    }
    return true;
})());

check('and it never writes a mastery score it has not earned', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../includes/starters.php');
    // Topics are inserted with a literal 0; anything else would be invented.
    return str_contains($src, 'mastery_score, weakness_priority, scored_items)')
        && str_contains($src, 'VALUES (?, ?, ?, 0, ?, 0)');
})());

/* -------------------------------------------------------------------------
   Every named examination is covered, read out of the seed itself.

   The first two starters covered ONE subject area each of two examinations,
   and every other area of every other examination read "No data". A learner
   who chose Civil Service Sub-Professional got a shape and nothing to study.

   This reads 01_schema.sql rather than a fixture, because the thing worth
   asserting is the SEED: a new examination added without a starter, or a
   starter whose subject-area name has a typo in it, both pass every other
   check in this file and then fail silently on a real database. The JOIN in
   the seed matches on a.name, so a mistyped name inserts nothing at all and
   says nothing about it.
   ------------------------------------------------------------------------- */

section('Every examination EduFlex names has a starter for each of its areas');

$schema = (string) file_get_contents(__DIR__ . '/../database/01_schema.sql');

// The tracks, from the VALUES list.
preg_match_all(
    "/^\s*\('([a-z0-9-]+)', '([^']+)', '([a-z_]+)'/m",
    $schema, $m, PREG_SET_ORDER
);
$tracks = [];
foreach ($m as $row) { $tracks[$row[1]] = $row[2]; }

// The subject areas, from the UNION ALL list.
preg_match_all(
    "/^\s*SELECT '([a-z0-9-]+)'(?: AS slug)?,\s*'([^']+)'/m",
    $schema, $m, PREG_SET_ORDER
);
$areas = [];
foreach ($m as $row) { $areas[$row[1]][] = $row[2]; }

// Which track each starter material belongs to.
preg_match_all(
    "/INSERT IGNORE INTO starter_material.*?SELECT '([a-z0-9-]+)',.*?WHERE t\.slug = '([a-z0-9-]+)'/s",
    $schema, $m, PREG_SET_ORDER
);
$materialTrack = [];
foreach ($m as $row) { $materialTrack[$row[1]] = $row[2]; }

// Which subject area each starter topic is placed under.
preg_match_all(
    "/INSERT IGNORE INTO starter_topic.*?SELECT s\.starter_material_id, '([^']+)'"
    . ".*?a\.name = '([^']+)'.*?WHERE s\.slug = '([a-z0-9-]+)'/s",
    $schema, $m, PREG_SET_ORDER
);
$covered = [];   // track slug => [area name => topic count]
$topicsBySlug = [];
foreach ($m as $row) {
    $track = $materialTrack[$row[3]] ?? '?';
    $covered[$track][$row[2]] = ($covered[$track][$row[2]] ?? 0) + 1;
    $topicsBySlug[$row[3]][] = $row[1];
}

check('the seed parses: eight tracks', count($tracks) === 8);
check('with their subject areas', count($areas) === 8);
check('and seven starter materials', count($materialTrack) === 7);
check('carrying 46 topics between them',
    array_sum(array_map('count', $topicsBySlug)) === 46);

/* The three generic shapes are deliberately bare. They are not one particular
   examination, so a "generic licensure primer" would be padding. */
$generic = ['lic-generic', 'prc-board-review', 'cert-generic'];

$named = array_values(array_diff(array_keys($tracks), $generic));
check('five examinations are named rather than generic shapes',
    count($named) === 5);

foreach ($named as $slug) {
    $missing = [];
    foreach ($areas[$slug] ?? [] as $area) {
        if (($covered[$slug][$area] ?? 0) === 0) { $missing[] = $area; }
    }
    check(sprintf('%s: every subject area has starter material%s',
            $slug, $missing === [] ? '' : ' (missing ' . implode(', ', $missing) . ')'),
        $missing === [] && ($areas[$slug] ?? []) !== []);
}

/* The other direction. A starter topic placed under a name no subject area of
   its own track carries inserts NOTHING, silently: the seed's JOIN simply
   matches no row. That is the one failure this section exists to catch. */
$orphans = [];
foreach ($covered as $slug => $placed) {
    foreach (array_keys($placed) as $area) {
        if (!in_array($area, $areas[$slug] ?? [], true)) {
            $orphans[] = "$slug / $area";
        }
    }
}
check('no starter topic names a subject area its track does not have'
    . ($orphans === [] ? '' : ': ' . implode('; ', $orphans)), $orphans === []);

check('the three generic shapes are left bare on purpose', (function () use ($covered, $generic) {
    foreach ($generic as $slug) {
        if (($covered[$slug] ?? []) !== []) { return false; }
    }
    return true;
})());

section('What a panelist is shown, and what a bare track says');

check('every seeded starter names a source', (function () use ($schema) {
    preg_match_all(
        "/INSERT IGNORE INTO starter_material.*?'([^']*)', '([^']*)', 1, \d+\s*\n\s*FROM exam_track/s",
        $schema, $m, PREG_SET_ORDER
    );
    if (count($m) !== 7) { return false; }
    foreach ($m as $row) {
        if (trim($row[1]) === '' || trim($row[2]) === '') { return false; }
    }
    return true;
})());

check('and every one is seeded with to_verify set, like every weight',
    substr_count($schema, ", 1, 10\n  FROM exam_track")
    + substr_count($schema, ", 1, 11\n  FROM exam_track")
    + substr_count($schema, ", 1, 12\n  FROM exam_track")
    + substr_count($schema, ", 1, 13\n  FROM exam_track")
    + substr_count($schema, ", 1, 14\n  FROM exam_track") === 5);

check('a generic shape explains why it has no reviewer',
    str_contains(starter_none_notice(['slug' => 'lic-generic']),
        'a shape you fill in yourself'));
check('so does a learner\'s own custom track, which has no slug at all',
    str_contains(starter_none_notice(['slug' => null]),
        'a shape you fill in yourself'));
check('a named examination that simply has none yet says so instead',
    str_contains(starter_none_notice(['slug' => 'upcat']), 'yet'));
check('and both point the learner at their own material',
    str_contains(starter_none_notice(['slug' => 'lic-generic']), 'Materials')
    && str_contains(starter_none_notice(['slug' => 'upcat']), 'Materials'));

check('the page says it, rather than leaving a blank space', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../app/exam_track.php');
    return str_contains($src, 'starter_none_notice($active)');
})());

echo "\n==============================\n";
echo "Passed: $passed   Failed: $failed\n";
exit($failed === 0 ? 0 : 1);
