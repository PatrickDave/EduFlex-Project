<?php
/**
 * EduFlex — exam tracks.
 *
 * Revision sheet item 1, suggested by FEROLINO at the oral defense:
 *
 *   "Possible change to guide the user for licensing exam, CSC exams,
 *    Insurance commission, certification exam, UPCAT, Board Exam Reviewer,
 *    etc."
 *
 * A TRACK is one examination. Its SUBJECT AREAS are what a readiness score
 * will be weighted by and what a mock examination will draw items in
 * proportion to. Choosing one changes nothing about where questions come
 * from: they are still generated from the learner's own uploaded material,
 * and no official examination question is ever stored or shown.
 *
 * Everything here is arithmetic and SQL. There is no model call in this file
 * and there must never be one: a countdown or a weighting that a panel cannot
 * reproduce by hand is worth less than no number at all.
 *
 * SCOPING. A seeded track has created_by_user_id NULL and is readable by
 * everyone. A Custom track belongs to exactly one learner. Every function
 * that reads or writes a track takes $userId and filters on it in SQL, so a
 * crafted id cannot reach another learner's examination. See SCHEMA-NOTES.md
 * section 17.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

/* -------------------------------------------------------------------------
   Categories

   These map one to one onto the adviser's revision sheet, so the revision can
   be checked against it line by line. 'custom' is the sheet's "etc.": an
   examination nobody has coded is still usable, because the learner describes
   it themselves.
   ------------------------------------------------------------------------- */

const TRACK_CATEGORIES = [
    'licensure'        => 'Licensing examinations',
    'prc_board'        => 'Board examinations (PRC)',
    'civil_service'    => 'Civil Service (CSC)',
    'insurance'        => 'Insurance Commission',
    'certification'    => 'Professional certifications',
    'college_entrance' => 'College entrance',
    'custom'           => 'Your own examination',
];

/** A Custom track may not be absurd. Both ends matter: one area is not a
 *  weighting, and forty is somebody pasting a syllabus into the form. */
const TRACK_CUSTOM_MIN_AREAS = 2;
const TRACK_CUSTOM_MAX_AREAS = 12;
const TRACK_NAME_MAX         = 160;
const TRACK_AREA_NAME_MAX    = 160;

/** How far ahead a target date may be set. A date in 2099 is a typo. */
const TRACK_MAX_DAYS_AHEAD = 1095;   // three years

function track_category_label(string $category): string
{
    return TRACK_CATEGORIES[$category] ?? 'Other';
}

/**
 * The one sentence shown wherever a placeholder weight is displayed.
 *
 * ONE function, for the same reason subscription_cost_statement() is one: this
 * claim appears on the picker, on the track detail and in the readiness report
 * later, and three copies would be three chances to soften it by accident.
 *
 * Do not reword this into something vaguer. It is the difference between an
 * honest placeholder and a figure presented as fact.
 */
function track_verify_notice(): string
{
    return 'The subject areas are the published parts of this examination, '
         . 'but the percentages here are placeholders split evenly. EduFlex '
         . 'does not hold the official Table of Specifications. Confirm them '
         . 'with the governing body before relying on the weighting.';
}

/* -------------------------------------------------------------------------
   Reading tracks
   ------------------------------------------------------------------------- */

/**
 * Every track this learner may choose: the seeded ones plus their own.
 *
 * @return array<string, list<array<string,mixed>>> grouped by category, in
 *         the order TRACK_CATEGORIES declares
 */
function tracks_available(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT t.exam_track_id, t.slug, t.name, t.category, t.governing_body,
                t.description, t.item_format, t.to_verify, t.created_by_user_id,
                (SELECT COUNT(*) FROM exam_subject_area a
                  WHERE a.exam_track_id = t.exam_track_id) AS area_count
           FROM exam_track t
          WHERE t.created_by_user_id IS NULL OR t.created_by_user_id = ?
          ORDER BY t.name'
    );
    $stmt->execute([$userId]);

    $grouped = [];
    foreach (array_keys(TRACK_CATEGORIES) as $category) {
        $grouped[$category] = [];
    }
    foreach ($stmt->fetchAll() as $row) {
        $category = (string) $row['category'];
        if (!isset($grouped[$category])) {
            $grouped[$category] = [];   // a category added later, not yet named
        }
        $row['is_custom'] = $row['created_by_user_id'] !== null;
        $grouped[$category][] = $row;
    }
    return $grouped;
}

/**
 * One track, or null. Scoped: a seeded track, or one this learner owns.
 *
 * @return array<string,mixed>|null
 */
