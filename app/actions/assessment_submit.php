<?php
/**
 * Submit an Identification Practice or a Mock Examination.
 *
 * A plain form POST, so Submit works with no JavaScript. Every answer is marked
 * here, against the stored key; the page never had the key. Typed answers PHP
 * cannot match go to the AI checker in one call. Then the attempt is scored and
 * mastery recalculated for every topic the paper touched, and the learner lands
 * on the result screen with the answers and explanations.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/assessments.php';

auth_require_login('../../login.php');
$user = auth_user();

$attemptId = (int) ($_POST['attempt_id'] ?? 0);
$back      = '../practice_run.php?attempt=' . $attemptId;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('error', 'Your session expired before the paper was submitted. Your answers are '
        . 'still on the page; reload it and submit again.');
    redirect($attemptId > 0 ? $back : '../practice.php');
}

$answers = is_array($_POST['answer'] ?? null) ? $_POST['answer'] : [];

// The AI check on typed answers is one provider call; give it room.
@set_time_limit(120);

try {
    $result = assess_submit($attemptId, (int) $user['user_id'], $answers);
} catch (Throwable $e) {
    error_log('EduFlex assessment_submit failed: ' . $e->getMessage());
    $result = ['ok' => false, 'error' => 'Your answers could not be marked. Try Submit again.'];
}

if (!$result['ok']) {
    flash_set('error', (string) $result['error']);
    redirect($back);
}

redirect($back . '&submitted=1');
