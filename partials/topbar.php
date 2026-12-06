<?php
/**
 * EduFlex — top bar partial.
 *
 * Usage:
 *     <?php $title = 'Dashboard'; include __DIR__ . '/../partials/topbar.php'; ?>
 */

require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../includes/avatar.php';

$title = $title ?? 'EduFlex';

/*
 | The bell count. This is a page render, so it only READS; see the rules at
 | the top of includes/notifications.php. It runs on every app page, so it is
 | one COUNT(*) over idx_notification_user_read and nothing more, and
 | notifications_unread_count() returns 0 rather than throwing if the query
 | fails, because a broken bell must not take down every screen.
 */
$unread = function_exists('auth_is_logged_in') && auth_is_logged_in()
    ? notifications_unread_count((int) ($_SESSION['user_id'] ?? 0))
    : 0;

/*
 | The team's bell. notifications.php is a learner page and the SHELL guard
 | sends a team account away from it, so a link there did nothing but bounce
 | back to the dashboard. The team is deliberately never written a
 | notification (SCHEMA-NOTES.md section 11); what it needs to know is which
 | requests are waiting for a reply, so that is what this bell shows. It reads
 | the queue through admin_needs_reply(), the same rule as the dashboard's
 | "need a reply" pill, so the two can never disagree. Read-only, rule 8.
 */
