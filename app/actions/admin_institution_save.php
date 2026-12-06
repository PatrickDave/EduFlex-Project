<?php
/**
 * The EduFlex team adds a partner institution, or edits or deactivates one.
 *
 * Deactivating keeps the institution and its members' history; it only stops
 * new learners being added. Nothing here deletes a learner or their work.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/admin.php';
require_once __DIR__ . '/../../includes/subscription.php';

admin_require();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_POST['_csrf'] ?? null)) {
    flash_set('plans_error', 'Your session expired. Please try again.');
    redirect('../admin_plans.php');
}

$id     = (int) ($_POST['institution_id'] ?? 0);
$result = institution_save(
    $id > 0 ? $id : null,
    (string) ($_POST['name'] ?? ''),
    (string) ($_POST['contact_name'] ?? ''),
    (string) ($_POST['contact_email'] ?? ''),
    // A new institution starts active; an edit says what it wants.
    $id > 0 ? !empty($_POST['is_active']) : true
);

if (!$result['ok']) {
    flash_set('plans_error', (string) $result['error']);
    redirect('../admin_plans.php' . ($id > 0 ? '?institution=' . $id : '') . '#institutions');
}

flash_set('plans_ok', $id > 0 ? 'Institution saved.' : 'Institution added. Put learners in it from their account page.');
redirect('../admin_plans.php?institution=' . (int) $result['institution_id'] . '#institutions');
