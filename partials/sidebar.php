<?php
/**
 * EduFlex — sidebar partial.
 *
 * Usage from any page inside /app:
 *
 *     <?php $active = 'dashboard'; include __DIR__ . '/../partials/sidebar.php'; ?>
 *
 * Replaces the hard-coded sidebar that build_pages.py generates into the
 * static HTML. Once every page includes this file, delete build_pages.py.
 */

$active = $active ?? '';

/*
 | Materials is no longer a separate nav item: the library lives inside the AI
 | Learning Companion, so a learner uploads and asks about a document in the
 | same place. materials.php still exists as a full-width management page and
 | is linked from the companion's library panel once a learner has several
 | files. Both read the same functions in includes/resources.php, so there is
 | one source of truth.
 |
 | The seven modules in the Chapter III functional decomposition are unchanged.
 | This merges two screens, not two modules.
 */
$nav = [
    ['key' => 'dashboard', 'label' => 'Dashboard',             'href' => 'dashboard.php'],
    ['key' => 'companion', 'label' => 'AI Learning Companion', 'href' => 'companion.php'],
    // Revision sheet item 1 (FEROLINO). Above Practice on purpose: choosing
    // the examination is what gives practice its shape.
    ['key' => 'exam_track', 'label' => 'My Examination',       'href' => 'exam_track.php'],
    ['key' => 'practice',  'label' => 'Practice',              'href' => 'practice.php'],
    ['key' => 'growth',    'label' => 'Growth Insights',       'href' => 'growth.php'],
    ['key' => 'scores',    'label' => 'Monitor Scores',        'href' => 'scores.php'],
    ['key' => 'history',   'label' => 'Review History',        'href' => 'history.php'],
];

$footNav = [
    ['key' => 'help',     'label' => 'Help and FAQ', 'href' => 'help.php'],
    ['key' => 'support',  'label' => 'Support',  'href' => 'support.php'],
    ['key' => 'settings', 'label' => 'Settings', 'href' => 'settings.php'],
];

/* The help desk, for the project team only.
 *
 * Hiding a row is a courtesy, not the protection. Every admin page and every
 * admin endpoint calls admin_require() itself, so a learner who types the URL
 * is turned away whether or not they ever saw a link. A nav item that is merely
 * hidden is not a permission.
 *
 * admin_is_admin() lives in includes/auth.php, which every page loads, and not
 * in includes/admin.php, which only the admin pages load. It was in the latter
 * first and this link appeared nowhere at all.
 *
 * THE TWO AREAS DO NOT CROSS. An admin gets the help desk nav and nothing else;
 * a learner gets the learner nav and never sees a help desk link, not even one
 * that would be refused. There was a "Learner View" link here and a "Help Desk"
 * link in the learner footer, and Patrick removed both on 2 November 2026: the
 * team account is eduflex54@gmail.com, a shared address that is not a
 * participant and has no learning of its own to look at. */
$isAdmin   = admin_is_admin($user ?? null);
$adminArea = $isAdmin && str_starts_with($active, 'admin');

if ($adminArea) {
    $nav = [
        ['key' => 'admin',          'label' => 'Admin Dashboard', 'href' => 'admin.php'],
        ['key' => 'admin_requests', 'label' => 'Manage Requests', 'href' => 'admin_requests.php'],
        ['key' => 'admin_feedback', 'label' => 'Manage Feedback', 'href' => 'admin_feedback.php'],
        ['key' => 'admin_users',    'label' => 'Manage User Accounts', 'href' => 'admin_users.php'],
        ['key' => 'admin_plans',    'label' => 'Plans and Institutions', 'href' => 'admin_plans.php'],
    ];
    $footNav = [
        ['key' => 'admin_settings', 'label' => 'Settings', 'href' => 'admin_settings.php'],
    ];
}


/**
 * One outline icon per nav key.
 *
 * Drawn with `stroke="currentColor"` and no fill, so the icon takes the colour
 * of the row it sits in and the active state needs no separate icon rule. Each
 * is a 16 by 16 viewBox to match the rest of the interface, and each is inline
 * rather than a sprite or an icon font, because CLAUDE.md rule 3 forbids
 * fetching anything from outside this server.
 */