$teamBell = false;
$teamWaiting = [];
if (function_exists('auth_is_logged_in') && auth_is_logged_in()
    && function_exists('admin_is_admin') && admin_is_admin(auth_user())) {
    require_once __DIR__ . '/../includes/admin.php';
    $teamBell = true;
    try {
        // Minus anything the team dismissed from the bell, until the learner
        // writes again. SCHEMA-NOTES.md section 12.
        $teamWaiting = admin_bell_items();
    } catch (Throwable $e) {
        // A broken bell must not take down every screen.
        error_log('EduFlex team bell failed: ' . $e->getMessage());
        $teamWaiting = [];
    }
    $unread = count($teamWaiting);
}
?>
<header class="ef-topbar">
  <div style="display:flex;align-items:center;gap:12px;min-width:0;">
    <button class="ef-burger" type="button" aria-label="Open navigation"><span></span></button>
    <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
  </div>

  <div class="ef-topbar-actions">
    <?php /* Searches the materials library, which is the only thing in EduFlex
             there is enough of to need searching. */ ?>
    <form class="ef-search" action="materials.php" method="get" role="search">
      <svg width="13" height="13" viewBox="0 0 16 16" fill="none" aria-hidden="true">
        <circle cx="7" cy="7" r="5" stroke="currentColor" stroke-width="1.5"/>
        <path d="m11 11 3 3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
      </svg>
      <input type="search" name="q" placeholder="Search materials..."
             value="<?= htmlspecialchars((string) ($_GET['q'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </form>

    <?php if ($teamBell): ?>
    <?php /* A <details> so it opens and closes with no JavaScript at all;
             eduflex.js only adds closing on an outside click and Escape. */ ?>
    <details class="ef-bell-menu">
      <summary class="ef-icon-btn ef-bell"
               aria-label="<?= $unread > 0
                    ? htmlspecialchars($unread . ' ' . ($unread === 1 ? 'request needs' : 'requests need') . ' a reply', ENT_QUOTES, 'UTF-8')
                    : 'No requests need a reply' ?>">
        <svg width="17" height="17" viewBox="0 0 16 16" fill="none" aria-hidden="true">
          <path d="M8 2a4 4 0 0 0-4 4v3l-1 2h10l-1-2V6a4 4 0 0 0-4-4Z"
                stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>
          <path d="M6.5 13a1.5 1.5 0 0 0 3 0" stroke="currentColor" stroke-width="1.4"/>
        </svg>
        <?php if ($unread > 0): ?>
          <span class="ef-bell-count"><?= $unread > 9 ? '9+' : $unread ?></span>
        <?php endif; ?>
      </summary>
      <?php
        /* Where the dismiss buttons return to: this page, plus its id when it
           has one. admin_bell_dismiss.php checks both against a fixed list. */
        $bellBack   = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'admin.php'));
        $bellBackId = (int) ($_GET['id'] ?? 0);
      ?>
      <div class="ef-bell-panel">
        <div class="ef-bell-panel-head">
          <strong>Needs a reply</strong>
          <span><?= $unread ?></span>
          <?php if ($teamWaiting !== []): ?>
            <form method="post" action="actions/admin_bell_dismiss.php" class="ef-bell-clear"
                  data-confirm="Clear all <?= $unread ?> from the bell? The requests stay in Manage Requests, and each comes back if the learner writes again.">
              <?= csrf_field() ?>
              <input type="hidden" name="scope" value="all">
              <input type="hidden" name="back" value="<?= htmlspecialchars($bellBack, ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="back_id" value="<?= $bellBackId ?>">
              <button type="submit">Delete all</button>
            </form>
          <?php endif; ?>
        </div>
        <?php if ($teamWaiting === []): ?>
          <p class="ef-bell-empty">Nothing is waiting on the team.</p>
        <?php else: ?>
          <ul class="ef-bell-list">
            <?php foreach (array_slice($teamWaiting, 0, 6) as $w): ?>
              <li class="ef-bell-item">
                <form method="post" action="actions/admin_bell_dismiss.php" class="ef-bell-dismiss">
                  <?= csrf_field() ?>
                  <input type="hidden" name="request_id" value="<?= (int) $w['request_id'] ?>">
                  <input type="hidden" name="back" value="<?= htmlspecialchars($bellBack, ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="back_id" value="<?= $bellBackId ?>">
                  <button type="submit" title="Remove from the bell"
                          aria-label="Remove <?= htmlspecialchars((string) $w['subject'], ENT_QUOTES, 'UTF-8') ?> from the bell">&times;</button>
                </form>
                <a href="admin_thread.php?id=<?= (int) $w['request_id'] ?>">
                  <span class="ef-bell-item-title"><?= htmlspecialchars((string) $w['subject'], ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="ef-bell-item-meta">
                    <?= htmlspecialchars((string) $w['full_name'], ENT_QUOTES, 'UTF-8') ?>
                    &middot; <?= htmlspecialchars(support_type_label((string) $w['request_type']), ENT_QUOTES, 'UTF-8') ?>
                    &middot; <?= htmlspecialchars(date('j M, g:i A', strtotime((string) $w['created_at']) ?: time()), ENT_QUOTES, 'UTF-8') ?>
                  </span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <a class="ef-bell-panel-foot" href="admin_requests.php">Open Manage Requests</a>
      </div>
    </details>
    <?php else: ?>
    <a class="ef-icon-btn ef-bell" href="notifications.php"
       aria-label="<?= $unread > 0
            ? htmlspecialchars(notifications_plural($unread, 'unread notification'), ENT_QUOTES, 'UTF-8')
            : 'Notifications' ?>">
      <svg width="17" height="17" viewBox="0 0 16 16" fill="none">
        <path d="M8 2a4 4 0 0 0-4 4v3l-1 2h10l-1-2V6a4 4 0 0 0-4-4Z"
              stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>
        <path d="M6.5 13a1.5 1.5 0 0 0 3 0" stroke="currentColor" stroke-width="1.4"/>
      </svg>
      <?php if ($unread > 0): ?>
        <span class="ef-bell-count"><?= $unread > 9 ? '9+' : $unread ?></span>
      <?php endif; ?>
    </a>
    <?php endif; ?>

    <?php
    /* The learner's picture, or their initials when they have not set one.
       avatar_html() is shared with Settings so the two cannot drift apart. It
       reads the session user rather than taking an id, so there is nothing here
       that could render somebody else's face. */
    ?>
    <a href="settings.php" class="ef-avatar-link" aria-label="Profile settings">
      <?php if (function_exists('auth_is_logged_in') && auth_is_logged_in()): ?>
        <?= avatar_html(
              (int) ($_SESSION['user_id'] ?? 0),
              (string) ($_SESSION['full_name'] ?? '')
            ) ?>
      <?php else: ?>
        <span class="ef-avatar"></span>
      <?php endif; ?>
    </a>
  </div>
</header>
