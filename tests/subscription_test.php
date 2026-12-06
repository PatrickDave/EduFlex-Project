<?php
/**
 * EduFlex — plans and subscription test suite.
 *
 *     php tests/subscription_test.php
 *
 * In-memory SQLite. No API key, no network, no server.
 *
 * REWRITTEN 3 December 2026 for the business model the capstone panel
 * recommended (Free, Premium, Institutional). The previous suite asserted the
 * previous decision, "premium is not available" and "the free plan is not
 * limited", and those checks were replaced rather than deleted quietly: the
 * decision changed, so the assertions had to.
 *
 * What still holds, and is asserted here:
 *
 *   No payment of any kind. Nothing offers a purchase; the cost statement says
 *   EduFlex never asks for money; plans are granted by the team.
 *   Nothing a participant had is taken from Free: it keeps every core feature,
 *   and its limits cover only new AI generation and new mock examinations.
 *   An install without the plan table enforces nothing, exactly as before.
 *   The screen never falls over on a missing or unknown row.
 *
 * What is new, and is asserted here:
 *
 *   The allowances are counted correctly and refuse at the limit, with a
 *   message that says what is still possible. Retakes are free.
 *   What a plan "includes" is computed from what is enforced.
 *   Only the team can grant a plan, never to a team account, and the learner
 *   is told once when it changes.
 *   Institutions group learners, and their progress is summarised as a group.
 *   Premium's extras are computed from the learner's own answers.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/subscription.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/questions.php';
require_once __DIR__ . '/../includes/admin.php';

$passed = 0;
$failed = 0;

function check(string $label, bool $condition): void
{
    global $passed, $failed;
    if ($condition) { $passed++; echo "  PASS  $label\n"; }
    else            { $failed++; echo "  FAIL  $label\n"; }
}
function section(string $name): void { echo "\n$name\n"; }

echo "EduFlex subscription suite\n==========================\n";

/* ----------------------------------------------------------- test database */

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec("
CREATE TABLE user (
  user_id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT NOT NULL,
  email TEXT NOT NULL, is_admin INTEGER NOT NULL DEFAULT 0);
CREATE TABLE subscription (
  subscription_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL UNIQUE,
  plan_type TEXT NOT NULL,
  status TEXT NOT NULL,
  started_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at TEXT NULL, activation TEXT NULL);
CREATE TABLE learning_resource (
  resource_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  title TEXT NOT NULL DEFAULT 'r', processing_status TEXT NOT NULL DEFAULT 'processed');
CREATE TABLE resource_chunk (
  chunk_id INTEGER PRIMARY KEY AUTOINCREMENT, resource_id INTEGER NOT NULL,
  chunk_index INTEGER NOT NULL, content TEXT NOT NULL, word_count INTEGER NOT NULL DEFAULT 0);
CREATE TABLE topic_progress (
  topic_progress_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  resource_id INTEGER NOT NULL, topic_name TEXT NOT NULL,
  mastery_score REAL NOT NULL DEFAULT 0, weakness_priority TEXT NOT NULL DEFAULT 'none',
  scored_items INTEGER NOT NULL DEFAULT 0);
CREATE TABLE learning_activity (
  activity_id INTEGER PRIMARY KEY AUTOINCREMENT, resource_id INTEGER NOT NULL,
  topic_progress_id INTEGER NULL, activity_type TEXT NOT NULL, title TEXT NOT NULL,
  bloom_level TEXT NOT NULL, difficulty_level TEXT NOT NULL,
  generated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE activity_item (
  item_id INTEGER PRIMARY KEY AUTOINCREMENT, activity_id INTEGER NOT NULL,
  question_text TEXT NOT NULL, item_type TEXT NOT NULL, options_json TEXT NULL,
  correct_answer TEXT NOT NULL, explanation TEXT NULL,
  topic_progress_id INTEGER NULL, bloom_level TEXT NULL, accepted_answers TEXT NULL);
CREATE TABLE activity_attempt (
  attempt_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  activity_id INTEGER NOT NULL, score REAL NULL, total_items INTEGER NOT NULL DEFAULT 0,
  started_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, completed_at TEXT NULL);
CREATE TABLE attempt_response (
  response_id INTEGER PRIMARY KEY AUTOINCREMENT, attempt_id INTEGER NOT NULL,
  item_id INTEGER NOT NULL, user_answer TEXT NULL, is_correct INTEGER NOT NULL DEFAULT 0,
  answered_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE notification (
  notification_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  notification_type TEXT NOT NULL, title TEXT NOT NULL, message TEXT NOT NULL,
  is_read INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE ai_interaction (
  interaction_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  resource_id INTEGER NULL, prompt TEXT NOT NULL, response TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE support_request (
  request_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  request_type TEXT NOT NULL, subject TEXT NOT NULL, message TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'open', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  bell_dismissed_reply INTEGER NULL);
CREATE TABLE support_reply (
  reply_id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL,
  author_id INTEGER NULL, from_team INTEGER NOT NULL DEFAULT 0, message TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
");
db_set_connection($pdo);
ai_provider(new MockProvider());

$pdo->exec("INSERT INTO user (full_name, email, is_admin) VALUES
  ('Ana Learner', 'ana@example.com', 0), ('Ben Learner', 'ben@example.com', 0),
  ('Cara Learner', 'cara@example.com', 0), ('Team Account', 'team@example.com', 1),
  ('Dan Learner', 'dan@example.com', 0)");

$createPlanTables = static function () use ($pdo): void {
    $pdo->exec("
    CREATE TABLE plan (
      plan_key TEXT PRIMARY KEY, label TEXT NOT NULL, summary TEXT NOT NULL,
      price_note TEXT NOT NULL DEFAULT '', price_monthly REAL NOT NULL DEFAULT 0,
      daily_generations INTEGER NULL,
      weekly_mock_exams INTEGER NULL, advanced_analytics INTEGER NOT NULL DEFAULT 0,
      study_plan INTEGER NOT NULL DEFAULT 0, group_access INTEGER NOT NULL DEFAULT 0,
      is_offered INTEGER NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 0,
      updated_at TEXT NULL);
    CREATE TABLE institution (
      institution_id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL,
      contact_name TEXT NOT NULL DEFAULT '', contact_email TEXT NOT NULL DEFAULT '',
      is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE institution_member (
      user_id INTEGER PRIMARY KEY, institution_id INTEGER NOT NULL,
      joined_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
    ");
    foreach (SUBSCRIPTION_PLANS as $key => $p) {
        $pdo->prepare('INSERT INTO plan (plan_key, label, summary, price_note, price_monthly, daily_generations,
                         weekly_mock_exams, advanced_analytics, study_plan, group_access, is_offered, sort_order)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$key, $p['label'], $p['summary'], $p['price_note'], $p['price_monthly'], $p['daily_generations'],
                       $p['weekly_mock_exams'], (int) $p['advanced_analytics'], (int) $p['study_plan'],
                       (int) $p['group_access'], (int) $p['is_offered'], $p['sort_order']]);
    }
    plan_reset_cache();
};

/* ------------------------------------------------------------- the plans */

section('The plans and their prices');

/* Revised 3 December 2026 for the Subscription and Pricing revision: Free
   PHP 0, Student Premium PHP 49, EduFlex Pro PHP 99, Institutional per school. */
check('Free, Student Premium, EduFlex Pro and Institutional exist, in that order',
    array_keys(SUBSCRIPTION_PLANS) === ['free', 'premium', 'pro', 'institutional']
    && SUBSCRIPTION_PLANS['premium']['label'] === 'Student Premium'
    && SUBSCRIPTION_PLANS['pro']['label'] === 'EduFlex Pro');
check('the prices are PHP 0, 49 and 99 a month',
    SUBSCRIPTION_PLANS['free']['price_monthly'] === 0.0
    && SUBSCRIPTION_PLANS['premium']['price_monthly'] === 49.0
    && SUBSCRIPTION_PLANS['pro']['price_monthly'] === 99.0);
check('Student Premium is the recommended plan', SUBSCRIPTION_RECOMMENDED_PLAN === 'premium');
check('the default is Free',             SUBSCRIPTION_DEFAULT_PLAN === 'free');
check('every plan is offered by default', count(array_filter(SUBSCRIPTION_PLANS, fn($p) => $p['is_offered'])) === 4);
check('Free is limited only on generation and mock exams',
    SUBSCRIPTION_PLANS['free']['daily_generations'] > 0 && SUBSCRIPTION_PLANS['free']['weekly_mock_exams'] > 0);
check('Student Premium gives more than Free, Pro and Institutional have no limits',
    SUBSCRIPTION_PLANS['premium']['daily_generations'] > SUBSCRIPTION_PLANS['free']['daily_generations']
    && SUBSCRIPTION_PLANS['premium']['weekly_mock_exams'] > SUBSCRIPTION_PLANS['free']['weekly_mock_exams']
    && SUBSCRIPTION_PLANS['pro']['daily_generations'] === null
    && SUBSCRIPTION_PLANS['pro']['weekly_mock_exams'] === null
    && SUBSCRIPTION_PLANS['institutional']['weekly_mock_exams'] === null);
check('each paid tier is worth more than the one below it', (function () {
    $value = static fn(array $p): int => ($p['daily_generations'] ?? 100000) + ($p['weekly_mock_exams'] ?? 100000)
        + 10 * ((int) $p['advanced_analytics'] + (int) $p['study_plan']);
    return $value(SUBSCRIPTION_PLANS['premium']) > $value(SUBSCRIPTION_PLANS['free'])
        && $value(SUBSCRIPTION_PLANS['pro']) > $value(SUBSCRIPTION_PLANS['premium']);
})());
check('prices read as pesos, and Institutional as per school',
    plan_price_label('free') === "\u{20B1}0" && plan_price_label('premium') === "\u{20B1}49"
    && plan_price_label('pro') === "\u{20B1}99" && plan_price_label('institutional') === 'Per school');
check('only a learner can self-serve Student Premium and EduFlex Pro, never Institutional',
    SUBSCRIPTION_SELF_SERVICE_PLANS === ['premium', 'pro']);
check('only Institutional has group access',
    SUBSCRIPTION_PLANS['institutional']['group_access'] && !SUBSCRIPTION_PLANS['premium']['group_access']);
check('Premium adds analytics and a study plan that Free does not have',
    SUBSCRIPTION_PLANS['premium']['advanced_analytics'] && SUBSCRIPTION_PLANS['premium']['study_plan']
    && !SUBSCRIPTION_PLANS['free']['advanced_analytics'] && !SUBSCRIPTION_PLANS['free']['study_plan']);

check('Free keeps every core feature it had before the revision', (function () {
    $text = strtolower(implode(' ', plan_features(plan_definition('free'))));
    foreach (['upload', 'topics', 'companion', 'multiple-choice', 'identification',
              'mastery', 'recommendations', 'export'] as $word) {
        if (!str_contains($text, $word)) { return false; }
    }
    return true;
})());
check('what a plan includes follows its settings, not a hand-written list', (function () {
    $p = plan_definition('free');
    $p['daily_generations'] = 3;
    $p['weekly_mock_exams'] = 0;
    $text = implode(' ', plan_features($p));
    return str_contains($text, 'Up to 3 new AI-written question sets a day')
        && str_contains($text, 'Mock examinations not included');
})());
check('unlimited plans say so', (function () {
    $text = implode(' ', plan_features(plan_definition('pro')));
    return str_contains($text, 'Unlimited new AI-written') && str_contains($text, 'Unlimited mock examinations')
        && str_contains($text, 'Advanced learning analytics');
})());

/* ------------------------------------------------------------ no payment */

section('No payment of any kind');

/* Prices now exist (the planned pricing), so the old "no price field" check is
   replaced by the claim that matters: nothing COLLECTS or CONFIRMS a payment. */
check('no plan carries payment details, only a planned monthly price', (function () {
    foreach (SUBSCRIPTION_PLANS as $plan) {
        foreach (['currency', 'payment_url', 'merchant', 'card', 'account_number'] as $key) {
            if (array_key_exists($key, $plan)) { return false; }
        }
    }
    return true;
})());
check('nothing ever tells a learner a payment went through', (function () {
    $files = ['app/pricing.php', 'app/dashboard.php', 'app/settings.php',
              'app/actions/subscription_change.php', 'includes/subscription.php'];
    foreach ($files as $f) {
        $src = strtolower((string) file_get_contents(__DIR__ . '/../' . $f));
        foreach (['payment successful', 'payment received', 'payment confirmed', 'paid successfully',
                  'thank you for your payment', 'transaction id', 'receipt no'] as $w) {
            if (str_contains($src, $w)) { return false; }
        }
    }
    return true;
})());
check('the cost statement says EduFlex never asks for money',
    str_contains(strtolower(subscription_cost_statement()), 'never ask you for money'));
check('the cost statement says no payment is taken',
    str_contains(strtolower(subscription_cost_statement()), 'no payment'));
check('the cost statement says plans are granted by the team',
    str_contains(strtolower(subscription_cost_statement()), 'granted by the eduflex team'));
check('nothing in the screens or endpoints offers a purchase', (function () {
    $files = ['app/settings.php', 'app/admin_plans.php', 'app/admin_user.php', 'app/pricing.php',
              'app/actions/admin_user_plan.php', 'app/actions/subscription_change.php', 'includes/subscription.php'];
    foreach ($files as $f) {
        $src = strtolower((string) file_get_contents(__DIR__ . '/../' . $f));
        foreach (['checkout', 'credit card', 'card number', 'paypal', 'gcash', 'stripe', 'buy now', 'upgrade now'] as $w) {
            if (str_contains($src, $w)) { return false; }
        }
    }
    return true;
})());

/* -------------------------------------------------- before the migration */

section('Without the plan table, nothing is enforced');

check('plan_table_ready() is false', !plan_table_ready());
check('generation is allowed', plan_check_generation(1) === null);
check('a mock examination is allowed', plan_check_mock_exam(1) === null);
check('no allowance lines are shown', plan_allowance_lines(1) === ['generations' => null, 'mock_exams' => null]);
check('the plans are still described, from the defaults', plan_definition('premium')['label'] === 'Student Premium');

/* ------------------------------------------------------ reading rows */

section('Reading a learner\'s subscription');

subscription_create(1);
$one = subscription_for(1);
check('the row was created',        $one['row_exists'] === true);
check('they are on Free',           $one['plan'] === 'free' && $one['effective'] === 'free');
check('status is active',           $one['status'] === 'active');
check('a start date is recorded',   $one['started_at'] !== null);
check('no expiry is set',           $one['expires_at'] === null);
check('the feature list comes through', $one['includes'] !== []);
check('creating twice does not duplicate the row', (function () use ($pdo) {
    subscription_create(1);
    return (int) $pdo->query('SELECT COUNT(*) FROM subscription WHERE user_id = 1')->fetchColumn() === 1;
})());

$none = subscription_for(2);
check('no row is reported honestly',   $none['row_exists'] === false);
check('but shown as Free, active',     $none['plan'] === 'free' && $none['status'] === 'active');
check('and no start date invented',    $none['started_at'] === null);

check('an unknown plan falls back to Free rather than a blank screen', (function () use ($pdo) {
    $pdo->exec("INSERT INTO subscription (user_id, plan_type, status) VALUES (3, 'platinum', 'active')");
    $odd = subscription_for(3);
    $pdo->exec('DELETE FROM subscription WHERE user_id = 3');
    return $odd['plan'] === 'free' && $odd['label'] === 'Free';
})());

check('a missing table does not throw', (function () use ($pdo) {
    $pdo->exec('ALTER TABLE subscription RENAME TO subscription_hidden');
    $result = subscription_for(1);
    $pdo->exec('ALTER TABLE subscription_hidden RENAME TO subscription');
    return $result['plan'] === 'free' && $result['row_exists'] === false;
})());
check('creating into a missing table does not throw', (function () use ($pdo) {
    $pdo->exec('ALTER TABLE subscription RENAME TO subscription_hidden');
    $ok = subscription_create(9);
    $pdo->exec('ALTER TABLE subscription_hidden RENAME TO subscription');
    return $ok === false;
})());

/* --------------------------------------------------------- allowances */

section('Allowances, once the plan table exists');

$createPlanTables();
check('plan_table_ready() is true', plan_table_ready());

$pdo->exec("INSERT INTO learning_resource (user_id) VALUES (1), (2), (5)");
$addActivity = static function (int $resourceId, string $type, string $when = 'now') use ($pdo): void {
    $at = $when === 'now' ? date('Y-m-d H:i:s', plan_db_now()) : $when;
    $pdo->prepare("INSERT INTO learning_activity (resource_id, activity_type, title, bloom_level, difficulty_level, generated_at)
                   VALUES (?, ?, 't', 'Remember', 'foundational', ?)")->execute([$resourceId, $type, $at]);
};

check('nothing used yet', plan_usage(1) === ['generations' => 0, 'mock_exams' => 0]);
for ($i = 0; $i < 9; $i++) {
    $addActivity(1, $i % 2 ? 'question_bank' : 'practice_set');
}
$addActivity(1, 'practice_set', date('Y-m-d H:i:s', plan_db_now() - 2 * 86400));   // two days ago
$addActivity(1, 'identification');                                                 // not a generation
check('practice sets and banks in the last 24 hours count; older ones and papers do not',
    plan_usage(1)['generations'] === 9);
check('under the limit, generation is allowed', plan_check_generation(1) === null);
$addActivity(1, 'practice_set');
$msg = plan_check_generation(1);
check('at the limit of 10, generation is refused', $msg !== null);
check('and the refusal says what is still possible',
    str_contains((string) $msg, 'can still be practised') && str_contains((string) $msg, '10'));
check('the allowance line counts it', str_contains((string) plan_allowance_lines(1)['generations'], '10 of 10'));

check('questions_generate() itself refuses at the limit, before any provider call', (function () use ($pdo) {
    $pdo->exec("INSERT INTO resource_chunk (resource_id, chunk_index, content) VALUES (1, 0, 'Cells divide by mitosis and meiosis.')");
    $pdo->exec("INSERT INTO topic_progress (user_id, resource_id, topic_name) VALUES (1, 1, 'Cell Division')");
    $topic = (int) $pdo->lastInsertId();
    $calls = (int) $pdo->query('SELECT COUNT(*) FROM ai_interaction')->fetchColumn();
    $r = questions_generate($topic, 1);
    return !$r['ok'] && str_contains((string) $r['error'], 'a day')
        && (int) $pdo->query('SELECT COUNT(*) FROM ai_interaction')->fetchColumn() === $calls;
})());
check('a tool can switch enforcement off (the rubric run does)', (function () {
    plan_enforcement(false);
    $allowed = plan_check_generation(1) === null;
    plan_enforcement(true);
    return $allowed && plan_check_generation(1) !== null;
})());

$addActivity(1, 'mock_exam');
check('one mock examination this week uses Free\'s allowance', plan_check_mock_exam(1) !== null);
check('and the refusal points at retaking', str_contains((string) plan_check_mock_exam(1), 'retake'));
$addActivity(2, 'mock_exam', date('Y-m-d H:i:s', plan_db_now() - 8 * 86400));
check('an examination over a week old no longer counts', plan_check_mock_exam(2) === null);
check('each learner\'s allowance is their own', plan_usage(2)['generations'] === 0);

/* --------------------------------------------- granting plans (the team) */

section('Granting a plan');

$r = subscription_assign(1, 'premium', 'active', '', null);
check('the team can put a learner on Premium', $r['ok'] && $r['changed']);
check('Premium removes the allowances', plan_check_generation(1) === null && plan_check_mock_exam(1) === null);
check('Premium includes analytics and the study plan',
    plan_allows(1, 'advanced_analytics') && plan_allows(1, 'study_plan') && !plan_allows(1, 'group_access'));
check('the learner was told, once', (function () use ($pdo) {
    return (int) $pdo->query("SELECT COUNT(*) FROM notification WHERE user_id = 1 AND notification_type = 'subscription'")->fetchColumn() === 1;
})());
check('saving the same plan again changes nothing and tells nobody', (function () use ($pdo) {
    $again = subscription_assign(1, 'premium', 'active', '', null);
    return $again['ok'] && !$again['changed']
        && (int) $pdo->query("SELECT COUNT(*) FROM notification WHERE user_id = 1")->fetchColumn() === 1;
})());
check('a learner with no row gets one written', (function () {
    $r = subscription_assign(2, 'premium', 'active', '', null);
    return $r['ok'] && subscription_for(2)['row_exists'] && subscription_for(2)['plan'] === 'premium';
})());

check('a past end date makes the plan lapse to Free\'s settings', (function () {
    subscription_assign(2, 'premium', 'active', date('Y-m-d', time() - 3 * 86400), null);
    $s = subscription_for(2);
    return $s['plan'] === 'premium' && $s['effective'] === 'free' && $s['lapsed']
        && !plan_allows(2, 'advanced_analytics');
})());
check('a cancelled plan lapses too', (function () {
    subscription_assign(2, 'premium', 'cancelled', '', null);
    return subscription_for(2)['effective'] === 'free';
})());
check('a future end date keeps it active', (function () {
    subscription_assign(2, 'premium', 'active', date('Y-m-d', time() + 30 * 86400), null);
    return subscription_for(2)['effective'] === 'premium';
})());

check('a team account cannot be given a plan', subscription_assign(4, 'premium', 'active', '', null)['ok'] === false);
check('a missing account cannot be given a plan', subscription_assign(999, 'premium', 'active', '', null)['ok'] === false);
check('an unknown plan is refused', subscription_assign(1, 'platinum', 'active', '', null)['ok'] === false);
check('an unknown status is refused', subscription_assign(1, 'premium', 'paused', '', null)['ok'] === false);
check('a malformed end date is refused', subscription_assign(1, 'premium', 'active', '2026-02-31', null)['ok'] === false);
check('Institutional without an institution is refused',
    subscription_assign(1, 'institutional', 'active', '', null)['ok'] === false);

/* --------------------------------------------------------- institutions */

section('Institutions');

$inst = institution_save(null, 'University of Cebu', 'Dr. Adviser', 'adviser@example.edu', true);
check('an institution can be added', $inst['ok'] && $inst['institution_id'] > 0);
$instId = (int) $inst['institution_id'];
check('the same name twice is refused', institution_save(null, 'university of cebu', '', '', true)['ok'] === false);
check('an empty name is refused', institution_save(null, '  ', '', '', true)['ok'] === false);
check('a bad contact email is refused', institution_save(null, 'Another School', '', 'not-an-email', true)['ok'] === false);

$r = subscription_assign(5, 'institutional', 'active', '', $instId);
check('a learner can join through an institution', $r['ok'] && subscription_for(5)['institution']['name'] === 'University of Cebu');
check('Institutional includes group access', plan_allows(5, 'group_access'));
check('a learner belongs to at most one institution', (function () use ($pdo, $instId) {
    $other = institution_save(null, 'Second School', '', '', true);
    subscription_assign(5, 'institutional', 'active', '', (int) $other['institution_id']);
    $count = (int) $pdo->query('SELECT COUNT(*) FROM institution_member WHERE user_id = 5')->fetchColumn();
    subscription_assign(5, 'institutional', 'active', '', $instId);
    return $count === 1;
})());
check('an inactive institution takes no new learners', (function () use ($instId) {
    $closed = institution_save(null, 'Closed School', '', '', true);
    institution_save((int) $closed['institution_id'], 'Closed School', '', '', false);
    return subscription_assign(1, 'institutional', 'active', '', (int) $closed['institution_id'])['ok'] === false;
})());

// Give the member some progress to summarise.
$pdo->exec("INSERT INTO topic_progress (user_id, resource_id, topic_name, mastery_score, scored_items) VALUES
            (5, 3, 'Topic A', 80, 6), (5, 3, 'Topic B', 60, 6), (5, 3, 'Topic C', 10, 2)");
$pdo->exec("INSERT INTO activity_attempt (user_id, activity_id, score, total_items, completed_at) VALUES
            (5, 1, 70, 10, '" . date('Y-m-d H:i:s', plan_db_now()) . "'),
            (5, 1, 90, 10, '" . date('Y-m-d H:i:s', plan_db_now()) . "')");
$members = institution_members($instId);
check('the group lists its member', count($members) === 1 && $members[0]['email'] === 'dan@example.com');
check('average mastery counts only topics with a mastery value', abs((float) $members[0]['avg_mastery'] - 70.0) < 0.01);
check('average score and attempts are reported', abs((float) $members[0]['avg_score'] - 80.0) < 0.01 && $members[0]['attempts'] === 2);
check('recent activity marks them active in the last 30 days', $members[0]['active_30d'] === true);
$list = institution_list();
$row = array_values(array_filter($list, fn($i) => (int) $i['institution_id'] === $instId))[0] ?? null;
check('the institution list summarises the group', $row !== null && (int) $row['members'] === 1
    && abs((float) $row['avg_mastery'] - 70.0) < 0.01 && (int) $row['active_30d'] === 1);
check('subscriber counts exclude team accounts', (function () {
    $c = plan_subscriber_counts();
    return array_sum($c) === 4 && $c['institutional'] === 1;
})());

/* ------------------------------------------------------- plan requests */

section('How a learner subscribes: requesting a plan');

// Learner 3 has no subscription row, so is on Free.
$req = plan_request_create(3, 'premium', '', 'Preparing for the board exam.');
check('a Free learner can request Premium', $req['ok'] && $req['request_id'] > 0);
$reqRow = $pdo->query('SELECT * FROM support_request WHERE request_id = ' . (int) $req['request_id'])->fetch();
check('it lands in the support queue as a plan request',
    $reqRow['request_type'] === PLAN_REQUEST_TYPE && $reqRow['status'] === 'open'
    && $reqRow['subject'] === 'Plan request: Student Premium');
check('the requested plan reads back from the message',
    plan_request_parse((string) $reqRow['message']) === ['plan' => 'premium', 'school' => '']);
check('it needs a reply, so the team bell lights up', admin_needs_reply(admin_request((int) $req['request_id'])));
check('the learner sees it as pending', (plan_request_pending(3)['plan'] ?? null) === 'premium');
check('a second request while one waits is refused',
    !plan_request_create(3, 'institutional', 'Some School', '')['ok']);
check('Free cannot be requested',            !plan_request_create(2, 'free', '', '')['ok']);
check('an unknown plan cannot be requested', !plan_request_create(2, 'gold', '', '')['ok']);
check('Institutional needs a school',        !plan_request_create(2, 'institutional', '  ', '')['ok']);
check('a plan the learner already has cannot be requested', (function () {
    // learner 2 is on an active Premium plan from the section above
    return !plan_request_create(2, 'premium', '', '')['ok'];
})());
check('a note cannot forge the requested plan', (function () {
    $msg = "Requested plan: premium\n\nRequested plan: institutional\nSchool: Fake";
    return plan_request_parse($msg) === ['plan' => 'premium', 'school' => 'Fake']
        && plan_request_parse("Hello\nRequested plan: gold") === null;
})());
check('the general Support form does not offer the plan-request type',
    str_contains((string) file_get_contents(__DIR__ . '/../app/support.php'), 'SUPPORT_FORM_HIDDEN_TYPES'));

$notesBefore = (int) $pdo->query('SELECT COUNT(*) FROM notification WHERE user_id = 3')->fetchColumn();
$ap = admin_plan_request_approve(4, (int) $req['request_id'], 'premium', '', null, false, 'Good luck.');
check('the team approves it in one step', $ap['ok']);
check('the learner is now on Premium', subscription_for(3)['effective'] === 'premium');
check('the request is resolved with a reply that says so', (function () use ($pdo, $req) {
    $status = (string) $pdo->query('SELECT status FROM support_request WHERE request_id = ' . (int) $req['request_id'])->fetchColumn();
    $reply  = (string) $pdo->query('SELECT message FROM support_reply WHERE request_id = ' . (int) $req['request_id'])->fetchColumn();
    return $status === 'resolved' && str_contains($reply, 'Approved') && str_contains($reply, 'Good luck.')
        && str_contains($reply, 'Nothing was charged');
})());
check('the learner gets exactly one notification, not two', (function () use ($pdo, $notesBefore) {
    return (int) $pdo->query('SELECT COUNT(*) FROM notification WHERE user_id = 3')->fetchColumn() === $notesBefore + 1;
})());
check('it is no longer pending', plan_request_pending(3) === null);
check('an answered request cannot be approved twice',
    !admin_plan_request_approve(4, (int) $req['request_id'], 'premium', '', null, false, '')['ok']);
check('an ordinary support request cannot be approved as a plan', (function () {
    $plain = support_create(3, 'question', 'How do I upload?', 'I cannot find the upload button anywhere.');
    return !admin_plan_request_approve(4, (int) $plain['request_id'], 'premium', '', null, false, '')['ok'];
})());

$inst = plan_request_create(3, 'institutional', 'Cebu Technological University', '');
check('an Institutional request carries the school', $inst['ok']
    && (plan_request_pending(3)['school'] ?? '') === 'Cebu Technological University');
check('approving it can add the school as a new institution', (function () use ($inst) {
    $r = admin_plan_request_approve(4, (int) $inst['request_id'], 'institutional', '', null, true, '');
    $s = subscription_for(3);
    return $r['ok'] && $s['effective'] === 'institutional'
        && ($s['institution']['name'] ?? '') === 'Cebu Technological University';
})());
check('Institutional with no institution and no new school is refused', (function () {
    $r = plan_request_create(1, 'institutional', 'Unlisted School', '');
    $a = admin_plan_request_approve(4, (int) $r['request_id'], 'institutional', '', null, false, '');
    return $r['ok'] && !$a['ok'] && plan_request_pending(1) !== null;
})());
check('a school the team already has is matched, ignoring case', (function () {
    $p = plan_request_pending(1);
    $match = institution_find_by_name('  university OF cebu ');
    $a = admin_plan_request_approve(4, (int) $p['request_id'], 'institutional', '',
                                    (int) $match['institution_id'], false, '');
    return $a['ok'] && (subscription_for(1)['institution']['name'] ?? '') === 'University of Cebu';
})());
check('approving Premium for a school member keeps their school', (function () {
    $r = plan_request_create(5, 'premium', '', '');
    $a = admin_plan_request_approve(4, (int) $r['request_id'], 'premium', '', null, false, '');
    $s = subscription_for(5);
    return $a['ok'] && $s['plan'] === 'premium' && ($s['institution']['name'] ?? '') === 'University of Cebu';
})());
check('the approve endpoint is gated and CSRF-checked', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../app/actions/admin_plan_approve.php');
    return str_contains($src, 'admin_require();') && str_contains($src, 'csrf_check(');
})());
check('the request endpoint takes the user from the session, not the form', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../app/actions/plan_request.php');
    return str_contains($src, "(int) \$user['user_id']") && !str_contains($src, "\$_POST['user_id']")
        && str_contains($src, 'csrf_check(');
})());

/* -------------------------------------------------- editing plan settings */

section('The team edits a plan');

$base = ['label' => 'Free', 'summary' => 'Core features.', 'price_note' => 'Free.',
         'daily_generations' => '3', 'weekly_mock_exams' => '', 'is_offered' => '1'];
check('a valid edit saves', plan_save_settings('free', $base)['ok']);
check('and takes effect at once', plan_definition('free')['daily_generations'] === 3
    && plan_definition('free')['weekly_mock_exams'] === null);
check('a blank limit means unlimited', plan_definition('free')['weekly_mock_exams'] === null);
check('a negative or non-numeric limit is refused',
    !plan_save_settings('free', ['daily_generations' => '-1'] + $base)['ok']
    && !plan_save_settings('free', ['daily_generations' => 'lots'] + $base)['ok']);
check('a limit above the ceiling is refused',
    !plan_save_settings('free', ['daily_generations' => (string) (PLAN_LIMIT_MAX + 1)] + $base)['ok']);
check('Free cannot be withdrawn', !plan_save_settings('free', ['is_offered' => ''] + $base)['ok']);
check('an unknown plan cannot be edited', !plan_save_settings('gold', $base)['ok']);
check('an empty name is refused', !plan_save_settings('premium', ['label' => ''] + $base)['ok']);

/* ------------------------------------------------------ Premium's extras */

section('Advanced analytics and the study plan');

$pdo->exec("INSERT INTO learning_activity (resource_id, activity_type, title, bloom_level, difficulty_level)
            VALUES (2, 'mock_exam', 'Mock examination: A, B', 'Remember', 'foundational')");
$examAct = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO activity_item (activity_id, question_text, item_type, correct_answer, bloom_level) VALUES
            ($examAct, 'q1', 'multiple_choice', 'a', 'Apply'),
            ($examAct, 'q2', 'identification', 'b', 'Remember'),
            ($examAct, 'q3', 'identification', 'c', 'Remember')");
$pdo->exec("INSERT INTO activity_attempt (user_id, activity_id, score, total_items, completed_at)
            VALUES (2, $examAct, 66.67, 3, '2026-12-01 10:00:00')");
$att = (int) $pdo->lastInsertId();
$items = $pdo->query("SELECT item_id FROM activity_item WHERE activity_id = $examAct ORDER BY item_id")->fetchAll(PDO::FETCH_COLUMN);
$pdo->exec("INSERT INTO attempt_response (attempt_id, item_id, user_answer, is_correct) VALUES
            ($att, {$items[0]}, 'a', 1), ($att, {$items[1]}, 'b', 1), ($att, {$items[2]}, 'x', 0)");

$an = analytics_advanced(2);
check('accuracy is split by format', $an['by_format'][0]['total'] === 1 && $an['by_format'][0]['correct'] === 1
    && $an['by_format'][1]['total'] === 2 && $an['by_format'][1]['correct'] === 1);
check('accuracy is split by Bloom level, in ladder order',
    array_column($an['by_bloom'], 'label') === ['Remember', 'Apply']);
check('the examination trend lists finished exams', count($an['exams']) === 1 && abs($an['exams'][0]['score'] - 66.67) < 0.01);
check('another learner\'s answers are not counted', analytics_advanced(1)['answers'] === 0);

$pdo->exec("INSERT INTO topic_progress (user_id, resource_id, topic_name, mastery_score, scored_items) VALUES
            (2, 2, 'New Topic', 0, 1), (2, 2, 'Weak Topic', 40, 8), (2, 2, 'Close Topic', 78, 9),
            (2, 2, 'Strong Topic', 95, 12)");
$steps = analytics_study_plan(2);
check('the study plan has three steps, weakest first',
    array_column($steps, 'topic') === ['Weak Topic', 'Close Topic', 'New Topic']);
check('a weak topic gets multiple-choice practice', $steps[0]['kind'] === 'practice');
check('a nearly mastered topic gets identification practice', $steps[1]['kind'] === 'identification');
check('a topic without enough answers gets a baseline', str_contains($steps[2]['why'], 'baseline'));
check('a mastered topic is not in the plan', !in_array('Strong Topic', array_column($steps, 'topic'), true));
check('when everything is mastered, the plan is a mock examination', (function () use ($pdo) {
    $pdo->exec("INSERT INTO topic_progress (user_id, resource_id, topic_name, mastery_score, scored_items)
                VALUES (3, 1, 'Done', 90, 10)");
    $p = analytics_study_plan(3);
    return count($p) === 1 && $p[0]['kind'] === 'exam';
})());
check('no topics, no plan', analytics_study_plan(999) === []);

/* --------------------------------------------------- presentation helpers */

/* ------------------------------------------- pricing: demo, switching, expiry */

section('Switching plans: demonstration mode, never a payment');

$pdo->exec("INSERT INTO user (full_name, email, is_admin) VALUES ('Eve Learner', 'eve@example.com', 0)");
$eve = (int) $pdo->lastInsertId();
subscription_create($eve);

check('without the app_setting table, demonstration mode is off', subscription_demo_mode() === false);
check('so a learner cannot switch a paid plan on themselves', (function () use ($eve) {
    $r = subscription_self_change($eve, 'premium');
    return !$r['ok'] && str_contains((string) $r['error'], 'request') && subscription_for($eve)['effective'] === 'free';
})());

$pdo->exec("CREATE TABLE app_setting (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL DEFAULT '')");
check('the team can turn demonstration mode on', subscription_set_demo_mode(true) && subscription_demo_mode());
check('and off again, and on', subscription_set_demo_mode(false) && !subscription_demo_mode()
    && subscription_set_demo_mode(true));

$notesBefore = (int) $pdo->query("SELECT COUNT(*) FROM notification WHERE user_id = $eve")->fetchColumn();
$up = subscription_self_change($eve, 'premium');
$eveSub = subscription_for($eve);
check('in demonstration mode a learner can upgrade to Student Premium', $up['ok'] && $eveSub['effective'] === 'premium');
check('for 30 days, with start and end dates recorded',
    $eveSub['started_at'] !== null && $eveSub['days_left'] === SUBSCRIPTION_DEMO_DAYS);
check('marked as a demonstration activation', $eveSub['activation'] === 'demo');
check('the premium features unlock at once', plan_allows($eve, 'advanced_analytics') && plan_allows($eve, 'study_plan'));
check('the notification says no payment was taken or confirmed, and is no receipt', (function () use ($pdo, $eve, $notesBefore) {
    $rows = $pdo->query("SELECT title, message FROM notification WHERE user_id = $eve ORDER BY notification_id")->fetchAll();
    $last = end($rows);
    return count($rows) === $notesBefore + 1
        && str_contains($last['title'], 'demonstration mode')
        && str_contains($last['message'], 'No payment was taken or confirmed')
        && !preg_match('/payment (was )?(successful|received|confirmed\.)/i', $last['message']);
})());
check('switching to EduFlex Pro is an upgrade too', subscription_self_change($eve, 'pro')['ok']
    && subscription_for($eve)['effective'] === 'pro' && plan_check_mock_exam($eve) === null);
check('the plan you are already on is not switched on twice',
    !subscription_self_change($eve, 'pro')['ok']);
check('Institutional is never self-service',
    !subscription_self_change($eve, 'institutional')['ok'] && subscription_for($eve)['effective'] === 'pro');
check('an unknown plan is refused', !subscription_self_change($eve, 'gold')['ok']);

$down = subscription_self_change($eve, 'free');
check('a learner can always go back to Free, at once', $down['ok'] && subscription_for($eve)['effective'] === 'free'
    && subscription_for($eve)['expires_at'] === null && subscription_for($eve)['activation'] === 'self');
check('and the premium features stop', !plan_allows($eve, 'advanced_analytics'));
check('going to Free works even with demonstration mode off', (function () use ($eve) {
    subscription_set_demo_mode(true);
    subscription_self_change($eve, 'premium');
    subscription_set_demo_mode(false);
    $r = subscription_self_change($eve, 'free');
    subscription_set_demo_mode(true);
    return $r['ok'] && subscription_for($eve)['effective'] === 'free';
})());
check('a learner in a school keeps it when they switch plans', (function () {
    // learner 5 (Dan) is in the University of Cebu from the institution checks above
    subscription_self_change(5, 'pro');
    $s = subscription_for(5);
    return $s['effective'] === 'pro' && ($s['institution']['name'] ?? '') === 'University of Cebu';
})());

section('Ending a plan: automatic, kept, and told once');

check('days left counts calendar days', subscription_days_left(date('Y-m-d', time() + 2 * 86400) . ' 23:59:59') === 2
    && subscription_days_left(date('Y-m-d') . ' 23:59:59') === 0
    && subscription_days_left(date('Y-m-d', time() - 86400) . ' 23:59:59') === -1
    && subscription_days_left(null) === null);

// A plan ending in two days: one reminder, at sign-in, never twice.
$pdo->prepare("UPDATE subscription SET plan_type = 'premium', status = 'active', expires_at = ?, activation = 'demo'
               WHERE user_id = ?")->execute([date('Y-m-d', time() + 2 * 86400) . ' 23:59:59', $eve]);
check('a plan ending within 3 days is flagged as expiring', subscription_for($eve)['expiring'] === true);
check('sign-in sends one reminder', subscription_sign_in_upkeep($eve) === 'reminded');
check('a second sign-in sends nothing more', subscription_sign_in_upkeep($eve) === null);
check('the reminder names the end date and says Free comes next', (function () use ($pdo, $eve) {
    $n = $pdo->query("SELECT title, message FROM notification WHERE user_id = $eve ORDER BY notification_id DESC LIMIT 1")->fetch();
    return str_contains($n['title'], 'ends on') && str_contains($n['message'], 'Free plan automatically');
})());

// The same plan, now past its end date.
$pdo->prepare("UPDATE subscription SET expires_at = ? WHERE user_id = ?")
    ->execute([date('Y-m-d', time() - 86400) . ' 23:59:59', $eve]);
check('access drops to Free the moment the date passes, before anyone signs in',
    subscription_for($eve)['effective'] === 'free' && !plan_allows($eve, 'study_plan')
    && subscription_for($eve)['lapsed'] === true);
check('at the next sign-in the plan is marked expired', subscription_sign_in_upkeep($eve) === 'expired'
    && $pdo->query("SELECT status FROM subscription WHERE user_id = $eve")->fetchColumn() === 'expired');
check('and the learner is told once, with nothing deleted', (function () use ($pdo, $eve) {
    $n = $pdo->query("SELECT title, message FROM notification WHERE user_id = $eve ORDER BY notification_id DESC LIMIT 1")->fetch();
    return str_contains($n['title'], 'has ended') && str_contains($n['message'], 'kept')
        && subscription_sign_in_upkeep($eve) === null;
})());
check('a Free account needs no upkeep', subscription_sign_in_upkeep(1) === null || subscription_for(1)['plan'] !== 'free');
check('sign-in runs the upkeep from auth_complete_login(), and cannot be stopped by it', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../includes/auth.php');
    $fn  = substr($src, (int) strpos($src, 'function auth_complete_login'), 4000);
    return str_contains($fn, 'subscription_sign_in_upkeep(') && str_contains($fn, 'catch (Throwable');
})());

section('The pricing page, the sidebar button and the dashboard');

$pricing = (string) file_get_contents(__DIR__ . '/../app/pricing.php');
// Comments stripped: these checks are about code, and the comments name the very
// functions they say are NOT called here.
$sidebar = php_strip_whitespace(__DIR__ . '/../partials/sidebar.php');
$dash    = php_strip_whitespace(__DIR__ . '/../app/dashboard.php');
$pricingCode = php_strip_whitespace(__DIR__ . '/../app/pricing.php');
check('the sidebar links Plans and Pricing ABOVE New Practice Session',
    ($p = strpos($sidebar, 'href="pricing.php"')) !== false
    && $p < (int) strpos($sidebar, 'actions/practice_next.php'));
check('the pricing page shows the recommended plan, prices and a comparison',
    str_contains($pricing, 'SUBSCRIPTION_RECOMMENDED_PLAN') && str_contains($pricing, 'plan_price_label(')
    && str_contains($pricing, 'Compare plans'));
check('it shows the learner\'s start date, end date and status',
    str_contains($pricing, "\$sub['started_at']") && str_contains($pricing, "\$sub['expires_at']")
    && str_contains($pricing, 'subscription_status_label('));
check('it labels demonstration mode and says no payment is taken or confirmed',
    str_contains($pricing, 'Demonstration mode.') && str_contains($pricing, 'no payment is taken or confirmed'));
check('every plan change goes through a confirm prompt', str_contains($pricing, 'data-confirm='));
check('the dashboard shows the plan, and the warning when it ends soon',
    str_contains($dash, 'subscription_for($uid)') && str_contains($dash, "\$planNow['expiring']"));
check('no screen writes a reminder on render (rule 8)',
    !str_contains($pricingCode, 'subscription_sign_in_upkeep') && !str_contains($dash, 'subscription_sign_in_upkeep')
    && !str_contains($pricingCode, 'notify(') && !str_contains($dash, 'notify('));
check('the change endpoint takes the user from the session and checks CSRF', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../app/actions/subscription_change.php');
    return str_contains($src, "(int) \$user['user_id']") && !str_contains($src, "\$_POST['user_id']")
        && str_contains($src, 'csrf_check(');
})());
check('the demo-mode switch is the team\'s, behind admin_require()', (function () {
    $src = (string) file_get_contents(__DIR__ . '/../app/actions/admin_subscription_mode.php');
    return str_contains($src, 'admin_require();') && str_contains($src, 'csrf_check(');
})());

section('The team sets the prices');

$base4 = ['label' => 'Student Premium', 'summary' => 'Best value.', 'price_note' => 'n',
          'daily_generations' => '40', 'weekly_mock_exams' => '5', 'is_offered' => '1',
          'advanced_analytics' => '1', 'study_plan' => '1'];
check('a price saves, to the centavo', plan_save_settings('premium', ['price_monthly' => '59.50'] + $base4)['ok']
    && plan_definition('premium')['price_monthly'] === 59.5 && plan_price_label('premium') === "\u{20B1}59.50");
check('a price that is not a number is refused',
    !plan_save_settings('premium', ['price_monthly' => 'cheap'] + $base4)['ok']);
check('Free cannot be given a price',
    !plan_save_settings('free', ['label' => 'Free', 'price_monthly' => '10'] + $base4)['ok']);

section('Presentation');

check('active gets the mastered band',  subscription_status_band('active') === 'mastered');
check('expired gets the weak band',     subscription_status_band('expired') === 'weak');
check('cancelled gets the neutral band', subscription_status_band('cancelled') === 'none');
check('every schema status has a label', (function () {
    foreach (SUBSCRIPTION_STATUSES as $s) {
        if (subscription_status_label($s) === '') { return false; }
    }
    return true;
})());
check('the since line names the status and the date',
    subscription_since(['status' => 'active', 'started_at' => '2026-09-16 10:00:00']) === 'Active since 16 September 2026');
check('a missing date degrades to the status alone',
    subscription_since(['status' => 'active', 'started_at' => null]) === 'Active');
check('an unparseable date degrades to the status alone',
    subscription_since(['status' => 'expired', 'started_at' => 'not a date']) === 'Expired');

/* ------------------------------------------------ the screens and the Terms */

section('The screens and the consent documents');

$settings = (string) file_get_contents(__DIR__ . '/../app/settings.php');
$build    = (string) file_get_contents(__DIR__ . '/../build_pages.py');
$terms    = (string) file_get_contents(__DIR__ . '/../terms.php');

check('Settings renders the plan',       str_contains($settings, 'subscription_for('));
check('Settings includes the module',    str_contains($settings, 'includes/subscription.php'));
check('Settings shows the allowances left', str_contains($settings, 'plan_allowance_lines('));
check('the card comes from build_pages.py, not a hand edit', str_contains($build, 'subscription_for('));
check('the Terms state the cost from one shared source', str_contains($terms, 'subscription_cost_statement()'));
check('the Terms say plans cannot be bought', str_contains($terms, 'cannot be bought'));
check('the Terms disclose that an institution\'s group progress is visible to the team',
    str_contains($terms, 'institution'));
check('the Terms no longer claim nothing is withheld',
    !str_contains(php_strip_whitespace(__DIR__ . '/../terms.php'), 'nothing in EduFlex is withheld'));

check('every plan endpoint is behind admin_require()', (function () {
    foreach (['admin_plan_save', 'admin_institution_save', 'admin_user_plan'] as $f) {
        $src = (string) file_get_contents(__DIR__ . "/../app/actions/$f.php");
        if (!str_contains($src, 'admin_require();') || !str_contains($src, 'csrf_check(')) { return false; }
    }
    return true;
})());
check('the admin plans page is gated before any output', (function () use ($build) {
    return (bool) preg_match('/\("admin_plans\.php".*?admin_require\(\);"\)/s', $build);
})());
check('the premium extras are shown only behind plan_allows()', (function () use ($build) {
    return str_contains($build, "plan_allows(\$uid, 'advanced_analytics')")
        && str_contains($build, "plan_allows(\$uid, 'study_plan')");
})());

check('registration still creates the row through this module', (function () {
    $auth = (string) file_get_contents(__DIR__ . '/../includes/auth.php');
    return str_contains($auth, 'subscription_create($userId)')
        && !str_contains($auth, "INSERT INTO subscription");
})());

echo "\n==========================\n";
echo "Passed: $passed   Failed: $failed\n";
exit($failed === 0 ? 0 : 1);
