<?php
/**
 * EduFlex — starter materials.
 *
 * Patrick's suggestion, 7 December 2026: ship a reviewer or two for each kind
 * of examination so a learner can practise on the day they sign up, instead of
 * meeting "No data" on every subject area until they find a document of their
 * own.
 *
 * A starter material is rows, not a file. The text lives in `starter_chunk`,
 * which is the same shape `resource_chunk` already stores extracted text in,
 * so adopting one is a copy and nothing more.
 *
 * ADOPTING ONE COSTS ZERO PROVIDER CALLS. No upload, no extraction, no topic
 * detection: the topics are written down ahead of time with their subject area
 * already attached. Practising on it afterwards costs the same one call per
 * set of eight that any material does. Nothing in this file may ever reach for
 * a provider, and `tests/starters_test.php` asserts it.
 *
 * WHAT MAY BE SHIPPED. Nothing copied from a commercial reviewer, ever. Only
 * text the project may lawfully distribute: works of the Government of the
 * Philippines, openly licensed material with attribution, or prose the team
 * wrote. `source_note` and `licence_note` are shown on screen, and they are
 * the answer when a panelist asks where this came from. See SCHEMA-NOTES.md 18.
 *
 * The copy belongs to the learner once made. They can delete it like any other
 * material, and deleting it does not touch the starter everyone else adopts
 * from.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

/**
 * storage_path is NOT NULL and a starter material has no file.
 *
 * A marker rather than an empty string. Both deletion sites guard with
 * is_file() so neither would touch anything, but an empty path resolves to
 * the project root, and a reader finding that in the database would have to
 * work out why. This says why.
 */
const STARTER_NO_FILE = '(starter material, no file)';

/** Written into extract_engine, so a starter copy is identifiable in SQL. */
const STARTER_ENGINE = 'starter';

/**
 * The starter materials offered for one examination.
 *
 * `adopted_resource_id` is the learner's own copy when they already have one,
 * so the screen can say "already added" rather than letting them take a
 * second.
 *
 * @return list<array<string,mixed>>
 */
function starters_for_track(int $trackId, int $userId): array
{
    $stmt = db()->prepare(
        'SELECT sm.starter_material_id, sm.slug, sm.title, sm.summary,
                sm.source_note, sm.licence_note, sm.to_verify,
                (SELECT COUNT(*) FROM starter_chunk sc
                  WHERE sc.starter_material_id = sm.starter_material_id) AS chunk_count,
                (SELECT COUNT(*) FROM starter_topic st
                  WHERE st.starter_material_id = sm.starter_material_id) AS topic_count,
                (SELECT MIN(lr.resource_id) FROM learning_resource lr
                  WHERE lr.user_id = ?
                    AND lr.starter_material_id = sm.starter_material_id) AS adopted_resource_id
           FROM starter_material sm
          WHERE sm.exam_track_id = ?
          ORDER BY sm.sort_order, sm.starter_material_id'
    );
    $stmt->execute([$userId, $trackId]);
    return $stmt->fetchAll();
}

/**
 * One starter material, or null.
 *
 * @return array<string,mixed>|null
 */
function starter_get(int $starterId): ?array
{
    $stmt = db()->prepare(
        'SELECT starter_material_id, slug, exam_track_id, title, summary,
                source_note, licence_note, to_verify
           FROM starter_material WHERE starter_material_id = ? LIMIT 1'
    );
    $stmt->execute([$starterId]);
    return $stmt->fetch() ?: null;
}

/**
 * Give this learner their own copy of a starter material.
 *
 * Everything in one transaction. A half-copied material, with chunks but no
 * topics, would look like a broken upload and there would be no obvious way
 * to tell it apart from one.
 *
 * @return array{ok:bool, error:?string, resource_id:?int, topics:int}
 */