function track_get(int $trackId, int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT exam_track_id, slug, name, category, governing_body, description,
                item_format, time_limit_minutes, passing_score, to_verify,
                created_by_user_id
           FROM exam_track
          WHERE exam_track_id = ?
            AND (created_by_user_id IS NULL OR created_by_user_id = ?)
          LIMIT 1'
    );
    $stmt->execute([$trackId, $userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['is_custom'] = $row['created_by_user_id'] !== null;
    return $row;
}

/**
 * The subject areas of a track, heaviest first then by the seeded order.
 *
 * @return list<array<string,mixed>>
 */
function track_areas(int $trackId): array
{
    $stmt = db()->prepare(
        'SELECT subject_area_id, exam_track_id, name, weight_percent,
                to_verify, sort_order
           FROM exam_subject_area
          WHERE exam_track_id = ?
          ORDER BY sort_order, subject_area_id'
    );
    $stmt->execute([$trackId]);
    return $stmt->fetchAll();
}

/* -------------------------------------------------------------------------
   The countdown

   Pure arithmetic on whole days, computed from PHP's clock on both sides so
   it cannot disagree with itself. Rule 13: a window compared against a column
   default would be comparing a local date with a UTC one.
   ------------------------------------------------------------------------- */

/**
 * Days to the examination, and how to say it.
 *
 * @param ?string $date  Y-m-d, or null when the learner has not set one
 * @param ?string $today injected only by the tests; production passes null
 * @return array{days:int, label:string, band:string}|null
 */
function track_countdown(?string $date, ?string $today = null): ?array
{
    if ($date === null || trim($date) === '') {
        return null;
    }
    $target = date_create_immutable($date);
    $now    = date_create_immutable($today ?? date('Y-m-d'));
    if ($target === false || $now === false) {
        return null;
    }

    /* Whole days between two dates, not a difference of timestamps. An exam
       tomorrow morning and a clock reading 23:00 is still "1 day", and any
       hour-based arithmetic would call it 0. */
    $days = (int) $now->setTime(0, 0)->diff($target->setTime(0, 0))->format('%r%a');

    if ($days < 0) {
        $past = abs($days);
        return ['days' => $days, 'band' => 'past',
                'label' => $past === 1 ? 'Was yesterday' : "Was $past days ago"];
    }
    if ($days === 0) {
        return ['days' => 0, 'band' => 'today', 'label' => 'Today'];
    }
    if ($days === 1) {
        return ['days' => 1, 'band' => 'near', 'label' => 'Tomorrow'];
    }
    return [
        'days'  => $days,
        'band'  => $days <= 30 ? 'near' : 'far',
        'label' => "$days days to go",
    ];
}

/**
 * Is this a date a learner could sensibly be sitting an examination on?
 *
 * Returns null when it is fine, or the reason it is not. A separate function
 * because both choosing a track and editing the date afterwards need it, and
 * two copies of a validation rule is how one of them ends up laxer.
 */
function track_date_error(?string $date, ?string $today = null): ?string
{
    if ($date === null || trim($date) === '') {
        return null;   // optional: a learner may choose a track and decide later
    }
    $date = trim($date);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
        return 'Give the examination date as YYYY-MM-DD.';
    }
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    if (!checkdate($m, $d, $y)) {
        return 'That is not a real date.';
    }
    $count = track_countdown($date, $today);
    if ($count === null) {
        return 'That is not a real date.';
    }
    if ($count['days'] < 0) {
        return 'That date has already passed.';
    }
    if ($count['days'] > TRACK_MAX_DAYS_AHEAD) {
        return 'That date is more than three years away. Check the year.';
    }
    return null;
}

/* -------------------------------------------------------------------------
   What a learner has chosen
   ------------------------------------------------------------------------- */

/**
 * The tracks this learner is preparing for, active one first.
 *
 * @return list<array<string,mixed>>
 */
function track_user_list(int $userId, ?string $today = null): array
{
    $stmt = db()->prepare(
        'SELECT ut.user_exam_track_id, ut.exam_track_id, ut.target_exam_date,
                ut.is_active, t.name, t.category, t.governing_body, t.to_verify,
                t.created_by_user_id,
                (SELECT COUNT(*) FROM exam_subject_area a
                  WHERE a.exam_track_id = t.exam_track_id) AS area_count
           FROM user_exam_track ut
           JOIN exam_track t ON t.exam_track_id = ut.exam_track_id
          WHERE ut.user_id = ?
          ORDER BY ut.is_active DESC, t.name'
    );
    $stmt->execute([$userId]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $row['is_custom'] = $row['created_by_user_id'] !== null;
        $row['countdown'] = track_countdown(
            $row['target_exam_date'] === null ? null : (string) $row['target_exam_date'],
            $today
        );
        $rows[] = $row;
    }
    return $rows;
}

/**
 * The one track the dashboard, readiness and recommendations follow.
 *
 * @return array<string,mixed>|null
 */
function track_active(int $userId, ?string $today = null): ?array
{
    foreach (track_user_list($userId, $today) as $row) {
        if ((int) $row['is_active'] === 1) {
            return $row;
        }
    }
    return null;
}

/* -------------------------------------------------------------------------
   Choosing, editing and removing
   ------------------------------------------------------------------------- */

