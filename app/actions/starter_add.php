<?php
/**
 * Put a copy of a starter material in this learner's own library.
 *
 * Patrick's suggestion, 7 December 2026: a learner who has just chosen an
 * examination and owns no relevant reviewer should be able to start, rather
 * than meet "No data" on every subject area.
 *
 * Signed-in learners only, POST with CSRF. The user id comes from the session,
 * never from the form.
 *
 * SPENDS NO QUOTA. starter_adopt() copies rows; there is no upload, no
 * extraction and no topic detection, because the topics were written down
 * ahead of time with their subject area attached.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/starters.php';

auth_require_login('../../login.php');
$user = auth_user();
$uid  = (int) $user['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('track_error', 'Your session expired. Please try again.');
    redirect('../exam_track.php');
}

$result = starter_adopt($uid, (int) ($_POST['starter_material_id'] ?? 0));

if (!$result['ok']) {
    flash_set('track_error', (string) $result['error']);
    redirect('../exam_track.php');
}

flash_set('track_ok', sprintf(
    'Added to your library with %d topic%s, already sorted into subject areas. '
    . 'Open Practice to start, or the companion to ask it questions.',
    $result['topics'], $result['topics'] === 1 ? '' : 's'
));
redirect('../exam_track.php');
