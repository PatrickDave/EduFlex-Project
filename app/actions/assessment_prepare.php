<?php
/**
 * Take one step towards an Identification Practice or a Mock Examination.
 *
 * The Practice screen calls this repeatedly. Each call makes AT MOST ONE
 * provider request and replies, so the learner sees progress ("Wrote 9 new
 * questions on Genetics") and no single request runs long enough to hit a
 * host's time limit; InfinityFree stops a request at 60 seconds, and a
 * 100-question examination written from scratch is several calls.
 *
 * What earlier steps learned (calls spent, topics that could not be filled) is
 * kept in the session, keyed by kind, and cleared by a request with first=1.
 *
 * POST, CSRF-checked, JSON only. This can spend quota, so it is never a GET.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/assessments.php';

header('Content-Type: application/json; charset=utf-8');

$reply = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload);
    exit;
};

if (!auth_is_logged_in() || auth_user() === null) {
    $reply(['ok' => false, 'error' => 'Not signed in.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $reply(['ok' => false, 'error' => 'POST required.'], 405);
}
if (!csrf_check($_POST['_csrf'] ?? null)) {
    $reply(['ok' => false, 'error' => 'Session expired. Reload the page.'], 419);
}

$user       = auth_user();
$kind       = ($_POST['kind'] ?? '') === ASSESS_KIND_EXAM ? ASSESS_KIND_EXAM : ASSESS_KIND_IDENTIFICATION;
$resourceId = (int) ($_POST['resource_id'] ?? 0);
$fresh      = ($_POST['fresh'] ?? '') === '1';

$key = 'assess_prepare_' . $kind;
if (($_POST['first'] ?? '') === '1') {
    unset($_SESSION[$key]);
}
$state = is_array($_SESSION[$key] ?? null) ? $_SESSION[$key] : [];

try {
    $step = assess_prepare_step(
        (int) $user['user_id'], $kind, $resourceId > 0 ? $resourceId : null, $state, $fresh
    );
} catch (Throwable $e) {
    error_log('EduFlex assessment_prepare failed: ' . $e->getMessage());
    unset($_SESSION[$key]);
    $reply(['ok' => false, 'error' => 'The assessment could not be prepared.'], 500);
}

if ($step['done']) {
    unset($_SESSION[$key]);
} else {
    $_SESSION[$key] = $step['state'];
}

$reply([
    'ok'         => $step['ok'],
    'done'       => $step['done'],
    'attempt_id' => $step['attempt_id'],
    'resumed'    => $step['resumed'],
    'message'    => $step['message'],
    'error'      => $step['error'],
    'calls'      => (int) ($step['state']['calls'] ?? 0),
    'url'        => $step['attempt_id'] ? 'practice_run.php?attempt=' . (int) $step['attempt_id'] : null,
]);