/** @return array{ok:bool, error:?string} */
function track_choose(int $userId, int $trackId, ?string $date, ?string $today = null): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m];

    if (track_get($trackId, $userId) === null) {
        return $fail('That examination is not available to you.');
    }
    $dateError = track_date_error($date, $today);
    if ($dateError !== null) {
        return $fail($dateError);
    }
    $date = ($date === null || trim($date) === '') ? null : trim($date);

    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT user_exam_track_id FROM user_exam_track
          WHERE user_id = ? AND exam_track_id = ? LIMIT 1'
    );
    $stmt->execute([$userId, $trackId]);
    $existing = $stmt->fetch();

    if ($existing) {
        $upd = $pdo->prepare(
            'UPDATE user_exam_track SET target_exam_date = ?
              WHERE user_exam_track_id = ? AND user_id = ?'
        );
        $upd->execute([$date, (int) $existing['user_exam_track_id'], $userId]);
    } else {
        /* created_at from PHP, not from the column default. Rule 13: SQLite's
           CURRENT_TIMESTAMP is UTC and date() is local, and these rows are
           compared against dates the learner typed. */
        $ins = $pdo->prepare(
            'INSERT INTO user_exam_track
                 (user_id, exam_track_id, target_exam_date, is_active, created_at)
             VALUES (?, ?, ?, 0, ?)'
        );
        $ins->execute([$userId, $trackId, $date, date('Y-m-d H:i:s')]);
    }

    /* The first track a learner chooses becomes the active one, so the
       dashboard has something to follow without a second decision. */
    if (track_active($userId, $today) === null) {
        track_set_active($userId, $trackId);
    }
    return ['ok' => true, 'error' => null];
}

/** @return array{ok:bool, error:?string} */
function track_set_active(int $userId, int $trackId): array
{
    $pdo  = db();
    $stmt = $pdo->prepare(
        'SELECT user_exam_track_id FROM user_exam_track
          WHERE user_id = ? AND exam_track_id = ? LIMIT 1'
    );
    $stmt->execute([$userId, $trackId]);
    if (!$stmt->fetch()) {
        return ['ok' => false, 'error' => 'You are not preparing for that examination.'];
    }

    /* Clear then set, both filtered by user_id. Exactly one active row per
       learner is an invariant the dashboard depends on. */
    $pdo->prepare('UPDATE user_exam_track SET is_active = 0 WHERE user_id = ?')
        ->execute([$userId]);
    $pdo->prepare(
        'UPDATE user_exam_track SET is_active = 1
          WHERE user_id = ? AND exam_track_id = ?'
    )->execute([$userId, $trackId]);

    return ['ok' => true, 'error' => null];
}

/** @return array{ok:bool, error:?string} */
function track_remove(int $userId, int $trackId): array
{
    $pdo = db();
    $was = track_active($userId);

    $del = $pdo->prepare(
        'DELETE FROM user_exam_track WHERE user_id = ? AND exam_track_id = ?'
    );
    $del->execute([$userId, $trackId]);
    if ($del->rowCount() === 0) {
        return ['ok' => false, 'error' => 'You are not preparing for that examination.'];
    }

    /* Removing the active one must not leave a learner with tracks and no
       active track, which would silently empty the dashboard. */
    if ($was !== null && (int) $was['exam_track_id'] === $trackId) {
        $next = track_user_list($userId);
        if ($next !== []) {
            track_set_active($userId, (int) $next[0]['exam_track_id']);
        }
    }
    return ['ok' => true, 'error' => null];
}

/* -------------------------------------------------------------------------
   Custom tracks

   The sheet's "etc." A learner, or a review centre, describes an examination
   EduFlex has never heard of. Weights are split evenly and flagged, exactly
   as the seeded ones are, because a learner guessing is no more authoritative
   than a developer guessing.
   ------------------------------------------------------------------------- */

