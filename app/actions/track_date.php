<?php
/**
 * Set or clear the target date for an examination.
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
/* track_choose() is reused rather than a second write path: a learner who
   already has the track gets its date updated, which is exactly this. One
   function means one validation rule for the date. */
$result = track_choose(
    $uid,
    (int) ($_POST['track_id'] ?? 0),
    isset($_POST['exam_date']) ? (string) $_POST['exam_date'] : null
);

if (!$result['ok']) {
    flash_set('track_error', (string) $result['error']);
    redirect('../exam_track.php');
}

flash_set('track_ok', 'Examination date saved.');
redirect('../exam_track.php');