function ef_nav_icon(string $key): string
{
    $paths = [
        // Four panels, the usual shorthand for an overview screen.
        'dashboard' => '<rect x="2" y="2" width="5" height="5" rx="1.2"/>'
                     . '<rect x="9" y="2" width="5" height="5" rx="1.2"/>'
                     . '<rect x="2" y="9" width="5" height="5" rx="1.2"/>'
                     . '<rect x="9" y="9" width="5" height="5" rx="1.2"/>',

        // A flask: the companion reads your material and works something out.
        'companion' => '<path d="M6.4 2v4.1L3.2 11.9A1.2 1.2 0 0 0 4.2 13.8h7.6a1.2 1.2 0 0 0 1-1.9L9.6 6.1V2"/>'
                     . '<path d="M5.4 2h5.2"/><path d="M4.7 9.8h6.6"/>',

        // A ticked box: a set of questions, answered.
        'practice'  => '<rect x="2.4" y="2.4" width="11.2" height="11.2" rx="2.4"/>'
                     . '<path d="m5.4 8.1 1.9 1.9 3.3-3.9"/>',

        // Bars rising inside a frame: mastery over time.
        'growth'    => '<rect x="2.4" y="2.4" width="11.2" height="11.2" rx="2.4"/>'
                     . '<path d="M5.4 10.8V8.4M8 10.8V5.6M10.6 10.8V7.2"/>',

        // A trend line under a lens: watching a number move.
        'scores'    => '<path d="M2.3 9.9 5.6 5.9l2.4 2.2 4.6-4.9"/>'
                     . '<circle cx="6.1" cy="11.3" r="2.3"/><path d="m7.8 13 1.6 1.6"/>',

        // A page with lines: what you have already done.
        'history'   => '<path d="M3.2 3.4a1.2 1.2 0 0 1 1.2-1.2h4.2l3.4 3.4v6.9a1.2 1.2 0 0 1-1.2 1.2H4.4a1.2 1.2 0 0 1-1.2-1.2Z"/>'
                     . '<path d="M8.6 2.2v3.4H12"/><path d="M5.8 9h4.4M5.8 11.3h2.9"/>',

        // A question inside a ring.
        'support'   => '<circle cx="8" cy="8" r="5.7"/>'
                     . '<path d="M6.3 6.3a1.8 1.8 0 1 1 2.4 1.7c-.5.2-.7.6-.7 1.1v.3"/>'
                     . '<path d="M8 11.7h.01"/>',

        // A gear, minus the teeth that vanish at this size.
        // Same cog as the learner Settings: the same idea, and a second
        // drawing for it would only read as a mistake.
        'admin_settings' => '<circle cx="8" cy="8" r="2.2"/>'
                     . '<path d="M8 1.7v1.7M8 12.6v1.7M1.7 8h1.7M12.6 8h1.7'
                     . 'M3.5 3.5l1.2 1.2M11.3 11.3l1.2 1.2M12.5 3.5l-1.2 1.2M4.7 11.3l-1.2 1.2"/>',

        'settings'  => '<circle cx="8" cy="8" r="2.2"/>'
                     . '<path d="M8 1.7v1.7M8 12.6v1.7M1.7 8h1.7M12.6 8h1.7'
                     . 'M3.5 3.5l1.2 1.2M11.3 11.3l1.2 1.2M12.5 3.5l-1.2 1.2M4.7 11.3l-1.2 1.2"/>',

        // A question mark in a circle: help and answers.
        'help'      => '<circle cx="8" cy="8" r="5.9"/>'
                     . '<path d="M6.3 6.2a1.75 1.75 0 1 1 2.4 1.62c-.45.2-.7.6-.7 1.08v.3"/>'
                     . '<path d="M8 11.5h.01"/>',

        // A tray with items stacked in it: the help desk.
        'admin'     => '<path d="M2.3 9.4h3l.9 1.6h3.6l.9-1.6h3"/>'
                     . '<path d="M4.1 2.6h7.8l1.8 6.8v2.8a1.2 1.2 0 0 1-1.2 1.2H3.5'
                     . 'a1.2 1.2 0 0 1-1.2-1.2V9.4Z"/>',

        // An envelope: the requests waiting to be read.
        'admin_requests' => '<rect x="2" y="3.4" width="12" height="9.2" rx="1.4"/>'
                          . '<path d="m2.4 4.4 5.6 4 5.6-4"/>',

        // A speech bubble with a tick: feedback that has been looked at.
        'admin_feedback' => '<path d="M13.6 9.2a1.4 1.4 0 0 1-1.4 1.4H5.4L2.6 13.4V3.6'
                          . 'a1.4 1.4 0 0 1 1.4-1.4h8.2a1.4 1.4 0 0 1 1.4 1.4Z"/>'
                          . '<path d="m5.8 6.4 1.6 1.6 3-3"/>',

        // Two people, one in front of the other: every account, not just one.
        'admin_users' => '<circle cx="6.2" cy="5.4" r="2.4"/>'
                       . '<path d="M1.8 13.4a4.4 4.4 0 0 1 8.8 0"/>'
                       . '<path d="M10.4 3.2a2.4 2.4 0 0 1 0 4.4M12 9.6a4.4 4.4 0 0 1 2.2 3.8"/>',

        // Three stacked tiers: the plans, Free to Institutional.
        'admin_plans' => '<path d="M8 2.2 13.8 5 8 7.8 2.2 5Z"/>'
                       . '<path d="m2.2 8 5.8 2.8L13.8 8"/><path d="m2.2 11 5.8 2.8 5.8-2.8"/>',

        // A certificate with a ribbon: the examination being prepared for.
        'exam_track' => '<rect x="2.6" y="2.2" width="10.8" height="7.6" rx="1.2"/>'
                      . '<path d="M5 5h4.4M5 7h2.8"/>'
                      . '<path d="M6 9.8 5.2 13.8 8 12.4l2.8 1.4L10 9.8"/>',

        // A person: back to what a participant sees.
        'learner'   => '<circle cx="8" cy="5.4" r="2.6"/>'
                     . '<path d="M3 13.6a5 5 0 0 1 10 0"/>',

        // An arrow leaving through a doorway.
        'signout'   => '<path d="M6.3 13.8H3.9a1.2 1.2 0 0 1-1.2-1.2V3.4a1.2 1.2 0 0 1 1.2-1.2h2.4"/>'
                     . '<path d="m10.6 10.8 2.8-2.8-2.8-2.8"/><path d="M13.4 8H6.3"/>',
    ];

    // A nav item with no icon still gets a correctly sized, empty box, so the
    // labels stay aligned rather than jumping left.
    $body = $paths[$key] ?? '';

    return '<span class="ef-nav-ico" aria-hidden="true">'
         . '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" '
         . 'stroke-linecap="round" stroke-linejoin="round">' . $body . '</svg>'
         . '</span>';
}

