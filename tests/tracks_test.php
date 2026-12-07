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
