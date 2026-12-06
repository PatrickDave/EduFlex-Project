<?php
/**
 * The EduFlex team sets a learner's plan, its status and end date, and their
 * institution.
 *
 * No payment is involved; this is the only way a learner gets Premium or
 * Institutional. Team accounts are refused by subscription_assign(), which
 * reads the is_admin flag itself rather than trusting this screen. The learner
 * is notified from subscription_assign() when their plan really changed.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/admin.php';
require_once __DIR__ . '/../../includes/subscription.php';

admin_require();

$userId = (int) ($_POST['user_id'] ?? 0);
$back   = '../admin_user.php?id=' . $userId;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('users_error', 'Your session expired. Please try again.');
    redirect($back);
}

$institution = (int) ($_POST['institution_id'] ?? 0);
$result = subscription_assign(
    $userId,
    (string) ($_POST['plan_type'] ?? ''),
    (string) ($_POST['status'] ?? 'active'),
    (string) ($_POST['expires_at'] ?? ''),
    $institution > 0 ? $institution : null
);

if (!$result['ok']) {
    flash_set('users_error', (string) $result['error']);
    redirect($back);
}

$sub = subscription_for($userId);
flash_set('users_ok', $result['changed']
    ? sprintf('Plan saved: %s, %s%s. The learner sees it under Settings, and gets a notification when the plan itself changed.',
        $sub['label'], strtolower(subscription_status_label($sub['status'])),
        $sub['institution'] !== null ? ', ' . $sub['institution']['name'] : '')
    : 'Nothing changed.');
redirect($back);