function ef_nav_item(array $item, string $active): string
{
    $isActive = $item['key'] === $active;

    return sprintf(
        '<a class="%s" href="%s"%s>%s<span class="ef-nav-label">%s</span></a>',
        $isActive ? 'ef-nav-item is-active' : 'ef-nav-item',
        htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'),
        // Announces the current page to a screen reader, which the colour
        // change alone does not.
        $isActive ? ' aria-current="page"' : '',
        ef_nav_icon($item['key']),
        htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8')
    );
}
?>
<aside class="ef-sidebar">
  <div class="ef-brand">
    <span class="ef-brand-mark">E</span>
    <span>
      <span class="ef-brand-name">EduFlex</span><br>
      <span class="ef-brand-cap">AI Learning Companion</span>
    </span>
  </div>

  <nav class="ef-nav">
    <?php foreach ($nav as $item) { echo ef_nav_item($item, $active) . "\n    "; } ?>
  </nav>

  <div class="ef-sidebar-foot">
    <?php
    /* Straight into questions on whatever EduFlex says is weakest, rather than
       onto a page that asks the learner to choose. The endpoint falls back
       sensibly when there is no recommendation yet, and redirects to Practice
       with a message when there is nothing to practise at all. */
    ?>
    <?php /* Not in the help desk. Somebody reading the support queue is not
             looking for a practice set, and a learner call-to-action in an
             admin sidebar is the clearest sign the two areas were never
             really separated. */ ?>
    <?php if (!$adminArea): ?>
    <?php /* Plans and Pricing (3 December 2026), above New Practice Session as
             asked. A plain link: opening the page changes nothing. */ ?>
    <a class="ef-btn ef-btn-ghost ef-btn-block ef-btn-field ef-pricing-link<?= $active === 'pricing' ? ' is-active' : '' ?>"
       href="pricing.php"<?= $active === 'pricing' ? ' aria-current="page"' : '' ?>>
      <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor"
           stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M2.4 8.6V3.2a.8.8 0 0 1 .8-.8h5.4l5 5a.8.8 0 0 1 0 1.1l-4.3 4.3a.8.8 0 0 1-1.1 0Z"/>
        <circle cx="5.6" cy="5.6" r="1"/>
      </svg>
      Plans and Pricing
    </a>
    <form method="post" action="actions/practice_next.php" style="margin:0;">
      <?= csrf_field() ?>
      <button class="ef-btn ef-btn-primary ef-btn-block ef-btn-field" type="submit">
        New Practice Session
      </button>
    </form>
    <?php endif; ?>
    <?php foreach ($footNav as $item) { echo ef_nav_item($item, $active) . "\n    "; } ?>
    <?php /* data-signout: eduflex.js shows a brief "Signing you out..." screen
             before following the link. Without JavaScript it is still a plain
             link that signs out. */ ?>
    <a class="ef-nav-item" href="../auth/logout.php" data-signout
       data-signout-team="<?= $adminArea ? '1' : '0' ?>">
      <?= ef_nav_icon('signout') ?><span class="ef-nav-label">Sign out</span>
    </a>
  </div>
</aside>
