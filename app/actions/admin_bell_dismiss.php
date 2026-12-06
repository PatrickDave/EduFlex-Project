<?php
/**
 * Dismiss one request, or everything, from the help desk bell.
 *
 * Hides it from the bell only. The request itself, its status and Manage
 * Requests are untouched, and it comes back when the learner writes again.
 * See admin_bell_dismiss() and SCHEMA-NOTES.md section 12.
 *
 * admin_require() is here as well as on the pages, because a gate on the
 * screen is not a gate on the system.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/admin.php';

admin_require();

/* Return to the page the bell was opened on. Chosen from a fixed list, never
   taken from the POST as given: an unchecked "back" field is an open redirect
   (README 1c). The two pages that need an id get the integer cast here. */
$pages = [
    'admin.php', 'admin_requests.php', 'admin_feedback.php', 'admin_thread.php',
    'admin_users.php', 'admin_user.php', 'admin_settings.php',
];
$page = (string) ($_POST['back'] ?? 'admin.php');
if (!in_array($page, $pages, true)) {
    $page = 'admin.php';
}
$backId = (int) ($_POST['back_id'] ?? 0);
$back   = '../' . $page;
if ($backId > 0 && in_array($page, ['admin_thread.php', 'admin_user.php'], true)) {
    $back .= '?id=' . $backId;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    redirect($back);
}

/* No flash on success: the bell itself changes, and not every admin page reads
   admin_ok, so a flash would surface later on the wrong screen. */
if (($_POST['scope'] ?? '') === 'all') {
    admin_bell_dismiss_all();
} else {
    admin_bell_dismiss((int) ($_POST['request_id'] ?? 0));
}

redirect($back);
