<?php
/**
 * EduFlex — Practice
 *
 * GENERATED FILE. Edit the template in build_pages.py, not this file.
 * Every page inside /app is gated: auth_require_login() sends anyone who is
 * not signed in back to the login screen before a single byte is output.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/attempts.php';
require_once __DIR__ . '/../includes/assessments.php';

/* Resolved before any output, so a set that is not this learner's redirects
   rather than rendering half a page. */
$setHistory = null;
if (auth_is_logged_in() && auth_user() !== null) {
    $setHistory = attempt_history((int) ($_GET['activity'] ?? 0), (int) auth_user()['user_id']);
    if ($setHistory === null) {
        flash_set('error', 'That practice set was not found.');
        redirect('practice.php');
    }
}
auth_require_login();

$user   = auth_user();
$active = 'practice';
$title  = 'Practice';

/* The project team's account has no learning of its own.
 *
 * eduflex54@gmail.com is a shared address, not a participant: it has uploaded
 * nothing, answered nothing and has no mastery to look at, so every learner
 * screen would show it an empty state that means nothing. Patrick asked on
 * 2 November 2026 that it stay out of the learner area entirely.
 *
 * There used to be an exception for Settings, because that was the only place
 * the team could change its own password. app/admin_settings.php does that now,
 * so the exception is gone and the separation is complete: no learner page at
 * all, not even one.
 *
 * This runs before any output, so redirect() can still fire. The reverse
 * direction, a learner reaching an admin page, is held by admin_require() in
 * the requires slot above. */
if ($user !== null
    && admin_is_admin($user)
    && !str_starts_with($active, 'admin')) {
    redirect('admin.php');
}

/* The "Login Successful" welcome, once, on the first page after signing in.
   includes/auth.php sets the marker in auth_complete_login(), which only a
   successful sign-in reaches. Read and cleared here so a refresh does not
   replay it. Learners and the team both see it (the team since 24 November
   2026, at Patrick's request), each with its own message: see
   partials/login_welcome.php. A learner who tries the admin door is signed
   out by admin_login.php, which destroys the session and the marker with it,
   so this never plays for a refused sign-in on either door. */