/** @return array{ok:bool, error:?string, track_id:?int} */
function track_create_custom(int $userId, string $name, array $areaNames): array
{
    $fail = static fn(string $m): array =>
        ['ok' => false, 'error' => $m, 'track_id' => null];

    $name = trim($name);
    if ($name === '') {
        return $fail('Give the examination a name.');
    }
    if (mb_strlen($name) > TRACK_NAME_MAX) {
        return $fail('That name is too long.');
    }

    /* Trim, drop blanks, drop duplicates case-insensitively. A learner who
       types the same area twice would otherwise get two rows that split the
       weighting between them. */
    $clean = [];
    $seen  = [];
    foreach ($areaNames as $area) {
        $area = trim((string) $area);
        if ($area === '') {
            continue;
        }
        if (mb_strlen($area) > TRACK_AREA_NAME_MAX) {
            return $fail('One of the subject areas is too long.');
        }
        $key = mb_strtolower($area);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $clean[]    = $area;
    }

    if (count($clean) < TRACK_CUSTOM_MIN_AREAS) {
        return $fail('Give at least ' . TRACK_CUSTOM_MIN_AREAS
            . ' subject areas, or the weighting means nothing.');
    }
    if (count($clean) > TRACK_CUSTOM_MAX_AREAS) {
        return $fail('That is more than ' . TRACK_CUSTOM_MAX_AREAS
            . ' subject areas. Group them.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            'INSERT INTO exam_track
                 (slug, name, category, governing_body, description, item_format,
                  to_verify, created_by_user_id, created_at)
             VALUES (NULL, ?, ?, ?, ?, ?, 1, ?, ?)'
        );
        $ins->execute([
            $name,
            'custom',
            '',
            'Created by the learner.',
            'multiple_choice_4',
            $userId,
            date('Y-m-d H:i:s'),
        ]);
        $trackId = (int) $pdo->lastInsertId();

        /* Even weights, to two decimals, with the rounding remainder given to
           the first area so the set sums to exactly 100.00 rather than 99.99.
           A readiness score divided by 99.99 is not wrong enough to notice and
           not right enough to defend. */
        $count = count($clean);
        $each  = floor(10000 / $count) / 100;
        $first = round(100 - ($each * ($count - 1)), 2);

        $area = $pdo->prepare(
            'INSERT INTO exam_subject_area
                 (exam_track_id, name, weight_percent, to_verify, sort_order)
             VALUES (?, ?, ?, 1, ?)'
        );
        foreach ($clean as $i => $areaName) {
            $area->execute([$trackId, $areaName, $i === 0 ? $first : $each, $i + 1]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('EduFlex track_create_custom failed: ' . $e->getMessage());
        return $fail('That examination could not be saved.');
    }

    return ['ok' => true, 'error' => null, 'track_id' => $trackId];
}

/** @return array{ok:bool, error:?string} */
function track_delete_custom(int $userId, int $trackId): array
{
    /* Only a track this learner created. A seeded track is shared, and
       deleting one would take it away from everybody. */
    $stmt = db()->prepare(
        'DELETE FROM exam_track WHERE exam_track_id = ? AND created_by_user_id = ?'
    );
    $stmt->execute([$trackId, $userId]);

    return $stmt->rowCount() === 0
        ? ['ok' => false, 'error' => 'That is not one of your own examinations.']
        : ['ok' => true, 'error' => null];
}

/* =========================================================================
   TOPIC TO SUBJECT AREA MAPPING

   A detected topic is a phrase out of the learner's own reviewer, such as
   "Set Theory Basics". A subject area is part of an examination, such as
   "Numerical Ability". Readiness and a weighted mock examination both need to
   know which topic belongs to which area.

   THIS IS NOT A MODEL CALL, and it must never become one. Three reasons:

     - Topic detection already costs quota and the brief says to leave those
       guards alone. A second provider call per upload would double the bill
       for a judgement a panel should be able to check by hand.
     - It would be unexplainable. "Why is Venn Diagrams under Numerical
       Ability?" has an answer here: the two names share a word, and the
       learner can see the score.
     - It would be unreliable in exactly the cases that matter, because the
       learner can always correct it anyway.

   So it is word overlap, and the honest part is the threshold: below it,
   nothing is guessed and the topic is left for the learner to place.
   ========================================================================= */

/** Words that carry no meaning for matching a subject name. */
const TOPIC_MAP_STOPWORDS = [
    'and', 'or', 'of', 'the', 'a', 'an', 'in', 'on', 'for', 'to', 'with',
    'its', 'their', 'into', 'from', 'by', 'at', 'as', 'is', 'are',
];

/**
 * How confident the match must be before EduFlex writes it down.
 *
 * 0.5 means half the words of the SHORTER of the two names appear in the
 * other. "Numerical Ability" against "Numerical Reasoning and Data" scores
 * exactly 0.5 and maps; "Set Theory Basics" against "Mathematics" scores 0
 * and is left unassigned, which is the right answer rather than a guess.
 */
const TOPIC_MAP_MIN_SCORE = 0.5;

/**
 * A name reduced to its meaningful words.
 *
 * @return list<string>
 */
function topic_map_tokens(string $name): array
{
    $name = mb_strtolower(trim($name));
    // Anything that is not a letter or digit is a separator, so "Self-Directed"
    // and "Self Directed" are the same two words.
    $name = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name);

    $tokens = [];
    foreach (preg_split('/\s+/u', trim($name)) ?: [] as $token) {
        if ($token === '' || in_array($token, TOPIC_MAP_STOPWORDS, true)) {
            continue;
        }
        $tokens[$token] = true;   // a word counts once however often it is written
    }
    return array_keys($tokens);
}

/**
 * How well two names match, 0.0 to 1.0.
 *
 * The fraction of the SHORTER name's words that also appear in the longer
 * one. Using the shorter as the denominator is what lets a four-word topic
 * match a two-word subject area; dividing by the union instead would punish
 * a topic for being descriptive.
 */
function topic_map_score(string $topicName, string $areaName): float
{
    $topic = topic_map_tokens($topicName);
    $area  = topic_map_tokens($areaName);
    if ($topic === [] || $area === []) {
        return 0.0;
    }
    $shared = count(array_intersect($topic, $area));
    if ($shared === 0) {
        return 0.0;
    }
    return round($shared / min(count($topic), count($area)), 4);
}

/**
 * The best subject area for a topic, or null when nothing is good enough.
 *
 * @param list<array<string,mixed>> $areas from track_areas()
 * @return array{subject_area_id:int, name:string, score:float}|null
 */
function topic_map_suggest(string $topicName, array $areas): ?array
{
    $best = null;
    foreach ($areas as $area) {
        $score = topic_map_score($topicName, (string) $area['name']);
        if ($score < TOPIC_MAP_MIN_SCORE) {
            continue;
        }
        /* Strictly greater, so a tie keeps the FIRST area in sort order.
           Deterministic beats arbitrary: the same reviewer must map the same
           way every time it is read. */
        if ($best === null || $score > $best['score']) {
            $best = [
                'subject_area_id' => (int) $area['subject_area_id'],
                'name'            => (string) $area['name'],
                'score'           => $score,
            ];
        }
    }
    return $best;
}

/**
 * Map this learner's unmapped topics against a track.
 *
 * Never touches a mapping the learner made by hand. An automatic suggestion
 * overwriting a correction would undo their work on the next upload, and they
 * would have no way of knowing why.
 *
 * @return array{ok:bool, mapped:int, skipped:int, error:?string}
 */
function topic_map_auto(int $userId, ?int $trackId = null): array
{
    $fail = static fn(string $m): array =>
        ['ok' => false, 'mapped' => 0, 'skipped' => 0, 'error' => $m];

    if ($trackId === null) {
        $active = track_active($userId);
        if ($active === null) {
            return $fail('Choose an examination first.');
        }
        $trackId = (int) $active['exam_track_id'];
    }
    if (track_get($trackId, $userId) === null) {
        return $fail('That examination is not available to you.');
    }

    $areas = track_areas($trackId);
    if ($areas === []) {
        return $fail('That examination has no subject areas yet.');
    }

    /* Topics this learner owns that are not already placed. The LEFT JOIN is
       what keeps a learner's own correction, and a previous automatic mapping,
       from being redone. */
    $stmt = db()->prepare(
        'SELECT tp.topic_progress_id, tp.topic_name
           FROM topic_progress tp
      LEFT JOIN topic_subject_area m ON m.topic_progress_id = tp.topic_progress_id
          WHERE tp.user_id = ? AND m.topic_progress_id IS NULL
          ORDER BY tp.topic_progress_id'
    );
    $stmt->execute([$userId]);
    $topics = $stmt->fetchAll();

    $mapped  = 0;
    $skipped = 0;
    $insert  = db()->prepare(
        'INSERT INTO topic_subject_area
             (topic_progress_id, subject_area_id, mapped_by, mapped_at)
         VALUES (?, ?, ?, ?)'
    );

    foreach ($topics as $topic) {
        $best = topic_map_suggest((string) $topic['topic_name'], $areas);
        if ($best === null) {
            $skipped++;
            continue;
        }
        try {
            /* mapped_at from PHP, not the column default. Rule 13. */
            $insert->execute([
                (int) $topic['topic_progress_id'],
                $best['subject_area_id'],
                'auto',
                date('Y-m-d H:i:s'),
            ]);
            $mapped++;
        } catch (Throwable $e) {
            error_log('EduFlex topic_map_auto row failed: ' . $e->getMessage());
            $skipped++;
        }
    }

    return ['ok' => true, 'mapped' => $mapped, 'skipped' => $skipped, 'error' => null];
}

/**
 * The learner places a topic by hand, or clears it.
 *
 * Scoped twice over: the topic must be theirs, and the subject area must
 * belong to a track they can see. Either check alone would leave a crafted
 * POST able to file somebody else's topic.
 *
 * @return array{ok:bool, error:?string}
 */
function topic_map_set(int $userId, int $topicProgressId, ?int $subjectAreaId): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m];

    $stmt = db()->prepare(
        'SELECT topic_progress_id FROM topic_progress
          WHERE topic_progress_id = ? AND user_id = ? LIMIT 1'
    );
    $stmt->execute([$topicProgressId, $userId]);
    if (!$stmt->fetch()) {
        return $fail('That topic is not yours.');
    }

    $pdo = db();

    /* VALIDATE BEFORE DELETING. The first version cleared the old mapping and
       then checked whether the new subject area was allowed, so a refused
       request still destroyed a correct mapping the learner had made by hand.
       A POST naming somebody else's area was enough to do it. The test
       "learner 1's own mapping survived that attempt" is what caught it. */
    if ($subjectAreaId !== null) {
        $area = $pdo->prepare(
            'SELECT a.subject_area_id
               FROM exam_subject_area a
               JOIN exam_track t ON t.exam_track_id = a.exam_track_id
              WHERE a.subject_area_id = ?
                AND (t.created_by_user_id IS NULL OR t.created_by_user_id = ?)
              LIMIT 1'
        );
        $area->execute([$subjectAreaId, $userId]);
        if (!$area->fetch()) {
            return $fail('That subject area is not available to you.');
        }
    }

    $pdo->prepare('DELETE FROM topic_subject_area WHERE topic_progress_id = ?')
        ->execute([$topicProgressId]);

    if ($subjectAreaId === null) {
        return ['ok' => true, 'error' => null];   // cleared on purpose
    }

    $pdo->prepare(
        'INSERT INTO topic_subject_area
             (topic_progress_id, subject_area_id, mapped_by, mapped_at)
         VALUES (?, ?, ?, ?)'
    )->execute([$topicProgressId, $subjectAreaId, 'learner', date('Y-m-d H:i:s')]);

    return ['ok' => true, 'error' => null];
}

