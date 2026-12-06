<?php
/**
 * The EduFlex team approves a learner's plan request, from the request's
 * conversation page.
 *
 * One step: the plan is set, the learner gets a reply on the request (their one
 * notification), and the request is marked resolved. Declining is an ordinary
 * reply with "Send and mark resolved".
 *
 * admin_require() here as well as on the page: a gate on the screen is not a
 * gate on the system.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/admin.php';

admin_require();

$requestId = (int) ($_POST['request_id'] ?? 0);
$back      = '../admin_thread.php?id=' . $requestId;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('admin_error', 'Your session expired. Please try again.');
    redirect($back);
}

$institution = (int) ($_POST['institution_id'] ?? 0);
$result = admin_plan_request_approve(
    (int) auth_user()['user_id'],
    $requestId,
    (string) ($_POST['plan_type'] ?? ''),
    (string) ($_POST['expires_at'] ?? ''),
    $institution > 0 ? $institution : null,
    ($_POST['create_school'] ?? '') === '1',
    (string) ($_POST['note'] ?? '')
);

if (!$result['ok']) {
    flash_set('admin_error', (string) $result['error']);
    redirect($back);
}

flash_set('admin_ok', 'Approved. The plan is active, the learner has been told in a reply, '
    . 'and the request is resolved.');
redirect($back);
