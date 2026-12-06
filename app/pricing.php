<?php
/**
 * EduFlex — Plans and Pricing
 *
 * GENERATED FILE. Edit the template in build_pages.py, not this file.
 * Every page inside /app is gated: auth_require_login() sends anyone who is
 * not signed in back to the login screen before a single byte is output.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/subscription.php';
auth_require_login();

$user   = auth_user();
$active = 'pricing';
$title  = 'Plans and Pricing';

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
$uid       = (int) $user['user_id'];
$sub       = subscription_for($uid);
$plans     = plan_definitions();
$demo      = subscription_demo_mode();
$pending   = plan_request_pending($uid);
$pricingOk = flash_get('pricing_ok');
$pricingEr = flash_get('pricing_error');
$current   = (string) $sub['effective'];
$curOrder  = (int) $plans[$current]['sort_order'];
$dateOf    = static fn($v): string => $v ? date('j F Y', strtotime((string) $v) ?: time()) : '';
$cell      = static fn($v): string => $v === null ? 'Unlimited' : ((int) $v === 0 ? '&ndash;' : (string) (int) $v);
?>
      <div class="ef-content">

        <div class="ef-page-head">
          <div>
            <h2>Plans and Pricing</h2>
            <p>Start free. Upgrade only when you need more practice, and switch back whenever you like.</p>
          </div>
        </div>

        <?php if ($pricingOk): ?><div class="ef-alert ef-alert-ok"><?= e((string) $pricingOk) ?></div><?php endif; ?>
        <?php if ($pricingEr): ?><div class="ef-alert ef-alert-error"><?= e((string) $pricingEr) ?></div><?php endif; ?>

        <?php if ($demo): ?>
          <div class="ef-demo-banner" role="note">
            <strong>Demonstration mode.</strong>
            Payments are not processed in this version of EduFlex. Upgrading here switches the plan on
            for <?= (int) SUBSCRIPTION_DEMO_DAYS ?> days so its features can be tried, and
            <strong>no payment is taken or confirmed</strong>. Prices are the planned student pricing.
          </div>
        <?php else: ?>
          <div class="ef-demo-banner ef-demo-banner-off" role="note">
            Payments are not processed in this version of EduFlex. Choosing a paid plan sends a request,
            and the EduFlex team switches it on. No payment is taken.
          </div>
        <?php endif; ?>

        <section class="ef-card ef-card-lg ef-sub-status<?= $sub['expiring'] || $sub['lapsed'] ? ' is-warning' : '' ?>" id="current">
          <div class="ef-sub-status-main">
            <span class="ef-eyebrow">Your subscription</span>
            <div class="ef-sub-status-plan">
              <?= e($sub['label']) ?>
              <span class="ef-band ef-band-<?= e($sub['lapsed'] ? 'weak' : subscription_status_band($sub['status'])) ?>">
                <?= $sub['lapsed'] ? 'Ended' : e(subscription_status_label($sub['status'])) ?>
              </span>
              <?php if ($sub['activation'] === 'demo' && !$sub['lapsed']): ?>
                <span class="ef-band ef-band-developing">Demonstration</span>
              <?php endif; ?>
            </div>
            <?php if ($sub['lapsed']): ?>
              <p class="ef-sub-status-note">This plan has ended, so you have the Free plan's features now. Everything you did is kept.</p>
            <?php elseif ($sub['expiring']): ?>
              <p class="ef-sub-status-note">
                Ends <?= (int) $sub['days_left'] === 0 ? 'today' : 'in ' . (int) $sub['days_left'] . ' day' . ((int) $sub['days_left'] === 1 ? '' : 's') ?>.
                After that you move to Free automatically and keep everything.
              </p>
            <?php endif; ?>
          </div>
          <dl class="ef-sub-status-facts">
            <dt>Price</dt>
            <dd><?= e($sub['price']) ?><?= $sub['plan'] === 'institutional' ? '' : ' / month' ?></dd>
            <dt>Started</dt>
            <dd><?= $sub['started_at'] ? e($dateOf($sub['started_at'])) : 'When you registered' ?></dd>
            <dt>Ends</dt>
            <dd>
              <?php if ($sub['expires_at']): ?>
                <?= e($dateOf($sub['expires_at'])) ?>
                <?php if (!$sub['lapsed'] && $sub['days_left'] !== null): ?>
                  <span class="ef-list-meta" style="margin:0;">(<?= (int) $sub['days_left'] ?> day<?= (int) $sub['days_left'] === 1 ? '' : 's' ?> left)</span>
                <?php endif; ?>
              <?php else: ?>
                No end date
              <?php endif; ?>
            </dd>
            <?php if ($sub['institution'] !== null): ?>
              <dt>School</dt><dd><?= e($sub['institution']['name']) ?></dd>
            <?php endif; ?>
          </dl>
        </section>

        <div class="ef-price-grid">
          <?php foreach ($plans as $key => $p): ?>
            <?php
              if (!$p['is_offered'] && $key !== $current) { continue; }
              $isCurrent  = $key === $current;
              $isRecommended = $key === SUBSCRIPTION_RECOMMENDED_PLAN;
              $isUp       = (int) $p['sort_order'] > $curOrder;
              $canRenew   = $isCurrent && $sub['expiring'] && in_array($key, SUBSCRIPTION_SELF_SERVICE_PLANS, true) && $demo;
            ?>
            <section class="ef-card ef-price-card<?= $isRecommended ? ' is-recommended' : '' ?><?= $isCurrent ? ' is-current' : '' ?>"
                     data-plan="<?= e($key) ?>">
              <?php if ($isRecommended): ?><span class="ef-price-ribbon">Recommended</span><?php endif; ?>
              <div class="ef-price-name"><?= e((string) $p['label']) ?></div>
              <div class="ef-price-amount">
                <span class="ef-price-figure"><?= e(plan_price_label($key)) ?></span>
                <?php if ($key !== 'institutional'): ?><span class="ef-price-per">/ month</span><?php endif; ?>
              </div>
              <p class="ef-price-summary"><?= e((string) $p['summary']) ?></p>
              <ul class="ef-plan-includes ef-price-features">
                <?php foreach (plan_features($p) as $feature): ?><li><?= e($feature) ?></li><?php endforeach; ?>
              </ul>
              <p class="ef-price-note"><?= e((string) $p['price_note']) ?></p>

              <div class="ef-price-action">
                <?php if ($isCurrent && !$canRenew): ?>
                  <button class="ef-btn ef-btn-ghost ef-btn-block" type="button" disabled>Your current plan</button>
                <?php elseif ($key === 'institutional'): ?>
                  <a class="ef-btn ef-btn-ghost ef-btn-block" href="settings.php#your-plan">Request through your school</a>
                <?php elseif ($key !== SUBSCRIPTION_DEFAULT_PLAN && !$demo && $pending !== null): ?>
                  <button class="ef-btn ef-btn-ghost ef-btn-block" type="button" disabled>Request pending</button>
                <?php else: ?>
                  <?php
                    if ($key === SUBSCRIPTION_DEFAULT_PLAN) {
                        $label   = 'Switch to Free';
                        $confirm = 'Switch to the Free plan now? Paid features stop straight away. '
                                 . 'Your materials, answers and mastery are all kept.';
                    } elseif (!$demo) {
                        $label   = 'Request ' . $p['label'];
                        $confirm = 'Send a request for ' . $p['label'] . '? The EduFlex team switches it on. No payment is taken.';
                    } else {
                        $label   = ($canRenew ? 'Renew' : ($isUp ? 'Upgrade' : 'Switch')) . ' (demo)';
                        $confirm = 'Demonstration mode: no payment will be taken or confirmed. '
                                 . $p['label'] . ' will be on for ' . SUBSCRIPTION_DEMO_DAYS . ' days so you can try it.';
                    }
                  ?>
                  <form method="post" action="actions/subscription_change.php" data-confirm="<?= e($confirm) ?>" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="plan" value="<?= e($key) ?>">
                    <button class="ef-btn <?= $isUp || $canRenew ? 'ef-btn-primary' : 'ef-btn-ghost' ?> ef-btn-block" type="submit">
                      <?= e($label) ?>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </section>
          <?php endforeach; ?>
        </div>

        <section class="ef-card ef-card-lg" style="margin-top:20px;" id="compare">
          <div class="ef-card-title" style="margin-bottom:4px;">Compare plans</div>
          <div class="ef-card-sub" style="margin-bottom:14px;">What each plan includes, side by side. These are the limits EduFlex enforces.</div>
          <div style="overflow-x:auto;">
            <table class="ef-table ef-compare-table">
              <thead>
                <tr>
                  <th>Feature</th>
                  <?php foreach ($plans as $key => $p): if (!$p['is_offered'] && $key !== $current) { continue; } ?>
                    <th class="<?= $key === $current ? 'is-current' : '' ?>"><?= e((string) $p['label']) ?></th>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php
                  $rows = [
                      ['Price per month', static fn($k, $p) => e(plan_price_label($k))],
                      ['New AI question sets a day', static fn($k, $p) => $cell($p['daily_generations'])],
                      ['New mock examinations a week', static fn($k, $p) => $cell($p['weekly_mock_exams'])],
                      ['Multiple-choice and identification practice', static fn() => '&#10003;'],
                      ['AI Learning Companion', static fn() => '&#10003;'],
                      ['Mastery tracking and recommendations', static fn() => '&#10003;'],
                      ['Advanced learning analytics', static fn($k, $p) => $p['advanced_analytics'] ? '&#10003;' : '&ndash;'],
                      ['Personalised study plan', static fn($k, $p) => $p['study_plan'] ? '&#10003;' : '&ndash;'],
                      ['Group learning through a school', static fn($k, $p) => $p['group_access'] ? '&#10003;' : '&ndash;'],
                      ['Export and delete your data', static fn() => '&#10003;'],
                  ];
                ?>
                <?php foreach ($rows as [$rowLabel, $value]): ?>
                  <tr>
                    <td><?= e($rowLabel) ?></td>
                    <?php foreach ($plans as $key => $p): if (!$p['is_offered'] && $key !== $current) { continue; } ?>
                      <td class="<?= $key === $current ? 'is-current' : '' ?>"><?= $value($key, $p) ?></td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="ef-card ef-card-lg ef-help-list" style="margin-top:20px;">
          <div class="ef-card-title" style="margin-bottom:10px;">Questions about plans</div>
          <details>
            <summary>Is any money taken?</summary>
            <p>No. This version of EduFlex has no payment system: no card, no e-wallet, no transfer.
              The prices are the planned student pricing. Paid plans are switched on
              <?= $demo ? 'in demonstration mode' : 'by the EduFlex team' ?>, and nothing is charged or confirmed.</p>
          </details>
          <details>
            <summary>What happens when a plan ends?</summary>
            <p>You move to the Free plan automatically, the moment the end date passes. Every material,
              answer and mastery score is kept. You get a reminder <?= (int) SUBSCRIPTION_REMIND_DAYS ?> days before,
              when you sign in.</p>
          </details>
          <details>
            <summary>Can I go back to Free?</summary>
            <p>Yes, any time, from this page. The change is immediate and nothing is deleted.</p>
          </details>
          <details>
            <summary>Why is Student Premium recommended?</summary>
            <p>It gives four times the daily questions of Free, weekly mock examinations, advanced
              analytics and a study plan, which covers a normal semester of review. EduFlex Pro removes
              the limits for heavy review seasons such as board exams.</p>
          </details>
        </section>

        <p class="ef-legal-note" style="font-size:12px;margin-top:16px;"><?= e(subscription_cost_statement()) ?></p>
      </div>

    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