/**
 * Every topic this learner has, grouped by subject area of one track.
 *
 * The last group is always "Unassigned", and it is deliberately not hidden
 * when empty elsewhere in the interface: a topic nobody has placed is a topic
 * that counts towards no subject area, and that is worth seeing.
 *
 * @return array{areas:list<array<string,mixed>>, unassigned:list<array<string,mixed>>}
 */
function topic_map_overview(int $userId, int $trackId): array
{
    $areas  = track_areas($trackId);
    $byArea = [];
    foreach ($areas as $area) {
        $area['topics'] = [];
        $byArea[(int) $area['subject_area_id']] = $area;
    }

    $stmt = db()->prepare(
        'SELECT tp.topic_progress_id, tp.topic_name, tp.mastery_score,
                tp.scored_items, lr.title AS resource_title,
                m.subject_area_id, m.mapped_by
           FROM topic_progress tp
           JOIN learning_resource lr ON lr.resource_id = tp.resource_id
      LEFT JOIN topic_subject_area m ON m.topic_progress_id = tp.topic_progress_id
          WHERE tp.user_id = ?
          ORDER BY tp.topic_name'
    );
    $stmt->execute([$userId]);

    $unassigned = [];
    foreach ($stmt->fetchAll() as $row) {
        $areaId = $row['subject_area_id'] === null ? 0 : (int) $row['subject_area_id'];
        if ($areaId !== 0 && isset($byArea[$areaId])) {
            $byArea[$areaId]['topics'][] = $row;
        } else {
            /* Either unmapped, or mapped to an area of a DIFFERENT track.
               Showing it as unassigned here is correct: against this
               examination, it is. */
            $unassigned[] = $row;
        }
    }

    return ['areas' => array_values($byArea), 'unassigned' => $unassigned];
}

