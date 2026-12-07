<?php
/**
 * Switch which examination the dashboard follows.
 *
 * Revision sheet item 1 (FEROLINO). Signed-in learners only, POST with CSRF.
 * The user id comes from the session, never from the form: that is what stops
 * a crafted POST touching another learner's examination.
 *
 * Every rule lives in includes/tracks.php. This file carries none of its own,
 * so the page and a direct POST are refused for the same reasons.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/tracks.php';

auth_require_login('../../login.php');
$user = auth_user();
$uid  = (int) $user['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('track_error', 'Your session expired. Please try again.');
    redirect('../exam_track.php');
}
$result = track_set_active($uid, (int) ($_POST['track_id'] ?? 0));

if (!$result['ok']) {
    flash_set('track_error', (string) $result['error']);
    redirect('../exam_track.php');
}

flash_set('track_ok', 'That is now the examination EduFlex counts down to.');
redirect('../exam_track.php');
