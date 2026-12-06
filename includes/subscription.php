<?php
/**
 * EduFlex — plans, limits, institutions, and subscription state.
 *
 * Account and Access Management, sub-module 5: Manage Subscription.
 *
 * REVISED 3 December 2026 from the capstone panel's recommendation to give
 * EduFlex a sustainable business model. Three plans:
 *
 *   Free           every existing feature, with a daily allowance of new AI
 *                  question generation and a weekly allowance of mock exams
 *   Premium        no allowances, plus advanced learning analytics and a
 *                  personalised study plan
 *   Institutional  Premium, through a partner school, with the learner in an
 *                  institution group the EduFlex team can monitor as a whole
 *
 * THREE RULES THIS FILE KEEPS.
 *
 * 1. No payment of any kind. There is no processor, no price charged, and no
 *    way to give EduFlex money. Premium and Institutional are GRANTED by the
 *    EduFlex team from the admin dashboard. subscription_cost_statement() is
 *    the one sentence every screen uses about money.
 *
 * 2. Nothing a participant already had is taken away. The Free plan keeps
 *    every feature EduFlex had before this revision. What it limits is only
 *    the part that costs money to run, new AI generation, and the mock
 *    examination, and both limits are editable by the team, including to
 *    "unlimited". Premium's extras are NEW features, not old ones moved
 *    behind a wall.
 *
 * 3. What a screen says a plan includes is computed from the same settings
 *    that are enforced (plan_features()), so the description cannot drift
 *    from the behaviour.
 *
 * The plan settings live in the `plan` table so the team can change them
 * without a code change. Until that table exists (a database not yet
 * migrated, or a test suite's SQLite fixture) nothing is enforced at all,
 * which is exactly how EduFlex behaved before this revision.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/notifications.php';

/**
 * The plans and their default settings.
 *
 * The seed for the `plan` table, and the fallback when it is absent. The
 * table wins: the team edits the live values from Plans and Institutions.
 *
 * Limits: null means unlimited, 0 means not included.
 */
/* PRICING, revised 3 December 2026 (the Subscription and Pricing revision):
   Free PHP 0, Student Premium PHP 49 and EduFlex Pro PHP 99 a month, with
   Institutional kept for partner schools. Prices are the PLANNED student
   pricing and are editable by the team; no payment is collected in this
   version. See subscription_cost_statement() and demonstration mode below. */
const SUBSCRIPTION_PLANS = [
    'free' => [
        'label'              => 'Free',
        'summary'            => 'Every core feature of EduFlex, with a daily allowance of new AI-written questions.',
        'price_note'         => 'Free for every student, always.',
        'price_monthly'      => 0.0,
        'daily_generations'  => 10,
        'weekly_mock_exams'  => 1,
        'advanced_analytics' => false,
        'study_plan'         => false,
        'group_access'       => false,
        'is_offered'         => true,
        'sort_order'         => 1,
    ],
    'premium' => [
        'label'              => 'Student Premium',
        'summary'            => 'The best value for most students: four times the questions, weekly mock exams, analytics and a study plan.',
        'price_note'         => 'Less than a cup of coffee a week.',
        'price_monthly'      => 49.0,
        'daily_generations'  => 40,
        'weekly_mock_exams'  => 5,
        'advanced_analytics' => true,
        'study_plan'         => true,
        'group_access'       => false,
        'is_offered'         => true,
        'sort_order'         => 2,
    ],
    'pro' => [
        'label'              => 'EduFlex Pro',
        'summary'            => 'For board-exam and heavy reviewers: no limits on questions or mock examinations.',
        'price_note'         => 'For intensive review seasons.',
        'price_monthly'      => 99.0,
        'daily_generations'  => null,
        'weekly_mock_exams'  => null,
        'advanced_analytics' => true,
        'study_plan'         => true,
        'group_access'       => false,
        'is_offered'         => true,
        'sort_order'         => 3,
    ],
    'institutional' => [
        'label'              => 'Institutional',
        'summary'            => 'EduFlex Pro for every student of a partner school, with group progress monitoring.',
        'price_note'         => 'Priced per school through a partnership agreement.',
        'price_monthly'      => 0.0,
        'daily_generations'  => null,
        'weekly_mock_exams'  => null,
        'advanced_analytics' => true,
        'study_plan'         => true,
        'group_access'       => true,
        'is_offered'         => true,
        'sort_order'         => 4,
    ],
];

/** The plan shown as recommended on the pricing page. */
const SUBSCRIPTION_RECOMMENDED_PLAN = 'premium';

/** Plans a learner can switch on themselves in demonstration mode. */
const SUBSCRIPTION_SELF_SERVICE_PLANS = ['premium', 'pro'];

/** How long a demonstration-mode activation lasts, in days. */
const SUBSCRIPTION_DEMO_DAYS = 30;

/** A plan ending within this many days gets one reminder at sign-in. */
const SUBSCRIPTION_REMIND_DAYS = 3;

/** The plan every account is created on, and the one a lapsed plan falls to. */
const SUBSCRIPTION_DEFAULT_PLAN = 'free';

/** Statuses the schema allows in subscription.status. */
const SUBSCRIPTION_STATUSES = ['active', 'expired', 'cancelled'];

/** The highest number a limit can be set to from the admin screen. */
const PLAN_LIMIT_MAX = 1000;

/** activity_type values that each cost one provider call to create. */
const PLAN_GENERATION_TYPES = ['practice_set', 'question_bank'];

/* -------------------------------------------------------------------------
   Plan settings
   ------------------------------------------------------------------------- */

/**
 * Every plan's live settings, from the `plan` table over the defaults.
 *
 * Cached for the request; plan_reset_cache() clears it after a save.
 *
 * @return array<string, array<string,mixed>>
 */
