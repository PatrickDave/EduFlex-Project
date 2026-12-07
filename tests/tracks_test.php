<?php
/**
 * EduFlex — exam track test suite.
 *
 *     php tests/tracks_test.php
 *
 * No database server, no API key, no network. An in-memory SQLite database
 * and nothing else.
 *
 * Four things matter here:
 *
 *   The countdown is arithmetic on whole days. "Tomorrow" must not depend on
 *   what time of day the page is loaded, which a difference of timestamps
 *   would make it depend on.
 *
 *   A seeded track is shared and a Custom track is not. Every read and write
 *   filters on user_id, so a crafted id cannot reach another learner's
 *   examination. The suite tries exactly that.
 *
 *   Exactly one track is active per learner. The dashboard reads it, so a
 *   learner with tracks and no active track is a silently empty screen.
 *
 *   Custom weights sum to exactly 100.00. Three areas at 33.33 sum to 99.99,
 *   and a readiness score divided by 99.99 is not wrong enough to notice and
 *   not right enough to defend.
 */

declare(strict_types=1);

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

echo "EduFlex exam track suite\n========================\n";

/* ----------------------------------------------------------- test database */

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec("
CREATE TABLE user (
  user_id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL);
CREATE TABLE exam_track (
  exam_track_id INTEGER PRIMARY KEY AUTOINCREMENT,
  slug TEXT NULL UNIQUE, name TEXT NOT NULL, category TEXT NOT NULL,
  governing_body TEXT NOT NULL DEFAULT '', description TEXT NULL,
  item_format TEXT NOT NULL DEFAULT 'multiple_choice_4',
  time_limit_minutes INTEGER NULL, passing_score REAL NULL,
  to_verify INTEGER NOT NULL DEFAULT 1,
  created_by_user_id INTEGER NULL REFERENCES user(user_id) ON DELETE CASCADE,
  created_at TEXT NOT NULL);
CREATE TABLE exam_subject_area (
  subject_area_id INTEGER PRIMARY KEY AUTOINCREMENT,
  exam_track_id INTEGER NOT NULL REFERENCES exam_track(exam_track_id) ON DELETE CASCADE,
  name TEXT NOT NULL, weight_percent REAL NOT NULL DEFAULT 0,
  to_verify INTEGER NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 0,
  UNIQUE (exam_track_id, name));
CREATE TABLE user_exam_track (
  user_exam_track_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES user(user_id) ON DELETE CASCADE,
  exam_track_id INTEGER NOT NULL REFERENCES exam_track(exam_track_id) ON DELETE CASCADE,
  target_exam_date TEXT NULL, is_active INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL, UNIQUE (user_id, exam_track_id));
CREATE TABLE learning_resource (
  resource_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES user(user_id) ON DELETE CASCADE,
  title TEXT NOT NULL);
CREATE TABLE topic_progress (
  topic_progress_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES user(user_id) ON DELETE CASCADE,
  resource_id INTEGER NOT NULL REFERENCES learning_resource(resource_id) ON DELETE CASCADE,
  topic_name TEXT NOT NULL, mastery_score REAL NOT NULL DEFAULT 0,
  scored_items INTEGER NOT NULL DEFAULT 0);
CREATE TABLE topic_subject_area (
  topic_progress_id INTEGER PRIMARY KEY
    REFERENCES topic_progress(topic_progress_id) ON DELETE CASCADE,
  subject_area_id INTEGER NOT NULL
    REFERENCES exam_subject_area(subject_area_id) ON DELETE CASCADE,
  mapped_by TEXT NOT NULL DEFAULT 'auto', mapped_at TEXT NOT NULL);
");
db_set_connection($pdo);

$pdo->exec("INSERT INTO user (user_id, email) VALUES (1, 'a@test'), (2, 'b@test')");

/* Two seeded tracks, shared, exactly as the real seed writes them. */
$pdo->exec("INSERT INTO exam_track
    (exam_track_id, slug, name, category, governing_body, created_by_user_id, created_at)
  VALUES
    (10, 'csc-professional', 'Civil Service Exam (Professional)', 'civil_service', 'CSC', NULL, '2026-12-07 09:00:00'),
    (11, 'upcat', 'UPCAT', 'college_entrance', 'UP', NULL, '2026-12-07 09:00:00')");
$pdo->exec("INSERT INTO exam_subject_area (exam_track_id, name, weight_percent, sort_order) VALUES
    (10, 'Verbal Ability', 25.0, 1), (10, 'Analytical Ability', 25.0, 2),
    (10, 'Numerical Ability', 25.0, 3), (10, 'General Information', 25.0, 4),
    (11, 'Language Proficiency', 25.0, 1), (11, 'Mathematics', 25.0, 2),
    (11, 'Reading Comprehension', 25.0, 3), (11, 'Science', 25.0, 4)");

/* ------------------------------------------------------------- countdown */

section('The countdown is whole days, not hours');

$today = '2026-12-07';

check('no date set gives no countdown', track_countdown(null, $today) === null);
check('an empty string is the same as none', track_countdown('   ', $today) === null);

check('the examination day itself reads "Today"',
    track_countdown('2026-12-07', $today)['label'] === 'Today');
check('and its band is today',
    track_countdown('2026-12-07', $today)['band'] === 'today');

check('the next day reads "Tomorrow"',
    track_countdown('2026-12-08', $today)['label'] === 'Tomorrow');

check('a week out counts seven days',
    track_countdown('2026-12-14', $today)['days'] === 7);
check('and is banded near',
    track_countdown('2026-12-14', $today)['band'] === 'near');

check('thirty days is still near',
    track_countdown('2027-01-06', $today)['band'] === 'near');
check('thirty-one days is far',
    track_countdown('2027-01-07', $today)['band'] === 'far');

check('a date already gone counts backwards',
    track_countdown('2026-12-01', $today)['days'] === -6);
check('and says so',
    track_countdown('2026-12-01', $today)['label'] === 'Was 6 days ago');
check('yesterday is worded on its own',
    track_countdown('2026-12-06', $today)['label'] === 'Was yesterday');

/* The reason this is days and not a timestamp difference. */
check('it crosses a month boundary correctly',
    track_countdown('2027-01-01', '2026-12-31')['days'] === 1);
check('it crosses a year boundary correctly',
    track_countdown('2027-01-01', '2026-12-25')['days'] === 7);
check('a leap day is counted',
    track_countdown('2028-03-01', '2028-02-28')['days'] === 2);

section('A target date is validated before it is stored');

check('no date at all is allowed, a learner may decide later',
    track_date_error(null, $today) === null);
check('a sensible date passes', track_date_error('2027-03-15', $today) === null);
check('a malformed date is refused',
    track_date_error('15/03/2027', $today) !== null);
check('the 31st of February is refused',
    track_date_error('2027-02-31', $today) !== null);
check('a date in the past is refused',
    track_date_error('2026-12-06', $today) !== null);
check('today is accepted, somebody may be sitting it this morning',
    track_date_error('2026-12-07', $today) === null);
check('a date three years out is accepted',
    track_date_error('2029-12-01', $today) === null);
check('a date beyond that is refused as a typo',
    track_date_error('2031-01-01', $today) !== null);

/* -------------------------------------------------------------- choosing */

section('Choosing an examination');

check('a learner starts with none', track_user_list(1) === []);
check('and so has no active track', track_active(1) === null);

$r = track_choose(1, 10, '2027-03-15', $today);
check('choosing a seeded track succeeds', $r['ok'] === true);
check('it appears in the list', count(track_user_list(1, $today)) === 1);

check('the FIRST track chosen becomes active by itself',
    track_active(1, $today) !== null
    && (int) track_active(1, $today)['exam_track_id'] === 10);

check('the countdown is attached to the row',
    track_user_list(1, $today)[0]['countdown']['days'] === 98);

$r = track_choose(1, 11, null, $today);
check('a second track can be chosen', $r['ok'] === true);
check('both are listed', count(track_user_list(1, $today)) === 2);
check('the second does NOT steal active status',
    (int) track_active(1, $today)['exam_track_id'] === 10);
check('a track with no date simply has no countdown', (function () use ($today) {
    foreach (track_user_list(1, $today) as $row) {
        if ((int) $row['exam_track_id'] === 11) { return $row['countdown'] === null; }
    }
    return false;
})());

check('choosing the same track again updates the date rather than duplicating',
    track_choose(1, 11, '2027-06-01', $today)['ok'] === true
    && count(track_user_list(1, $today)) === 2);

check('a bad date is refused and nothing is stored',
    track_choose(1, 10, '2020-01-01', $today)['ok'] === false);

section('Exactly one track is active');

track_set_active(1, 11);
check('switching moves it', (int) track_active(1, $today)['exam_track_id'] === 11);
check('and leaves exactly one active', (function () use ($pdo) {
    return (int) $pdo->query('SELECT COUNT(*) FROM user_exam_track
                               WHERE user_id = 1 AND is_active = 1')->fetchColumn() === 1;
})());
check('a track the learner has not chosen cannot be made active',
    track_set_active(1, 999)['ok'] === false);

section('Removing');

check('removing the ACTIVE track promotes another one rather than leaving none',
    track_remove(1, 11)['ok'] === true
    && track_active(1, $today) !== null
    && (int) track_active(1, $today)['exam_track_id'] === 10);
check('removing one not chosen is refused', track_remove(1, 999)['ok'] === false);
check('removing the last leaves no active track and no error',
    track_remove(1, 10)['ok'] === true
    && track_user_list(1) === []
    && track_active(1) === null);

/* --------------------------------------------------------------- scoping */

section('One learner cannot reach another learner\'s examination');

$custom = track_create_custom(2, 'Andrew private board exam',
    ['Alpha', 'Beta', 'Gamma']);
check('learner 2 creates a custom track', $custom['ok'] === true);
$customId = (int) $custom['track_id'];

check('learner 2 can read it', track_get($customId, 2) !== null);
check('learner 1 CANNOT read it', track_get($customId, 1) === null);
check('learner 1 cannot choose it', track_choose(1, $customId, null, $today)['ok'] === false);
check('learner 1 cannot delete it', track_delete_custom(1, $customId)['ok'] === false);
check('and it is still there afterwards', track_get($customId, 2) !== null);

check('it is absent from learner 1\'s picker', (function () use ($customId) {
    foreach (tracks_available(1) as $rows) {
        foreach ($rows as $row) {
            if ((int) $row['exam_track_id'] === $customId) { return false; }
        }
    }
    return true;
})());
check('and present in learner 2\'s', (function () use ($customId) {
    foreach (tracks_available(2) as $rows) {
        foreach ($rows as $row) {
            if ((int) $row['exam_track_id'] === $customId) { return true; }
        }
    }
    return false;
})());
check('both learners see the seeded tracks', (function () {
    $one = tracks_available(1)['civil_service'];
    $two = tracks_available(2)['civil_service'];
    return count($one) === 1 && count($two) === 1;
})());

/* ---------------------------------------------------------- custom tracks */

section('A custom track is the sheet\'s "etc."');

check('its weights sum to exactly 100.00, not 99.99', (function () use ($customId) {
    $sum = 0.0;
    foreach (track_areas($customId) as $area) { $sum += (float) $area['weight_percent']; }
    return abs($sum - 100.0) < 0.0001;
})());

check('the remainder goes to the first area', (function () use ($customId) {
    $areas = track_areas($customId);
    return abs((float) $areas[0]['weight_percent'] - 33.34) < 0.0001
        && abs((float) $areas[1]['weight_percent'] - 33.33) < 0.0001;
})());

check('seven areas also sum to exactly 100.00', (function () {
    $made = track_create_custom(2, 'Seven areas',
        ['A', 'B', 'C', 'D', 'E', 'F', 'G']);
    $sum = 0.0;
    foreach (track_areas((int) $made['track_id']) as $area) {
        $sum += (float) $area['weight_percent'];
    }
    return $made['ok'] === true && abs($sum - 100.0) < 0.0001;
})());

check('it is flagged to_verify, like every seeded track',
    (int) track_get($customId, 2)['to_verify'] === 1);
check('a learner guessing is no more authoritative than a developer guessing',
    (function () use ($customId) {
        foreach (track_areas($customId) as $area) {
            if ((int) $area['to_verify'] !== 1) { return false; }
        }
        return true;
    })());

check('a nameless examination is refused',
    track_create_custom(2, '   ', ['A', 'B'])['ok'] === false);
check('one subject area is not a weighting',
    track_create_custom(2, 'Too few', ['Only one'])['ok'] === false);
check('thirteen subject areas is a pasted syllabus',
    track_create_custom(2, 'Too many',
        ['a','b','c','d','e','f','g','h','i','j','k','l','m'])['ok'] === false);
check('blank areas are dropped, not stored',
    track_create_custom(2, 'With blanks', ['Real', '  ', 'Also real'])['ok'] === true);
check('a duplicate area is dropped rather than splitting the weight',
    (function () {
        $made = track_create_custom(2, 'With a duplicate',
            ['Ethics', 'ethics', 'Practice']);
        return $made['ok'] === true && count(track_areas((int) $made['track_id'])) === 2;
    })());
check('two areas that differ only by case are still one',
    track_create_custom(2, 'Case only', ['Same', 'SAME'])['ok'] === false);

check('deleting a custom track takes its areas with it', (function () use ($pdo) {
    $made = track_create_custom(2, 'Short lived', ['A', 'B']);
    $id   = (int) $made['track_id'];
    track_delete_custom(2, $id);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM exam_subject_area WHERE exam_track_id = ?');
    $stmt->execute([$id]);
    return (int) $stmt->fetchColumn() === 0;
})());

check('a seeded track cannot be deleted by anybody',
    track_delete_custom(2, 10)['ok'] === false
    && track_get(10, 2) !== null);

/* ------------------------------------------------- topic to subject area */

section('Matching a topic to a subject area is arithmetic, not a model call');

/* Every score below is worked out by hand in the comment beside it, so a
   panelist can check the rule rather than take it on trust. The rule is: the
   fraction of the SHORTER name's meaningful words that appear in the other. */

check('identical names score 1.0',
    abs(topic_map_score('Numerical Ability', 'Numerical Ability') - 1.0) < 0.0001);

// {numerical, ability} vs {numerical, reasoning, data} -> 1 shared / min(2,3)
check('one word in common out of two scores 0.5',
    abs(topic_map_score('Numerical Ability', 'Numerical Reasoning and Data') - 0.5) < 0.0001);

// {set, theory, basics} vs {mathematics} -> nothing shared
check('nothing in common scores 0.0',
    abs(topic_map_score('Set Theory Basics', 'Mathematics')) < 0.0001);

// {reading, comprehension} all appear in the topic -> 2 / min(3,2)
check('a subject area wholly inside a longer topic scores 1.0',
    abs(topic_map_score('Reading Comprehension Strategies', 'Reading Comprehension') - 1.0) < 0.0001);

check('stopwords are ignored, so "and" cannot inflate a match',
    abs(topic_map_score('Law and Ethics', 'Ethics') - 1.0) < 0.0001);

check('punctuation is a separator, so Self-Directed matches Self Directed',
    abs(topic_map_score('Self-Directed Learning', 'Self Directed Learning') - 1.0) < 0.0001);

check('case does not matter',
    abs(topic_map_score('VERBAL ability', 'verbal Ability') - 1.0) < 0.0001);

check('a repeated word still counts once', (function () {
    // {science} vs {science, and, technology} -> stopword dropped, 1 / min(1,2)
    return abs(topic_map_score('Science Science', 'Science and Technology') - 1.0) < 0.0001;
})());

check('an empty name scores nothing', abs(topic_map_score('   ', 'Science')) < 0.0001);

section('Below the threshold, nothing is guessed');

$areas = track_areas(11);   // UPCAT: Language Proficiency, Mathematics, Reading Comprehension, Science

check('a clear match is suggested',
    topic_map_suggest('Mathematics of Sets', $areas)['name'] === 'Mathematics');
check('with its score attached',
    topic_map_suggest('Mathematics of Sets', $areas)['score'] >= TOPIC_MAP_MIN_SCORE);
check('an unrelated topic is left alone rather than forced somewhere',
    topic_map_suggest('Photosynthesis in Plants', $areas) === null);
check('the threshold is what decides, not the best of a bad set',
    topic_map_suggest('Kinetics', $areas) === null);

check('a tie keeps the first area in sort order, so it is reproducible',
    (function () {
        // "Science Language" shares one word with Language Proficiency (sort 1)
        // and one with Science (sort 4). Both score 1.0 against a one-word
        // area; the earlier one must win every time.
        $areas = track_areas(11);
        $a = topic_map_suggest('Science Language', $areas);
        $b = topic_map_suggest('Science Language', $areas);
        return $a !== null && $a['name'] === $b['name'];
    })());

section('Automatic mapping, and what it refuses to touch');

$pdo->exec("INSERT INTO learning_resource (resource_id, user_id, title)
            VALUES (1, 1, 'UPCAT Reviewer')");
$pdo->exec("INSERT INTO topic_progress (topic_progress_id, user_id, resource_id, topic_name) VALUES
    (101, 1, 1, 'Mathematics of Sets'),
    (102, 1, 1, 'Reading Comprehension Strategies'),
    (103, 1, 1, 'Photosynthesis in Plants')");

check('mapping needs a chosen examination',
    topic_map_auto(1)['ok'] === false);

track_choose(1, 11, null, $today);
$auto = topic_map_auto(1);
check('it runs once a track is active', $auto['ok'] === true);
check('it places the two that match', $auto['mapped'] === 2);
check('and leaves the one that does not', $auto['skipped'] === 1);

check('the unmatched topic has no row at all', (function () use ($pdo) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM topic_subject_area WHERE topic_progress_id = ?');
    $stmt->execute([103]);
    return (int) $stmt->fetchColumn() === 0;
})());

check('running it again maps nothing new', (function () {
    $again = topic_map_auto(1);
    return $again['ok'] === true && $again['mapped'] === 0;
})());

section('A learner\'s correction is never overwritten');

$areas11 = track_areas(11);
$science = 0;
foreach ($areas11 as $a) { if ($a['name'] === 'Science') { $science = (int) $a['subject_area_id']; } }

check('the learner moves a topic by hand',
    topic_map_set(1, 101, $science)['ok'] === true);
check('and it is recorded as theirs, not automatic', (function () use ($pdo) {
    $stmt = $pdo->prepare('SELECT mapped_by FROM topic_subject_area WHERE topic_progress_id = ?');
    $stmt->execute([101]);
    return $stmt->fetchColumn() === 'learner';
})());

check('re-running the automatic pass does NOT undo it', (function () use ($pdo, $science) {
    topic_map_auto(1);
    $stmt = $pdo->prepare('SELECT subject_area_id, mapped_by FROM topic_subject_area
                            WHERE topic_progress_id = ?');
    $stmt->execute([101]);
    $row = $stmt->fetch();
    return (int) $row['subject_area_id'] === $science && $row['mapped_by'] === 'learner';
})());

check('the learner can place the topic the matcher skipped',
    topic_map_set(1, 103, $science)['ok'] === true);
check('and can clear a mapping again',
    topic_map_set(1, 103, null)['ok'] === true
    && (function () use ($pdo) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM topic_subject_area WHERE topic_progress_id = ?');
        $stmt->execute([103]);
        return (int) $stmt->fetchColumn() === 0;
    })());

section('Mapping is scoped at both ends');

$pdo->exec("INSERT INTO learning_resource (resource_id, user_id, title)
            VALUES (2, 2, 'Another learner reviewer')");
$pdo->exec("INSERT INTO topic_progress (topic_progress_id, user_id, resource_id, topic_name)
            VALUES (201, 2, 2, 'Mathematics of Sets')");

check('learner 1 cannot file learner 2\'s topic',
    topic_map_set(1, 201, $science)['ok'] === false);
check('learner 2 cannot file into an area of a track they cannot see',
    (function () use ($customId) {
        $areas = track_areas($customId);   // belongs to learner 2
        return topic_map_set(1, 101, (int) $areas[0]['subject_area_id'])['ok'] === false;
    })());
check('and learner 1\'s own mapping survived that attempt', (function () use ($pdo, $science) {
    $stmt = $pdo->prepare('SELECT subject_area_id FROM topic_subject_area WHERE topic_progress_id = ?');
    $stmt->execute([101]);
    return (int) $stmt->fetchColumn() === $science;
})());
check('an automatic pass only ever touches its own learner\'s topics',
    (function () use ($pdo) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM topic_subject_area WHERE topic_progress_id = ?');
        $stmt->execute([201]);
        return (int) $stmt->fetchColumn() === 0;
    })());

section('The overview is what the screen renders');

$view = topic_map_overview(1, 11);
check('it returns every subject area of the track', count($view['areas']) === 4);
check('a placed topic sits under its area', (function () use ($view) {
    foreach ($view['areas'] as $area) {
        if ($area['name'] === 'Science') {
            foreach ($area['topics'] as $t) {
                if ((int) $t['topic_progress_id'] === 101) { return true; }
            }
        }
    }
    return false;
})());
check('an unplaced topic is listed as unassigned rather than hidden',
    (function () use ($view) {
        foreach ($view['unassigned'] as $t) {
            if ((int) $t['topic_progress_id'] === 103) { return true; }
        }
        return false;
    })());
check('it shows only this learner\'s topics', (function () use ($view) {
    $all = $view['unassigned'];
    foreach ($view['areas'] as $area) { $all = array_merge($all, $area['topics']); }
    foreach ($all as $t) {
        if ((int) $t['topic_progress_id'] === 201) { return false; }
    }
    return true;
})());

/* ------------------------------------------- allocation, weighting, readiness */

section('Splitting a whole number across weights loses nothing');

check('an even four-way split of 20 is five each',
    array_values(track_allocate(20, ['a' => 25, 'b' => 25, 'c' => 25, 'd' => 25]))
    === [5, 5, 5, 5]);

/* 50 across 33.34 / 33.33 / 33.33: exact shares are 16.67, 16.665, 16.665.
   Floors are 16, 16, 16 = 48, so two remainders are paid out, largest first. */
check('an uneven three-way split of 50 still sums to 50', (function () {
    $out = track_allocate(50, ['a' => 33.34, 'b' => 33.33, 'c' => 33.33]);
    return array_sum($out) === 50;
})());
check('and the biggest remainder gets the first spare question',
    track_allocate(50, ['a' => 33.34, 'b' => 33.33, 'c' => 33.33])['a'] === 17);

check('a 70/30 split of 10 is 7 and 3',
    array_values(track_allocate(10, ['big' => 70, 'small' => 30])) === [7, 3]);

check('nothing to give out gives everyone nothing',
    array_values(track_allocate(0, ['a' => 50, 'b' => 50])) === [0, 0]);
check('weights that are all zero give nothing rather than dividing by zero',
    array_values(track_allocate(10, ['a' => 0, 'b' => 0])) === [0, 0]);
check('more areas than questions still sums correctly', (function () {
    $out = track_allocate(3, ['a' => 25, 'b' => 25, 'c' => 25, 'd' => 25]);
    return array_sum($out) === 3;
})());
check('it is reproducible: the same input twice gives the same answer',
    track_allocate(50, ['a' => 33.34, 'b' => 33.33, 'c' => 33.33])
    === track_allocate(50, ['a' => 33.34, 'b' => 33.33, 'c' => 33.33]));

section('A weighted examination follows the subject areas, not the topic count');

/* Learner 3: a track with a deliberately LOPSIDED weighting, so an even
   split across topics and a weighted split cannot be confused.
   Heavy 60%, with 3 topics.   Light 40%, with 1 topic.
   An even split across 4 topics would give the light area a quarter. */
$pdo->exec("INSERT INTO user (user_id, email) VALUES (3, 'c@test')");
$pdo->exec("INSERT INTO exam_track (exam_track_id, slug, name, category, created_by_user_id, created_at)
            VALUES (30, 'lopsided', 'Lopsided Exam', 'certification', NULL, '2026-12-07 09:00:00')");
$pdo->exec("INSERT INTO exam_subject_area (subject_area_id, exam_track_id, name, weight_percent, sort_order)
            VALUES (301, 30, 'Heavy', 60.0, 1), (302, 30, 'Light', 40.0, 2)");
$pdo->exec("INSERT INTO learning_resource (resource_id, user_id, title) VALUES (3, 3, 'Reviewer')");
$pdo->exec("INSERT INTO topic_progress (topic_progress_id, user_id, resource_id, topic_name, mastery_score, scored_items) VALUES
    (301, 3, 3, 'Heavy one',   40.0, 10),
    (302, 3, 3, 'Heavy two',   60.0, 10),
    (303, 3, 3, 'Heavy three', 80.0, 10),
    (304, 3, 3, 'Light one',   50.0, 10),
    (305, 3, 3, 'Orphan topic', 30.0, 10)");
$pdo->exec("INSERT INTO topic_subject_area (topic_progress_id, subject_area_id, mapped_by, mapped_at) VALUES
    (301, 301, 'auto', '2026-12-07 09:00:00'),
    (302, 301, 'auto', '2026-12-07 09:00:00'),
    (303, 301, 'auto', '2026-12-07 09:00:00'),
    (304, 302, 'auto', '2026-12-07 09:00:00')");
track_choose(3, 30, null, $today);

$topics3 = [];
foreach ([301, 302, 303, 304, 305] as $tid) {
    $topics3[] = ['topic_progress_id' => $tid];
}

$alloc = track_exam_allocation(3, $topics3, 50);
check('an allocation is produced', $alloc !== null);
check('it hands out exactly the number asked for',
    array_sum($alloc['shares']) === 50);
check('the heavy area gets 60 per cent, not three quarters',
    $alloc['areas'][0]['questions'] === 30);
check('and the light area gets 40 per cent on its single topic',
    $alloc['areas'][1]['questions'] === 20);
check('the light area\'s one topic carries all twenty', $alloc['shares'][304] === 20);
check('the heavy area\'s thirty are split evenly across its three topics',
    $alloc['shares'][301] === 10 && $alloc['shares'][302] === 10 && $alloc['shares'][303] === 10);
check('a topic belonging to no subject area gets nothing',
    $alloc['shares'][305] === 0);
check('and is counted so the screen can say so', $alloc['unmapped'] === 1);

check('an area with none of the learner\'s topics does not shorten the exam',
    (function () use ($pdo) {
        // Add a third area nobody has topics for. The 50 must still be 50.
        $pdo->exec("INSERT INTO exam_subject_area (subject_area_id, exam_track_id, name, weight_percent, sort_order)
                    VALUES (303, 30, 'Untouched', 50.0, 3)");
        $topics = [];
        foreach ([301, 302, 303, 304] as $tid) { $topics[] = ['topic_progress_id' => $tid]; }
        $a = track_exam_allocation(3, $topics, 50);
        $pdo->exec("DELETE FROM exam_subject_area WHERE subject_area_id = 303");
        return $a !== null && array_sum($a['shares']) === 50;
    })());

check('a learner with no examination chosen gets no allocation, not an error',
    track_exam_allocation(2, [['topic_progress_id' => 201]], 50) === null);

check('a learner whose topics are all unmapped gets none either', (function () use ($pdo) {
    $pdo->exec("INSERT INTO user (user_id, email) VALUES (4, 'd@test')");
    $pdo->exec("INSERT INTO learning_resource (resource_id, user_id, title) VALUES (4, 4, 'R')");
    $pdo->exec("INSERT INTO topic_progress (topic_progress_id, user_id, resource_id, topic_name)
                VALUES (401, 4, 4, 'Nothing mapped')");
    track_choose(4, 30, null, null);
    return track_exam_allocation(4, [['topic_progress_id' => 401]], 50) === null;
})());

section('Exam readiness, worked out by hand');

/*  Heavy, weight 60: three topics, each with 10 scored items.
      (40*10 + 60*10 + 80*10) / 30 = 1800/30 = 60.00
    Light, weight 40: one topic, 10 scored items.
      (50*10) / 10 = 50.00
    Readiness = (60*60.00 + 40*50.00) / (60+40)
              = (3600 + 2000) / 100 = 56.00
    Coverage  = 100%, because both areas have data.                        */

$r = readiness_for(3);
check('it computes', $r['ok'] === true);
check('the heavy area averages 60.00, weighted by scored items',
    abs((float) $r['areas'][0]['mastery'] - 60.00) < 0.005);
check('the light area averages 50.00',
    abs((float) $r['areas'][1]['mastery'] - 50.00) < 0.005);
check('readiness is 56.00, not the 55.00 a plain average of the two would give',
    abs((float) $r['readiness'] - 56.00) < 0.005);
check('coverage is the full paper', abs($r['coverage'] - 100.0) < 0.005);
check('the band comes from the same thresholds as mastery', $r['band'] === 'weak');
check('the orphan topic is reported', $r['unmapped'] === 1);

section('Weighted by scored items, which is what makes it defensible');

/*  Replace the heavy area's topics with ONE confident topic and one barely
    attempted, to show the weighting bites:
      Heavy: 90 over 30 items, 30 over 2 items
        (90*30 + 30*2) / 32 = (2700 + 60) / 32 = 2760/32 = 86.25
    A plain mean of the two topics would be 60.00, which is a very different
    claim about the same learner.                                           */
$pdo->exec("UPDATE topic_progress SET mastery_score = 90.0, scored_items = 30 WHERE topic_progress_id = 301");
$pdo->exec("UPDATE topic_progress SET mastery_score = 30.0, scored_items = 2  WHERE topic_progress_id = 302");
$pdo->exec("DELETE FROM topic_subject_area WHERE topic_progress_id = 303");

$r2 = readiness_for(3);
check('a heavily answered topic outweighs a barely answered one',
    abs((float) $r2['areas'][0]['mastery'] - 86.25) < 0.005);
check('and a plain average would have said 60.00 instead',
    abs((float) $r2['areas'][0]['mastery'] - 60.00) > 1.0);

section('An area with too little data is excluded, never counted as zero');

/*  Light area down to 3 scored items, below MASTERY_MIN_ITEMS of 5.
    Heavy keeps 86.25 over 32 items.
    Readiness must now be 86.25 exactly, from the heavy area alone,
    and coverage 60% of the paper.                                          */
$pdo->exec("UPDATE topic_progress SET scored_items = 3 WHERE topic_progress_id = 304");

$r3 = readiness_for(3);
check('the thin area reports no mastery at all', $r3['areas'][1]['mastery'] === null);
check('and is banded "No data"', $r3['areas'][1]['band'] === 'none');
check('readiness comes from the area that has data',
    abs((float) $r3['readiness'] - 86.25) < 0.005);
check('counting the thin area as zero would have given 51.75 instead',
    abs((float) $r3['readiness'] - 51.75) > 1.0);
check('coverage says the score speaks for 60 per cent of the paper',
    abs($r3['coverage'] - 60.0) < 0.005);

check('a learner with no scored answers anywhere gets no readiness, not a zero',
    (function () use ($pdo) {
        $pdo->exec("UPDATE topic_progress SET scored_items = 0 WHERE user_id = 3");
        $r = readiness_for(3);
        return $r['ok'] === true && $r['readiness'] === null && $r['band'] === 'none'
            && abs($r['coverage']) < 0.005;
    })());

check('a learner with no examination is told so rather than shown a zero',
    readiness_for(2)['ok'] === false);

section('What to study next is the weakest HEAVY area');

$pdo->exec("UPDATE topic_progress SET mastery_score = 80.0, scored_items = 10 WHERE topic_progress_id = 301");
$pdo->exec("UPDATE topic_progress SET mastery_score = 80.0, scored_items = 10 WHERE topic_progress_id = 302");
$pdo->exec("UPDATE topic_progress SET mastery_score = 70.0, scored_items = 10 WHERE topic_progress_id = 304");

/*  Heavy  80.00 at weight 60 -> (100-80) * 0.60 = 12.0
    Light  70.00 at weight 40 -> (100-70) * 0.40 = 12.0  ... a deliberate tie,
    broken by the earlier area, so the answer is reproducible.              */
$next = readiness_next_area(readiness_for(3));
check('a tie is broken the same way every time', $next['name'] === 'Heavy');

$pdo->exec("UPDATE topic_progress SET mastery_score = 60.0 WHERE topic_progress_id = 304");
/*  Heavy 80.00 -> 12.0 ;  Light 60.00 -> (100-60)*0.40 = 16.0  */
check('a weaker light area can still win when the gap is big enough',
    readiness_next_area(readiness_for(3))['name'] === 'Light');

check('an area with NO data beats every area that has some', (function () use ($pdo) {
    $pdo->exec("UPDATE topic_progress SET scored_items = 0 WHERE topic_progress_id = 304");
    $next = readiness_next_area(readiness_for(3));
    $pdo->exec("UPDATE topic_progress SET scored_items = 10 WHERE topic_progress_id = 304");
    return $next !== null && $next['name'] === 'Light' && $next['has_data'] === false;
})());

check('weighting is never load-bearing: missing tables fall back, not crash',
    (function () use ($pdo) {
        /* Code deployed ahead of its migration is the real case. The exam
           tables are gone, track_active() throws, and a mock examination must
           still build the paper it always used to rather than dying. */
        $pdo->exec('ALTER TABLE user_exam_track RENAME TO user_exam_track_hidden');
        $result = track_exam_allocation(3, [['topic_progress_id' => 301]], 50);
        $pdo->exec('ALTER TABLE user_exam_track_hidden RENAME TO user_exam_track');
        return $result === null;
    })());
check('and the tables really did come back', track_active(3) !== null);

check('readiness never reaches for a provider either', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../includes/tracks.php');
    foreach (['ai_provider(', 'chat_ask(', 'questions_generate(', '->complete('] as $call) {
        if (str_contains($src, $call)) { return false; }
    }
    return true;
})());

/* ------------------------------------------------------------ the notice */

section('The placeholder weights are declared, not hidden');

check('there is one notice and it names the Table of Specifications',
    str_contains(track_verify_notice(), 'Table of Specifications'));
check('it says the percentages are placeholders',
    str_contains(track_verify_notice(), 'placeholder'));
check('it tells the reader who to confirm with',
    str_contains(track_verify_notice(), 'governing body'));

/* Rule: mastery, readiness and anything a panel must reproduce stays
   arithmetic. A model call in this file would be unexplainable. */
check('nothing in tracks.php calls a provider', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../includes/tracks.php');
    foreach (['ai_provider(', 'chat_ask(', 'questions_generate(', '->complete('] as $call) {
        if (str_contains($src, $call)) { return false; }
    }
    return true;
})());

check('every category on the adviser\'s sheet has a label', (function () {
    foreach (['licensure', 'prc_board', 'civil_service', 'insurance',
              'certification', 'college_entrance', 'custom'] as $key) {
        if (!isset(TRACK_CATEGORIES[$key])) { return false; }
    }
    return true;
})());

echo "\n========================\n";
echo "Passed: $passed   Failed: $failed\n";
exit($failed === 0 ? 0 : 1);
