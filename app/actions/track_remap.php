<?php
/**
 * Re-check the topics EduFlex has not placed yet.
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
/* Safe to press repeatedly. It only looks at topics with no mapping at all,
   so a learner's own corrections are never revisited, and it costs nothing
   because the matching is word overlap in PHP rather than a provider call. */
$result = topic_map_auto($uid);

if (!$result['ok']) {
    flash_set('track_error', (string) $result['error']);
    redirect('../exam_track.php');
}

if ($result['mapped'] === 0 && $result['skipped'] === 0) {
    flash_set('track_ok', 'Every topic was already placed.');
} elseif ($result['mapped'] === 0) {
    flash_set('track_ok', sprintf(
        'Nothing new was placed. %d topic%s did not match any subject area '
        . 'closely enough, so they were left for you rather than guessed.',
        $result['skipped'], $result['skipped'] === 1 ? '' : 's'));
} else {
    flash_set('track_ok', sprintf(
        'Placed %d topic%s.%s',
        $result['mapped'], $result['mapped'] === 1 ? '' : 's',
        $result['skipped'] > 0
            ? sprintf(' %d still unassigned, waiting for you.', $result['skipped'])
            : ''));
}
redirect('../exam_track.php');
