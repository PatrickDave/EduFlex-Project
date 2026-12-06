<?php
/**
 * EduFlex — Practice
 *
 * GENERATED FILE. Edit the template in build_pages.py, not this file.
 * Every page inside /app is gated: auth_require_login() sends anyone who is
 * not signed in back to the login screen before a single byte is output.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/attempts.php';
require_once __DIR__ . '/../includes/exams.php';
require_once __DIR__ . '/../includes/assessments.php';

/* The shell prints markup as soon as the body runs, so the attempt has to be
   resolved here, while a redirect is still possible. auth_require_login()
   below handles anyone who is not signed in. */
$runner = null;
if (auth_is_logged_in() && auth_user() !== null) {
    $runnerUser = auth_user();
    $runner = attempt_load((int) ($_GET['attempt'] ?? 0), (int) $runnerUser['user_id']);
    if (!$runner['ok']) {
        flash_set('error', (string) $runner['error']);
        redirect('practice.php');
    }
}
auth_require_login();

$user   = auth_user();
$active = 'practice';
$title  = 'Practice';

/* The project team's account has no learning of its own.
 *
 * eduflex54@gmail.com is a shared address, not a participant: it has uploaded
 * nothing, answered nothing and has no mastery to look at, so every learner
 * screen would show it an empty state that means nothing. Patrick asked on
 * 2 November 2026 that it stay out of the learner area entirely.
 *
 * There used to be an exception for Settings, because that was the only place
 * the team could change its own password. app/admin_settings.php does that now,
 * so the exception is gone and the separation is complete: no learner page at
 * all, not even one.
 *
 * This runs before any output, so redirect() can still fire. The reverse
 * direction, a learner reaching an admin page, is held by admin_require() in
 * the requires slot above. */
if ($user !== null
    && admin_is_admin($user)
    && !str_starts_with($active, 'admin')) {
    redirect('admin.php');
}

/* The "Login Successful" welcome, once, on the first page after signing in.
   includes/auth.php sets the marker in auth_complete_login(), which only a
   successful sign-in reaches. Read and cleared here so a refresh does not
   replay it. Learners and the team both see it (the team since 24 November
   2026, at Patrick's request), each with its own message: see
   partials/login_welcome.php. A learner who tries the admin door is signed
   out by admin_login.php, which destroys the session and the marker with it,
   so this never plays for a refused sign-in on either door. */