/* =========================================================================
   WEIGHTING AND READINESS

   Both are arithmetic, and both must stay arithmetic. The mastery model is
   defensible to a panel because anyone can reproduce it on paper; a readiness
   score produced by a model call would throw that away for no gain.
   ========================================================================= */

/**
 * Split a whole number across weights, losing nothing.
 *
 * Largest remainder: give everyone their floor, then hand the leftovers to
 * whoever was rounded down hardest. Plain rounding would lose or invent
 * questions, and a 50-question examination that produces 49 is a defect
 * somebody will notice on the day.
 *
 * Ties go to the earlier key, so the same inputs always give the same answer.
 *
 * @param array<array-key, float> $weights
 * @return array<array-key, int> same keys, summing to exactly $total
 */
function track_allocate(int $total, array $weights): array
{
    $sum = 0.0;
    foreach ($weights as $w) {
        $sum += max(0.0, (float) $w);
    }
    $out = [];
    foreach ($weights as $key => $_) {
        $out[$key] = 0;
    }
    if ($total <= 0 || $sum <= 0.0) {
        return $out;
    }

    $remainders = [];
    $given      = 0;
    foreach ($weights as $key => $w) {
        $exact      = ($total * max(0.0, (float) $w)) / $sum;
        $floor      = (int) floor($exact);
        $out[$key]  = $floor;
        $given     += $floor;
        $remainders[$key] = $exact - $floor;
    }

    /* arsort keeps the original order among equal remainders in PHP 8, which
       is what makes this reproducible rather than merely correct. */
    arsort($remainders);
    foreach (array_keys($remainders) as $key) {
        if ($given >= $total) {
            break;
        }
        $out[$key]++;
        $given++;
    }
    return $out;
}

/**
 * Which subject area each of these topics belongs to, for one track.
 *
 * @param list<array<string,mixed>> $topics rows carrying topic_progress_id
 * @return array<int,int> topic_progress_id => subject_area_id
 */
function track_topic_areas(int $userId, int $trackId, array $topics): array
{
    $ids = [];
    foreach ($topics as $topic) {
        $ids[] = (int) $topic['topic_progress_id'];
    }
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));

    /* Joined back through topic_progress on user_id AND through exam_track on
       the chosen track, so a mapping made against a different examination, or
       belonging to somebody else, cannot leak in. */
    $stmt = db()->prepare(
        "SELECT m.topic_progress_id, m.subject_area_id
           FROM topic_subject_area m
           JOIN topic_progress tp ON tp.topic_progress_id = m.topic_progress_id
           JOIN exam_subject_area a ON a.subject_area_id = m.subject_area_id
          WHERE tp.user_id = ? AND a.exam_track_id = ?
            AND m.topic_progress_id IN ($in)"
    );
    $stmt->execute(array_merge([$userId, $trackId], $ids));

    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(int) $row['topic_progress_id']] = (int) $row['subject_area_id'];
    }
    return $out;
}

