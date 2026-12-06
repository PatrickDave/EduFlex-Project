<?php
/**
 * Record one learner's star rating of EduFlex, with an optional comment.
 *
 * Appendix R 7.5, Provide System Feedback. Separate from the request form on
 * the same page: a request is "something is wrong, please look", this is "here
 * is how using it felt", which is what Chapter V needs.
 *
 * Stored through support_rating_create() as an ordinary 'suggestion', so it
 * arrives in the team's Manage Feedback screen with everything else. A second
 * table and a second queue would be a second thing to remember to read.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/support.php';

auth_require_login('../../login.php');
$user = auth_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('feedback_error', 'Your session expired. Please try again.');
    redirect('../support.php');
}

/* A missing or non-numeric rating becomes 0, which support_rating_create()
   refuses, so nothing outside 1 to 5 is ever stored. */
$rating  = (int) ($_POST['rating'] ?? 0);
$comment = trim((string) ($_POST['experience'] ?? ''));

$result = support_rating_create((int) $user['user_id'], $rating, $comment);

if ($result['ok']) {
    flash_set(
        'feedback_ok',
        'Thank you. Your ' . $rating . '-star rating has been recorded and the project '
        . 'team can read it. It appears in your list above as a suggestion.'
    );
    redirect('../support.php');
}

/* Hand the words back rather than making them type it again. */
flash_set('feedback_draft', $comment);
flash_set(
    'feedback_error',
    (string) ($result['errors']['rating']
        ?? $result['errors']['message']
        ?? $result['errors']['form']
        ?? 'Your rating could not be recorded. Try again.')
);
redirect('../support.php');
