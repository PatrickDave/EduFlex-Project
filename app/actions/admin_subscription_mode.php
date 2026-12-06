<?php
/**
 * The EduFlex team turns demonstration mode on or off.
 *
 * On: learners can switch Student Premium or EduFlex Pro on themselves for 30
 * days, labelled as a demonstration with no payment. Off: those buttons become
 * requests the team approves. Plans already active are not touched either way.
 *
 * admin_require() here as well as on the page.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/admin.php';
require_once __DIR__ . '/../../includes/subscription.php';

admin_require();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('plans_error', 'Your session expired. Please try again.');
    redirect('../admin_plans.php');
}

$on = ($_POST['demo_mode'] ?? '') === '1';
if (!subscription_set_demo_mode($on)) {
    flash_set('plans_error', 'The setting could not be saved. Has the database been migrated?');
} else {
    flash_set('plans_ok', $on
        ? 'Demonstration mode is on. Learners can switch paid plans on for 30 days, with no payment.'
        : 'Demonstration mode is off. Paid plans are now requested from the team.');
}
redirect('../admin_plans.php#demo-mode');