function starter_adopt(int $userId, int $starterId): array
{
    $fail = static fn(string $m): array =>
        ['ok' => false, 'error' => $m, 'resource_id' => null, 'topics' => 0];

    $starter = starter_get($starterId);
    if ($starter === null) {
        return $fail('That starter material does not exist.');
    }

    /* One copy each. Two would double every topic towards mastery and the
       learner would have no idea why their readiness had moved. */
    $already = db()->prepare(
        'SELECT resource_id FROM learning_resource
          WHERE user_id = ? AND starter_material_id = ? LIMIT 1'
    );
    $already->execute([$userId, $starterId]);
    if ($already->fetch()) {
        return $fail('That material is already in your library.');
    }

    $chunks = db()->prepare(
        'SELECT chunk_index, content, word_count FROM starter_chunk
          WHERE starter_material_id = ? ORDER BY chunk_index'
    );
    $chunks->execute([$starterId]);
    $rows = $chunks->fetchAll();
    if ($rows === []) {
        return $fail('That starter material has no text yet.');
    }

    $topics = db()->prepare(
        'SELECT topic_name, subject_area_id FROM starter_topic
          WHERE starter_material_id = ? ORDER BY sort_order, starter_topic_id'
    );
    $topics->execute([$starterId]);
    $topicRows = $topics->fetchAll();

    $characters = 0;
    foreach ($rows as $row) {
        $characters += mb_strlen((string) $row['content']);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        /* processing_status is 'processed' from the start: there is nothing
           left to extract, and anything less would hide it from the screens
           that only list processed material. */
        $pdo->prepare(
            'INSERT INTO learning_resource
                 (user_id, title, file_type, storage_path, processing_status,
                  original_name, file_size, char_count, chunk_count,
                  extract_engine, processed_at, uploaded_at, starter_material_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $userId,
            (string) $starter['title'],
            'txt',
            STARTER_NO_FILE,
            'processed',
            (string) $starter['slug'] . '.txt',
            $characters,
            $characters,
            count($rows),
            STARTER_ENGINE,
            date('Y-m-d H:i:s'),
            date('Y-m-d H:i:s'),
            $starterId,
        ]);
        $resourceId = (int) $pdo->lastInsertId();

        $insertChunk = $pdo->prepare(
            'INSERT INTO resource_chunk (resource_id, chunk_index, content, word_count, created_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($rows as $row) {
            $insertChunk->execute([
                $resourceId,
                (int) $row['chunk_index'],
                (string) $row['content'],
                (int) $row['word_count'],
                date('Y-m-d H:i:s'),
            ]);
        }

        $insertTopic = $pdo->prepare(
            'INSERT INTO topic_progress
                 (user_id, resource_id, topic_name, mastery_score, weakness_priority, scored_items)
             VALUES (?, ?, ?, 0, ?, 0)'
        );
        $insertMap = $pdo->prepare(
            'INSERT INTO topic_subject_area
                 (topic_progress_id, subject_area_id, mapped_by, mapped_at)
             VALUES (?, ?, ?, ?)'
        );

        $made = 0;
        foreach ($topicRows as $topic) {
            $insertTopic->execute([$userId, $resourceId, (string) $topic['topic_name'], 'none']);

            /* Captured HERE, immediately, and not read inline further down.
               Reading it after the mapping insert would depend on whether the
               driver updates it for a table with no AUTO_INCREMENT: MySQL
               does not, SQLite does. Correct today either way, and a trap for
               whoever adds a statement between the two. */
            $topicId = (int) $pdo->lastInsertId();
            $made++;

            /* The subject area comes with the topic, which is the whole point:
               a learner who adopts one sees a readiness figure immediately
               rather than a list of unassigned topics. 'starter' rather than
               'auto', so topic_map_auto() leaves it alone and the learner can
               still move it. */
            if ($topic['subject_area_id'] !== null) {
                $insertMap->execute([
                    $topicId,
                    (int) $topic['subject_area_id'],
                    'starter',
                    date('Y-m-d H:i:s'),
                ]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('EduFlex starter_adopt failed: ' . $e->getMessage());
        return $fail('That material could not be added. Nothing was changed.');
    }

    return ['ok' => true, 'error' => null, 'resource_id' => $resourceId, 'topics' => $made];
}

/**
 * Is this resource a copy of a starter material?
 *
 * The screens use it to show where a material came from, so a learner is
 * never left wondering why a document they do not remember uploading is in
 * their library.
 */
function starter_is_copy(array $resource): bool
{
    return isset($resource['starter_material_id']) && $resource['starter_material_id'] !== null;
}

/**
 * What to say when the chosen examination has no ready-made reviewer.
 *
 * Every examination EduFlex NAMES has one covering each of its subject areas.
 * The three that do not are the generic shapes, lic-generic, prc-board-review
 * and cert-generic, together with any track a learner described themselves:
 * those exist precisely so somebody can pick a shape for an examination
 * EduFlex does not know, and a "generic licensure primer" would be padding
 * rather than revision material.
 *
 * Saying nothing was the first version, and it is worse than this sentence. A
 * learner who sees a ready-made reviewer on one examination and a blank space
 * on another reads the blank as a page that failed to load.
 */
function starter_none_notice(array $track): string
{
    $generic = ['lic-generic', 'prc-board-review', 'cert-generic'];
    $slug    = (string) ($track['slug'] ?? '');

    if ($slug === '' || in_array($slug, $generic, true)) {
        return 'EduFlex has no ready-made reviewer for this examination, because '
             . 'this track is a shape you fill in yourself rather than one '
             . 'particular examination. Upload your own reviewer or handouts under '
             . 'Materials and EduFlex will sort their topics into the subject '
             . 'areas above.';
    }

    return 'EduFlex has no ready-made reviewer for this examination yet. Upload '
         . 'your own reviewer or handouts under Materials and EduFlex will sort '
         . 'their topics into the subject areas above.';
}