/**
 * How many questions each topic owes a weighted examination.
 *
 * Two allocations, not one. The examination's total is split across SUBJECT
 * AREAS by their weights, and each area's share is then split evenly across
 * the topics sitting under it. Splitting straight across topics would let an
 * area with six topics quietly outweigh one with two, which is the opposite
 * of what a Table of Specifications says.
 *
 * An area with no topics of the learner's is dropped and its weight shared
 * among the areas that do have some. Otherwise a learner who has only
 * uploaded material on two of four areas would get an examination half the
 * length they asked for.
 *
 * Returns null when there is nothing to weight by, and the caller then keeps
 * its existing even split. Null is not a failure: it is a learner who has not
 * chosen an examination yet, and they must not be worse off for it.
 *
 * @param list<array<string,mixed>> $topics from assess_topics()
 * @return array{shares:array<int,int>, areas:list<array<string,mixed>>,
 *               unmapped:int, track:array<string,mixed>}|null
 */
function track_exam_allocation(int $userId, array $topics, int $total): ?array
{
    /* Any database trouble at all falls back to the even split rather than
       taking the examination down with it.
     *
     * The case that proved this necessary: code deployed ahead of its
     * migration. The exam tables are missing, track_active() throws, and
     * every mock examination dies with a PDOException instead of quietly
     * building the paper it always used to. A test fixture without the
     * tables hit it first, which is the same fault wearing a smaller hat.
     *
     * Weighting is an enhancement. It must never be load-bearing. */
    try {
        return track_exam_allocation_inner($userId, $topics, $total);
    } catch (Throwable $e) {
        error_log('EduFlex exam weighting unavailable, using an even split: '
            . $e->getMessage());
        return null;
    }
}

/** @see track_exam_allocation() */
function track_exam_allocation_inner(int $userId, array $topics, int $total): ?array
{
    if ($topics === [] || $total <= 0) {
        return null;
    }
    $active = track_active($userId);
    if ($active === null) {
        return null;
    }
    $trackId = (int) $active['exam_track_id'];
    $areas   = track_areas($trackId);
    if ($areas === []) {
        return null;
    }

    $topicArea = track_topic_areas($userId, $trackId, $topics);
    if ($topicArea === []) {
        return null;   // nothing mapped yet: an even split is still honest
    }

    /* Group the topics under their areas, keeping the caller's order, which
       is weakest mastery first. */
    $byArea   = [];
    $unmapped = 0;
    foreach ($topics as $topic) {
        $tid = (int) $topic['topic_progress_id'];
        if (!isset($topicArea[$tid])) {
            $unmapped++;
            continue;
        }
        $byArea[$topicArea[$tid]][] = $tid;
    }
    if ($byArea === []) {
        return null;
    }

    $weights = [];
    foreach ($areas as $area) {
        $aid = (int) $area['subject_area_id'];
        if (isset($byArea[$aid])) {
            $weights[$aid] = (float) $area['weight_percent'];
        }
    }
    $perArea = track_allocate($total, $weights);

    $shares  = [];
    $summary = [];
    foreach ($areas as $area) {
        $aid = (int) $area['subject_area_id'];
        if (!isset($byArea[$aid])) {
            continue;
        }
        $topicIds = $byArea[$aid];
        $even     = array_fill_keys($topicIds, 1.0);
        $within   = track_allocate($perArea[$aid], $even);
        foreach ($within as $tid => $n) {
            $shares[$tid] = $n;
        }
        $summary[] = [
            'subject_area_id' => $aid,
            'name'            => (string) $area['name'],
            'weight_percent'  => (float) $area['weight_percent'],
            'questions'       => $perArea[$aid],
            'topics'          => count($topicIds),
        ];
    }

    /* Topics with no area get nothing in a weighted examination. The screen
       says how many, and links to the mapping, rather than dropping them in
       silence. */
    foreach ($topics as $topic) {
        $tid = (int) $topic['topic_progress_id'];
        if (!isset($shares[$tid])) {
            $shares[$tid] = 0;
        }
    }

    return ['shares' => $shares, 'areas' => $summary,
            'unmapped' => $unmapped, 'track' => $active];
}

/* -------------------------------------------------------------------------
   Exam readiness
   ------------------------------------------------------------------------- */

/**
 * How ready this learner is for their examination.
 *
 *   areaMastery = SUM(mastery_i * scored_i) / SUM(scored_i)
 *   readiness   = SUM(weight_a * areaMastery_a) / SUM(weight_a)
 *
 * over the areas that HAVE data, and nothing else.
 *
 * Two decisions worth defending, both of which a panel may ask about:
 *
 * WEIGHTED BY SCORED ITEMS, not a plain average of topic mastery. A topic
 * answered twenty times says more about an area than one answered five
 * times. It also happens to neutralise the duplicate-topic problem recorded
 * at the top of SCHEMA-NOTES.md: the same topic found in two uploads is two
 * rows, and a weighted mean handles that correctly where a plain mean would
 * count it twice.
 *
 * AREAS UNDER THE FLOOR ARE EXCLUDED, not counted as zero. Counting them as
 * zero would say a learner who has not started an area is BAD at it, which
 * is a different claim and a false one. They are reported as "No data" and
 * the coverage figure says how much of the examination the score actually
 * speaks for. A readiness of 72 covering 40 percent of the paper is a very
 * different thing from 72 covering all of it, and the screen says which.
 *
 * @return array{ok:bool, error:?string, readiness:?float, band:string,
 *               coverage:float, areas:list<array<string,mixed>>,
 *               track:?array<string,mixed>, unmapped:int}
 */
