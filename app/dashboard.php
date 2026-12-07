<?php
/**
 * EduFlex — Dashboard
 *
 * GENERATED FILE. Edit the template in build_pages.py, not this file.
 * Every page inside /app is gated: auth_require_login() sends anyone who is
 * not signed in back to the login screen before a single byte is output.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/stats.php';
require_once __DIR__ . '/../includes/subscription.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/tracks.php';
auth_require_login();

$user   = auth_user();
$active = 'dashboard';
$title  = 'Dashboard';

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
/* The dashboard is where redirects land when something is refused elsewhere,
   so it has to be able to say why. Until 1 November 2026 it rendered no flash
   at all: admin_require() set one and it was swallowed here, then surfaced
   later on whichever page next happened to read flash_get('error'). */
$flashError = flash_get('error');
$uid    = (int) $user['user_id'];
$stage  = stats_stage($uid);
$empty  = stats_empty_state($stage, 'progress');
$topics = $empty === null ? stats_topics($uid, 6) : [];
$reco   = $empty === null ? stats_recommendation($uid) : null;
$week   = stats_week_activity($uid);
$weekTotal = array_sum(array_column($week, 'value'));
$weekMax   = max(1, max(array_column($week, 'value')));
?>
      <div class="ef-content">

        <?php if ($flashError): ?>
          <div class="ef-alert ef-alert-error"><?= e((string) $flashError) ?></div>
        <?php endif; ?>

        <?php
        /* The learner's subscription, at a glance (3 December 2026): plan,
           status, end date, and a warning when it is about to end or has
           ended. Display only; the reminder NOTIFICATION is written at
           sign-in by subscription_sign_in_upkeep(), never here (rule 8). */
        $planNow = subscription_for($uid);
        ?>
        <div class="ef-plan-strip<?= $planNow['expiring'] || $planNow['lapsed'] ? ' is-warning' : '' ?>">
          <span class="ef-plan-strip-label">Plan</span>
          <strong><?= e($planNow['lapsed'] ? 'Free' : $planNow['label']) ?></strong>
          <?php if ($planNow['activation'] === 'demo' && !$planNow['lapsed']): ?>
            <span class="ef-band ef-band-developing">Demonstration</span>
          <?php endif; ?>
          <span class="ef-plan-strip-detail">
            <?php if ($planNow['lapsed']): ?>
              Your <?= e($planNow['label']) ?> plan ended on
              <?= e(date('j M Y', strtotime((string) $planNow['expires_at']) ?: time())) ?>. Everything you did is kept.
            <?php elseif ($planNow['expiring']): ?>
              Ends <?= (int) $planNow['days_left'] === 0 ? 'today' : 'in ' . (int) $planNow['days_left'] . ' day' . ((int) $planNow['days_left'] === 1 ? '' : 's') ?>,
              on <?= e(date('j M Y', strtotime((string) $planNow['expires_at']) ?: time())) ?>.
            <?php elseif ($planNow['expires_at']): ?>
              Active until <?= e(date('j M Y', strtotime((string) $planNow['expires_at']) ?: time())) ?>.
            <?php else: ?>
              Active<?= $planNow['started_at'] ? ' since ' . e(date('j M Y', strtotime((string) $planNow['started_at']) ?: time())) : '' ?>.
            <?php endif; ?>
          </span>
          <a class="ef-plan-strip-link" href="pricing.php"><?= $planNow['effective'] === SUBSCRIPTION_DEFAULT_PLAN ? 'See plans' : 'Manage plan' ?></a>
        </div>

        <?php
        /* The examination strip (7 December 2026). Revision sheet item 1.
           Reuses .ef-plan-strip wholesale rather than inventing a second
           look for the same shape of row: one line, a label, a detail and a
           link. Display only, and it reads nothing a page render should not.

           readiness_for() is arithmetic and two queries, so this costs no
           provider call. Rule: nothing on a page load may spend quota. */
        $examNow  = track_active($uid);
        $examReady = $examNow === null ? null : readiness_for($uid);
        ?>
        <?php if ($examNow === null): ?>
          <div class="ef-plan-strip">
            <span class="ef-plan-strip-label">Examination</span>
            <span class="ef-plan-strip-detail">
              You have not told EduFlex which examination you are preparing for,
              so your topics are not grouped or weighted yet.
            </span>
            <a class="ef-plan-strip-link" href="exam_track.php">Choose one</a>
          </div>
        <?php else: ?>
          <div class="ef-plan-strip<?php
              $cd = $examNow['countdown'];
              echo $cd !== null && in_array($cd['band'], ['today', 'near'], true) ? ' is-warning' : '';
          ?>">
            <span class="ef-plan-strip-label">Examination</span>
            <span class="ef-plan-strip-detail">
              <strong><?= e((string) $examNow['name']) ?></strong>
              <?php if ($cd !== null): ?>
                &middot; <?= e((string) $cd['label']) ?>
              <?php endif; ?>
              <?php if ($examReady !== null && $examReady['ok']): ?>
                <?php if ($examReady['readiness'] === null): ?>
                  &middot; readiness not measurable yet, answer
                  <?= (int) MASTERY_MIN_ITEMS ?> questions in a subject area
                <?php else: ?>
                  &middot; readiness
                  <span class="ef-band ef-band-<?= e((string) $examReady['band']) ?>">
                    <?= number_format((float) $examReady['readiness'], 0) ?>
                  </span>
                  over <?= number_format($examReady['coverage'], 0) ?>% of the paper
                <?php endif; ?>
              <?php endif; ?>
            </span>
            <a class="ef-plan-strip-link" href="exam_track.php">My Examination</a>
          </div>
        <?php endif; ?>

        <div class="ef-page-head">
          <div>
            <h2>Welcome back, <span class="ef-greet-name"><?= e(auth_first_name()) ?></span>!</h2>
            <p>
              <?php if ($stage['processed'] === 0): ?>
                Let's get your first material in.
              <?php elseif ($empty !== null): ?>
                Your material is ready. Answer a set and your progress starts filling in.
              <?php elseif ($reco): ?>
                Your next practice activity is ready.
              <?php else: ?>
                <?= (int) $stage['scored_items'] ?> answers recorded across
                <?= (int) $stage['topics'] ?> topic<?= $stage['topics'] === 1 ? '' : 's' ?>.
              <?php endif; ?>
            </p>
          </div>
          <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <a href="history.php" class="ef-btn ef-btn-ghost">Review Activity History</a>
            <a href="scores.php" class="ef-btn ef-btn-primary">Monitor Progress</a>
          </div>
        </div>

        <?php if ($empty !== null): ?>
          <?= $empty ?>
        <?php else: ?>

        <div class="ef-row">
          <div class="ef-col ef-stack">

            <section class="ef-card ef-card-lg">
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
                <span class="ef-badge">Adaptive Analysis</span>
                <span class="ef-muted" style="font-size:11.5px;">
                  Based on <?= (int) $stage['scored_items'] ?> scored answers
                </span>
              </div>

              <h3 style="font-size:20px;margin-bottom:12px;">Weak topics vs. mastery</h3>

              <?php if ($reco): ?>
                <p class="ef-second" style="font-size:13.5px;line-height:1.62;">
                  <?= e((string) $reco['reason']) ?>
                </p>
                <div class="ef-card ef-card-sky" style="margin-top:16px;display:flex;gap:16px;align-items:center;flex-wrap:wrap;">
                  <div style="flex:1 1 260px;min-width:0;">
                    <span class="ef-eyebrow">Recommended next activity</span>
                    <p style="font-size:15.5px;font-weight:600;margin:6px 0 6px;">
                      <?= e((string) $reco['recommended_activity']) ?>
                    </p>
                    <p class="ef-second" style="font-size:11.5px;">
                      <span class="ef-bloom">Bloom level: <?= e((string) $reco['recommended_level']) ?></span>
                      &nbsp;&middot;&nbsp; <?= e((string) $reco['topic_name']) ?>
                    </p>
                  </div>
                  <form method="post" action="actions/practice_next.php" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="topic_progress_id"
                           value="<?= (int) $reco['topic_progress_id'] ?>">
                    <button class="ef-btn ef-btn-primary" type="submit">Start Now</button>
                  </form>
                </div>
              <?php else: ?>
                <p class="ef-second" style="font-size:13.5px;line-height:1.62;">
                  EduFlex has not produced a recommendation yet. It picks your
                  lowest-mastery topic once at least one topic has
                  <?= MASTERY_MIN_ITEMS ?> scored answers.
                </p>
              <?php endif; ?>
            </section>

            <?php
            /* The personalised study plan: a Premium and Institutional extra
               (3 December 2026). The single recommendation above stays on
               every plan; this adds the next few steps, each with the
               assessment that suits that topic. analytics_study_plan(),
               arithmetic only, no provider call on page load. */
            ?>
            <?php if ($empty === null): ?>
              <?php $canPlan = plan_allows($uid, 'study_plan'); ?>
              <section class="ef-card ef-card-lg">
                <div class="ef-card-head">
                  <div>
                    <div class="ef-card-title">Your study plan</div>
                    <div class="ef-card-sub">The next steps, weakest topic first, with the assessment that suits each</div>
                  </div>
                  <span class="ef-band ef-band-developing">Premium</span>
                </div>
                <?php if (!$canPlan): ?>
                  <div class="ef-plan-locked">
                    <p>
                      Part of the Premium and Institutional plans. Your recommendation above is
                      included on every plan; the study plan lays out the next three steps.
                    </p>
                    <p class="ef-list-meta">Granted by the EduFlex team at no charge. See <a href="settings.php">Settings</a>.</p>
                  </div>
                <?php else: ?>
                  <?php foreach (analytics_study_plan($uid) as $n => $step): ?>
                    <div class="ef-list-row ef-study-step">
                      <span class="ef-list-ico"><?= $n + 1 ?></span>
                      <div class="ef-list-main">
                        <div class="ef-list-title"><?= e($step['action']) ?> &middot; <?= e($step['topic']) ?></div>
                        <div class="ef-list-meta"><?= e($step['why']) ?></div>
                      </div>
                      <?php if ($step['kind'] === 'practice'): ?>
                        <form method="post" action="actions/practice_next.php" style="margin:0;">
                          <?= csrf_field() ?>
                          <input type="hidden" name="topic_progress_id" value="<?= (int) $step['topic_progress_id'] ?>">
                          <button class="ef-btn ef-btn-primary ef-btn-sm" type="submit">Start</button>
                        </form>
                      <?php else: ?>
                        <a class="ef-btn ef-btn-ghost ef-btn-sm" href="practice.php">Open Practice</a>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </section>
            <?php endif; ?>

            <section class="ef-card ef-card-lg">
              <div class="ef-card-head">
                <div>
                  <div class="ef-card-title">Activity this week</div>
                  <div class="ef-card-sub">Scored items completed per day</div>
                </div>
                <span class="ef-primary" style="font-size:12.5px;font-weight:600;">
                  <?= (int) $weekTotal ?> total
                </span>
              </div>
              <div class="ef-bars" data-max="<?= (int) $weekMax ?>">
                <?php foreach ($week as $d): ?>
                  <div class="ef-bar-col" data-value="<?= (int) $d['value'] ?>">
                    <span class="ef-bar"></span>
                    <span class="ef-bar-label"><?= e($d['label']) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            </section>
          </div>

          <div class="ef-col-fixed-360 ef-stack">
            <section class="ef-card ef-card-lg">
              <div style="margin-bottom:16px;">
                <div class="ef-card-title">Topic Mastery</div>
                <div class="ef-card-sub">Weighted accuracy, min. <?= MASTERY_MIN_ITEMS ?> scored items</div>
              </div>

              <div class="ef-mastery">
                <?php foreach ($topics as $t): ?>
                  <?= mastery_row_html(
                        (string) $t['topic_name'],
                        (int) $t['scored_items'] >= MASTERY_MIN_ITEMS ? (float) $t['mastery_score'] : null,
                        (int) $t['scored_items']
                      ) ?>
                <?php endforeach; ?>
              </div>

              <?php $waiting = $stage['topics'] - $stage['scored_topics']; ?>
              <?php if ($waiting > 0): ?>
                <p class="ef-note">
                  <?= (int) $waiting ?> topic<?= $waiting === 1 ? '' : 's' ?>
                  <?= $waiting === 1 ? 'has' : 'have' ?> fewer than
                  <?= MASTERY_MIN_ITEMS ?> scored items, so no value is shown yet.
                </p>
              <?php endif; ?>
            </section>

            <div class="ef-stats">
              <div class="ef-stat">
                <div class="ef-stat-label">Practice time</div>
                <div class="ef-stat-value"><?= e(stats_practice_time($uid)) ?></div>
              </div>
              <div class="ef-stat">
                <div class="ef-stat-label">Activities</div>
                <div class="ef-stat-value"><?= (int) $stage['completed'] ?></div>
              </div>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>

    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
