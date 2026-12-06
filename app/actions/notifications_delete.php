<?php
/**
 * Delete one notification.
 *
 * A POST with a CSRF token, for the same reasons as notifications_read.php:
 * it changes state, and a GET would let another site delete a learner's
 * notifications with an <img> tag. Ownership is enforced in SQL by
 * notifications_delete(), never assumed from the id.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/notifications.php';

auth_require_login('../../login.php');
$user = auth_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('notifications_error', 'Your session expired. Please try again.');
    redirect('../notifications.php');
}

$uid = (int) $user['user_id'];
$id  = (int) ($_POST['notification_id'] ?? 0);

if (($_POST['scope'] ?? '') === 'all') {
    // Every notification of the signed-in learner, and nobody else's.
    $deleted = notifications_delete_all($uid);
    if ($deleted === 0) {
        flash_set('notifications_ok', 'There was nothing to delete.');
    } else {
        flash_set('notifications_ok', notifications_plural($deleted, 'notification') . ' deleted.');
    }
    redirect('../notifications.php');
} elseif (notifications_delete($id, $uid)) {
    flash_set('notifications_ok', 'Notification deleted.');
} else {
    // Unknown id, somebody else's id, or one already deleted: one message for
    // all three, so this endpoint cannot be used to probe which ids exist.
    flash_set('notifications_error', 'That notification could not be deleted.');
}

$filter = ($_POST['filter'] ?? '') === 'unread' ? '?filter=unread' : '';
redirect('../notifications.php' . $filter);
