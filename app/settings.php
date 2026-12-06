<?php
/**
 * EduFlex — Profile Settings
 *
 * GENERATED FILE. Edit the template in build_pages.py, not this file.
 * Every page inside /app is gated: auth_require_login() sends anyone who is
 * not signed in back to the login screen before a single byte is output.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/stats.php';
require_once __DIR__ . '/../includes/avatar.php';
require_once __DIR__ . '/../includes/subscription.php';
auth_require_login();

$user   = auth_user();
$active = 'settings';
$title  = 'Profile Settings';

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
$uid   = (int) $user['user_id'];
$stage = stats_stage($uid);
$ok    = flash_get('profile_ok');
$err   = flash_get('profile_error');
$since = date('F Y', strtotime((string) $user['created_at']));

/* Password, export and delete each report through their own flash key, so a
   failed deletion does not look like a failed profile save. */
$passwordOk  = flash_get('password_ok');
$passwordErr = flash_get('password_error');
$exportErr   = flash_get('export_error');
$deleteErr   = flash_get('delete_error');
$avatarOk    = flash_get('avatar_ok');
$avatarErr   = flash_get('avatar_error');
$emailVerificationOk = flash_get('email_verification_ok');
$emailVerificationErr = flash_get('email_verification_error');
$emailSecurityEnabled = email_verification_enabled();
$emailVerified = $emailSecurityEnabled && verification_user($uid)['email_verified_at'] !== null;

$hasAvatar = avatar_has($uid);
$plan      = subscription_for($uid);
/* Plan requests (3 December 2026): how a learner asks for Premium or
   Institutional. Nothing is paid; the request goes to the team's queue. */
