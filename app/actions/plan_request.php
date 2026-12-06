<?php
/**
 * A learner asks for Premium or Institutional, from Settings.
 *
 * There is no payment, so this is how a learner "subscribes": the request goes
 * into the team's support queue as a plan request, the team bell lights up, and
 * the learner follows it on their Support page. plan_request_create() refuses
 * a duplicate while one is still waiting.
 *
 * Signed-in learners only, POST with CSRF. The user id comes from the session,
 * never from the form.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/subscription.php';

auth_require_login('../../login.php');
$user = auth_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('plan_request_error', 'Your session expired. Please try again.');
    redirect('../settings.php#your-plan');
}

$result = plan_request_create(
    (int) $user['user_id'],
    (string) ($_POST['plan'] ?? ''),
    (string) ($_POST['school'] ?? ''),
    (string) ($_POST['note'] ?? '')
);

if (!$result['ok']) {
    flash_set('plan_request_error', (string) $result['error']);
    redirect('../settings.php#your-plan');
}

flash_set('plan_request_ok', 'Request sent. The EduFlex team will answer it on your Support page, '
    . 'and you will get a notification. Nothing is charged.');
redirect('../settings.php#your-plan');
