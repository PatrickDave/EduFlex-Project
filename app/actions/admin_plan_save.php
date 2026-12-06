<?php
/**
 * The EduFlex team edits one plan's settings: name, description, price note,
 * the two allowances, the three extras, and whether it is offered.
 *
 * admin_require() here as well as on the page: a gate on the screen is not a
 * gate on the system. plan_save_settings() validates everything and refuses
 * to withdraw the Free plan.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/admin.php';
require_once __DIR__ . '/../../includes/subscription.php';

admin_require();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('plans_error', 'Your session expired. Please try again.');
    redirect('../admin_plans.php');
}

$key    = (string) ($_POST['plan_key'] ?? '');
$result = plan_save_settings($key, $_POST);

if (!$result['ok']) {
    flash_set('plans_error', implode(' ', $result['errors']));
    redirect('../admin_plans.php#plan-' . rawurlencode($key));
}

flash_set('plans_ok', 'Saved the ' . plan_definition($key)['label']
    . ' plan. It applies to every learner on it from their next click.');
redirect('../admin_plans.php#plan-' . rawurlencode($key));
