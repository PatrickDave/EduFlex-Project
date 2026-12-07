<?php
/**
 * Create an examination EduFlex does not know about.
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
/* The sheet ends with "etc.". One area per line is the least that a learner
   on a phone can type without a repeating form. */
$lines = preg_split('/\R/', (string) ($_POST['areas'] ?? '')) ?: [];

$result = track_create_custom($uid, (string) ($_POST['name'] ?? ''), $lines);

if (!$result['ok']) {
    flash_set('track_error', (string) $result['error']);
    redirect('../exam_track.php');
}

/* Created, then chosen, so a learner is not left wondering why the thing they
   just described is not in their list. */
track_choose($uid, (int) $result['track_id'], null);

flash_set('track_ok', 'Created. The subject areas are weighted evenly until you '
    . 'confirm the official split.');
redirect('../exam_track.php');
