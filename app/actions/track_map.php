<?php
/**
 * Place one topic under a subject area, or clear it.
 *
 * Revision sheet item 1 (FEROLINO). Signed-in learners only, POST with CSRF.
 * The user id comes from the session, never from the form.
 *
 * Every rule lives in includes/tracks.php, including both halves of the
 * scoping: the topic must belong to this learner AND the subject area must
 * belong to a track they can see.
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
/* An empty select means Unassigned, which is a real choice and not a
   mistake: a learner may know a topic belongs to none of these areas. */
$areaRaw = (string) ($_POST['subject_area_id'] ?? '');
$areaId  = trim($areaRaw) === '' ? null : (int) $areaRaw;

$result = topic_map_set($uid, (int) ($_POST['topic_progress_id'] ?? 0), $areaId);

if (!$result['ok']) {
    flash_set('track_error', (string) $result['error']);
    redirect('../exam_track.php');
}

flash_set('track_ok', $areaId === null
    ? 'Topic cleared. It now counts towards no subject area.'
    : 'Topic moved. EduFlex will not change it back.');
redirect('../exam_track.php');
