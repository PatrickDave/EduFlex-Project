<?php
/**
 * Start a Mock Examination.
 *
 * Learning Activity and Assessment, sub-module 2: Generate Mock Examinations.
 *
 * Since 3 December 2026 the examination is the full 50-100 question paper,
 * multiple choice and identification together, built by
 * includes/assessments.php. The Practice screen normally prepares it step by
 * step through actions/assessment_prepare.php; this is the no-JavaScript path,
 * kept at this URL so the form and every link to it keep working.
 *
 * POST with a CSRF token, like every other request that can spend quota.
 */

declare(strict_types=1);

$assessKind = 'exam';
require __DIR__ . '/assessment_start.php';
