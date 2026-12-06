<?php
/**
 * Start an Identification Practice or a Mock Examination in one request.
 *
 * The fallback for when JavaScript is off. Normally the Practice screen steps
 * through actions/assessment_prepare.php one provider call at a time and shows
 * progress; this does every step at once, which is slower and could meet a
 * host's time limit on a large material, but means the Start button still
 * works without a script. actions/exam_start.php routes here for the exam.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/assessments.php';

auth_require_login('../../login.php');
$user = auth_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('error', 'Your session expired. Please try again.');
    redirect('../practice.php');
}

$kind = ($assessKind ?? ($_POST['kind'] ?? '')) === ASSESS_KIND_EXAM
    ? ASSESS_KIND_EXAM : ASSESS_KIND_IDENTIFICATION;
$resourceId = (int) ($_POST['resource_id'] ?? 0);

// A provider call is the longest thing EduFlex does; give the run room where
// the host allows it. Shared hosts may refuse, which is why the page steps.
@set_time_limit(300);

$result = assess_prepare_all(
    (int) $user['user_id'], $kind, $resourceId > 0 ? $resourceId : null,
    ($_POST['fresh'] ?? '') === '1'
);

if (!$result['ok']) {
    flash_set('error', (string) $result['error']);
    redirect('../practice.php');
}

flash_set('practice_ok', (string) $result['message']);
redirect('../practice_run.php?attempt=' . (int) $result['attempt_id']);
