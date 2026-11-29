<?php
/**
 * EduFlex — authentication test suite.
 *
 * Runs the real functions in includes/auth.php against a throwaway in-memory
 * database, so nothing here touches your development data.
 *
 *     php tests/auth_test.php
 *
 * Every check below corresponds to something a panel member could reasonably
 * ask you to demonstrate: that passwords are hashed, that duplicate emails are
 * rejected, that a wrong password does not reveal whether the account exists.
 */

declare(strict_types=1);
$GLOBALS['eduflex_test_mail_config'] = ['enabled' => false];

require_once __DIR__ . '/../includes/auth.php';

/* ---------------------------------------------------------------- harness */

$passed = 0;
$failed = 0;

function check(string $label, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  PASS  $label\n";
    } else {
        $failed++;
        echo "  FAIL  $label\n";
    }
}

function section(string $name): void
{
    echo "\n$name\n";
}

/* ------------------------------------------------------- throwaway schema */

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// SQLite equivalents of the three tables auth_register touches.
$pdo->exec("
CREATE TABLE user (
  user_id        INTEGER PRIMARY KEY AUTOINCREMENT,
  full_name      TEXT NOT NULL,
  email          TEXT NOT NULL UNIQUE,
  password_hash  TEXT NOT NULL,
  program        TEXT NOT NULL,
  year_level     INTEGER NOT NULL,
  account_status TEXT NOT NULL,
  is_admin       INTEGER NOT NULL DEFAULT 0,
  created_at     TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE subscription (
  subscription_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id         INTEGER NOT NULL UNIQUE,
  plan_type       TEXT NOT NULL,
  status          TEXT NOT NULL,
  started_at      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at      TEXT NULL
);
CREATE TABLE notification (
  notification_id   INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id           INTEGER NOT NULL,
  notification_type TEXT NOT NULL,
  title             TEXT NOT NULL,
  message           TEXT NOT NULL,
  is_read           INTEGER NOT NULL DEFAULT 0,
  created_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
");

db_set_connection($pdo);

echo "EduFlex auth test suite\n=======================\n";

/* ---------------------------------------------------------- registration */

section('Registration validation');

$r = auth_register('', 'bad', 'short', false);
check('rejects an empty name',            isset($r['errors']['full_name']));
check('rejects a malformed email',        isset($r['errors']['email']));
check('rejects a password under 8 chars', isset($r['errors']['password']));
check('rejects unticked terms',           isset($r['errors']['agree']));
check('returns ok=false',                 $r['ok'] === false);

section('Successful registration');

$r = auth_register('Patrick Dave Cagas', 'Patrick@Example.COM ', 'correct-horse-8', true, 'correct-horse-8');
check('creates the account', $r['ok'] === true);
check('returns a user id',   is_int($r['user_id']) && $r['user_id'] > 0);

$row = $pdo->query('SELECT * FROM user WHERE user_id = 1')->fetch();
check('stores the full name',        $row['full_name'] === 'Patrick Dave Cagas');
check('lowercases and trims email',  $row['email'] === 'patrick@example.com');
check('sets the account active',     $row['account_status'] === 'active');

section('Password storage');

check('does NOT store the plain password',
    $row['password_hash'] !== 'correct-horse-8');
check('stores a bcrypt hash',
    str_starts_with($row['password_hash'], '$2y$'));
check('hash verifies against the original password',
    password_verify('correct-horse-8', $row['password_hash']));
check('hash rejects a wrong password',
    !password_verify('wrong-password', $row['password_hash']));

section('Related rows created in the same transaction');

$sub = $pdo->query('SELECT * FROM subscription WHERE user_id = 1')->fetch();
check('creates a subscription row', $sub !== false);
check('defaults the plan to free',  $sub && $sub['plan_type'] === 'free');

$notif = $pdo->query('SELECT COUNT(*) c FROM notification WHERE user_id = 1')->fetch();
check('creates a welcome notification', (int) $notif['c'] === 1);

section('Duplicate accounts');

$r = auth_register('Someone Else', 'patrick@example.com', 'another-pass-9', true, 'another-pass-9');
check('rejects a duplicate email',   $r['ok'] === false && isset($r['errors']['email']));

$count = $pdo->query('SELECT COUNT(*) c FROM user')->fetch();
check('does not create a second row', (int) $count['c'] === 1);

/* ---------------------------------------------------------------- login */

section('Login');

unset($_SESSION['_login_welcome']);

$r = auth_login('patrick@example.com', 'wrong-password');
check('rejects a wrong password', $r['ok'] === false);
$wrongPasswordMessage = $r['errors']['form'] ?? '';
/* 20 November 2026: the "Login Successful!" animation plays only when this
   marker is set. A failed sign-in must never set it. */
check('a wrong password never arms the success animation', !isset($_SESSION['_login_welcome']));

$r = auth_login('nobody@example.com', 'whatever-1234');
check('rejects an unknown email', $r['ok'] === false);
$unknownEmailMessage = $r['errors']['form'] ?? '';
check('nor does an unknown email', !isset($_SESSION['_login_welcome']));

check('gives the SAME message for wrong password and unknown email',
    $wrongPasswordMessage !== '' && $wrongPasswordMessage === $unknownEmailMessage);

$r = auth_login('  PATRICK@example.com ', 'correct-horse-8');
check('accepts correct credentials, case and space insensitive', $r['ok'] === true);
check('populates the session', ($_SESSION['user_id'] ?? null) === 1);
check('a successful sign-in arms the success animation, once', ($_SESSION['_login_welcome'] ?? null) === 1);

check('the marker is set in auth_complete_login() and nowhere else', (function () {
    // The one place a sign-in becomes real, after password, emailed code and
    // the active check. Setting it anywhere earlier could show success for a
    // login that then failed.
    $hits = 0;
    foreach (array_merge(glob(__DIR__ . '/../*.php') ?: [], glob(__DIR__ . '/../includes/*.php') ?: [],
                         glob(__DIR__ . '/../app/*.php') ?: [], glob(__DIR__ . '/../app/actions/*.php') ?: []) as $f) {
        $hits += preg_match_all("/\\\$_SESSION\['_login_welcome'\]\s*=/", php_strip_whitespace($f));
    }
    $auth = php_strip_whitespace(__DIR__ . '/../includes/auth.php');
    $from = strpos($auth, 'function auth_complete_login');
    $to   = strpos($auth, 'function auth_logout');
    $body = $from !== false && $to !== false ? substr($auth, $from, $to - $from) : '';
    return $hits === 1 && str_contains($body, "\$_SESSION['_login_welcome'] = 1");
})());

check('the app shell shows it once, on learner and admin pages alike', (function () {
    // Since 24 November 2026 the team sees it too, with its own wording.
    $dash  = (string) file_get_contents(__DIR__ . '/../app/dashboard.php');
    $admin = (string) file_get_contents(__DIR__ . '/../app/admin.php');
    foreach ([$dash, $admin] as $page) {
        if (!str_contains($page, "unset(\$_SESSION['_login_welcome'])")
            || !str_contains($page, 'partials/login_welcome.php')) {
            return false;
        }
    }
    // The team's wording is chosen from the server's own role check.
    return str_contains($admin, '$loginWelcomeTeam = $loginWelcome && admin_is_admin($user)');
})());

check('each door shows its own message', (function () {
    $p = (string) file_get_contents(__DIR__ . '/../partials/login_welcome.php');
    return str_contains($p, 'Opening the Admin Dashboard')
        && str_contains($p, 'Preparing your personalized learning experience')
        && str_contains($p, '<?= e($welcomeText) ?>');
})());

check('the admin door animates Authenticating and its errors too', (function () {
    $a = (string) file_get_contents(__DIR__ . '/../admin_login.php');
    return str_contains($a, 'data-loading-text="Authenticating..."')
        && str_contains($a, "ef-auth-card-error");
})());

/* 24 November 2026: signing out says so, at the right door. */
check('sign-out reads who it was BEFORE ending the session', (function () {
    // After auth_logout() there is no session to ask, so the order matters.
    $s = php_strip_whitespace(__DIR__ . '/../auth/logout.php');
    $who = strpos($s, 'admin_is_admin(auth_user())');
    $out = strpos($s, 'auth_logout()');
    return $who !== false && $out !== false && $who < $out;
})());

check('everybody lands on the landing page, flagged by who they were', (function () {
    // Patrick's call, 24 November 2026: sign-out goes to the landing page.
    $s = (string) file_get_contents(__DIR__ . '/../auth/logout.php');
    return str_contains($s, "redirect('../index.php?signed_out=' . (\$wasTeam ? 'team' : '1'))");
})());

check('the landing page shows the toast, choosing the team wording only for exactly "team"', (function () {
    $i = (string) file_get_contents(__DIR__ . '/../index.php');
    return str_contains($i, "isset(\$_GET['signed_out'])")
        && str_contains($i, "(\$_GET['signed_out'] ?? '') === 'team'")
        && str_contains($i, 'partials/signed_out_notice.php')
        && str_contains($i, 'data-toast-close');
})());

check('the signed-out message prints nothing from the address bar', (function () {
    // Fixed wording only, so ?signed_out=<script> cannot put anything on the page.
    $p = (string) file_get_contents(__DIR__ . '/../partials/signed_out_notice.php');
    return !str_contains($p, '$_GET') && !str_contains($p, '$_REQUEST')
        && str_contains($p, 'You have signed out successfully.')
        && str_contains($p, 'You have signed out of the Admin Dashboard.');
})());

check('each door shows its own signed-out message', (function () {
    $l = (string) file_get_contents(__DIR__ . '/../login.php');
    $a = (string) file_get_contents(__DIR__ . '/../admin_login.php');
    return str_contains($l, '$signedOutTeam = false;') && str_contains($a, '$signedOutTeam = true;');
})());

check('the sidebar sign-out link still works without JavaScript', (function () {
    // data-signout only adds the brief screen; the href is what signs out.
    $s = (string) file_get_contents(__DIR__ . '/../partials/sidebar.php');
    return (bool) preg_match('/<a class="ef-nav-item" href="\.\.\/auth\/logout\.php" data-signout/', $s);
})());

check('a learner refused at the admin door loses the marker with the session', (function () {
    // admin_login.php calls auth_logout() on correct credentials that are not
    // a team account, so the session, and the marker in it, are destroyed
    // before any page could show success.
    $a = php_strip_whitespace(__DIR__ . '/../admin_login.php');
    $ok   = strpos($a, "if (\$result['ok'])");
    $out  = strpos($a, 'auth_logout()', (int) $ok);
    return $ok !== false && $out !== false;
})());

section('Session state');

check('reports the user as logged in', auth_is_logged_in() === true);
$u = auth_user();
check('auth_user returns the row',      is_array($u) && $u['email'] === 'patrick@example.com');
check('auth_user hides the password',   is_array($u) && !array_key_exists('password_hash', $u));
check('first name is extracted',        auth_first_name() === 'Patrick');

section('Suspended accounts');

$pdo->exec("UPDATE user SET account_status = 'suspended' WHERE user_id = 1");
unset($_SESSION['_login_welcome']);
$r = auth_login('patrick@example.com', 'correct-horse-8');
check('blocks a suspended account', $r['ok'] === false);
check('and a blocked account is never shown the success animation', !isset($_SESSION['_login_welcome']));
$pdo->exec("UPDATE user SET account_status = 'active' WHERE user_id = 1");

section('Logout');

auth_logout();
check('clears the session', auth_is_logged_in() === false);

/* ------------------------------------------------------- mastery helpers */

section('Mastery bands (must match assets/js/eduflex.js)');

check('92% with 18 items is mastered',    mastery_band(92.0, 18) === 'mastered');
check('85% exactly is mastered',          mastery_band(85.0, 10) === 'mastered');
check('84.9% is developing',              mastery_band(84.9, 10) === 'developing');
check('70% exactly is developing',        mastery_band(70.0, 10) === 'developing');
check('69.9% is weak',                    mastery_band(69.9, 10) === 'weak');
check('4 items is always "none"',         mastery_band(95.0, 4)  === 'none');
check('5 items is the minimum that counts', mastery_band(95.0, 5) === 'mastered');
check('null score is "none"',             mastery_band(null, 20) === 'none');

/* ---------------------------------------------------------------- escaping */

section('Output escaping');

check('escapes angle brackets', e('<script>') === '&lt;script&gt;');
check('escapes quotes',         e('"x"') === '&quot;x&quot;');

/* ------------------------------------------------- show / hide password */

section('The password reveal control');

/* Added 12 October 2026. The behaviour lives in eduflex.js and is driven in a
   real browser by tests/password_browser_test.py. What is checked here is the
   markup contract that behaviour depends on, because these are the parts that
   fail silently or dangerously rather than visibly. */

$toggle = password_toggle_html('password');

check('it is a button, not a link or a div',
    str_starts_with($toggle, '<button '));

/* The one that really matters. A <button> inside a <form> submits it by
   default, so a missing type="button" would mean that revealing your password
   posts the login form. It would look like a broken login, not like a missing
   attribute, and you would hunt for it in the wrong place. */
check('it is type="button", so it cannot submit the form it sits in',
    str_contains($toggle, 'type="button"'));

check('it starts in the hidden state',
    str_contains($toggle, 'aria-pressed="false"')
    && str_contains($toggle, 'aria-label="Show password"'));

check('it says which field it controls',
    str_contains($toggle, 'aria-controls="password"'));

check('it ships both eyes, so CSS can swap them without JavaScript',
    str_contains($toggle, 'ef-eye-open') && str_contains($toggle, 'ef-eye-shut'));

check('the drawings are hidden from screen readers, the button carries the name',
    substr_count($toggle, 'aria-hidden="true"') === 2);

check('it is a cat eye: an almond with a vertical slit, not a round pupil',
    // ry greater than rx is the slit. A round pupil would be rx === ry.
    str_contains($toggle, 'rx="1.9"') && str_contains($toggle, 'ry="4.2"'));

check('the icon is inline SVG, not a font or a sprite from a CDN',
    // Rule 3 and the CSP. An <i class="fa-..."> or an external <use> would be
    // invisible in the defense room and blocked by the policy.
    str_contains($toggle, '<svg')
    && !str_contains($toggle, '<use')
    && !str_contains($toggle, 'http'));

check('the field id is escaped, so it cannot break out of the attribute',
    (function () {
        $out = password_toggle_html('x" onfocus="alert(1)');
        return !str_contains($out, 'onfocus="alert(1)"');
    })());

section('Both public forms use it');

$loginSrc    = (string) file_get_contents(__DIR__ . '/../login.php');
$registerSrc = (string) file_get_contents(__DIR__ . '/../register.php');

check('login has one toggle',
    substr_count($loginSrc, 'password_toggle_html(') === 1);
check('registration has two, one per field',
    substr_count($registerSrc, 'password_toggle_html(') === 2);

check('every password field on those two pages is wrapped so the button has a home',
    (function () use ($loginSrc, $registerSrc) {
        // A new password input added without its .ef-password wrapper would put
        // the button at the top-left of the page rather than inside the field.
        foreach ([$loginSrc, $registerSrc] as $src) {
            $fields  = substr_count($src, 'type="password"');
            $wrapped = substr_count($src, 'class="ef-password"');
            if ($fields !== $wrapped) { return false; }
        }
        return true;
    })());

check('the behaviour is wired up at load', (function () {
    $js = (string) file_get_contents(__DIR__ . '/../assets/js/eduflex.js');
    return str_contains($js, 'function initPasswordToggles()')
        && str_contains($js, 'initPasswordToggles();');
})());

check('the caret is preserved across the type swap', (function () {
    // Changing input.type sends the caret to the end in most engines, which is
    // maddening halfway through a long password.
    $js = (string) file_get_contents(__DIR__ . '/../assets/js/eduflex.js');
    return str_contains($js, 'setSelectionRange');
})());

check('the stylesheet defines every class the markup uses', (function () {
    $css = (string) file_get_contents(__DIR__ . '/../assets/css/eduflex.css');
    foreach (['.ef-password', '.ef-password-toggle', '.ef-eye-open',
              '.ef-eye-shut', '.ef-eye-pupil'] as $sel) {
        if (!str_contains($css, $sel)) { return false; }
    }
    return true;
})());

check('the input is padded so a long password cannot run under the button',
    (function () {
        $css = (string) file_get_contents(__DIR__ . '/../assets/css/eduflex.css');
        return (bool) preg_match('/\.ef-password\s+\.ef-input\s*\{[^}]*padding-right:\s*4[0-9]px/s', $css);
    })());

/* ------------------------------------------------------ the auth page nav */

section('Back to Home, and the nav it used to collide with');

/* 25 October 2026. On the login page the logo and "Back to Home" rendered
   touching, in the middle of the page.

   .ef-topnav carries "max-width: 1440px; margin: 0 auto", which is right on the
   landing page because its parent is a plain block. On the auth pages the
   parent is .ef-auth-page, a flex column, and an auto margin in flexbox absorbs
   free space rather than centring a stretched item: the nav shrink-wrapped to
   its contents, 283px inside a 1280px window, so justify-content: space-between
   had nothing left to distribute.

   The link now sits above the card and lines up with its left edge, which is
   where Patrick asked for it, and the nav is forced back to full width. */

check('the auth nav is forced to stretch inside the flex column', (function () {
    $css = (string) file_get_contents(__DIR__ . '/../assets/css/eduflex.css');
    return (bool) preg_match('/\.ef-auth-page\s*>\s*\.ef-topnav\s*\{[^}]*width:\s*100%/s', $css);
})());

check('the fix is scoped to the auth pages', (function () {
    // index.php, privacy.php and terms.php put .ef-topnav inside .ef-public,
    // a plain block, where it is already full width and correct. A bare
    // ".ef-topnav { width: 100% }" would be a change they never asked for.
    $css = (string) file_get_contents(__DIR__ . '/../assets/css/eduflex.css');
    return str_contains($css, '.ef-auth-page > .ef-topnav');
})());

$login = (string) file_get_contents(__DIR__ . '/../login.php');

check('login has a Back to Home link', str_contains($login, 'Back to Home'));

check('it is out of the nav and above the card', (function () use ($login) {
    $nav   = (int) strpos($login, '<nav class="ef-topnav">');
    $navEnd = (int) strpos($login, '</nav>');
    $back  = (int) strpos($login, 'ef-auth-back');
    $card  = (int) strpos($login, 'ef-auth-card');
    return $back > $navEnd && $back < $card;
})());

check('the link and the card share a wrapper, so their left edges agree',
    str_contains($login, 'ef-auth-stack'));

check('the wrapper is the same width as the card', (function () {
    // 420px both. If one changes and the other does not, the link stops lining
    // up with the card and the whole point of the move is lost.
    $css = (string) file_get_contents(__DIR__ . '/../assets/css/eduflex.css');
    preg_match('/\.ef-auth-stack\s*\{[^}]*max-width:\s*(\d+)px/s', $css, $stack);
    preg_match('/\.ef-auth-card\s*\{[^}]*max-width:\s*(\d+)px/s', $css, $card);
    return !empty($stack[1]) && !empty($card[1]) && $stack[1] === $card[1];
})());

check('the wrapper is opened once and closed', (function () use ($login) {
    // An unclosed wrapper swallows whatever follows and the page still renders,
    // which is exactly how it would go unnoticed. Counted on the class
    // attribute, because the closing marker is a comment naming the same class.
    return substr_count($login, 'class="ef-auth-stack"') === 1
        && str_contains($login, '/.ef-auth-stack');
})());

check('the arrow is inline SVG, not an icon font', (function () use ($login) {
    $from = (int) strpos($login, 'ef-auth-back');
    $slice = substr($login, $from, 400);
    return str_contains($slice, '<svg') && str_contains($slice, 'stroke="currentColor"');
})());

check('the arrow is hidden from screen readers, the link carries the text',
    (function () use ($login) {
        $from = (int) strpos($login, 'ef-auth-back');
        return str_contains(substr($login, $from, 400), 'aria-hidden="true"');
    })());

check('reduced motion stops the arrow moving', (function () {
    $css = (string) file_get_contents(__DIR__ . '/../assets/css/eduflex.css');
    $block = (string) (strstr($css, '@media (prefers-reduced-motion: reduce)') ?: '');
    return str_contains($block, '.ef-auth-back');
})());

/* 2 November 2026. Patrick asked for the same way out on the Sign Up page, and
   admin_login.php is a third door onto the same layout. The three are checked
   together rather than one at a time, so a fourth public auth page added later
   fails here until it carries the link too. */
foreach (['login.php', 'register.php', 'admin_login.php'] as $page) {
    $html = (string) file_get_contents(__DIR__ . '/../' . $page);
    $navEnd = (int) strpos($html, '</nav>');
    $back   = (int) strpos($html, 'ef-auth-back');
    $card   = (int) strpos($html, 'ef-auth-card');

    check("$page carries the way-out link", $back > 0);

    check("$page puts it above the card, not in the nav",
        $back > $navEnd && $back < $card);

    check("$page wraps the link and the card together",
        substr_count($html, 'class="ef-auth-stack"') === 1
        && str_contains($html, '/.ef-auth-stack'));
}

/* The two learner-facing doors both go home. admin_login.php deliberately does
   not: it is the team's door, it has no business on the marketing page, and
   the one place a person lands there by mistake is from the learner door. Its
   link says "Learner sign-in" and goes back to login.php. Asserted so the
   difference is recorded as a decision rather than read later as an oversight. */
foreach (['login.php', 'register.php'] as $page) {
    $html = (string) file_get_contents(__DIR__ . '/../' . $page);
    check("$page says Back to Home", str_contains($html, 'Back to Home'));
    check("$page points it at the landing page",
        (bool) preg_match('/<a href="index\.php" class="ef-auth-back">/', $html));
}

check('admin_login.php sends the team back to the learner door instead',
    (function () {
        $html = (string) file_get_contents(__DIR__ . '/../admin_login.php');
        return (bool) preg_match('/<a href="login\.php" class="ef-auth-back">/', $html)
            && !str_contains($html, 'Back to Home');
    })());

/* --------------------------------------------------------- cache busting */

section('Our own CSS and JS carry a version');

/* 12 October 2026. The password reveal shipped working, tested and verified in
   a browser, and on Patrick's screen the icon sat in the wrong place and did
   nothing when clicked. The code was fine. The markup comes from PHP so it
   appeared at once, but eduflex.css and eduflex.js came from his cache: the old
   stylesheet had no rule to position the button and the old script had no
   handler to run.

   Apache sends no Cache-Control for these files, so a browser may reuse them
   without asking, and does. This is the worst kind of bug to report, because it
   looks broken to the person seeing it and fine to the person who wrote it. */

check('asset() appends a version token', (function () {
    return (bool) preg_match('/^assets\/css\/eduflex\.css\?v=[0-9]+$/',
        asset('assets/css/eduflex.css'));
})());

check('the token is the file\'s own modification time', (function () {
    $expected = (string) filemtime(__DIR__ . '/../assets/css/eduflex.css');
    return str_ends_with(asset('assets/css/eduflex.css'), '?v=' . $expected);
})());

check('it resolves the file through a "../" prefix, as the app pages write it',
    (function () {
        // app/*.php reach up one level. The hops are stripped only to find the
        // file; the href itself must keep them or the link breaks.
        $out = asset('../assets/js/eduflex.js');
        return str_starts_with($out, '../assets/js/eduflex.js?v=')
            && !str_ends_with($out, '?v=0');
    })());

check('a missing file degrades instead of throwing',
    asset('assets/css/does-not-exist.css') === 'assets/css/does-not-exist.css?v=0');

check('the href is escaped',
    !str_contains(asset('assets/x".css'), 'x".css'));

check('no page still links our CSS or JS without a version', (function () {
    // The whole point. One un-versioned reference is one page that can serve a
    // stale stylesheet after the next change.
    $files = array_merge(
        glob(__DIR__ . '/../*.php') ?: [],
        glob(__DIR__ . '/../app/*.php') ?: []
    );
    foreach ($files as $file) {
        $src = (string) file_get_contents($file);
        // A raw href/src to our own asset with no query string.
        if (preg_match('#(?:href|src)="(?:\.\./)?assets/(?:css|js)/eduflex\.(?:css|js)"#', $src)) {
            return false;
        }
    }
    return true;
})());

check('build_pages.py generates versioned links too', (function () {
    // The eleven app pages come from the SHELL. Fixing the generated files
    // without fixing the template means the next build undoes it.
    $build = (string) file_get_contents(__DIR__ . '/../build_pages.py');
    return str_contains($build, "asset('../assets/css/eduflex.css')")
        && str_contains($build, "asset('../assets/js/eduflex.js')");
})());

section('The browser tab icon');

/* The icon is wanted on EVERY page, not just the landing page, so these walk
   the same two directories the version check above does rather than naming
   pages one at a time. A page added without it fails here. */

check('favicon_links() emits the ico and both PNG sizes', (function () {
    $out = favicon_links();
    return str_contains($out, 'favicon.ico')
        && str_contains($out, 'assets/img/icon-32.png')
        && str_contains($out, 'assets/img/icon-16.png')
        && str_contains($out, 'rel="apple-touch-icon"');
})());

check('every href it emits carries a version', (function () {
    preg_match_all('/href="([^"]+)"/', favicon_links(), $m);
    if (count($m[1]) !== 5) { return false; }
    foreach ($m[1] as $href) {
        if (!preg_match('/\?v=[0-9]+$/', $href) || str_ends_with($href, '?v=0')) {
            return false;   // ?v=0 means asset() could not find the file
        }
    }
    return true;
})());

check('the "../" form keeps its hops, as app/*.php needs', (function () {
    preg_match_all('/href="([^"]+)"/', favicon_links('../'), $m);
    foreach ($m[1] as $href) {
        if (!str_starts_with($href, '../')) { return false; }
    }
    return count($m[1]) === 5;
})());

check('every icon file it points at really exists', (function () {
    foreach (['favicon.ico', 'assets/img/icon-16.png', 'assets/img/icon-32.png',
              'assets/img/icon-48.png', 'assets/img/icon-192.png',
              'assets/img/apple-touch-icon.png'] as $rel) {
        if (!is_file(__DIR__ . '/../' . $rel)) { return false; }
    }
    return true;
})());

/* A browser asks for /favicon.ico on its own, whether or not a page links it,
   so the name and location are fixed and not ours to choose. */
check('favicon.ico sits at the web root under its exact name',
    is_file(__DIR__ . '/../favicon.ico'));

check('favicon.ico is a real icon container, not a renamed PNG', (function () {
    $ico = (string) file_get_contents(__DIR__ . '/../favicon.ico');
    if (strlen($ico) < 22) { return false; }
    $hdr = unpack('vreserved/vtype/vcount', substr($ico, 0, 6));
    if ($hdr['reserved'] !== 0 || $hdr['type'] !== 1 || $hdr['count'] < 1) {
        return false;
    }
    // Every entry must point at bytes that are inside the file and are a PNG
    // of the size the directory claims.
    for ($i = 0; $i < $hdr['count']; $i++) {
        $e = unpack('Cw/Ch/Ccolours/Creserved/vplanes/vbpp/Vbytes/Voffset',
            substr($ico, 6 + 16 * $i, 16));
        if ($e['offset'] + $e['bytes'] > strlen($ico)) { return false; }
        $blob = substr($ico, $e['offset'], $e['bytes']);
        if (substr($blob, 1, 3) !== 'PNG') { return false; }
        $declared = $e['w'] === 0 ? 256 : $e['w'];
        if (unpack('N', substr($blob, 16, 4))[1] !== $declared) { return false; }
    }
    return true;
})());

/* Apple composites a touch icon onto BLACK, so a transparent one becomes a
   black square on a home screen. This file is deliberately flattened onto
   white; colour type 6 would mean the alpha came back. */
check('the apple touch icon has no alpha channel', (function () {
    $png = (string) file_get_contents(__DIR__ . '/../assets/img/apple-touch-icon.png');
    return substr($png, 1, 3) === 'PNG' && ord($png[25]) === 2;
})());

check('the small icons DO keep their alpha, for a dark tab strip', (function () {
    foreach (['icon-16', 'icon-32', 'icon-48'] as $name) {
        $png = (string) file_get_contents(__DIR__ . "/../assets/img/$name.png");
        if (substr($png, 1, 3) !== 'PNG' || ord($png[25]) !== 6) { return false; }
    }
    return true;
})());

check('no page in the root or app/ is missing the icon', (function () {
    $files = array_merge(
        glob(__DIR__ . '/../*.php') ?: [],
        glob(__DIR__ . '/../app/*.php') ?: []
    );
    foreach ($files as $file) {
        if (!str_contains((string) file_get_contents($file), 'favicon_links(')) {
            return false;
        }
    }
    return $files !== [];
})());

/* The app pages come from the SHELL. Fixing the generated files without the
   template means the next build undoes it, exactly as for the CSS above. */
check('build_pages.py emits it too, with the "../" prefix',
    str_contains((string) file_get_contents(__DIR__ . '/../build_pages.py'),
        "favicon_links('../')"));

/* ------------------------------------------------------------------ done */

echo "\n=======================\n";
echo "Passed: $passed   Failed: $failed\n";
exit($failed === 0 ? 0 : 1);
