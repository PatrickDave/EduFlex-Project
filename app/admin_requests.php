<?php
/**
 * EduFlex — Manage Requests
 *
 * GENERATED FILE. Edit the template in build_pages.py, not this file.
 * Every page inside /app is gated: auth_require_login() sends anyone who is
 * not signed in back to the login screen before a single byte is output.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
admin_require();
auth_require_login();

$user   = auth_user();
$active = 'admin_requests';
$title  = 'Manage Requests';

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
/* Every request, with filters and the status buttons. */
$statusFilter = (string) ($_GET['status'] ?? '');
$typeFilter   = (string) ($_GET['type'] ?? '');

$requests = admin_requests($statusFilter, $typeFilter);
$counts   = admin_status_counts();
$ok       = flash_get('admin_ok');
$err      = flash_get('admin_error');

/* Filter links are rebuilt from the validated values rather than echoing the
   query string back, so nothing a visitor types reaches the href. */
$keep = static function (array $over) use ($statusFilter, $typeFilter): string {
    $q = array_filter([
        'status' => $over['status'] ?? $statusFilter,
        'type'   => $over['type']   ?? $typeFilter,
    ], static fn($v) => (string) $v !== '');
    return $q === [] ? 'admin_requests.php' : 'admin_requests.php?' . http_build_query($q);
};
?>
      <div class="ef-content">

        <div class="ef-page-head">
          <div>
            <h2>Manage requests</h2>
            <p>Every request learners have sent, and where each one stands</p>
          </div>
        </div>

        <?php if ($ok): ?>
          <div class="ef-alert ef-alert-ok"><?= e((string) $ok) ?></div>
        <?php endif; ?>
        <?php if ($err): ?>
          <div class="ef-alert ef-alert-error"><?= e((string) $err) ?></div>
        <?php endif; ?>

        <div class="ef-admin-filters">
          <span class="ef-admin-filter-label">Status</span>
          <a class="ef-chip<?= $statusFilter === '' ? ' is-on' : '' ?>"
             href="<?= e($keep(['status' => ''])) ?>">All</a>
          <?php foreach (ADMIN_SHOWN_STATUSES as $code): ?>
            <a class="ef-chip<?= $statusFilter === $code ? ' is-on' : '' ?>"
               href="<?= e($keep(['status' => $code])) ?>"><?= e(support_status_label($code)) ?></a>
          <?php endforeach; ?>
        </div>

        <div class="ef-admin-filters">
          <span class="ef-admin-filter-label">Kind</span>
          <a class="ef-chip<?= $typeFilter === '' ? ' is-on' : '' ?>"
             href="<?= e($keep(['type' => ''])) ?>">All</a>
          <?php foreach (SUPPORT_TYPES as $key => $unused): ?>
            <a class="ef-chip<?= $typeFilter === $key ? ' is-on' : '' ?>"
               href="<?= e($keep(['type' => $key])) ?>"><?= e(support_type_label($key)) ?></a>
          <?php endforeach; ?>
        </div>

        <?php if ($requests === []): ?>
          <div class="ef-empty-state">
            <div class="ef-empty-ico"></div>
            <p><strong>Nothing here.</strong></p>
            <p class="ef-second">
              <?= $statusFilter === '' && $typeFilter === ''
                    ? 'No learner has sent a support request yet.'
                    : 'No request matches that filter.' ?>
            </p>
          </div>
        <?php else: ?>
          <?php foreach ($requests as $r): ?>
            <?php include __DIR__ . '/../partials/admin_request.php'; ?>
          <?php endforeach; ?>
        <?php endif; ?>

        <p class="ef-second" style="font-size:12px;margin-top:18px;">
          Visible only to accounts with is_admin set. Learners see their own
          requests and the status set here, and nothing else.
        </p>

      </div>


    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
