<?php
/**
 * EduFlex — Plans and Institutions
 *
 * GENERATED FILE. Edit the template in build_pages.py, not this file.
 * Every page inside /app is gated: auth_require_login() sends anyone who is
 * not signed in back to the login screen before a single byte is output.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/subscription.php';
admin_require();
auth_require_login();

$user   = auth_user();
$active = 'admin_plans';
$title  = 'Plans and Institutions';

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
$ok           = flash_get('plans_ok');
$err          = flash_get('plans_error');
$ready        = plan_table_ready();
$plans        = plan_definitions();
$counts       = plan_subscriber_counts();
$institutions = institution_list();
$openId       = (int) ($_GET['institution'] ?? 0);
$open         = $openId > 0 ? institution_get($openId) : null;
$members      = $open !== null ? institution_members($openId) : [];
$limitValue   = static fn($v): string => $v === null ? '' : (string) (int) $v;
$pctOrDash    = static fn($v): string => $v === null ? '&ndash;' : round((float) $v) . '%';
?>
      <div class="ef-content">

        <div class="ef-page-head">
          <div>
            <h2>Plans and Institutions</h2>
            <p>The business model: what each plan includes, who is on it, and the partner schools</p>
          </div>
        </div>

        <?php if ($ok): ?><div class="ef-alert ef-alert-ok"><?= e((string) $ok) ?></div><?php endif; ?>
        <?php if ($err): ?><div class="ef-alert ef-alert-error"><?= e((string) $err) ?></div><?php endif; ?>
        <?php if (!$ready): ?>
          <div class="ef-alert ef-alert-error">
            The plan tables are not installed on this database yet, so no limits apply and nothing
            here can be saved. Run <code>php tools/migrate.php --apply</code>, or on shared hosting
            run the 3 December section of <code>database/02_migrations.sql</code> in phpMyAdmin.
          </div>
        <?php endif; ?>

        <div class="ef-stats" style="margin-bottom:20px;">
          <?php foreach ($plans as $key => $p): ?>
            <div class="ef-stat">
              <div class="ef-stat-label"><?= e((string) $p['label']) ?></div>
              <div class="ef-stat-value"><?= (int) ($counts[$key] ?? 0) ?></div>
              <div class="ef-list-meta">learner<?= (int) ($counts[$key] ?? 0) === 1 ? '' : 's' ?></div>
            </div>
          <?php endforeach; ?>
          <div class="ef-stat">
            <div class="ef-stat-label">Institutions</div>
            <div class="ef-stat-value"><?= count($institutions) ?></div>
            <div class="ef-list-meta">partner schools</div>
          </div>
        </div>

        <?php $demoOn = subscription_demo_mode(); ?>
        <section class="ef-card ef-card-lg ef-demo-admin" id="demo-mode">
          <div>
            <div class="ef-card-title" style="margin-bottom:4px;">Demonstration mode
              <span class="ef-band ef-band-<?= $demoOn ? 'developing' : 'none' ?>"><?= $demoOn ? 'On' : 'Off' ?></span>
            </div>
            <p class="ef-note" style="margin:0;">
              Payments are not processed. <strong>On:</strong> learners can switch Student Premium or EduFlex Pro
              on themselves for <?= (int) SUBSCRIPTION_DEMO_DAYS ?> days from Plans and Pricing, labelled as a
              demonstration with no payment taken or confirmed. <strong>Off:</strong> those buttons send a plan
              request for you to approve instead. Plans already active are not changed.
            </p>
          </div>
          <form method="post" action="actions/admin_subscription_mode.php" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="demo_mode" value="<?= $demoOn ? '0' : '1' ?>">
            <button class="ef-btn <?= $demoOn ? 'ef-btn-ghost' : 'ef-btn-primary' ?>" type="submit" <?= $ready ? '' : 'disabled' ?>>
              <?= $demoOn ? 'Turn off' : 'Turn on' ?>
            </button>
          </form>
        </section>

        <p class="ef-note" style="margin:0 0 14px;">
          <?= e(subscription_cost_statement()) ?>
          Give a learner a plan from their page in Manage User Accounts.
        </p>

        <div class="ef-plan-admin-grid">
          <?php foreach ($plans as $key => $p): ?>
            <form class="ef-card ef-card-lg ef-plan-admin" id="plan-<?= e($key) ?>"
                  method="post" action="actions/admin_plan_save.php">
              <?= csrf_field() ?>
              <input type="hidden" name="plan_key" value="<?= e($key) ?>">
              <div class="ef-card-head" style="margin-bottom:10px;">
                <div class="ef-card-title"><?= e((string) $p['label']) ?></div>
                <span class="ef-band ef-band-<?= $p['is_offered'] ? 'mastered' : 'none' ?>">
                  <?= $p['is_offered'] ? 'Offered' : 'Not offered' ?>
                </span>
              </div>

              <div class="ef-field">
                <label class="ef-label" for="label-<?= e($key) ?>">Name</label>
                <input class="ef-input" id="label-<?= e($key) ?>" name="label" maxlength="40"
                       value="<?= e((string) $p['label']) ?>" required>
              </div>
              <div class="ef-field">
                <label class="ef-label" for="summary-<?= e($key) ?>">Description</label>
                <textarea class="ef-input" id="summary-<?= e($key) ?>" name="summary" rows="3"
                          maxlength="255" required><?= e((string) $p['summary']) ?></textarea>
              </div>
              <div class="ef-field">
                <label class="ef-label" for="monthly-<?= e($key) ?>">Monthly price (&#8369;)</label>
                <input class="ef-input" id="monthly-<?= e($key) ?>" name="price_monthly" inputmode="decimal"
                       value="<?= e(rtrim(rtrim(number_format((float) $p['price_monthly'], 2, '.', ''), '0'), '.')) ?>"
                       <?= $key === SUBSCRIPTION_DEFAULT_PLAN ? 'readonly' : '' ?>>
              </div>
              <div class="ef-field">
                <label class="ef-label" for="price-<?= e($key) ?>">Price note</label>
                <input class="ef-input" id="price-<?= e($key) ?>" name="price_note" maxlength="120"
                       value="<?= e((string) $p['price_note']) ?>">
              </div>
              <div class="ef-plan-admin-limits">
                <div class="ef-field">
                  <label class="ef-label" for="gen-<?= e($key) ?>">AI question sets a day</label>
                  <input class="ef-input" id="gen-<?= e($key) ?>" name="daily_generations"
                         inputmode="numeric" placeholder="Unlimited"
                         value="<?= e($limitValue($p['daily_generations'])) ?>">
                </div>
                <div class="ef-field">
                  <label class="ef-label" for="exam-<?= e($key) ?>">New mock exams a week</label>
                  <input class="ef-input" id="exam-<?= e($key) ?>" name="weekly_mock_exams"
                         inputmode="numeric" placeholder="Unlimited"
                         value="<?= e($limitValue($p['weekly_mock_exams'])) ?>">
                </div>
              </div>
              <p class="ef-note" style="margin:-6px 0 12px;">Blank is unlimited. 0 means not included.</p>

              <?php foreach ([
                  'advanced_analytics' => 'Advanced learning analytics',
                  'study_plan'         => 'Personalised study plan',
                  'group_access'       => 'Group learning through an institution',
                  'is_offered'         => 'Offered to learners',
              ] as $flag => $flagLabel): ?>
                <label class="ef-check" style="margin-bottom:6px;">
                  <input type="checkbox" name="<?= $flag ?>" value="1" <?= $p[$flag] ? 'checked' : '' ?>
                         <?= $flag === 'is_offered' && $key === SUBSCRIPTION_DEFAULT_PLAN ? 'disabled' : '' ?>>
                  <span><?= e($flagLabel) ?></span>
                </label>
              <?php endforeach; ?>
              <?php if ($key === SUBSCRIPTION_DEFAULT_PLAN): ?>
                <input type="hidden" name="is_offered" value="1">
              <?php endif; ?>

              <div class="ef-plan-admin-preview">
                <span class="ef-eyebrow">Learners see</span>
                <ul class="ef-plan-includes">
                  <?php foreach (plan_features($p) as $feature): ?><li><?= e($feature) ?></li><?php endforeach; ?>
                </ul>
              </div>

              <button class="ef-btn ef-btn-primary ef-btn-block" type="submit" <?= $ready ? '' : 'disabled' ?>>
                Save <?= e((string) $p['label']) ?>
              </button>
            </form>
          <?php endforeach; ?>
        </div>

        <section class="ef-card ef-card-lg" id="institutions" style="margin-top:20px;">
          <div class="ef-card-head">
            <div>
              <div class="ef-card-title">Institutional partners</div>
              <div class="ef-card-sub">Schools whose students use EduFlex as a group, and how each group is doing</div>
            </div>
          </div>

          <?php if (!$institutions): ?>
            <p class="ef-note">No institutions yet. Add the first one below.</p>
          <?php else: ?>
            <div style="overflow-x:auto;">
              <table class="ef-table">
                <thead><tr>
                  <th>Institution</th><th>Members</th><th>Active (30 days)</th>
                  <th>Avg mastery</th><th>Avg score</th><th>Status</th><th></th>
                </tr></thead>
                <tbody>
                <?php foreach ($institutions as $i): ?>
                  <tr<?= (int) $i['institution_id'] === $openId ? ' class="is-selected"' : '' ?>>
                    <td><strong><?= e((string) $i['name']) ?></strong>
                      <?php if ($i['contact_name'] !== '' || $i['contact_email'] !== ''): ?>
                        <div class="ef-list-meta" style="margin:0;">
                          <?= e(trim($i['contact_name'] . ' ' . ($i['contact_email'] !== '' ? '(' . $i['contact_email'] . ')' : ''))) ?>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td><?= (int) $i['members'] ?></td>
                    <td><?= (int) $i['active_30d'] ?></td>
                    <td><?= $pctOrDash($i['avg_mastery']) ?></td>
                    <td><?= $pctOrDash($i['avg_score']) ?></td>
                    <td><span class="ef-band ef-band-<?= (int) $i['is_active'] === 1 ? 'mastered' : 'none' ?>">
                      <?= (int) $i['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                    <td><a class="ef-assess-link" href="admin_plans.php?institution=<?= (int) $i['institution_id'] ?>#institutions">Open</a></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>

          <?php if ($open !== null): ?>
            <div class="ef-plan-institution">
              <div class="ef-card-head" style="margin-bottom:10px;">
                <div class="ef-card-title"><?= e((string) $open['name']) ?>: learners</div>
                <a class="ef-assess-link" href="admin_plans.php#institutions">Close</a>
              </div>
              <?php if (!$members): ?>
                <p class="ef-note">
                  No learners yet. Open a learner in Manage User Accounts and choose this
                  institution in their Subscription card.
                </p>
              <?php else: ?>
                <div style="overflow-x:auto;">
                  <table class="ef-table">
                    <thead><tr>
                      <th>Learner</th><th>Plan</th><th>Topics</th><th>Avg mastery</th>
                      <th>Attempts</th><th>Avg score</th><th>Last active</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($members as $m): ?>
                      <tr>
                        <td><a href="admin_user.php?id=<?= (int) $m['user_id'] ?>"><?= e((string) $m['full_name']) ?></a>
                          <div class="ef-list-meta" style="margin:0;"><?= e((string) $m['email']) ?></div></td>
                        <td><?= e((string) plan_definition((string) $m['plan_type'])['label']) ?></td>
                        <td><?= (int) $m['topics'] ?></td>
                        <td><?= $pctOrDash($m['avg_mastery']) ?></td>
                        <td><?= (int) $m['attempts'] ?></td>
                        <td><?= $pctOrDash($m['avg_score']) ?></td>
                        <td><?= $m['last_active'] !== null ? e(date('j M Y', strtotime((string) $m['last_active']) ?: time())) : 'Never' ?></td>
                      </tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>

              <form method="post" action="actions/admin_institution_save.php" class="ef-plan-inst-form">
                <?= csrf_field() ?>
                <input type="hidden" name="institution_id" value="<?= (int) $open['institution_id'] ?>">
                <div class="ef-field"><label class="ef-label" for="inst-name">Name</label>
                  <input class="ef-input" id="inst-name" name="name" maxlength="160" required value="<?= e((string) $open['name']) ?>"></div>
                <div class="ef-field"><label class="ef-label" for="inst-contact">Contact person</label>
                  <input class="ef-input" id="inst-contact" name="contact_name" maxlength="150" value="<?= e((string) $open['contact_name']) ?>"></div>
                <div class="ef-field"><label class="ef-label" for="inst-email">Contact email</label>
                  <input class="ef-input" id="inst-email" name="contact_email" type="email" maxlength="255" value="<?= e((string) $open['contact_email']) ?>"></div>
                <label class="ef-check"><input type="checkbox" name="is_active" value="1" <?= (int) $open['is_active'] === 1 ? 'checked' : '' ?>>
                  <span>Active (inactive keeps its members but takes no new ones)</span></label>
                <button class="ef-btn ef-btn-ghost" type="submit" <?= $ready ? '' : 'disabled' ?>>Save institution</button>
              </form>
            </div>
          <?php endif; ?>

          <form method="post" action="actions/admin_institution_save.php" class="ef-plan-inst-form ef-plan-inst-new">
            <?= csrf_field() ?>
            <div class="ef-card-title" style="font-size:14px;">Add an institution</div>
            <div class="ef-field"><label class="ef-label" for="new-inst-name">Name</label>
              <input class="ef-input" id="new-inst-name" name="name" maxlength="160" required placeholder="e.g. University of Cebu"></div>
            <div class="ef-field"><label class="ef-label" for="new-inst-contact">Contact person</label>
              <input class="ef-input" id="new-inst-contact" name="contact_name" maxlength="150"></div>
            <div class="ef-field"><label class="ef-label" for="new-inst-email">Contact email</label>
              <input class="ef-input" id="new-inst-email" name="contact_email" type="email" maxlength="255"></div>
            <button class="ef-btn ef-btn-primary" type="submit" <?= $ready ? '' : 'disabled' ?>>Add institution</button>
          </form>
        </section>
      </div>

    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