$planPending = plan_request_pending($uid);
$planReqOk   = flash_get('plan_request_ok');
$planReqErr  = flash_get('plan_request_error');
?>
      <div class="ef-content">

        <div class="ef-page-head">
          <div>
            <h2>Profile Settings</h2>
            <p>Manage your identity and learning preferences</p>
          </div>
        </div>

        <?php if ($ok): ?><div class="ef-alert ef-alert-ok"><?= e((string) $ok) ?></div><?php endif; ?>
        <?php if ($err): ?><div class="ef-alert ef-alert-error"><?= e((string) $err) ?></div><?php endif; ?>
        <?php if ($passwordOk): ?><div class="ef-alert ef-alert-ok"><?= e((string) $passwordOk) ?></div><?php endif; ?>
        <?php if ($passwordErr): ?><div class="ef-alert ef-alert-error"><?= e((string) $passwordErr) ?></div><?php endif; ?>
        <?php if ($exportErr): ?><div class="ef-alert ef-alert-error"><?= e((string) $exportErr) ?></div><?php endif; ?>
        <?php if ($deleteErr): ?><div class="ef-alert ef-alert-error"><?= e((string) $deleteErr) ?></div><?php endif; ?>
        <?php if ($avatarOk): ?><div class="ef-alert ef-alert-ok"><?= e((string) $avatarOk) ?></div><?php endif; ?>
        <?php if ($avatarErr): ?><div class="ef-alert ef-alert-error"><?= e((string) $avatarErr) ?></div><?php endif; ?>
        <?php if ($emailVerificationOk): ?><div class="ef-alert ef-alert-ok" role="status"><?= e((string) $emailVerificationOk) ?></div><?php endif; ?>
        <?php if ($emailVerificationErr): ?><div class="ef-alert ef-alert-error" role="alert"><?= e((string) $emailVerificationErr) ?></div><?php endif; ?>

        <div class="ef-row">
          <div class="ef-col ef-stack">

            <section class="ef-card ef-card-lg">
              <div class="ef-card-title" style="margin-bottom:6px;">Email verification</div>
              <p class="ef-card-sub"><?= e((string) $user['email']) ?></p>
              <?php if ($emailVerified): ?>
                <div class="ef-alert ef-alert-ok">Email verified</div>
              <?php elseif ($emailSecurityEnabled): ?>
                <p class="ef-note">Your email is not verified yet. You can verify it now.
                  Your first sign-in in the registering browser grants seven days of trust.
                  After that, or on another browser, you must enter an emailed code to sign in.</p>
                <form action="actions/verify_email.php" method="post">
                  <?= csrf_field() ?>
                  <button class="ef-btn ef-btn-primary" type="submit">Verify Email</button>
                </form>
              <?php else: ?>
                <p class="ef-note">Email verification is currently unavailable.</p>
              <?php endif; ?>
              <p class="ef-note" style="margin-top:12px;">Verifying your email confirms ownership.
                Sign-in codes are still required on new browsers and when browser trust expires.</p>
            </section>

            <!-- Profile picture. Its own form, because a file upload needs
                 enctype="multipart/form-data" and the details form below does
                 not; nesting forms is not allowed, and one combined form would
                 re-post the whole profile every time somebody changed a photo. -->
            <section class="ef-card ef-card-lg">
              <div class="ef-card-title" style="margin-bottom:6px;">Profile picture</div>
              <div class="ef-card-sub" style="margin-bottom:18px;">
                Shown in the top bar and here. Only you ever see it: EduFlex never
                displays one learner's picture to another.
              </div>

              <div class="ef-avatar-edit">
                <?= avatar_html($uid, (string) $user['full_name'], 'ef-avatar-xl') ?>

                <div class="ef-avatar-edit-main">
                  <form action="actions/save_avatar.php" method="post"
                        enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="ef-field" style="margin-bottom:12px;">
                      <label class="ef-label" for="avatar">
                        Choose an image
                        <span class="ef-muted">JPEG, PNG, GIF or WebP, up to 3 MB</span>
                      </label>
                      <input class="ef-input" type="file" id="avatar" name="avatar"
                             accept="image/jpeg,image/png,image/gif,image/webp" required>
                    </div>
                    <button class="ef-btn ef-btn-primary" type="submit">
                      <?= $hasAvatar ? 'Replace picture' : 'Upload picture' ?>
                    </button>
                  </form>

                  <?php if ($hasAvatar): ?>
                    <form action="actions/delete_avatar.php" method="post"
                          style="margin-top:10px;">
                      <?= csrf_field() ?>
                      <button class="ef-btn ef-btn-ghost ef-btn-sm" type="submit">
                        Remove picture
                      </button>
                    </form>
                  <?php else: ?>
                    <p class="ef-muted" style="font-size:11.5px;margin-top:10px;line-height:1.6;">
                      Until you upload one, EduFlex shows your initials.
                    </p>
                  <?php endif; ?>
                </div>
              </div>
            </section>

            <form class="ef-card ef-card-lg" action="actions/save_profile.php" method="post">
              <?= csrf_field() ?>
              <div class="ef-card-title" style="margin-bottom:18px;">Personal details</div>

              <div style="display:flex;align-items:center;gap:16px;margin-bottom:22px;">
                <?= avatar_html($uid, (string) $user['full_name'], '', 'width:64px;height:64px;font-size:20px;') ?>
                <div>
                  <div style="font-size:16px;font-weight:600;"><?= e((string) $user['full_name']) ?></div>
                  <div class="ef-list-meta">Member since <?= e($since) ?></div>
                </div>
              </div>

              <div class="row g-3">
                <div class="col-12 col-md-6">
                  <div class="ef-field" style="margin-bottom:0;">
                    <label class="ef-label" for="fullname">Full Name</label>
                    <input class="ef-input" id="fullname" name="full_name" type="text"
                           value="<?= e((string) $user['full_name']) ?>" maxlength="150" required>
                  </div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="ef-field" style="margin-bottom:0;">
                    <label class="ef-label" for="mail">Email Address</label>
                    <input class="ef-input" id="mail" name="email" type="email"
                           value="<?= e((string) $user['email']) ?>" maxlength="255" required>
                  </div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="ef-field" style="margin-bottom:0;">
                    <label class="ef-label" for="program">Program</label>
                    <input class="ef-input" id="program" name="program" type="text"
                           value="<?= e((string) $user['program']) ?>" maxlength="100">
                  </div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="ef-field" style="margin-bottom:0;">
                    <label class="ef-label" for="year">Year level</label>
                    <select class="ef-input" id="year" name="year_level">
                      <?php foreach ([1,2,3,4,5] as $y): ?>
                        <option value="<?= $y ?>"<?= (int) $user['year_level'] === $y ? ' selected' : '' ?>>
                          Year <?= $y ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
              </div>

              <button class="ef-btn ef-btn-primary" type="submit" style="margin-top:20px;">Save Changes</button>
            </form>

            <!-- Change password -->
            <form class="ef-card ef-card-lg" action="actions/change_password.php" method="post">
              <?= csrf_field() ?>
              <div class="ef-card-title" style="margin-bottom:6px;">Change password</div>
              <div class="ef-card-sub" style="margin-bottom:18px;">
                Your current password is checked first, so a password cannot be changed
                from a session somebody else has got hold of. At least
                <?= (int) AUTH_PASSWORD_MIN ?> characters.
              </div>

              <div class="row g-3">
                <div class="col-12">
                  <div class="ef-field" style="margin-bottom:0;">
                    <label class="ef-label" for="current_password">Current password</label>
                    <input class="ef-input" id="current_password" name="current_password"
                           type="password" autocomplete="current-password" required>
                  </div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="ef-field" style="margin-bottom:0;">
                    <label class="ef-label" for="new_password">New password</label>
                    <input class="ef-input" id="new_password" name="new_password"
                           type="password" autocomplete="new-password"
                           minlength="<?= (int) AUTH_PASSWORD_MIN ?>" required>
                  </div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="ef-field" style="margin-bottom:0;">
                    <label class="ef-label" for="confirm_password">Confirm new password</label>
                    <input class="ef-input" id="confirm_password" name="confirm_password"
                           type="password" autocomplete="new-password"
                           minlength="<?= (int) AUTH_PASSWORD_MIN ?>" required>
                  </div>
                </div>
              </div>

              <button class="ef-btn ef-btn-primary" type="submit" style="margin-top:20px;">
                Change password
              </button>
            </form>

            <section class="ef-card ef-card-lg">
              <div class="ef-card-title" style="margin-bottom:6px;">Your data</div>
              <div class="ef-card-sub" style="margin-bottom:16px;">
                <?= (int) $stage['resources'] ?> material<?= $stage['resources'] === 1 ? '' : 's' ?>,
                <?= (int) $stage['topics'] ?> topic<?= $stage['topics'] === 1 ? '' : 's' ?>,
                <?= (int) $stage['scored_items'] ?> scored answer<?= $stage['scored_items'] === 1 ? '' : 's' ?>
                stored against this account.
              </div>

              <p class="ef-second" style="font-size:12.5px;line-height:1.6;margin-bottom:16px;">
                The export is a single JSON file holding your account details, your
                materials list, every topic with its mastery score, and every answer you
                have given with whether it was marked correct. The uploaded files
                themselves are not included, since you already have those.
              </p>

              <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <form data-no-loading action="actions/export_data.php" method="post" style="margin:0;">
                  <?= csrf_field() ?>
                  <button class="ef-btn ef-btn-primary" type="submit">Export my data</button>
                </form>
                <a class="ef-btn ef-btn-ghost" href="companion.php">Manage materials</a>
              </div>
            </section>

            <!-- Delete account. Chapter III promises a participant can withdraw
                 and remove their data; this is that promise. -->
            <form class="ef-card ef-card-lg" action="actions/delete_account.php" method="post">
              <?= csrf_field() ?>
              <div class="ef-card-title" style="margin-bottom:6px;color:var(--ef-weak);">
                Delete my account
              </div>
              <div class="ef-card-sub" style="margin-bottom:16px;">
                This cannot be undone, and the project team cannot restore it for you.
              </div>

              <p class="ef-second" style="font-size:12.5px;line-height:1.6;margin-bottom:16px;">
                Deleting removes your account, your uploaded files, the text extracted
                from them, every topic and mastery score, every practice attempt and
                answer, your conversations with the companion, your notifications and
                your support requests. If you are taking part in the study and want to
                withdraw, export your data first, then delete from here. You do not have
                to ask anybody.
              </p>

              <div class="ef-field">
                <label class="ef-label" for="confirm_email">
                  Type <strong><?= e((string) $user['email']) ?></strong> to confirm
                </label>
                <input class="ef-input" id="confirm_email" name="confirm_email" type="text"
                       placeholder="<?= e((string) $user['email']) ?>"
                       autocomplete="off" spellcheck="false" required>
              </div>

              <button class="ef-btn ef-btn-ghost" type="submit"
                      style="border-color:var(--ef-weak);color:var(--ef-weak);">
                Delete my account permanently
              </button>
            </form>
          </div>

          <div class="ef-col-fixed-360 ef-stack">
            <?php
            /* Account and Access Management 5: Manage Subscription. Since
               3 December 2026 the business model the panel recommended: Free,
               Premium and Institutional, granted by the EduFlex team with no
               payment. The card states the plan, what it includes, what is
               left of its allowances, and the other plans for comparison;
               see includes/subscription.php. */
            ?>
            <section class="ef-card ef-card-lg" id="your-plan">
              <div class="ef-card-head" style="margin-bottom:6px;">
                <div class="ef-card-title">Your plan</div>
                <span class="ef-band ef-band-<?= e(subscription_status_band($plan['status'])) ?>">
                  <?= e($plan['label']) ?>
                </span>
              </div>
              <div class="ef-card-sub" style="margin-bottom:14px;">
                <?= e(subscription_since($plan)) ?>
              </div>

              <?php if ($plan['lapsed']): ?>
                <div class="ef-alert ef-alert-error" style="font-size:12.5px;">
                  This plan is <?= e(strtolower(subscription_status_label($plan['status']))) ?>
                  <?= $plan['status'] === 'active' ? '(its end date has passed)' : '' ?>,
                  so the Free plan's settings apply until the EduFlex team renews it.
                </div>
              <?php endif; ?>

              <?php if ($plan['institution'] !== null): ?>
                <p class="ef-second" style="font-size:12.5px;margin-bottom:10px;">
                  Through <strong><?= e($plan['institution']['name']) ?></strong>. The EduFlex team
                  can see your progress summary alongside the rest of your institution's group.
                </p>
              <?php endif; ?>

              <p class="ef-second" style="font-size:12.5px;line-height:1.6;margin-bottom:12px;">
                <?= e($plan['summary']) ?>
              </p>

              <ul class="ef-plan-includes">
                <?php foreach ($plan['includes'] as $feature): ?>
                  <li><?= e($feature) ?></li>
                <?php endforeach; ?>
              </ul>

              <?php $allow = plan_allowance_lines($uid); ?>
              <?php if ($allow['generations'] !== null || $allow['mock_exams'] !== null): ?>
                <div class="ef-plan-usage">
                  <?php foreach ($allow as $line): if ($line === null) { continue; } ?>
                    <p><?= e($line) ?></p>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php
              /* The other plans, for comparison. Each list is computed from the
                 same settings that are enforced, so it cannot promise more
                 than the plan does. There is no Buy button: plans are granted
                 by the EduFlex team, and subscription_cost_statement() says so. */
              ?>
              <?php foreach (plan_definitions() as $key => $other): ?>
                <?php if ($key === $plan['plan']) { continue; } ?>
                <div class="ef-plan-future">
                  <span class="ef-eyebrow"><?= e((string) $other['label']) ?><?= $other['is_offered'] ? '' : ' &middot; not offered' ?></span>
                  <p><?= e((string) $other['summary']) ?></p>
                  <ul class="ef-plan-includes ef-plan-includes-muted">
                    <?php foreach (plan_features($other) as $feature): ?>
                      <li><?= e($feature) ?></li>
                    <?php endforeach; ?>
                  </ul>
                  <?php if ((string) $other['price_note'] !== ''): ?>
                    <p class="ef-list-meta" style="margin-top:6px;"><?= e((string) $other['price_note']) ?></p>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>

              <?php
              /* Requesting a plan. The learner's way to "subscribe": no payment,
                 so the request goes to the team's support queue and is approved
                 there. Offered for every plan they are not already on. */
              $requestable = array_filter(plan_definitions(), static fn(array $p, string $k): bool =>
                  $k !== SUBSCRIPTION_DEFAULT_PLAN && $k !== $plan['effective'] && $p['is_offered'],
                  ARRAY_FILTER_USE_BOTH);
              ?>
              <div class="ef-plan-request">
                <?php if ($planReqOk): ?><div class="ef-alert ef-alert-ok"><?= e((string) $planReqOk) ?></div><?php endif; ?>
                <?php if ($planReqErr): ?><div class="ef-alert ef-alert-error"><?= e((string) $planReqErr) ?></div><?php endif; ?>

                <?php if ($planPending !== null): ?>
                  <span class="ef-eyebrow">Request pending</span>
                  <p>
                    You asked for <strong><?= e((string) plan_definition((string) $planPending['plan'])['label']) ?></strong>
                    <?= $planPending['school'] !== '' ? 'through ' . e((string) $planPending['school']) : '' ?>
                    on <?= e(date('j F Y', strtotime((string) $planPending['created_at']) ?: time())) ?>.
                    The team answers on your Support page, and you will get a notification.
                  </p>
                  <a class="ef-btn ef-btn-ghost ef-btn-sm" href="support_thread.php?id=<?= (int) $planPending['request_id'] ?>">View your request</a>
                <?php elseif ($requestable): ?>
                  <span class="ef-eyebrow">Request a plan</span>
                  <form method="post" action="actions/plan_request.php" data-plan-request>
                    <?= csrf_field() ?>
                    <div class="ef-plan-request-options">
                      <?php $first = true; foreach ($requestable as $key => $p): ?>
                        <label class="ef-plan-request-option">
                          <input type="radio" name="plan" value="<?= e($key) ?>" <?= $first ? 'checked' : '' ?>>
                          <span><strong><?= e((string) $p['label']) ?></strong>
                            <span class="ef-list-meta" style="display:block;margin:0;"><?= e((string) $p['price_note']) ?></span></span>
                        </label>
                      <?php $first = false; endforeach; ?>
                    </div>
                    <?php if (isset($requestable['institutional'])): ?>
                      <div class="ef-field" data-school-field>
                        <label class="ef-label" for="plan-school">School or institution <span class="ef-list-meta">(Institutional only)</span></label>
                        <input class="ef-input" id="plan-school" name="school" maxlength="160" placeholder="e.g. University of Cebu">
                      </div>
                    <?php endif; ?>
                    <div class="ef-field">
                      <label class="ef-label" for="plan-note">Note to the team <span class="ef-list-meta">(optional)</span></label>
                      <textarea class="ef-input" id="plan-note" name="note" rows="2" maxlength="1000"
                                placeholder="e.g. I am preparing for the board exam in March"></textarea>
                    </div>
                    <button class="ef-btn ef-btn-primary ef-btn-block" type="submit">Send request</button>
                  </form>
                <?php endif; ?>
              </div>

              <a class="ef-btn ef-btn-ghost ef-btn-block" href="pricing.php" style="margin-top:12px;">
                See Plans and Pricing
              </a>

              <p class="ef-legal-note" style="font-size:12px;margin-top:14px;">
                <?= e(subscription_cost_statement()) ?>
              </p>
            </section>

            <section class="ef-card ef-card-lg">
              <div class="ef-card-title" style="margin-bottom:14px;">Account</div>
              <div class="ef-list-meta" style="margin-bottom:4px;">Status</div>
              <span class="ef-band ef-band-<?= $user['account_status'] === 'active' ? 'mastered' : 'weak' ?>">
                <?= e(ucfirst((string) $user['account_status'])) ?>
              </span>
              <div style="margin-top:18px;">
                <a class="ef-btn ef-btn-ghost ef-btn-block ef-btn-field" href="../auth/logout.php">Sign out</a>
              </div>
            </section>

            <section class="ef-card ef-card-sky">
              <span class="ef-eyebrow">Responsible AI</span>
              <p class="ef-second" style="font-size:12.5px;margin-top:8px;line-height:1.6;">
                EduFlex uses a large language model to read your materials and generate
                activities. Output can contain errors. It never contributes to official grades.
              </p>
            </section>
          </div>
        </div>
      </div>

    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