function plan_definitions(): array
{
    $cache = &plan_cache();
    if ($cache !== null) {
        return $cache;
    }

    $plans = SUBSCRIPTION_PLANS;
    try {
        foreach (db()->query('SELECT * FROM plan')->fetchAll() as $row) {
            $key = (string) $row['plan_key'];
            if (!isset($plans[$key])) {
                continue;
            }
            $plans[$key] = [
                'label'              => (string) $row['label'],
                'summary'            => (string) $row['summary'],
                'price_note'         => (string) $row['price_note'],
                // Absent on a database migrated before pricing existed.
                'price_monthly'      => isset($row['price_monthly'])
                    ? (float) $row['price_monthly'] : (float) $plans[$key]['price_monthly'],
                'daily_generations'  => $row['daily_generations'] === null ? null : (int) $row['daily_generations'],
                'weekly_mock_exams'  => $row['weekly_mock_exams'] === null ? null : (int) $row['weekly_mock_exams'],
                'advanced_analytics' => (bool) $row['advanced_analytics'],
                'study_plan'         => (bool) $row['study_plan'],
                'group_access'       => (bool) $row['group_access'],
                'is_offered'         => (bool) $row['is_offered'],
                'sort_order'         => (int) $row['sort_order'],
            ];
        }
    } catch (Throwable $e) {
        // No plan table yet: the defaults describe the plans, and
        // plan_table_ready() switches enforcement off.
    }

    uasort($plans, static fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
    return $cache = $plans;
}

/** @return array<string, array<string,mixed>>|null by reference, for the cache */
function &plan_cache(): ?array
{
    static $cache = null;
    return $cache;
}

function plan_reset_cache(): void
{
    $cache = &plan_cache();
    $cache = null;
}

/** One plan's settings; an unknown key gets the Free plan's. */
function plan_definition(string $key): array
{
    $plans = plan_definitions();
    return $plans[$key] ?? $plans[SUBSCRIPTION_DEFAULT_PLAN];
}

/**
 * Has the `plan` table been installed?
 *
 * Limits are enforced only when it has. An install that has not run the
 * migration yet behaves exactly as EduFlex did before plans existed, rather
 * than suddenly limiting learners against settings nobody has seen.
 */
function plan_table_ready(): bool
{
    try {
        db()->query('SELECT 1 FROM plan LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Switch limit enforcement off for this process.
 *
 * tools/rubric_run.php does, because a measurement of the AI's output must not
 * stop halfway because the account running it is on the Free plan.
 */
function plan_enforcement(?bool $set = null): bool
{
    static $on = true;
    if ($set !== null) {
        $on = $set;
    }
    return $on;
}

/**
 * What a plan includes, in words, computed from the settings that are
 * enforced. One list, so the description and the behaviour cannot disagree.
 *
 * @return list<string>
 */
function plan_features(array $plan): array
{
    $out = [
        'Upload materials and detect their topics',
        'The AI Learning Companion, answering from your own material',
        'Multiple-choice and identification practice',
        'Mastery tracking, growth insights and recommendations',
    ];

    $gen = $plan['daily_generations'];
    $out[] = $gen === null
        ? 'Unlimited new AI-written question sets'
        : ($gen === 0 ? 'Practice from questions already written (no new AI generation)'
                      : 'Up to ' . $gen . ' new AI-written question set' . ($gen === 1 ? '' : 's') . ' a day');

    $exam = $plan['weekly_mock_exams'];
    $out[] = $exam === null
        ? 'Unlimited mock examinations'
        : ($exam === 0 ? 'Mock examinations not included'
                       : $exam . ' new mock examination' . ($exam === 1 ? '' : 's') . ' a week (retakes are free)');

    if ($plan['advanced_analytics']) {
        $out[] = 'Advanced learning analytics';
    }
    if ($plan['study_plan']) {
        $out[] = 'A personalised study plan';
    }
    if ($plan['group_access']) {
        $out[] = 'Group learning through your institution';
    }
    $out[] = 'Export and delete your data at any time';

    return $out;
}

/* -------------------------------------------------------------------------
   A learner's subscription
   ------------------------------------------------------------------------- */

/**
 * One learner's subscription, with the plan definition attached.
 *
 * Never throws, and never returns null. A learner whose row is missing is
 * reported as Free, because that is what they are getting.
 *
 * `plan` is what the row says; `effective` is what applies today. They differ
 * when a granted plan has expired or been cancelled: the learner keeps seeing
 * which plan they had, and gets Free's settings.
 *
 * @return array<string,mixed>
 */
function subscription_for(int $userId): array
{
    $row = null;
    try {
        $stmt = db()->prepare(
            'SELECT plan_type, status, started_at, expires_at
               FROM subscription WHERE user_id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        error_log('EduFlex subscription lookup failed: ' . $e->getMessage());
    }

    $plan = (string) ($row['plan_type'] ?? SUBSCRIPTION_DEFAULT_PLAN);
    if (!isset(SUBSCRIPTION_PLANS[$plan])) {
        error_log('EduFlex unknown plan_type "' . $plan . '", showing free.');
        $plan = SUBSCRIPTION_DEFAULT_PLAN;
    }

    $status  = (string) ($row['status'] ?? 'active');
    $expires = $row['expires_at'] ?? null;
    $lapsed  = $status !== 'active'
        || ($expires !== null && $expires !== '' && strtotime((string) $expires) !== false
            && strtotime((string) $expires) < time());
    $effective = $lapsed ? SUBSCRIPTION_DEFAULT_PLAN : $plan;

    $definition = plan_definition($plan);
    $applies    = plan_definition($effective);
    $daysLeft   = subscription_days_left($expires);

    return [
        'plan'        => $plan,
        'label'       => (string) $definition['label'],
        'status'      => $status,
        'started_at'  => $row['started_at'] ?? null,
        'expires_at'  => $expires,
        'available'   => (bool) $definition['is_offered'],
        'summary'     => (string) $definition['summary'],
        'price_note'  => (string) $definition['price_note'],
        'price'       => plan_price_label($plan),
        'includes'    => plan_features($definition),
        'row_exists'  => $row !== null,
        'effective'   => $effective,
        'lapsed'      => $lapsed && $plan !== SUBSCRIPTION_DEFAULT_PLAN,
        'settings'    => $applies,
        'institution' => institution_of($userId),
        // How the plan was switched on: 'team', 'demo', 'self', or null.
        'activation'  => subscription_activation($userId),
        // Whole days until the end date, null when there is none, 0 on the day.
        'days_left'   => $daysLeft,
        'expiring'    => !$lapsed && $daysLeft !== null && $daysLeft <= SUBSCRIPTION_REMIND_DAYS
                         && $plan !== SUBSCRIPTION_DEFAULT_PLAN,
    ];
}

/**
 * Whole days from today until an end date, or null when there is none.
 * Negative once it has passed. Calendar days, so "ends today" is 0.
 */
function subscription_days_left(?string $expiresAt): ?int
{
    if ($expiresAt === null || trim($expiresAt) === '' || strtotime($expiresAt) === false) {
        return null;
    }
    $today = new DateTimeImmutable('today');
    $end   = (new DateTimeImmutable($expiresAt))->setTime(0, 0);
    return (int) $today->diff($end)->format('%r%a');
}

/**
 * How the learner's current plan was switched on, from subscription.activation.
 *
 * Read on its own and tolerant of the column being absent (a database not yet
 * migrated, or a test fixture), so the screens never fail on it.
 */
function subscription_activation(int $userId): ?string
{
    try {
        $stmt = db()->prepare('SELECT activation FROM subscription WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $value = $stmt->fetchColumn();
        return $value === false || $value === null ? null : (string) $value;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * The price as shown: "PHP 49 / month" style, from the plan's monthly price.
 *
 * Institutional is priced per school, so it says so instead of a figure.
 * Uses the peso sign; the planned pricing is in Philippine pesos.
 */
function plan_price_label(string $key): string
{
    $plan = plan_definition($key);
    if ($key === 'institutional' && (float) $plan['price_monthly'] <= 0) {
        return 'Per school';
    }
    $amount = (float) $plan['price_monthly'];
    $shown  = floor($amount) === $amount ? number_format($amount, 0) : number_format($amount, 2);
    return "\u{20B1}" . $shown;
}

/**
 * Create the subscription row for a new account. Never throws: a missing row
 * must not cost somebody their registration.
 */
function subscription_create(int $userId): bool
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO subscription (user_id, plan_type, status) VALUES (?, ?, ?)'
        );
        $stmt->execute([$userId, SUBSCRIPTION_DEFAULT_PLAN, 'active']);
        return true;
    } catch (Throwable $e) {
        error_log('EduFlex subscription create failed: ' . $e->getMessage());
        return false;
    }
}

/** Does this learner's plan include a feature flag (advanced_analytics, ...)? */
function plan_allows(int $userId, string $flag): bool
{
    $settings = subscription_for($userId)['settings'];
    return (bool) ($settings[$flag] ?? false);
}

/* -------------------------------------------------------------------------
   Allowances: counting and enforcing
   ------------------------------------------------------------------------- */

/**
 * The database's own clock, as a Unix time.
 *
 * generated_at is written by the column default, so a window compared against
 * it must be measured on the same clock (CLAUDE.md rule 13). PHP's time() and
 * MySQL's CURRENT_TIMESTAMP can disagree by hours on a shared host.
 */
function plan_db_now(): int
{
    try {
        $now = strtotime((string) db()->query('SELECT CURRENT_TIMESTAMP')->fetchColumn());
        if ($now !== false) {
            return $now;
        }
    } catch (Throwable $e) {
        // fall through
    }
    return time();
}

/**
 * How much of each allowance this learner has used.
 *
 * Generations: practice sets and question banks created in the last 24 hours,
 * one provider call each. Mock examinations: new examinations built in the
 * last 7 days; retaking one creates no new examination, so retakes are free.
 *
 * @return array{generations:int, mock_exams:int}
 */
function plan_usage(int $userId): array
{
    $now = plan_db_now();
    $day = date('Y-m-d H:i:s', $now - 86400);
    $week = date('Y-m-d H:i:s', $now - 7 * 86400);

    try {
        $stmt = db()->prepare(
            'SELECT
               COALESCE(SUM(CASE WHEN la.activity_type IN (?, ?) AND la.generated_at >= ? THEN 1 ELSE 0 END), 0) AS gens,
               COALESCE(SUM(CASE WHEN la.activity_type = ? AND la.generated_at >= ? THEN 1 ELSE 0 END), 0) AS exams
               FROM learning_activity la
               JOIN learning_resource lr ON lr.resource_id = la.resource_id
              WHERE lr.user_id = ?'
        );
        $stmt->execute([PLAN_GENERATION_TYPES[0], PLAN_GENERATION_TYPES[1], $day, 'mock_exam', $week, $userId]);
        $row = $stmt->fetch() ?: [];
        return ['generations' => (int) ($row['gens'] ?? 0), 'mock_exams' => (int) ($row['exams'] ?? 0)];
    } catch (Throwable $e) {
        error_log('EduFlex plan_usage failed: ' . $e->getMessage());
        return ['generations' => 0, 'mock_exams' => 0];
    }
}

/**
 * May this learner make one more AI question generation now?
 *
 * @return string|null null when allowed; otherwise the sentence to show them
 */
function plan_check_generation(int $userId): ?string
{
    if (!plan_enforcement() || !plan_table_ready()) {
        return null;
    }
    $sub   = subscription_for($userId);
    $limit = $sub['settings']['daily_generations'];
    if ($limit === null) {
        return null;
    }
    $used = plan_usage($userId)['generations'];
    if ($used < $limit) {
        return null;
    }
    return $limit === 0
        ? 'Your ' . $sub['settings']['label'] . ' plan does not include new AI-written questions. '
          . 'You can still practise every set already written.'
        : sprintf(
            'Your %s plan includes %d new AI-written question set%s a day, and you have used %s. '
            . 'Sets you already have can still be practised, and the allowance refreshes over the next 24 hours.',
            $sub['settings']['label'], $limit, $limit === 1 ? '' : 's', $used === $limit ? 'them' : $used
        );
}

/**
 * May this learner start one more new mock examination?
 *
 * @return string|null null when allowed; otherwise the sentence to show them
 */
function plan_check_mock_exam(int $userId): ?string
{
    if (!plan_enforcement() || !plan_table_ready()) {
        return null;
    }
    $sub   = subscription_for($userId);
    $limit = $sub['settings']['weekly_mock_exams'];
    if ($limit === null) {
        return null;
    }
    if ($limit === 0) {
        return 'Mock examinations are part of the Premium and Institutional plans. '
             . 'Identification and multiple-choice practice are included in yours.';
    }
    $used = plan_usage($userId)['mock_exams'];
    if ($used < $limit) {
        return null;
    }
    return sprintf(
        'Your %s plan includes %d new mock examination%s a week, and you have taken %s. '
        . 'You can retake any past examination in a new order from the list below.',
        $sub['settings']['label'], $limit, $limit === 1 ? '' : 's', $used === $limit ? 'it' : $used
    );
}

/**
 * One line for the Practice screen: what is left of each allowance.
 *
 * @return array{generations:?string, mock_exams:?string} null when unlimited
 *         or when limits are not in force
 */
function plan_allowance_lines(int $userId): array
{
    $out = ['generations' => null, 'mock_exams' => null];
    if (!plan_table_ready()) {
        return $out;
    }
    $sub   = subscription_for($userId);
    $used  = plan_usage($userId);
    $label = (string) $sub['settings']['label'];

    $g = $sub['settings']['daily_generations'];
    if ($g !== null) {
        $out['generations'] = sprintf('%s plan: %d of %d new AI question sets used in the last 24 hours.',
            $label, min($used['generations'], $g), $g);
    }
    $m = $sub['settings']['weekly_mock_exams'];
    if ($m !== null) {
        $out['mock_exams'] = $m === 0
            ? $label . ' plan: mock examinations are not included.'
            : sprintf('%s plan: %d of %d new mock examination%s used this week.',
                $label, min($used['mock_exams'], $m), $m, $m === 1 ? '' : 's');
    }
    return $out;
}

/* -------------------------------------------------------------------------
   Institutions
   ------------------------------------------------------------------------- */

/**
 * The institution a learner belongs to, or null.
 *
 * @return array{institution_id:int, name:string}|null
 */
function institution_of(int $userId): ?array
{
    try {
        $stmt = db()->prepare(
            'SELECT i.institution_id, i.name
               FROM institution_member m
               JOIN institution i ON i.institution_id = m.institution_id
              WHERE m.user_id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        return $row ? ['institution_id' => (int) $row['institution_id'], 'name' => (string) $row['name']] : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Every institution, with its size and its learners' progress as a group.
 *
 * Institution-level progress monitoring for the EduFlex team. Averages are
 * over members' own figures, so one very active learner does not stand in for
 * the group.
 *
 * @return list<array<string,mixed>>
 */
function institution_list(): array
{
    try {
        $rows = db()->query(
            'SELECT i.institution_id, i.name, i.contact_name, i.contact_email, i.is_active, i.created_at,
                    (SELECT COUNT(*) FROM institution_member m WHERE m.institution_id = i.institution_id) AS members
               FROM institution i
           ORDER BY i.is_active DESC, i.name ASC'
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }

    foreach ($rows as &$row) {
        $members = institution_members((int) $row['institution_id']);
        $mastery = array_filter(array_column($members, 'avg_mastery'), static fn($v) => $v !== null);
        $scores  = array_filter(array_column($members, 'avg_score'), static fn($v) => $v !== null);
        $row['avg_mastery'] = $mastery ? round(array_sum($mastery) / count($mastery), 1) : null;
        $row['avg_score']   = $scores ? round(array_sum($scores) / count($scores), 1) : null;
        $row['attempts']    = array_sum(array_column($members, 'attempts'));
        $row['active_30d']  = count(array_filter($members, static fn($m) => $m['active_30d']));
    }
    unset($row);

    return $rows;
}

/** One institution, or null. */
function institution_get(int $institutionId): ?array
{
    try {
        $stmt = db()->prepare('SELECT * FROM institution WHERE institution_id = ? LIMIT 1');
        $stmt->execute([$institutionId]);
        return $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * One institution's learners and how each is doing.
 *
 * avg_mastery counts only topics with enough answers to have a mastery value
 * (MASTERY_MIN_ITEMS), the same rule every learner screen uses.
 *
 * @return list<array<string,mixed>>
 */
function institution_members(int $institutionId): array
{
    $since = date('Y-m-d H:i:s', plan_db_now() - 30 * 86400);
    try {
        $stmt = db()->prepare(
            'SELECT u.user_id, u.full_name, u.email, m.joined_at,
                    COALESCE(s.plan_type, ?) AS plan_type,
                    (SELECT COUNT(*) FROM topic_progress t WHERE t.user_id = u.user_id) AS topics,
                    (SELECT AVG(t.mastery_score) FROM topic_progress t
                      WHERE t.user_id = u.user_id AND t.scored_items >= ?) AS avg_mastery,
                    (SELECT COUNT(*) FROM activity_attempt a
                      WHERE a.user_id = u.user_id AND a.completed_at IS NOT NULL) AS attempts,
                    (SELECT AVG(a.score) FROM activity_attempt a
                      WHERE a.user_id = u.user_id AND a.completed_at IS NOT NULL) AS avg_score,
                    (SELECT MAX(a.completed_at) FROM activity_attempt a
                      WHERE a.user_id = u.user_id) AS last_active
               FROM institution_member m
               JOIN user u           ON u.user_id = m.user_id
          LEFT JOIN subscription s   ON s.user_id = u.user_id
              WHERE m.institution_id = ?
           ORDER BY u.full_name ASC'
        );
        $stmt->execute([SUBSCRIPTION_DEFAULT_PLAN, MASTERY_MIN_ITEMS, $institutionId]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('EduFlex institution_members failed: ' . $e->getMessage());
        return [];
    }

    foreach ($rows as &$row) {
        $row['avg_mastery'] = $row['avg_mastery'] === null ? null : round((float) $row['avg_mastery'], 1);
        $row['avg_score']   = $row['avg_score'] === null ? null : round((float) $row['avg_score'], 1);
        $row['attempts']    = (int) $row['attempts'];
        $row['topics']      = (int) $row['topics'];
        $row['active_30d']  = $row['last_active'] !== null && (string) $row['last_active'] >= $since;
    }
    unset($row);
    return $rows;
}

/* -------------------------------------------------------------------------
   The EduFlex team's controls. Every caller is behind admin_require().
   ------------------------------------------------------------------------- */

/**
 * Save one plan's settings from the admin form.
 *
 * A blank limit means unlimited. Free cannot be withdrawn, because it is the
 * plan every account falls back to.
 *
 * @param array<string,mixed> $in
 * @return array{ok:bool, errors:array<string,string>}
 */
function plan_save_settings(string $key, array $in): array
{
    if (!isset(SUBSCRIPTION_PLANS[$key])) {
        return ['ok' => false, 'errors' => ['form' => 'That is not a plan EduFlex has.']];
    }

    $errors = [];
    $label   = trim((string) ($in['label'] ?? ''));
    $summary = trim((string) ($in['summary'] ?? ''));
    $price   = trim((string) ($in['price_note'] ?? ''));

    if ($label === '' || mb_strlen($label) > 40) {
        $errors['label'] = 'Give the plan a name of up to 40 characters.';
    }
    if ($summary === '' || mb_strlen($summary) > 255) {
        $errors['summary'] = 'Describe the plan in up to 255 characters.';
    }
    if (mb_strlen($price) > 120) {
        $errors['price_note'] = 'Keep the price note under 120 characters.';
    }

    $limit = static function (string $field) use ($in, &$errors): ?int {
        $raw = trim((string) ($in[$field] ?? ''));
        if ($raw === '') {
            return null;
        }
        if (!ctype_digit($raw) || (int) $raw > PLAN_LIMIT_MAX) {
            $errors[$field] = 'Enter a whole number from 0 to ' . PLAN_LIMIT_MAX . ', or leave it blank for unlimited.';
            return null;
        }
        return (int) $raw;
    };
    $daily  = $limit('daily_generations');
    $weekly = $limit('weekly_mock_exams');

    // The monthly price, in pesos. Blank is 0. Up to two decimal places.
    $priceRaw = trim((string) ($in['price_monthly'] ?? ''));
    $priceRaw = $priceRaw === '' ? '0' : $priceRaw;
    $monthly  = 0.0;
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $priceRaw) || (float) $priceRaw > 100000) {
        $errors['price_monthly'] = 'Enter the monthly price as a number, such as 49 or 49.50.';
    } else {
        $monthly = (float) $priceRaw;
    }
    if ($key === SUBSCRIPTION_DEFAULT_PLAN && $monthly > 0) {
        $errors['price_monthly'] = 'The Free plan stays free, so its price is always 0.';
    }

    $offered = !empty($in['is_offered']);
    if ($key === SUBSCRIPTION_DEFAULT_PLAN && !$offered) {
        $errors['is_offered'] = 'The Free plan is where every account starts, so it cannot be withdrawn.';
    }

    if ($errors !== []) {
        return ['ok' => false, 'errors' => $errors];
    }

    try {
        db()->prepare(
            'UPDATE plan SET label = ?, summary = ?, price_note = ?, price_monthly = ?, daily_generations = ?,
                    weekly_mock_exams = ?, advanced_analytics = ?, study_plan = ?, group_access = ?,
                    is_offered = ?, updated_at = ?
              WHERE plan_key = ?'
        )->execute([
            $label, $summary, $price, $monthly, $daily, $weekly,
            !empty($in['advanced_analytics']) ? 1 : 0,
            !empty($in['study_plan']) ? 1 : 0,
            !empty($in['group_access']) ? 1 : 0,
            $offered ? 1 : 0,
            date('Y-m-d H:i:s'),
            $key,
        ]);
    } catch (Throwable $e) {
        error_log('EduFlex plan_save_settings failed: ' . $e->getMessage());
        return ['ok' => false, 'errors' => ['form' => 'The plan could not be saved. Has the database been migrated?']];
    }

    plan_reset_cache();
    return ['ok' => true, 'errors' => []];
}

/**
 * Give a learner a plan, and put them in (or take them out of) an institution.
 *
 * Refuses a team account or a missing one. Writes the subscription row if the
 * account never had one. Tells the learner, once, when their plan or its
 * status actually changed, from here, the function that changed it
 * (CLAUDE.md rule 8).
 *
 * @return array{ok:bool, error:?string, changed:bool}
 */
function subscription_assign(
    int $userId,
    string $plan,
    string $status,
    ?string $expires,
    ?int $institutionId,
    bool $notify = true,
    string $activation = 'team'
): array {
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m, 'changed' => false];
    if (!in_array($activation, ['team', 'demo', 'self'], true)) {
        $activation = 'team';
    }

    if (!isset(SUBSCRIPTION_PLANS[$plan])) {
        return $fail('That is not a plan EduFlex has.');
    }
    if (!in_array($status, SUBSCRIPTION_STATUSES, true)) {
        return $fail('That is not a status a plan can have.');
    }

    try {
        $stmt = db()->prepare('SELECT is_admin FROM user WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $isAdmin = $stmt->fetchColumn();
    } catch (Throwable $e) {
        return $fail('That account could not be read.');
    }
    if ($isAdmin === false || (int) $isAdmin === 1) {
        return $fail('Plans are for learner accounts. That account no longer exists, or it is a team account.');
    }

    $expiresAt = null;
    $expires   = trim((string) $expires);
    if ($expires !== '') {
        $d = DateTime::createFromFormat('!Y-m-d', $expires);
        if ($d === false || $d->format('Y-m-d') !== $expires) {
            return $fail('Enter the end date as a calendar date, or leave it blank for no end date.');
        }
        $expiresAt = $expires . ' 23:59:59';
    }

    if ($plan === 'institutional' && ($institutionId === null || $institutionId <= 0)) {
        return $fail('Choose the institution this learner belongs to for the Institutional plan.');
    }
    if ($institutionId !== null && $institutionId > 0) {
        $inst = institution_get($institutionId);
        if ($inst === null) {
            return $fail('That institution no longer exists.');
        }
        if ((int) $inst['is_active'] !== 1) {
            return $fail('That institution is inactive. Reactivate it before adding learners.');
        }
    }

    $before   = subscription_for($userId);
    $instWas  = $before['institution']['institution_id'] ?? null;
    $instNow  = $institutionId !== null && $institutionId > 0 ? $institutionId : null;
    $changed  = $before['plan'] !== $plan || $before['status'] !== $status
             || (string) $before['expires_at'] !== (string) $expiresAt || !$before['row_exists']
             || $instWas !== $instNow;

    try {
        db()->beginTransaction();

        if ($before['row_exists']) {
            db()->prepare(
                'UPDATE subscription SET plan_type = ?, status = ?, expires_at = ?,
                        started_at = CASE WHEN plan_type = ? THEN started_at ELSE ? END
                  WHERE user_id = ?'
            )->execute([$plan, $status, $expiresAt, $plan, date('Y-m-d H:i:s'), $userId]);
        } else {
            db()->prepare(
                'INSERT INTO subscription (user_id, plan_type, status, started_at, expires_at)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$userId, $plan, $status, date('Y-m-d H:i:s'), $expiresAt]);
        }

        if ($instWas !== $instNow) {
            db()->prepare('DELETE FROM institution_member WHERE user_id = ?')->execute([$userId]);
            if ($instNow !== null) {
                db()->prepare('INSERT INTO institution_member (user_id, institution_id, joined_at) VALUES (?, ?, ?)')
                    ->execute([$userId, $instNow, date('Y-m-d H:i:s')]);
            }
        }

        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        error_log('EduFlex subscription_assign failed: ' . $e->getMessage());
        return $fail('The plan could not be saved. Try again.');
    }

    /* How it was switched on, recorded apart from the main write so a database
       without the column (not yet migrated) still saves the plan itself. */
    try {
        db()->prepare('UPDATE subscription SET activation = ? WHERE user_id = ?')
            ->execute([$activation, $userId]);
    } catch (Throwable $e) {
        // The column is optional; the plan is saved either way.
    }

    $planChanged = $before['plan'] !== $plan || $before['status'] !== $status
                || (string) $before['expires_at'] !== (string) $expiresAt;
    /* $notify is false when the caller tells the learner itself: approving a
       plan request replies on the request, and that reply is the one
       notification. Two for one event is noise. */
    if ($planChanged && $notify && function_exists('notify')) {
        $label = (string) plan_definition($plan)['label'];
        $until = $expiresAt !== null ? ' until ' . date('j F Y', strtotime($expiresAt) ?: time()) : '';
        if ($status !== 'active') {
            $title = 'Your ' . $label . ' plan is ' . subscription_status_label($status);
            $body  = 'Until it is active again you have the Free plan, which keeps every core feature.';
        } elseif ($activation === 'demo') {
            /* Demonstration mode: worded so it can never be read as a receipt.
               No payment was taken, and none is confirmed. */
            $title = 'Your plan is now ' . $label . ' (demonstration mode)';
            $body  = 'You switched to ' . $label . $until . ' in demonstration mode. No payment was '
                   . 'taken or confirmed: payments are not processed in this version of EduFlex.';
        } elseif ($activation === 'self' && $plan === SUBSCRIPTION_DEFAULT_PLAN) {
            $title = 'You are now on the Free plan';
            $body  = 'You switched back to Free. Every material, answer and mastery score you have is kept.';
        } else {
            $title = 'Your plan is now ' . $label;
            $body  = 'The EduFlex team has put you on the ' . $label . ' plan' . $until
                   . '. Plans and Pricing shows what it includes. Nothing was charged.';
        }
        notify($userId, 'subscription', $title, $body);
    }

    return ['ok' => true, 'error' => null, 'changed' => $changed];
}

/* -------------------------------------------------------------------------
   Demonstration mode, and switching plans yourself

   Added 3 December 2026 with the Subscription and Pricing revision. Payment
   processing is NOT integrated. The panel asked that EduFlex not fake a
   payment confirmation, and offer a clearly labelled demonstration mode
   instead. So:

     Demonstration mode ON   a learner can switch Student Premium or EduFlex
                             Pro on themselves, for SUBSCRIPTION_DEMO_DAYS. Every
                             screen and the notification say no payment was
                             taken or confirmed.
     Demonstration mode OFF  the same buttons become "Request", which files a
                             plan request for the team to approve.

   Switching DOWN to Free is always allowed and always immediate: a student
   must never be stuck on a plan.

   The switch lives in app_setting ('subscription_demo_mode'), set by the team
   from Plans and Institutions. No table yet means OFF, so an install that has
   not been migrated never lets a learner switch a paid plan on.
   ------------------------------------------------------------------------- */

const SUBSCRIPTION_DEMO_SETTING = 'subscription_demo_mode';

/** Is demonstration mode on? Off when the setting or its table is absent. */
function subscription_demo_mode(): bool
{
    try {
        $stmt = db()->prepare('SELECT setting_value FROM app_setting WHERE setting_key = ? LIMIT 1');
        $stmt->execute([SUBSCRIPTION_DEMO_SETTING]);
        return (string) $stmt->fetchColumn() === '1';
    } catch (Throwable $e) {
        return false;
    }
}

/** The team turns demonstration mode on or off. */
function subscription_set_demo_mode(bool $on): bool
{
    try {
        $value = $on ? '1' : '0';
        $stmt  = db()->prepare('UPDATE app_setting SET setting_value = ? WHERE setting_key = ?');
        $stmt->execute([$value, SUBSCRIPTION_DEMO_SETTING]);
        if (subscription_demo_mode() !== $on) {
            db()->prepare('INSERT INTO app_setting (setting_key, setting_value) VALUES (?, ?)')
                ->execute([SUBSCRIPTION_DEMO_SETTING, $value]);
        }
        return subscription_demo_mode() === $on;
    } catch (Throwable $e) {
        error_log('EduFlex subscription_set_demo_mode failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * A learner changes their own plan from Plans and Pricing.
 *
 * Down to Free: always allowed, immediate, no end date.
 * Up to Student Premium or EduFlex Pro: only in demonstration mode, for
 * SUBSCRIPTION_DEMO_DAYS, and never described as paid. Outside demonstration
 * mode the caller offers a plan request instead.
 * Institutional is never self-service; it goes through a school.
 *
 * A learner in an institution keeps it, whatever plan they choose.
 *
 * @return array{ok:bool, error:?string, plan:?string, expires_at:?string}
 */
function subscription_self_change(int $userId, string $plan): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m, 'plan' => null, 'expires_at' => null];

    $plans = plan_definitions();
    if (!isset($plans[$plan])) {
        return $fail('That is not a plan EduFlex has.');
    }
    $current = subscription_for($userId);
    if ($current['effective'] === $plan && !$current['expiring']) {
        return $fail('You are already on ' . $plans[$plan]['label'] . '.');
    }

    $institution = $current['institution']['institution_id'] ?? null;

    if ($plan === SUBSCRIPTION_DEFAULT_PLAN) {
        $r = subscription_assign($userId, $plan, 'active', '', $institution, true, 'self');
        return $r['ok']
            ? ['ok' => true, 'error' => null, 'plan' => $plan, 'expires_at' => null]
            : $fail((string) $r['error']);
    }

    if (!in_array($plan, SUBSCRIPTION_SELF_SERVICE_PLANS, true)) {
        return $fail('The ' . $plans[$plan]['label'] . ' plan comes through a partner school. '
            . 'Request it from Settings and name your school.');
    }
    if (!$plans[$plan]['is_offered']) {
        return $fail('The ' . $plans[$plan]['label'] . ' plan is not offered at the moment.');
    }
    if (!subscription_demo_mode()) {
        return $fail('Payments are not processed yet, so paid plans are switched on by the EduFlex '
            . 'team. Send a request instead.');
    }

    $expires = (new DateTimeImmutable('today'))->modify('+' . SUBSCRIPTION_DEMO_DAYS . ' days')->format('Y-m-d');
    $r = subscription_assign($userId, $plan, 'active', $expires, $institution, true, 'demo');
    return $r['ok']
        ? ['ok' => true, 'error' => null, 'plan' => $plan, 'expires_at' => $expires . ' 23:59:59']
        : $fail((string) $r['error']);
}

/**
 * Subscription upkeep at sign-in. Called from auth_complete_login().
 *
 * A sign-in is an event, so this may write (CLAUDE.md rule 8 forbids writing a
 * notification from a page RENDER, not from an action). Two jobs:
 *
 *  1. A paid plan whose end date has passed is marked expired, and the learner
 *     is told once that they are back on Free with everything kept. Access had
 *     already dropped to Free the moment the date passed, because
 *     subscription_for() computes it; this makes the stored status say so.
 *  2. A plan ending within SUBSCRIPTION_REMIND_DAYS gets one reminder. The
 *     notification title carries the end date, so a second sign-in the same
 *     week finds it and writes nothing.
 *
 * @return string|null 'expired', 'reminded', or null when nothing was due
 */
function subscription_sign_in_upkeep(int $userId): ?string
{
    $sub = subscription_for($userId);
    if (!$sub['row_exists'] || $sub['plan'] === SUBSCRIPTION_DEFAULT_PLAN || $sub['expires_at'] === null) {
        return null;
    }

    $label = (string) $sub['label'];
    $days  = $sub['days_left'];

    if ($sub['status'] === 'active' && $days !== null && $days < 0) {
        db()->prepare("UPDATE subscription SET status = 'expired' WHERE user_id = ? AND status = 'active'")
            ->execute([$userId]);
        notify($userId, 'subscription', 'Your ' . $label . ' plan has ended',
            'It ended on ' . date('j F Y', strtotime((string) $sub['expires_at']) ?: time()) . '. You are on '
            . 'the Free plan now, and every material, answer and mastery score is kept. Plans and Pricing '
            . 'shows your options.');
        return 'expired';
    }

    if ($sub['status'] === 'active' && $days !== null && $days >= 0 && $days <= SUBSCRIPTION_REMIND_DAYS) {
        $endDate = date('j F Y', strtotime((string) $sub['expires_at']) ?: time());
        $title   = 'Your ' . $label . ' plan ends on ' . $endDate;
        $stmt = db()->prepare('SELECT 1 FROM notification WHERE user_id = ? AND title = ? LIMIT 1');
        $stmt->execute([$userId, $title]);
        if ($stmt->fetchColumn() !== false) {
            return null;   // already reminded for this end date
        }
        notify($userId, 'subscription', $title,
            ($days === 0 ? 'It ends today.' : 'It ends in ' . $days . ' day' . ($days === 1 ? '' : 's') . '.')
            . ' After that you move to the Free plan automatically and keep everything. Renew or change '
            . 'it from Plans and Pricing.');
        return 'reminded';
    }

    return null;
}

/* -------------------------------------------------------------------------
   Plan requests: how a learner asks for Premium or Institutional

   Added 3 December 2026. There is no payment, so there is no purchase step:
   a learner REQUESTS a plan from Settings, the request lands in the support
   queue as type 'plan_request' (so the team bell lights up and the learner
   can follow it on Support), and the team approves it with one click on the
   conversation page (admin_plan_request_approve() in includes/admin.php) or
   declines it with a reply.

   The requested plan travels in the request's message, in two fixed first
   lines, so it needs no new column and stays readable to a person:

       Requested plan: premium
       School: University of Cebu         (Institutional only)

   plan_request_parse() is the only reader of that shape.
   ------------------------------------------------------------------------- */

/** The request_type a plan request is stored as. */
const PLAN_REQUEST_TYPE = 'plan_request';

/**
 * The learner's plan request still waiting on the team, or null.
 *
 * @return array<string,mixed>|null with request_id, subject, created_at, plan, school
 */
function plan_request_pending(int $userId): ?array
{
    try {
        $stmt = db()->prepare(
            "SELECT request_id, subject, message, status, created_at
               FROM support_request
              WHERE user_id = ? AND request_type = ? AND status IN ('open', 'in_progress')
           ORDER BY request_id DESC LIMIT 1"
        );
        $stmt->execute([$userId, PLAN_REQUEST_TYPE]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }
    if (!$row) {
        return null;
    }
    $parsed = plan_request_parse((string) $row['message']);
    return $row + ($parsed ?? ['plan' => null, 'school' => '']);
}

/**
 * Read the requested plan and school out of a plan request's message.
 *
 * @return array{plan:string, school:string}|null null when the message is not
 *         in the plan-request shape, or names a plan EduFlex does not have
 */
function plan_request_parse(string $message): ?array
{
    if (!preg_match('/^Requested plan: ([a-z_]+)\s*$/m', $message, $m) || !isset(SUBSCRIPTION_PLANS[$m[1]])) {
        return null;
    }
    $school = preg_match('/^School: (.+)$/m', $message, $s) ? trim($s[1]) : '';
    return ['plan' => $m[1], 'school' => $school];
}

/**
 * A learner asks for a plan.
 *
 * Refused when the plan is Free (there is nothing to ask for) or not offered,
 * when they already have it, when Institutional comes without a school, and
 * when an earlier request is still waiting, so the queue cannot fill with
 * repeats of one question.
 *
 * @return array{ok:bool, error:?string, request_id:?int}
 */
function plan_request_create(int $userId, string $plan, string $school, string $note): array
{
    require_once __DIR__ . '/support.php';
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m, 'request_id' => null];

    $plans = plan_definitions();
    if (!isset($plans[$plan]) || $plan === SUBSCRIPTION_DEFAULT_PLAN) {
        return $fail('Choose Premium or Institutional.');
    }
    if (!$plans[$plan]['is_offered']) {
        return $fail('The ' . $plans[$plan]['label'] . ' plan is not offered at the moment.');
    }

    $current = subscription_for($userId);
    if ($current['effective'] === $plan) {
        return $fail('You are already on the ' . $plans[$plan]['label'] . ' plan.');
    }

    $pending = plan_request_pending($userId);
    if ($pending !== null) {
        return $fail('You already have a plan request waiting (#' . (int) $pending['request_id']
            . '). The team will answer it on your Support page.');
    }

    $school = trim((string) preg_replace('/\s+/u', ' ', $school));
    if ($plan === 'institutional' && $school === '') {
        return $fail('Name your school or institution, so the team can match you to its group.');
    }
    if (mb_strlen($school) > 160) {
        return $fail('Keep the school name under 160 characters.');
    }
    $note = trim($note);
    if (mb_strlen($note) > 1000) {
        return $fail('Keep the note under 1,000 characters.');
    }

    $label   = (string) $plans[$plan]['label'];
    $message = 'Requested plan: ' . $plan . "\n"
             . ($plan === 'institutional' ? 'School: ' . $school . "\n" : '')
             . "\n"
             . ($note !== '' ? $note : 'No note added.') . "\n\n"
             . 'Current plan: ' . $current['label'] . '.';

    $created = support_create($userId, PLAN_REQUEST_TYPE, 'Plan request: ' . $label
        . ($plan === 'institutional' ? ' (' . $school . ')' : ''), $message);
    if (!$created['ok']) {
        return $fail((string) (reset($created['errors']) ?: 'Your request could not be sent. Try again.'));
    }

    return ['ok' => true, 'error' => null, 'request_id' => (int) $created['request_id']];
}

/**
 * The institution whose name matches what a learner typed, or null.
 * Case and surrounding space are ignored; nothing fuzzier, so a learner is
 * never put in the wrong school by a near match.
 */
function institution_find_by_name(string $name): ?array
{
    $name = trim((string) preg_replace('/\s+/u', ' ', $name));
    if ($name === '') {
        return null;
    }
    try {
        $stmt = db()->prepare('SELECT * FROM institution WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $stmt->execute([$name]);
        return $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Create an institution, or update one.
 *
 * @return array{ok:bool, error:?string, institution_id:?int}
 */
function institution_save(?int $institutionId, string $name, string $contactName, string $contactEmail, bool $active): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m, 'institution_id' => null];

    $name         = trim($name);
    $contactName  = trim($contactName);
    $contactEmail = strtolower(trim($contactEmail));

    if ($name === '' || mb_strlen($name) > 160) {
        return $fail('Give the institution a name of up to 160 characters.');
    }
    if (mb_strlen($contactName) > 150) {
        return $fail('Keep the contact name under 150 characters.');
    }
    if ($contactEmail !== '' && (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($contactEmail) > 255)) {
        return $fail('That contact email does not look valid.');
    }

    try {
        $dup = db()->prepare('SELECT institution_id FROM institution WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $dup->execute([$name]);
        $existing = $dup->fetchColumn();
        if ($existing !== false && (int) $existing !== (int) $institutionId) {
            return $fail('An institution with that name already exists.');
        }

        if ($institutionId === null) {
            db()->prepare(
                'INSERT INTO institution (name, contact_name, contact_email, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$name, $contactName, $contactEmail, $active ? 1 : 0, date('Y-m-d H:i:s')]);
            return ['ok' => true, 'error' => null, 'institution_id' => (int) db()->lastInsertId()];
        }

        if (institution_get($institutionId) === null) {
            return $fail('That institution no longer exists.');
        }
        db()->prepare(
            'UPDATE institution SET name = ?, contact_name = ?, contact_email = ?, is_active = ?
              WHERE institution_id = ?'
        )->execute([$name, $contactName, $contactEmail, $active ? 1 : 0, $institutionId]);
        return ['ok' => true, 'error' => null, 'institution_id' => $institutionId];
    } catch (Throwable $e) {
        error_log('EduFlex institution_save failed: ' . $e->getMessage());
        return $fail('The institution could not be saved. Has the database been migrated?');
    }
}

/**
 * How many learner accounts are on each plan, for the admin screen.
 *
 * @return array<string,int>
 */
function plan_subscriber_counts(): array
{
    $counts = array_fill_keys(array_keys(SUBSCRIPTION_PLANS), 0);
    try {
        $rows = db()->query(
            'SELECT COALESCE(s.plan_type, \'free\') AS plan_type, COUNT(*) AS n
               FROM user u LEFT JOIN subscription s ON s.user_id = u.user_id
              WHERE u.is_admin = 0
           GROUP BY COALESCE(s.plan_type, \'free\')'
        )->fetchAll();
        foreach ($rows as $row) {
            if (isset($counts[$row['plan_type']])) {
                $counts[$row['plan_type']] = (int) $row['n'];
            }
        }
    } catch (Throwable $e) {
        error_log('EduFlex plan_subscriber_counts failed: ' . $e->getMessage());
    }
    return $counts;
}

/* -------------------------------------------------------------------------
   Presentation
   ------------------------------------------------------------------------- */

function subscription_status_label(string $status): string
{
    return match ($status) {
        'active'    => 'Active',
        'expired'   => 'Expired',
        'cancelled' => 'Cancelled',
        default     => ucfirst($status),
    };
}

/** Reuse the mastery band colours rather than introduce a second palette. */
function subscription_status_band(string $status): string
{
    return match ($status) {
        'active'  => 'mastered',
        'expired' => 'weak',
        default   => 'none',
    };
}

/**
 * "Active since 16 September 2026", or a plain status when there is no date.
 */
function subscription_since(array $subscription): string
{
    $label = subscription_status_label((string) $subscription['status']);
    $start = $subscription['started_at'];

    if ($start === null || trim((string) $start) === '') {
        return $label;
    }

    $when = strtotime((string) $start);
    if ($when === false) {
        return $label;
    }

    return $label . ' since ' . date('j F Y', $when);
}

/**
 * What a learner is told about paying.
 *
 * One sentence, in one place, so the Settings card, the Terms of Service and
 * anything added later cannot end up saying different things about money.
 */
function subscription_cost_statement(): string
{
    /* Revised 3 December 2026 with the planned pricing. The prices shown are
       what EduFlex WOULD charge; this version collects nothing. */
    return 'EduFlex is a capstone research project, and this version takes no payment of any kind: '
         . 'no card, no e-wallet, no transfer. The prices shown are the planned student pricing. '
         . 'The Free plan stays free for every student; paid plans are switched on in a clearly '
         . 'labelled demonstration mode or granted by the EduFlex team, and EduFlex will never ask '
         . 'you for money in this version.';
}