$loginWelcome = false;
$loginWelcomeTeam = false;
if (isset($_SESSION['_login_welcome'])) {
    unset($_SESSION['_login_welcome']);
    $loginWelcome = $user !== null;
    $loginWelcomeTeam = $loginWelcome && admin_is_admin($user);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — EduFlex</title>
<link href="../assets/vendor/bootstrap-5.3.3.min.css" rel="stylesheet">
<link href="<?= asset('../assets/css/eduflex.css') ?>" rel="stylesheet">
<?= favicon_links('../') ?>
</head>
<body<?= $loginWelcome ? ' class="ef-entering"' : '' ?>>

<?php if ($loginWelcome): include __DIR__ . '/../partials/login_welcome.php'; endif; ?>

<div class="ef-shell">

<?php include __DIR__ . '/../partials/sidebar.php'; ?>

    <div class="ef-main">

<?php include __DIR__ . '/../partials/topbar.php'; ?>

<?php
$act       = $setHistory['activity'];
$done      = $setHistory['completed'];
$open      = $setHistory['open'];
$latest    = $setHistory['latest'];
$previous  = $setHistory['previous'];
$isPaperSet = assess_is_paper((string) $act['activity_type']);
$kindLabel = match ((string) $act['activity_type']) {
    'mock_exam'      => 'Mock examination',
    'identification' => 'Identification practice',
    default          => 'Practice set',
};
$toneOf = static fn(float $s): string => $s >= MASTERY_MASTERED_AT ? 'mastered'
    : ($s >= MASTERY_DEVELOPING_AT ? 'developing' : 'weak');
$when = static fn($v): string => $v ? date('j M Y, g:i A', strtotime((string) $v) ?: time()) : '';
?>
      <div class="ef-content">

        <a class="ef-back-link" href="practice.php">&larr; Practice</a>

        <div class="ef-page-head">
          <div style="min-width:0;">
            <h2 class="ef-thread-title"><?= e((string) $act['title']) ?></h2>
            <p>
              <?= e($kindLabel) ?> &middot; <?= (int) $act['item_count'] ?> questions
              <?php if (!$isPaperSet): ?>&middot; <?= e((string) $act['bloom_level']) ?> level<?php endif; ?>
            </p>
          </div>
        </div>

        <div class="ef-row">
          <div class="ef-col ef-stack">

            <section class="ef-card ef-card-lg ef-set-summary">
              <?php if ($latest === null): ?>
                <div class="ef-set-latest">
                  <span class="ef-eyebrow">Your score</span>
                  <div class="ef-set-none">Not Attempted Yet</div>
                  <p class="ef-note" style="margin:0;">
                    You have not finished this set yet. Your score, the date and how it
                    compares with later attempts will appear here.
                  </p>
                </div>
              <?php else: ?>
                <div class="ef-set-latest">
                  <span class="ef-eyebrow">Most recent score</span>
                  <div class="ef-set-big ef-text-<?= e($toneOf((float) $latest['score'])) ?>"><?= round((float) $latest['score']) ?>%</div>
                  <p class="ef-set-line">
                    <?= (int) $latest['correct'] ?> of <?= (int) $latest['total_items'] ?> correct
                    &middot; <?= e($when($latest['completed_at'])) ?>
                  </p>
                </div>
                <div class="ef-set-compare">
                  <div class="ef-stat">
                    <div class="ef-stat-label">Previous</div>
                    <div class="ef-stat-value"><?= $previous !== null ? round((float) $previous['score']) . '%' : '&ndash;' ?></div>
                    <div class="ef-list-meta"><?= $previous !== null ? (int) $previous['correct'] . ' of ' . (int) $previous['total_items'] : 'no earlier attempt' ?></div>
                  </div>
                  <div class="ef-stat">
                    <div class="ef-stat-label">Change</div>
                    <div class="ef-stat-value ef-trend-<?= e((string) $latest['trend']) ?>">
                      <?= e(attempt_trend_label($latest['delta'])) ?>
                    </div>
                    <div class="ef-list-meta">
                      <?= match ((string) $latest['trend']) {
                          'improved' => 'Better than last time',
                          'declined' => 'Lower than last time',
                          'same'     => 'Same as last time',
                          default    => 'Retake to compare',
                      } ?>
                    </div>
                  </div>
                  <div class="ef-stat">
                    <div class="ef-stat-label">Best</div>
                    <div class="ef-stat-value"><?= round((float) $setHistory['best']) ?>%</div>
                    <div class="ef-list-meta"><?= count($done) ?> attempt<?= count($done) === 1 ? '' : 's' ?></div>
                  </div>
                </div>
              <?php endif; ?>

              <div class="ef-set-actions">
                <?php if ($open !== null): ?>
                  <a class="ef-btn ef-btn-primary" href="practice_run.php?attempt=<?= (int) $open['attempt_id'] ?>">
                    Continue attempt (<?= (int) $open['answered'] ?> of <?= (int) $open['total_items'] ?> answered)
                  </a>
                <?php else: ?>
                  <form method="post" action="actions/attempt_start.php" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="activity_id" value="<?= (int) $act['activity_id'] ?>">
                    <button class="ef-btn ef-btn-primary" type="submit" data-start-set>
                      <?= $latest === null ? 'Start Practice' : 'Retake Practice' ?>
                    </button>
                  </form>
                <?php endif; ?>
                <?php if ($latest !== null): ?>
                  <a class="ef-btn ef-btn-ghost" href="practice_run.php?attempt=<?= (int) $latest['attempt_id'] ?>">Review latest answers</a>
                <?php endif; ?>
              </div>
              <p class="ef-note" style="margin:10px 0 0;">
                <?= $latest === null
                    ? 'Nothing starts until you press the button.'
                    : 'A retake is a new attempt. Your earlier scores are kept below, and every answer counts toward the topic\'s mastery.' ?>
                <?= $isPaperSet ? ' The questions come in a new order each time.' : '' ?>
              </p>
            </section>

            <section class="ef-card ef-card-lg">
              <div class="ef-card-head">
                <div>
                  <div class="ef-card-title">Score history</div>
                  <div class="ef-card-sub">Every finished attempt, oldest first, with the change from the one before</div>
                </div>
              </div>

              <?php if (!$done): ?>
                <p class="ef-note">No finished attempts yet.</p>
              <?php else: ?>
                <?php if (count($done) > 1): ?>
                  <div class="ef-set-chart" aria-hidden="true">
                    <?php foreach ($done as $d): ?>
                      <div class="ef-set-chart-col" title="Attempt <?= (int) $d['number'] ?>: <?= round((float) $d['score']) ?>%">
                        <span class="ef-set-chart-val"><?= round((float) $d['score']) ?>%</span>
                        <span class="ef-set-chart-bar ef-fill-<?= e($toneOf((float) $d['score'])) ?>"
                              style="height:<?= max(4, round((float) $d['score'])) ?>%;"></span>
                        <span class="ef-list-meta" style="margin:0;">#<?= (int) $d['number'] ?></span>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <div style="overflow-x:auto;">
                  <table class="ef-table">
                    <thead><tr><th>Attempt</th><th>Completed</th><th>Score</th><th>Correct</th><th>Change</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach (array_reverse($done) as $d): ?>
                      <tr>
                        <td>#<?= (int) $d['number'] ?><?= $latest !== null && $d['attempt_id'] === $latest['attempt_id'] ? ' <span class="ef-list-meta" style="margin:0;">(latest)</span>' : '' ?></td>
                        <td><?= e($when($d['completed_at'])) ?></td>
                        <td><span class="ef-band ef-band-<?= e($toneOf((float) $d['score'])) ?>"><?= round((float) $d['score']) ?>%</span></td>
                        <td><?= (int) $d['correct'] ?> of <?= (int) $d['total_items'] ?></td>
                        <td><span class="ef-trend ef-trend-<?= e((string) $d['trend']) ?>"><?= e(attempt_trend_label($d['delta'])) ?></span></td>
                        <td><a class="ef-assess-link" href="practice_run.php?attempt=<?= (int) $d['attempt_id'] ?>">Review</a></td>
                      </tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>
            </section>
          </div>

          <div class="ef-col-fixed-360 ef-stack">
            <section class="ef-card ef-card-sky">
              <span class="ef-eyebrow">How to read this</span>
              <p class="ef-second" style="font-size:12.5px;margin-top:8px;line-height:1.6;">
                The score is the share of all <?= (int) $act['item_count'] ?> questions you got right;
                a skipped question counts as wrong. The change compares each attempt with the
                one before it. Retaking the same set measures how well you remember these
                questions, so a new set on the topic is the better test of the topic itself.
              </p>
            </section>
            <?php if ($act['topic_name'] !== null): ?>
              <section class="ef-card ef-card-lg">
                <div class="ef-list-meta" style="margin:0 0 4px;">Topic</div>
                <div class="ef-card-title"><?= e((string) $act['topic_name']) ?></div>
                <a class="ef-assess-link" href="practice.php#generate" style="display:inline-block;margin-top:8px;">Generate a new set on it</a>
              </section>
            <?php endif; ?>
          </div>
        </div>
      </div>

    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