$loginWelcome = false;
$loginWelcomeTeam = false;
if (isset($_SESSION['_login_welcome'])) {
    unset($_SESSION['_login_welcome']);
    $loginWelcome = $user !== null;
    $loginWelcomeTeam = $loginWelcome && admin_is_admin($user);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — EduFlex</title>
<link href="../assets/vendor/bootstrap-5.3.3.min.css" rel="stylesheet">
<link href="<?= asset('../assets/css/eduflex.css') ?>" rel="stylesheet">
<?= favicon_links('../') ?>
</head>
<body<?= $loginWelcome ? ' class="ef-entering"' : '' ?>>

<?php if ($loginWelcome): include __DIR__ . '/../partials/login_welcome.php'; endif; ?>

<div class="ef-shell">

<?php include __DIR__ . '/../partials/sidebar.php'; ?>

    <div class="ef-main">

<?php include __DIR__ . '/../partials/topbar.php'; ?>

<?php
$uid       = (int) $user['user_id'];
$attempt   = $runner['attempt'];
$items     = $runner['items'];
$attemptId = (int) $attempt['attempt_id'];
$finished  = $attempt['completed_at'] !== null;
$total     = count($items);
$isExam    = exam_is_exam($attempt['activity_type'] ?? null);
/* An examination belongs to no single topic, so there is no topic name to show.
   It gets its per-topic breakdown on the result screen instead. */
$topicName = $attempt['topic_name'] !== null
    ? (string) $attempt['topic_name']
    : ($isExam ? 'Several topics' : 'Untitled topic');
/* Identification Practice and the Mock Examination are taken as a paper: every
   question on one page, one Submit. Practice sets keep the one-at-a-time
   runner below. includes/assessments.php. */
$isPaper   = assess_is_paper($attempt['activity_type'] ?? null);
$isIdent   = ($attempt['activity_type'] ?? '') === ASSESS_TYPE_IDENTIFICATION;
$runError  = flash_get('error');
$runOk     = flash_get('practice_ok');
?>
      <div class="ef-content">

<?php if ($isPaper && $finished): ?>
<?php
  $review   = assess_review($attemptId, $uid);
  $summary  = assess_summary($review);
  $score    = (float) $attempt['score'];
  $correct  = count(array_filter($review, static fn(array $r): bool => $r['is_correct']));
  $wrong    = count($review) - $correct;
  $aiJudged = count(array_filter($review, static fn(array $r): bool => $r['method'] === 'ai'));
  $tone     = $score >= MASTERY_MASTERED_AT ? 'mastered'
            : ($score >= MASTERY_DEVELOPING_AT ? 'developing' : 'weak');
  $letters  = ['A', 'B', 'C', 'D', 'E', 'F'];
  $pct      = static fn(int $c, int $t): int => $t > 0 ? (int) round($c / $t * 100) : 0;
?>
        <div class="ef-page-head">
          <div>
            <h2><?= $isIdent ? 'Identification result' : 'Examination result' ?></h2>
            <p><?= e((string) $attempt['title']) ?></p>
          </div>
          <a class="ef-btn ef-btn-ghost" href="practice.php">Back to practice</a>
        </div>

        <?php if ($runError): ?><div class="ef-alert ef-alert-error"><?= e((string) $runError) ?></div><?php endif; ?>

        <div class="ef-runner ef-runner-wide">
          <section class="ef-card ef-card-lg ef-paper-score">
            <div class="ef-score-ring ef-ring-<?= e($tone) ?>">
              <div class="ef-score-value"><?= round($score) ?>%</div>
              <div class="ef-score-label">Score</div>
            </div>
            <div class="ef-paper-score-main">
              <p class="ef-paper-score-line"><?= $correct ?> of <?= count($review) ?> correct</p>
              <div class="ef-stats ef-paper-stats">
                <?php foreach ([ITEM_MC => 'Multiple choice', ITEM_ID => 'Identification'] as $type => $label): ?>
                  <?php $t = $summary['by_type'][$type]; if ($t['total'] === 0) { continue; } ?>
                  <div class="ef-stat">
                    <div class="ef-stat-label"><?= e($label) ?></div>
                    <div class="ef-stat-value"><?= $t['correct'] ?>/<?= $t['total'] ?></div>
                    <div class="ef-list-meta"><?= $pct($t['correct'], $t['total']) ?>%</div>
                  </div>
                <?php endforeach; ?>
                <div class="ef-stat">
                  <div class="ef-stat-label">To review</div>
                  <div class="ef-stat-value"><?= $wrong ?></div>
                  <div class="ef-list-meta">wrong or blank</div>
                </div>
              </div>
            </div>
          </section>

          <section class="ef-card ef-card-lg" style="margin-top:20px;">
            <div class="ef-card-title" style="margin-bottom:6px;">Your performance</div>
            <div class="ef-card-sub" style="margin-bottom:14px;">
              By topic, weakest first. Every answer here has already counted toward that
              topic's mastery, at the same weighting a practice answer carries.
            </div>
            <?php if ($summary['improve']): ?>
              <div class="ef-paper-improve">
                <strong>Needs improvement:</strong>
                <?= e(implode(', ', $summary['improve'])) ?>.
                Practise these next; the Practice screen recommends the weakest one first.
              </div>
            <?php else: ?>
              <div class="ef-paper-improve ef-paper-improve-ok">
                <strong>No topic fell below <?= (int) MASTERY_DEVELOPING_AT ?>%.</strong>
                Keep going, or take a fresh paper to confirm it.
              </div>
            <?php endif; ?>
            <div style="overflow-x:auto;">
              <table class="ef-table">
                <thead><tr><th>Topic</th><th>Correct</th><th>Score</th></tr></thead>
                <tbody>
                <?php foreach ($summary['by_topic'] as $row): ?>
                  <?php $band = mastery_band((float) $row['pct'], MASTERY_MIN_ITEMS); ?>
                  <tr>
                    <td><?= e($row['topic']) ?></td>
                    <td><?= (int) $row['correct'] ?> of <?= (int) $row['total'] ?></td>
                    <td><span class="ef-band ef-band-<?= e($band) ?>"><?= round((float) $row['pct']) ?>%</span></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </section>

          <section class="ef-card ef-card-lg" style="margin-top:20px;">
            <div class="ef-card-head">
              <div class="ef-card-title">Answers and explanations</div>
              <?php if ($wrong > 0): ?>
                <button class="ef-btn ef-btn-ghost ef-btn-sm" type="button" data-only-wrong
                        aria-pressed="false">Show only the <?= $wrong ?> to review</button>
              <?php endif; ?>
            </div>

            <?php foreach ($review as $i => $r): ?>
              <div class="ef-review-item ef-paper-review<?= $r['is_correct'] ? ' is-right' : ' is-wrong' ?>">
                <div class="ef-paper-q-meta">
                  <span class="ef-paper-num"><?= $i + 1 ?></span>
                  <span class="ef-paper-type"><?= $r['item_type'] === ITEM_ID ? 'Identification' : 'Multiple choice' ?></span>
                  <?php if ($r['topic'] !== ''): ?><span class="ef-list-meta" style="margin:0;"><?= e($r['topic']) ?></span><?php endif; ?>
                  <span class="<?= $r['is_correct'] ? 'ef-review-right' : 'ef-review-wrong' ?>" style="margin-left:auto;">
                    <?= $r['is_correct'] ? 'Correct' : ($r['answered'] ? 'Incorrect' : 'Not answered') ?>
                  </span>
                </div>
                <div class="ef-review-q"><?= e($r['question_text']) ?></div>

                <?php if ($r['item_type'] === ITEM_MC): ?>
                  <ul class="ef-paper-opts">
                    <?php foreach ($r['options'] as $n => $opt): ?>
                      <?php
                        $isKey    = mb_strtolower(trim($opt)) === mb_strtolower(trim($r['correct_answer']));
                        $isChosen = $r['user_answer'] !== null
                                    && mb_strtolower(trim($opt)) === mb_strtolower(trim((string) $r['user_answer']));
                      ?>
                      <li class="<?= $isKey ? 'is-key' : '' ?><?= $isChosen && !$isKey ? ' is-chosen-wrong' : '' ?>">
                        <span class="ef-option-key"><?= e($letters[$n] ?? (string) ($n + 1)) ?></span>
                        <span><?= e($opt) ?></span>
                        <?php if ($isKey): ?><span class="ef-paper-tag">Correct answer</span><?php endif; ?>
                        <?php if ($isChosen): ?><span class="ef-paper-tag ef-paper-tag-you">Your answer</span><?php endif; ?>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php else: ?>
                  <div class="ef-review-line">
                    Your answer:
                    <strong><?= $r['answered'] ? e((string) $r['user_answer']) : '<em>left blank</em>' ?></strong>
                    <br>
                    Correct answer: <strong><?= e($r['correct_answer']) ?></strong>
                    <?php if ($r['accepted']): ?>
                      <span class="ef-list-meta">(also accepted: <?= e(implode(', ', $r['accepted'])) ?>)</span>
                    <?php endif; ?>
                    <?php if ($r['method'] === 'accepted'): ?>
                      <br><span class="ef-paper-how">Accepted: matches an alternative way of writing the answer.</span>
                    <?php elseif ($r['method'] === 'ai'): ?>
                      <br><span class="ef-paper-how">
                        <?= $r['is_correct'] ? 'Accepted by the AI checker as the same answer' : 'Checked by the AI checker and not accepted' ?><?= $r['detail'] !== null && $r['detail'] !== '' ? ': ' . e((string) $r['detail']) : '.' ?>
                      </span>
                    <?php elseif ($r['method'] === 'none' && $r['detail']): ?>
                      <br><span class="ef-paper-how"><?= e((string) $r['detail']) ?></span>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>

                <?php if ($r['explanation'] !== null && $r['explanation'] !== ''): ?>
                  <div class="ef-paper-explain<?= $r['is_correct'] ? '' : ' is-emphasis' ?>">
                    <strong><?= $r['is_correct'] ? 'Why:' : 'Explanation:' ?></strong>
                    <?= e((string) $r['explanation']) ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </section>

          <section class="ef-card ef-card-sky" style="margin-top:20px;">
            <span class="ef-eyebrow">Responsible AI</span>
            <p class="ef-second" style="font-size:12.5px;margin-top:8px;line-height:1.6;">
              These questions were written by a language model from your own material and
              checked automatically before being stored. Typed answers were marked against the
              answer key first; <?= $aiJudged === 0 ? 'none needed' : $aiJudged . ' needed' ?>
              the AI checker, and each of those says so above. If a mark looks wrong, trust
              your material over EduFlex and report it from the Support page.
            </p>
          </section>

          <div class="ef-runner-foot">
            <form method="post" action="actions/attempt_start.php" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="activity_id" value="<?= (int) $attempt['activity_id'] ?>">
              <button class="ef-btn ef-btn-ghost" type="submit">Retake in a new order</button>
            </form>
            <a class="ef-btn ef-btn-primary" href="practice.php">Back to practice</a>
          </div>
        </div>

      <script>
      document.addEventListener('DOMContentLoaded', function () {
        // The paper is marked, so the answers kept in this browser can go.
        try { window.localStorage.removeItem('eduflex-paper-' + <?= $attemptId ?>); } catch (err) {}

        $('[data-only-wrong]').on('click', function () {
          var on = $(this).attr('aria-pressed') !== 'true';
          $(this).attr('aria-pressed', on ? 'true' : 'false')
                 .text(on ? 'Show every question' : $(this).data('label-off') || 'Show only the ones to review');
          $('.ef-paper-review.is-right').prop('hidden', on);
        }).each(function () { $(this).data('label-off', $(this).text()); });
      });
      </script>

<?php elseif ($isPaper): ?>
<?php
  $paper     = assess_paper_items($attemptId, (int) $attempt['activity_id']);
  $mcCount   = count(array_filter($paper, static fn(array $q): bool => $q['item_type'] === ITEM_MC));
  $idCount   = count($paper) - $mcCount;
  $letters   = ['A', 'B', 'C', 'D', 'E', 'F'];
  $submitLbl = $isIdent ? 'Submit answers' : 'Submit Examination';
?>
        <div class="ef-page-head">
          <div>
            <h2><?= $isIdent ? 'Identification Practice' : 'Mock Examination' ?></h2>
            <p>
              <?= count($paper) ?> questions
              <?php if ($mcCount > 0): ?>&middot; <?= $mcCount ?> multiple choice<?php endif; ?>
              <?php if ($idCount > 0): ?>&middot; <?= $idCount ?> identification<?php endif; ?>
            </p>
          </div>
          <a class="ef-btn ef-btn-ghost" href="practice.php">Leave</a>
        </div>

        <?php if ($runOk): ?><div class="ef-alert ef-alert-ok"><?= e((string) $runOk) ?></div><?php endif; ?>
        <?php if ($runError): ?><div class="ef-alert ef-alert-error"><?= e((string) $runError) ?></div><?php endif; ?>

        <div class="ef-runner ef-runner-wide" data-paper="<?= $attemptId ?>" data-total="<?= count($paper) ?>">

          <div class="ef-paper-bar">
            <div class="ef-paper-bar-text">
              <strong data-answered>0</strong> of <?= count($paper) ?> answered
            </div>
            <div class="ef-runner-bar" style="flex:1;margin:0;"><div class="ef-runner-fill"></div></div>
            <button class="ef-btn ef-btn-primary ef-btn-sm" type="submit" form="ef-paper-form"
                    data-loading-text="Marking...">
              <?= e($submitLbl) ?>
            </button>
          </div>

          <p class="ef-note" style="margin:0 0 14px;">
            Answer in any order; nothing is marked until you submit. Multiple choice: pick one
            of A to D. Identification: type the term, name or number. Capitals, spacing and
            punctuation do not matter. Your answers are kept in this browser if you leave and
            come back.
          </p>

          <form id="ef-paper-form" method="post" action="actions/assessment_submit.php" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="attempt_id" value="<?= $attemptId ?>">

            <?php foreach ($paper as $i => $q): ?>
              <fieldset class="ef-card ef-paper-q" data-q="<?= (int) $q['item_id'] ?>"
                        <?= $q['answered'] ? 'disabled' : '' ?>>
                <legend class="ef-paper-q-meta">
                  <span class="ef-paper-num"><?= $i + 1 ?></span>
                  <span class="ef-paper-type"><?= $q['item_type'] === ITEM_ID ? 'Identification' : 'Multiple choice' ?></span>
                </legend>
                <div class="ef-q-text"><?= e($q['question_text']) ?></div>

                <?php if ($q['answered']): ?>
                  <p class="ef-note">Already answered earlier: <?= e((string) ($q['user_answer'] ?? 'skipped')) ?></p>
                <?php elseif ($q['item_type'] === ITEM_MC): ?>
                  <div class="ef-paper-options">
                    <?php foreach ($q['options'] as $n => $opt): ?>
                      <label class="ef-paper-opt">
                        <input type="radio" name="answer[<?= (int) $q['item_id'] ?>]" value="<?= e($opt) ?>">
                        <span class="ef-option-key"><?= e($letters[$n] ?? (string) ($n + 1)) ?></span>
                        <span><?= e($opt) ?></span>
                      </label>
                    <?php endforeach; ?>
                  </div>
                <?php else: ?>
                  <label class="ef-label" for="ans-<?= (int) $q['item_id'] ?>" style="margin-top:10px;">Your answer</label>
                  <input class="ef-input ef-paper-text" type="text" id="ans-<?= (int) $q['item_id'] ?>"
                         name="answer[<?= (int) $q['item_id'] ?>]" maxlength="<?= (int) IDENT_ANSWER_MAX ?>"
                         autocomplete="off" spellcheck="false" placeholder="Type the answer">
                <?php endif; ?>
              </fieldset>
            <?php endforeach; ?>

            <div class="ef-runner-foot">
              <span class="ef-note" data-left></span>
              <button class="ef-btn ef-btn-primary" type="submit" data-loading-text="Marking your answers...">
                <?= e($submitLbl) ?>
              </button>
            </div>
          </form>
        </div>

      <script>
      document.addEventListener('DOMContentLoaded', function () {
        var $runner = $('[data-paper]');
        var total   = parseInt($runner.data('total'), 10) || 0;
        var store   = 'eduflex-paper-' + $runner.data('paper');
        var $form   = $('#ef-paper-form');

        function answers() {
          var out = {};
          $form.find('input[type="radio"]:checked, input.ef-paper-text').each(function () {
            if (this.value !== '') { out[this.name] = this.value; }
          });
          return out;
        }
        function count() {
          var n = 0;
          $form.find('fieldset[data-q]').each(function () {
            var $q = $(this);
            if ($q.prop('disabled') || $q.find('input[type="radio"]:checked').length
                || $.trim($q.find('input.ef-paper-text').val() || '') !== '') { n++; }
          });
          $('[data-answered]').text(n);
          $runner.find('.ef-runner-fill').css('width', (total ? n / total * 100 : 0) + '%');
          var left = total - n;
          $('[data-left]').text(left > 0 ? left + ' still unanswered' : 'Every question answered');
          return n;
        }

        /* Restore what was typed before, so a closed tab or a dropped
           connection does not cost the learner a long paper. Kept in this
           browser only; nothing is sent until Submit. */
        try {
          var saved = JSON.parse(window.localStorage.getItem(store) || '{}');
          $.each(saved, function (name, value) {
            var $f = $form.find('[name="' + name.replace(/"/g, '') + '"]');
            if ($f.is(':radio')) {
              $f.filter(function () { return this.value === value; }).prop('checked', true);
            } else {
              $f.val(value);
            }
          });
        } catch (err) {}

        $form.on('input change', 'input', function () {
          try { window.localStorage.setItem(store, JSON.stringify(answers())); } catch (err) {}
          count();
        });

        // Enter in a typed answer moves on rather than submitting the paper.
        $form.on('keydown', 'input.ef-paper-text', function (e) {
          if (e.key === 'Enter') {
            e.preventDefault();
            var $all = $form.find('input.ef-paper-text:enabled');
            var $next = $all.eq($all.index(this) + 1);
            if ($next.length) { $next.focus(); }
          }
        });

        $form.on('submit', function (e) {
          var left = total - count();
          if (left > 0 && !window.confirm(left + (left === 1 ? ' question is' : ' questions are')
              + ' unanswered and will be marked wrong. Submit anyway?')) {
            e.preventDefault();
          }
          /* The saved answers are NOT cleared here. If the submit fails (an
             expired session, a dropped connection) they are still needed. The
             result page clears them once the paper is really marked. */
        });

        count();
      });
      </script>

<?php elseif ($finished): ?>
<?php
  $review  = attempt_review($attemptId, $uid);
  $score   = (float) $attempt['score'];
  $correct = 0;
  foreach ($review as $r) { if ($r['is_correct'] === true) { $correct++; } }

  // The ring uses the same colour language as the mastery bands, so a score
  // reads the same way wherever it appears. It is the attempt score, not the
  // topic's mastery, so it carries no band label.
  $scoreTone = $score >= MASTERY_MASTERED_AT ? 'mastered'
             : ($score >= MASTERY_DEVELOPING_AT ? 'developing' : 'weak');

  $topicId = $attempt['topic_progress_id'] !== null
      ? (int) $attempt['topic_progress_id'] : 0;
  $mastery = null;
  if ($topicId > 0) {
      $stmt = db()->prepare(
          'SELECT topic_name, mastery_score, scored_items, weakness_priority
             FROM topic_progress WHERE topic_progress_id = ? AND user_id = ?'
      );
      $stmt->execute([$topicId, $uid]);
      $mastery = $stmt->fetch() ?: null;
  }
?>
        <div class="ef-page-head">
          <div>
            <h2>Result</h2>
            <p><?= e((string) $attempt['title']) ?></p>
          </div>
          <a class="ef-btn ef-btn-ghost" href="practice.php">Back to practice</a>
        </div>

        <div class="ef-runner">

          <section class="ef-card ef-card-lg" style="text-align:center;">
            <div class="ef-score-ring ef-ring-<?= e($scoreTone) ?>">
              <div class="ef-score-value"><?= round($score) ?>%</div>
              <div class="ef-score-label">Score</div>
            </div>
            <p style="font-size:14px;font-weight:600;margin-bottom:4px;">
              <?= $correct ?> of <?= $total ?> correct
            </p>
            <p class="ef-second" style="font-size:12.5px;">
              <?= e($topicName) ?>
              <?php if (!$isExam): ?>
                &middot; <?= e((string) $attempt['bloom_level']) ?> level
              <?php endif; ?>
            </p>
            <?php
            /* Compared with the attempt before this one on the same set
               (3 December 2026). Read from the attempt rows, all kept. */
            $runHist = attempt_history((int) $attempt['activity_id'], $uid);
            $thisRow = null;
            $before  = null;
            foreach ($runHist['completed'] ?? [] as $hRow) {
                if ((int) $hRow['attempt_id'] === $attemptId) { $thisRow = $hRow; break; }
                $before = $hRow;
            }
            ?>
            <?php if ($thisRow !== null): ?>
              <div class="ef-set-result-compare">
                <?php /* One span per idea: the container is a flex row, and loose
                         text beside <strong> would become separate flex items. */ ?>
                <?php if ($before === null): ?>
                  <span>First attempt on this set.</span>
                <?php else: ?>
                  <span>Previous attempt: <strong><?= round((float) $before['score']) ?>%</strong>
                    (<?= (int) $before['correct'] ?> of <?= (int) $before['total_items'] ?>)
                    &rarr; now <strong><?= round((float) $thisRow['score']) ?>%</strong></span>
                  <span class="ef-trend ef-trend-<?= e((string) $thisRow['trend']) ?>"><?= e(attempt_trend_label($thisRow['delta'])) ?></span>
                <?php endif; ?>
                <a class="ef-assess-link" href="practice_set.php?activity=<?= (int) $attempt['activity_id'] ?>">Score history</a>
              </div>
            <?php endif; ?>
          </section>

          <?php
          /* An examination covers several topics, so one number hides the thing
             the learner most needs: which topic let them down. Every answer has
             already gone into that topic's mastery; this is the same evidence
             shown per topic while it is still in front of them. */
          ?>
          <?php if ($isExam): ?>
            <?php $breakdown = exam_topic_breakdown($attemptId, $uid); ?>
            <?php if ($breakdown): ?>
              <section class="ef-card ef-card-lg" style="margin-top:20px;">
                <div class="ef-card-title" style="margin-bottom:6px;">By topic</div>
                <div class="ef-card-sub" style="margin-bottom:16px;">
                  Where the marks went, and where to practise next
                </div>
                <div style="overflow-x:auto;">
                  <table class="ef-table">
                    <thead><tr><th>Topic</th><th>Correct</th><th>Share</th></tr></thead>
                    <tbody>
                    <?php foreach ($breakdown as $row): ?>
                      <?php
                        $pct  = $row['answered'] > 0
                              ? ($row['correct'] / $row['answered']) * 100 : 0.0;
                        $band = mastery_band($pct, MASTERY_MIN_ITEMS);
                      ?>
                      <tr>
                        <td><?= e($row['topic']) ?></td>
                        <td><?= (int) $row['correct'] ?> of <?= (int) $row['answered'] ?></td>
                        <td>
                          <span class="ef-band ef-band-<?= e($band) ?>"><?= round($pct) ?>%</span>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <p class="ef-legal-note" style="font-size:12px;margin-top:14px;">
                  Every answer above counted toward that topic's mastery, at the same
                  weighting a practice answer carries.
                </p>
              </section>
            <?php endif; ?>
          <?php endif; ?>

          <?php if ($mastery !== null): ?>
            <?php
              $mScore = (float) $mastery['mastery_score'];
              $mItems = (int) $mastery['scored_items'];
              $mBand  = mastery_band($mScore, $mItems);
            ?>
            <section class="ef-card ef-card-lg" style="margin-top:20px;">
              <div class="ef-card-head">
                <div>
                  <div class="ef-card-title">Mastery of <?= e($topicName) ?></div>
                  <div class="ef-card-sub">
                    Recalculated from all <?= $mItems ?> answer<?= $mItems === 1 ? '' : 's' ?>
                    you have given on this topic
                  </div>
                </div>
                <span class="ef-band ef-band-<?= e($mBand) ?>">
                  <?= e(mastery_band_label($mBand)) ?>
                </span>
              </div>
              <?php if ($mItems < MASTERY_MIN_ITEMS): ?>
                <p class="ef-note">
                  EduFlex needs <?= MASTERY_MIN_ITEMS ?> scored answers on a topic before
                  it reports a mastery value. You have <?= $mItems ?>. Answer
                  <?= MASTERY_MIN_ITEMS - $mItems ?> more and this becomes a number.
                </p>
              <?php else: ?>
                <div class="ef-track" style="margin-bottom:8px;">
                  <span class="ef-fill-<?= e($mBand) ?>"
                        style="width:<?= round($mScore) ?>%;"></span>
                </div>
                <p class="ef-note">
                  <?= round($mScore) ?>%. Recent answers and harder Bloom levels
                  count for more, so this is not the average of your scores.
                </p>
              <?php endif; ?>
            </section>
          <?php endif; ?>

          <section class="ef-card ef-card-lg" style="margin-top:20px;">
            <div class="ef-card-head">
              <div class="ef-card-title">Every question</div>
            </div>

            <?php
              // The stored answer may already end in punctuation. Adding a full
              // stop unconditionally produced "assumed.." on screen.
              $stop = static fn(string $t): string =>
                  preg_match('/[.!?]$/', rtrim($t)) ? rtrim($t) : rtrim($t) . '.';
            ?>
            <?php foreach ($review as $i => $r): ?>
              <div class="ef-review-item">
                <div class="ef-review-q">
                  <?= $i + 1 ?>. <?= e((string) $r['question_text']) ?>
                </div>
                <div class="ef-review-line">
                  <?php if (!$r['answered']): ?>
                    <span class="ef-review-wrong">Skipped.</span>
                  <?php elseif ($r['is_correct']): ?>
                    <span class="ef-review-right">Correct.</span>
                    You answered <?= e($stop((string) $r['user_answer'])) ?>
                  <?php else: ?>
                    <span class="ef-review-wrong">Incorrect.</span>
                    You answered <?= e($stop((string) $r['user_answer'])) ?>
                  <?php endif; ?>
                  <br>
                  The answer is <strong><?= e(rtrim((string) $r['correct_answer'], '.')) ?></strong>.
                  <?php if ($r['explanation'] !== null): ?>
                    <br><?= e((string) $r['explanation']) ?>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </section>

          <section class="ef-card ef-card-sky" style="margin-top:20px;">
            <span class="ef-eyebrow">Responsible AI</span>
            <p class="ef-second" style="font-size:12.5px;margin-top:8px;line-height:1.6;">
              These questions were written by a language model from your own material
              and checked automatically before being stored. They can still be wrong.
              If an answer marked correct looks incorrect to you, trust your material
              over EduFlex and report it.
            </p>
          </section>

          <div class="ef-runner-foot">
            <a class="ef-btn ef-btn-ghost" href="dashboard.php">See your dashboard</a>
            <a class="ef-btn ef-btn-ghost" href="practice_set.php?activity=<?= (int) $attempt['activity_id'] ?>">Score history and retake</a>
            <a class="ef-btn ef-btn-primary" href="practice.php">Practise again</a>
          </div>
        </div>

<?php else: ?>
<?php
  $answeredCount = (int) $runner['answered'];
  $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
?>
        <div class="ef-page-head">
          <div>
            <h2><?= e((string) $attempt['title']) ?></h2>
            <p><?= e($topicName) ?> &middot; <?= e((string) $attempt['bloom_level']) ?> level</p>
          </div>
          <a class="ef-btn ef-btn-ghost" href="practice.php">Leave</a>
        </div>

        <div class="ef-runner"
             data-attempt="<?= $attemptId ?>"
             data-total="<?= $total ?>"
             data-answered="<?= $answeredCount ?>">

          <div class="ef-runner-bar"><div class="ef-runner-fill"></div></div>

          <section class="ef-card ef-card-lg">

            <?php foreach ($items as $i => $item): ?>
              <div class="ef-q" data-item="<?= (int) $item['item_id'] ?>"
                   data-index="<?= $i ?>"
                   data-done="<?= $item['answered'] ? '1' : '0' ?>" hidden>

                <div class="ef-q-count">Question <?= $i + 1 ?> of <?= $total ?></div>
                <div class="ef-q-text"><?= e((string) $item['question_text']) ?></div>

                <div class="ef-options">
                  <?php foreach ($item['options'] as $n => $opt): ?>
                    <button class="ef-option" type="button"
                            data-value="<?= e((string) $opt) ?>">
                      <span class="ef-option-key"><?= e($letters[$n] ?? (string) ($n + 1)) ?></span>
                      <span><?= e((string) $opt) ?></span>
                    </button>
                  <?php endforeach; ?>
                </div>

                <div class="ef-feedback" hidden>
                  <div class="ef-feedback-title"></div>
                  <p></p>
                </div>

                <div class="ef-runner-foot">
                  <span class="ef-note" data-hint>
                    Choose an answer. You cannot change it once it is recorded.
                  </span>
                  <span style="display:flex;gap:10px;">
                    <button class="ef-btn ef-btn-ghost ef-btn-sm" type="button" data-skip>
                      Skip
                    </button>
                    <button class="ef-btn ef-btn-primary ef-btn-sm" type="button" data-next hidden>
                      Next
                    </button>
                  </span>
                </div>
              </div>
            <?php endforeach; ?>

          </section>

          <p class="ef-note" style="text-align:center;margin-top:16px;">
            Your answers are saved as you go. If you close this tab, reopening the
            set returns you to the question you stopped at.
          </p>
        </div>

      <script>
      document.addEventListener('DOMContentLoaded', function () {
        var CSRF    = <?= json_encode(csrf_token()) ?>;
        var $runner = $('.ef-runner');
        var attempt = $runner.data('attempt');
        var total   = parseInt($runner.data('total'), 10);
        var $qs     = $runner.find('.ef-q');

        function progress() {
          var done = $qs.filter('[data-done="1"]').length;
          $runner.find('.ef-runner-fill').css('width', (done / total * 100) + '%');
          return done;
        }

        /* Show the first question that has not been answered. A resumed
           attempt therefore reopens where the learner stopped. */
        function showNext() {
          var $pending = $qs.filter('[data-done="0"]').first();
          if (!$pending.length) { finish(); return; }
          $qs.attr('hidden', true);
          $pending.removeAttr('hidden');
        }

        function finish() {
          $runner.find('.ef-card-lg').html(
            '<p class="ef-note" style="text-align:center;padding:24px 0;">' +
            'Scoring your attempt and updating your mastery...</p>'
          );
          $.post('actions/attempt_finish.php', { attempt_id: attempt, _csrf: CSRF })
            .done(function (res) {
              if (res && res.ok) {
                window.location.href = 'practice_run.php?attempt=' + attempt;
              } else {
                $runner.find('.ef-card-lg').html(
                  '<p class="ef-note" style="text-align:center;padding:24px 0;"></p>'
                ).find('p').text((res && res.error) || 'The attempt could not be scored.');
              }
            })
            .fail(function () {
              $runner.find('.ef-card-lg').html(
                '<p class="ef-note" style="text-align:center;padding:24px 0;">' +
                'Could not reach the server. Your answers are saved; reload to finish.</p>'
              );
            });
        }

        function send($q, value, $chosen) {
          var itemId = $q.data('item');
          $q.find('.ef-option, [data-skip]').prop('disabled', true);
          if ($chosen) { $chosen.addClass('ef-option-selected'); }

          $.post('actions/attempt_answer.php', {
            attempt_id: attempt, item_id: itemId, answer: value === null ? '' : value,
            _csrf: CSRF
          })
            .done(function (res) {
              if (!res || !res.ok) {
                $q.find('.ef-option, [data-skip]').prop('disabled', false);
                $q.find('[data-hint]').text((res && res.error) || 'That answer could not be recorded.');
                return;
              }

              $q.attr('data-done', '1');

              /* Colour the options only now: this is the first moment the page
                 has been told what the right answer was. */
              $q.find('.ef-option').each(function () {
                var $o = $(this);
                if ($o.data('value') === res.answer) {
                  $o.removeClass('ef-option-selected').addClass('ef-option-right');
                } else if ($chosen && $o.is($chosen)) {
                  $o.removeClass('ef-option-selected').addClass('ef-option-wrong');
                }
              });

              var $fb = $q.find('.ef-feedback');
              $fb.removeClass('ef-feedback-right ef-feedback-wrong')
                 .addClass(res.correct ? 'ef-feedback-right' : 'ef-feedback-wrong')
                 .removeAttr('hidden');
              $fb.find('.ef-feedback-title').text(
                res.correct ? 'Correct' : (value === null ? 'Skipped' : 'Not quite')
              );
              $fb.find('p').text(res.explanation || ('The answer is ' + res.answer + '.'));

              var done = progress();
              $q.find('[data-hint]').text(done + ' of ' + total + ' answered');
              $q.find('[data-next]')
                .text(done >= total ? 'See your result' : 'Next question')
                .removeAttr('hidden');
            })
            .fail(function () {
              $q.find('.ef-option, [data-skip]').prop('disabled', false);
              $q.find('[data-hint]').text('Could not reach the server. Try that answer again.');
            });
        }

        $runner.on('click', '.ef-option', function () {
          var $o = $(this);
          send($o.closest('.ef-q'), String($o.data('value')), $o);
        });

        $runner.on('click', '[data-skip]', function () {
          send($(this).closest('.ef-q'), null, null);
        });

        $runner.on('click', '[data-next]', function () {
          showNext();
          window.scrollTo({ top: 0, behavior: 'smooth' });
        });

        progress();
        showNext();
      });
      </script>
<?php endif; ?>
      </div>

    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
