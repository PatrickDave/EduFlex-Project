<?php
/**
 * A learner changes their own plan from Plans and Pricing.
 *
 * Down to Free: always, immediately. Up to Student Premium or EduFlex Pro:
 * only while demonstration mode is on, for 30 days, and labelled as a
 * demonstration everywhere, because payment processing is not integrated and
 * a payment must never be confirmed that was not taken. With demonstration
 * mode off, a paid plan is requested from the team instead, through the same
 * plan request Settings uses.
 *
 * Signed-in learners only, POST with CSRF. The user id comes from the
 * session, never from the form.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/subscription.php';

auth_require_login('../../login.php');
$user = auth_user();
$back = '../pricing.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('pricing_error', 'Your session expired. Please try again.');
    redirect($back);
}

$uid  = (int) $user['user_id'];
$plan = (string) ($_POST['plan'] ?? '');

// Demonstration mode off: a paid plan becomes a request for the team.
if ($plan !== SUBSCRIPTION_DEFAULT_PLAN && in_array($plan, SUBSCRIPTION_SELF_SERVICE_PLANS, true)
    && !subscription_demo_mode()) {
    $req = plan_request_create($uid, $plan, '', 'Requested from Plans and Pricing.');
    if (!$req['ok']) {
        flash_set('pricing_error', (string) $req['error']);
    } else {
        flash_set('pricing_ok', 'Request sent. The EduFlex team will switch it on and tell you on your '
            . 'Support page. No payment is taken.');
    }
    redirect($back);
}

$result = subscription_self_change($uid, $plan);
if (!$result['ok']) {
    flash_set('pricing_error', (string) $result['error']);
    redirect($back);
}

$label = (string) plan_definition($plan)['label'];
flash_set('pricing_ok', $plan === SUBSCRIPTION_DEFAULT_PLAN
    ? 'You are on the Free plan now. Everything you have done is kept.'
    : sprintf('%s is on until %s, in demonstration mode. No payment was taken or confirmed.',
        $label, date('j F Y', strtotime((string) $result['expires_at']) ?: time())));
redirect($back);
