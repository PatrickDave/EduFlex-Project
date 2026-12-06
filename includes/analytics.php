<?php
/**
 * EduFlex — Premium and Institutional extras: advanced analytics and the
 * personalised study plan.
 *
 * Added 3 December 2026 with the business model (includes/subscription.php).
 * These are NEW features. Nothing a Free learner had before was moved here.
 *
 * Both are arithmetic over the learner's own recorded answers. No provider is
 * called, so neither costs anything and both can be explained to a panel the
 * same way the mastery model can. A screen showing them calls nothing on
 * load (CLAUDE.md: "Do not add a feature that calls a provider on page load").
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

/**
 * Accuracy by question format, by Bloom level, and the examination trend.
 *
 * @return array{by_format:list<array{label:string,correct:int,total:int,pct:float}>,
 *               by_bloom:list<array{label:string,correct:int,total:int,pct:float}>,
 *               exams:list<array{title:string,score:float,completed_at:string}>,
 *               answers:int}
 */
function analytics_advanced(int $userId): array
{
    $pct = static fn(int $c, int $t): float => $t > 0 ? round($c / $t * 100, 1) : 0.0;

    $stmt = db()->prepare(
        'SELECT ai.item_type,
                COALESCE(ai.bloom_level, la.bloom_level) AS bloom,
                ar.is_correct
           FROM attempt_response ar
           JOIN activity_attempt aa  ON aa.attempt_id = ar.attempt_id
           JOIN activity_item ai     ON ai.item_id = ar.item_id
           JOIN learning_activity la ON la.activity_id = ai.activity_id
          WHERE aa.user_id = ?'
    );
    $stmt->execute([$userId]);

    $formats = ['multiple_choice' => [0, 0], 'identification' => [0, 0]];
    $blooms  = [];
    $answers = 0;
    foreach ($stmt->fetchAll() as $row) {
        $answers++;
        $ok = (int) $row['is_correct'] === 1 ? 1 : 0;
        $f  = (string) $row['item_type'] === 'identification' ? 'identification' : 'multiple_choice';
        $formats[$f][0] += $ok;
        $formats[$f][1]++;
        $b = (string) $row['bloom'];
        $blooms[$b] ??= [0, 0];
        $blooms[$b][0] += $ok;
        $blooms[$b][1]++;
    }

    $byFormat = [];
    foreach (['multiple_choice' => 'Multiple choice', 'identification' => 'Identification'] as $k => $label) {
        $byFormat[] = ['label' => $label, 'correct' => $formats[$k][0], 'total' => $formats[$k][1],
                       'pct' => $pct($formats[$k][0], $formats[$k][1])];
    }

    // Bloom levels in their own order, the order the ladder climbs.
    $byBloom = [];
    foreach (array_keys(BLOOM_WEIGHTS) as $level) {
        if (isset($blooms[$level])) {
            $byBloom[] = ['label' => $level, 'correct' => $blooms[$level][0], 'total' => $blooms[$level][1],
                          'pct' => $pct($blooms[$level][0], $blooms[$level][1])];
        }
    }

    $stmt = db()->prepare(
        "SELECT la.title, aa.score, aa.completed_at
           FROM activity_attempt aa
           JOIN learning_activity la ON la.activity_id = aa.activity_id
          WHERE aa.user_id = ? AND la.activity_type = 'mock_exam'
            AND aa.completed_at IS NOT NULL AND aa.score IS NOT NULL
       ORDER BY aa.completed_at DESC, aa.attempt_id DESC
          LIMIT 8"
    );
    $stmt->execute([$userId]);
    $exams = array_reverse(array_map(static fn(array $r): array => [
        'title' => (string) $r['title'], 'score' => (float) $r['score'],
        'completed_at' => (string) $r['completed_at'],
    ], $stmt->fetchAll()));

    return ['by_format' => $byFormat, 'by_bloom' => $byBloom, 'exams' => $exams, 'answers' => $answers];
}

/**
 * The personalised study plan: the next few steps, weakest topic first, each
 * with the assessment that suits where that topic stands.
 *
 *   no mastery value yet   -> identification practice, to establish a baseline
 *   below developing (70)  -> multiple-choice practice at the next Bloom level
 *   developing (70-84)     -> identification practice, to fix the key terms
 *   all topics mastered    -> a mock examination, to confirm it holds together
 *
 * The same bands as everywhere else (helpers.php), so the plan never
 * disagrees with the mastery screen.
 *
 * @return list<array{topic:string, topic_progress_id:int, action:string, why:string, kind:string}>
 */
function analytics_study_plan(int $userId, int $steps = 3): array
{
    $stmt = db()->prepare(
        'SELECT topic_progress_id, topic_name, mastery_score, scored_items
           FROM topic_progress WHERE user_id = ?
       ORDER BY (scored_items >= ' . MASTERY_MIN_ITEMS . ') DESC, mastery_score ASC, topic_progress_id ASC'
    );
    $stmt->execute([$userId]);
    $topics = $stmt->fetchAll();
    if ($topics === []) {
        return [];
    }

    $plan = [];
    $allMastered = true;
    foreach ($topics as $t) {
        $score = (float) $t['mastery_score'];
        $items = (int) $t['scored_items'];
        $band  = mastery_band($score, $items);
        if ($band !== 'mastered') {
            $allMastered = false;
        }
        if (count($plan) >= $steps || $band === 'mastered') {
            continue;
        }
        if ($band === 'none') {
            $plan[] = [
                'topic' => (string) $t['topic_name'], 'topic_progress_id' => (int) $t['topic_progress_id'],
                'kind' => 'identification', 'action' => 'Identification practice',
                'why' => sprintf('Only %d scored answer%s so far. Recalling the key terms gives EduFlex a baseline.',
                                 $items, $items === 1 ? '' : 's'),
            ];
        } elseif ($band === 'weak') {
            $plan[] = [
                'topic' => (string) $t['topic_name'], 'topic_progress_id' => (int) $t['topic_progress_id'],
                'kind' => 'practice', 'action' => 'Multiple-choice practice',
                'why' => sprintf('Mastery is %d%%, below %d%%. One set at a time, with feedback after each answer.',
                                 (int) round($score), MASTERY_DEVELOPING_AT),
            ];
        } else {
            $plan[] = [
                'topic' => (string) $t['topic_name'], 'topic_progress_id' => (int) $t['topic_progress_id'],
                'kind' => 'identification', 'action' => 'Identification practice',
                'why' => sprintf('Mastery is %d%%, close to %d%%. Typing the terms from memory is the step to mastered.',
                                 (int) round($score), MASTERY_MASTERED_AT),
            ];
        }
    }

    if ($allMastered) {
        return [[
            'topic' => 'All of your topics', 'topic_progress_id' => 0,
            'kind' => 'exam', 'action' => 'Mock examination',
            'why' => 'Every topic is mastered. A full examination checks it holds up under exam conditions.',
        ]];
    }
    return $plan;
}