function readiness_for(int $userId, ?int $trackId = null): array
{
    $empty = static fn(string $m): array => [
        'ok' => false, 'error' => $m, 'readiness' => null, 'band' => 'none',
        'coverage' => 0.0, 'areas' => [], 'track' => null, 'unmapped' => 0,
    ];

    $active = $trackId === null
        ? track_active($userId)
        : (track_get($trackId, $userId) === null ? null : track_active($userId));
    if ($active === null) {
        return $empty('Choose an examination first.');
    }
    $trackId = (int) $active['exam_track_id'];
    $areas   = track_areas($trackId);
    if ($areas === []) {
        return $empty('That examination has no subject areas yet.');
    }

    $stmt = db()->prepare(
        'SELECT m.subject_area_id, tp.topic_progress_id, tp.topic_name,
                tp.mastery_score, tp.scored_items
           FROM topic_progress tp
           JOIN topic_subject_area m ON m.topic_progress_id = tp.topic_progress_id
           JOIN exam_subject_area a ON a.subject_area_id = m.subject_area_id
          WHERE tp.user_id = ? AND a.exam_track_id = ?'
    );
    $stmt->execute([$userId, $trackId]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int) $row['subject_area_id']][] = $row;
    }

    $out            = [];
    $weightedSum    = 0.0;
    $weightWithData = 0.0;
    $weightTotal    = 0.0;

    foreach ($areas as $area) {
        $aid    = (int) $area['subject_area_id'];
        $weight = (float) $area['weight_percent'];
        $weightTotal += $weight;

        $topics  = $rows[$aid] ?? [];
        $scored  = 0;
        $product = 0.0;
        foreach ($topics as $topic) {
            $items    = (int) $topic['scored_items'];
            $scored  += $items;
            $product += ((float) $topic['mastery_score']) * $items;
        }

        $hasData = $scored >= MASTERY_MIN_ITEMS;
        $mastery = $hasData && $scored > 0 ? round($product / $scored, 2) : null;

        if ($hasData) {
            $weightedSum    += $weight * (float) $mastery;
            $weightWithData += $weight;
        }

        $out[] = [
            'subject_area_id' => $aid,
            'name'            => (string) $area['name'],
            'weight_percent'  => $weight,
            'topics'          => count($topics),
            'scored_items'    => $scored,
            'mastery'         => $mastery,
            'band'            => mastery_band($mastery, $scored),
            'has_data'        => $hasData,
        ];
    }

    $readiness = $weightWithData > 0.0
        ? round($weightedSum / $weightWithData, 2)
        : null;

    /* How much of the paper this score actually speaks for. */
    $coverage = $weightTotal > 0.0
        ? round(($weightWithData / $weightTotal) * 100, 2)
        : 0.0;

    /* Topics of this learner's that belong to no area of this examination.
       They contribute to nothing here, which is worth saying out loud. */
    $un = db()->prepare(
        'SELECT COUNT(*)
           FROM topic_progress tp
      LEFT JOIN topic_subject_area m ON m.topic_progress_id = tp.topic_progress_id
      LEFT JOIN exam_subject_area a ON a.subject_area_id = m.subject_area_id
                                   AND a.exam_track_id = ?
          WHERE tp.user_id = ? AND a.subject_area_id IS NULL'
    );
    $un->execute([$trackId, $userId]);

    return [
        'ok'        => true,
        'error'     => null,
        'readiness' => $readiness,
        'band'      => mastery_band($readiness, $readiness === null ? 0 : MASTERY_MIN_ITEMS),
        'coverage'  => $coverage,
        'areas'     => $out,
        'track'     => $active,
        'unmapped'  => (int) $un->fetchColumn(),
    ];
}

/**
 * Which subject area to study next: the weakest, with heavy areas first.
 *
 * Priority is (100 - mastery) * weight, so a 60 in an area worth a quarter of
 * the paper beats a 55 in one worth a twentieth. An area with no data is the
 * strongest candidate of all, because a learner cannot be ready for a part of
 * the examination they have never touched.
 *
 * @return array<string,mixed>|null
 */
function readiness_next_area(array $readiness): ?array
{
    if (!$readiness['ok'] || $readiness['areas'] === []) {
        return null;
    }
    $best  = null;
    $score = -1.0;
    foreach ($readiness['areas'] as $area) {
        /* No data first, and among those the heaviest. The +100 keeps every
           untouched area above every touched one without a second pass. */
        $priority = $area['has_data']
            ? (100.0 - (float) $area['mastery']) * ((float) $area['weight_percent'] / 100.0)
            : 100.0 + (float) $area['weight_percent'];

        if ($priority > $score) {
            $score = $priority;
            $best  = $area;
        }
    }
    return $best;
}
