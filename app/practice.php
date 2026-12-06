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
require_once __DIR__ . '/../includes/stats.php';
require_once __DIR__ . '/../includes/questions.php';
require_once __DIR__ . '/../includes/exams.php';
require_once __DIR__ . '/../includes/assessments.php';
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
$uid        = (int) $user['user_id'];
$stage      = stats_stage($uid);
$activities = questions_activity_list($uid, 20);
$genTopics  = questions_generatable_topics($uid, 20);
$reco       = stats_recommendation($uid);
$flashError = flash_get('error');
$flashOk    = flash_get('practice_ok');
$examReady  = exam_is_available($uid);
/* The two paper assessments added 3 December 2026 (includes/assessments.php).
   Read here, on render, and only read: nothing on this page calls a provider
   until the learner presses Start. */
$assessMaterials = assess_materials($uid);
/* What is left of the plan's allowances (includes/subscription.php). Null
   lines are unlimited, or limits not in force, and are not shown. */
$allowance = plan_allowance_lines($uid);
$assessKinds = [
    ASSESS_KIND_IDENTIFICATION => [
        'title'  => 'Identification Practice',
        'size'   => IDENT_MIN . '&ndash;' . IDENT_MAX . ' questions',
        'blurb'  => 'Type each answer yourself, with no options to choose from. Capitals, spacing '
                  . 'and small wording differences are forgiven, and you see every answer with '
                  . 'its explanation when you submit.',
        'action' => 'actions/assessment_start.php',
        'button' => 'Start identification practice',
        'allow'  => $allowance['generations'],
        'ready'  => $assessMaterials !== [],
        'open'   => assess_open_attempt($uid, ASSESS_KIND_IDENTIFICATION),
        'past'   => assess_list($uid, ASSESS_KIND_IDENTIFICATION, 3),
    ],
    ASSESS_KIND_EXAM => [
        'title'  => 'Mock Examination',
        'size'   => EXAMX_MIN . '&ndash;' . EXAMX_MAX . ' questions',
        'blurb'  => 'A full paper across your topics: multiple choice (A to D) and identification '
                  . 'together, in a new order every attempt. Answer in any order, then press '
                  . 'Submit Examination for your score and a topic-by-topic summary.',
        'action' => 'actions/exam_start.php',
        'button' => 'Start mock examination',
        'allow'  => $allowance['mock_exams'],
        'ready'  => $examReady,
        'open'   => assess_open_attempt($uid, ASSESS_KIND_EXAM),
        'past'   => assess_list($uid, ASSESS_KIND_EXAM, 3),
    ],
];
?>
      <div class="ef-content">

        <div class="ef-page-head">
          <div>
            <h2>Practice</h2>
            <p>Question sets written from your own materials</p>
          </div>
        </div>

        <?php if ($flashError): ?>
          <div class="ef-alert ef-alert-error"><?= e((string) $flashError) ?></div>
        <?php endif; ?>
        <?php if ($flashOk): ?>
          <div class="ef-alert ef-alert-ok"><?= e((string) $flashOk) ?></div>
        <?php endif; ?>

        <?php
        /* The three assessment experiences, side by side. Multiple-choice
           practice is the existing one-at-a-time runner further down. The two
           paper assessments each prepare step by step through
           actions/assessment_prepare.php (one provider call per step, with
           progress shown), and fall back to a plain form POST with no script.
           A card is only offered when it would not refuse the learner. */
        ?>
        <?php if ($stage['processed'] > 0): ?>
          <div class="ef-assess-grid">
            <section class="ef-card ef-card-lg ef-assess-card">
              <span class="ef-eyebrow">Assessment 1</span>
              <div class="ef-card-title">Multiple-Choice Practice</div>
              <div class="ef-assess-size"><?= (int) QUESTIONS_PER_SET ?> questions per set</div>
              <p class="ef-second ef-assess-blurb">
                One topic at a time, four options, and feedback after every answer. The Bloom
                level rises as you improve. Choose a topic under <strong>Generate a set</strong>.
              </p>
              <?php if ($allowance['generations'] !== null): ?>
                <p class="ef-assess-allow"><?= e($allowance['generations']) ?></p>
              <?php endif; ?>
              <a class="ef-btn ef-btn-ghost ef-btn-block" href="#generate">Choose a topic</a>
            </section>

            <?php $n = 1; foreach ($assessKinds as $kind => $k): $n++; ?>
              <section class="ef-card ef-card-lg ef-assess-card" data-assess-card="<?= e($kind) ?>">
                <span class="ef-eyebrow">Assessment <?= $n ?></span>
                <div class="ef-card-title"><?= e($k['title']) ?></div>
                <div class="ef-assess-size"><?= $k['size'] ?></div>
                <p class="ef-second ef-assess-blurb"><?= e($k['blurb']) ?></p>
                <?php if ($k['allow'] !== null): ?>
                  <p class="ef-assess-allow"><?= e($k['allow']) ?></p>
                <?php endif; ?>

                <?php if (!$k['ready']): ?>
                  <p class="ef-note">
                    <?= $kind === ASSESS_KIND_EXAM
                        ? 'Needs at least two detected topics. Run Find topics on a material in the companion.'
                        : 'Needs detected topics. Run Find topics on a material in the companion.' ?>
                  </p>
                <?php else: ?>
                  <?php if ($k['open'] !== null): ?>
                    <a class="ef-btn ef-btn-primary ef-btn-block" style="margin-bottom:8px;"
                       href="practice_run.php?attempt=<?= (int) $k['open'] ?>">Continue where you left off</a>
                  <?php endif; ?>
                  <form method="post" action="<?= e($k['action']) ?>" class="ef-assess-form"
                        data-assess-form="<?= e($kind) ?>" data-no-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="kind" value="<?= e($kind) ?>">
                    <?php if ($k['open'] !== null): ?>
                      <input type="hidden" name="fresh" value="1">
                    <?php endif; ?>
                    <label class="ef-label" for="assess-material-<?= e($kind) ?>">Material</label>
                    <select class="ef-input" name="resource_id" id="assess-material-<?= e($kind) ?>">
                      <option value="0">All materials</option>
                      <?php foreach ($assessMaterials as $m): ?>
                        <option value="<?= (int) $m['resource_id'] ?>">
                          <?= e($m['title']) ?> (<?= (int) $m['topics'] ?> topic<?= $m['topics'] === 1 ? '' : 's' ?>)
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <button class="ef-btn <?= $k['open'] !== null ? 'ef-btn-ghost' : 'ef-btn-primary' ?> ef-btn-block"
                            type="submit" style="margin-top:10px;">
                      <?= $k['open'] !== null ? 'Start a new one' : e($k['button']) ?>
                    </button>
                    <div class="ef-assess-progress" role="status" aria-live="polite" hidden></div>
                  </form>
                <?php endif; ?>

                <?php if ($k['past']): ?>
                  <div class="ef-assess-past">
                    <?php foreach ($k['past'] as $p): ?>
                      <div class="ef-assess-past-row">
                        <span class="ef-assess-past-main">
                          <?= (int) $p['items'] ?> questions
                          &middot; <?= e(date('j M', strtotime((string) $p['generated_at']) ?: time())) ?>
                        </span>
                        <?php if ($p['last_score'] !== null): ?>
                          <?php $tone = (float) $p['last_score'] >= MASTERY_MASTERED_AT ? 'mastered'
                                      : ((float) $p['last_score'] >= MASTERY_DEVELOPING_AT ? 'developing' : 'weak'); ?>
                          <span class="ef-band ef-band-<?= $tone ?>"><?= round((float) $p['last_score']) ?>%</span>
                        <?php elseif ((int) $p['in_progress'] > 0): ?>
                          <span class="ef-band ef-band-none">In progress</span>
                        <?php endif; ?>
                        <?php if ($p['last_attempt'] !== null): ?>
                          <a class="ef-assess-link" href="practice_run.php?attempt=<?= (int) $p['last_attempt'] ?>">
                            <?= (int) $p['in_progress'] > 0 ? 'Open' : 'Review' ?>
                          </a>
                        <?php endif; ?>
                        <?php if ($p['last_score'] !== null && (int) $p['in_progress'] === 0): ?>
                          <form method="post" action="actions/attempt_start.php" style="margin:0;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="activity_id" value="<?= (int) $p['activity_id'] ?>">
                            <button class="ef-assess-link" type="submit"
                                    title="Same questions, new order">Retake</button>
                          </form>
                        <?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </section>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($stage['processed'] === 0): ?>
          <div class="ef-empty-state">
            <div class="ef-empty-ico"></div>
            <h5>Nothing to practise from yet</h5>
            <p>
              EduFlex writes questions from documents you upload. Attach a reviewer
              or lecture note in the companion and it will read the text first.
            </p>
            <a class="ef-btn ef-btn-primary" href="companion.php">Open the companion</a>
          </div>

        <?php elseif (!$genTopics): ?>
          <div class="ef-empty-state">
            <div class="ef-empty-ico"></div>
            <h5>No topics detected yet</h5>
            <p>
              Your material has been read, but EduFlex does not yet know what it
              covers. Choose <strong>Find topics</strong> on it in the companion,
              then come back and generate a set.
            </p>
            <a class="ef-btn ef-btn-primary" href="companion.php">Open the companion</a>
          </div>

        <?php else: ?>
        <div class="ef-row">
          <div class="ef-col ef-stack">

            <section class="ef-card ef-card-lg" id="generate">
              <div class="ef-card-head">
                <div>
                  <div class="ef-card-title">Generate a set</div>
                  <div class="ef-card-sub">
                    Weakest topic first. The Bloom level is chosen from your last result.
                  </div>
                </div>
              </div>

              <?php foreach ($genTopics as $t): ?>
                <?php
                  $band  = mastery_band((float) $t['mastery_score'], (int) $t['scored_items']);
                  $next  = questions_next_bloom_level((int) $t['topic_progress_id'], $uid);
                  $count = (int) $t['activity_count'];
                ?>
                <div class="ef-list-row" data-topic-row="<?= (int) $t['topic_progress_id'] ?>">
                  <span class="ef-list-ico"><?= $count ?></span>
                  <div class="ef-list-main">
                    <div class="ef-list-title"><?= e((string) $t['topic_name']) ?></div>
                    <div class="ef-list-meta">
                      <?= e((string) $t['resource_title']) ?>
                      &middot; <?= $count ?> set<?= $count === 1 ? '' : 's' ?> so far
                    </div>
                  </div>
                  <span class="ef-band ef-band-<?= e($band) ?>">
                    <?= $band === 'none' ? 'No data' : round((float) $t['mastery_score']) . '%' ?>
                  </span>
                  <span class="ef-bloom"><?= e($next) ?></span>
                  <button class="ef-btn ef-btn-primary ef-btn-sm" type="button"
                          data-generate="<?= (int) $t['topic_progress_id'] ?>">Generate</button>
                </div>
              <?php endforeach; ?>

              <p class="ef-note" style="margin-top:12px;">
                Each set is one request to the AI provider and produces
                <?= QUESTIONS_PER_SET ?> questions. Sets are stored and reused, so
                generating the same topic twice is a deliberate choice, not automatic.
              </p>
            </section>

            <section class="ef-card ef-card-lg">
              <div class="ef-card-head">
                <div class="ef-card-title">Your practice sets</div>
                <span class="ef-muted" style="font-size:11.5px;"><?= count($activities) ?></span>
              </div>

              <div data-activity-list>
                <?php if (!$activities): ?>
                  <p class="ef-note" data-empty-activities style="text-align:center;padding:14px 0;">
                    None yet. Generate one above.
                  </p>
                <?php endif; ?>

                <?php
                /* Score history (3 December 2026). Each set shows its latest
                   finished score and the change since the attempt before, or
                   "Not Attempted Yet". Opening a set goes to its history page,
                   practice_set.php, and NEVER starts an attempt by itself: the
                   learner sees how they did, then chooses to retake. */
                ?>
                <?php foreach ($activities as $a): ?>
                  <?php
                    $last  = $a['last_score'] !== null ? (float) $a['last_score'] : null;
                    $prev  = $a['prev_score'] !== null ? (float) $a['prev_score'] : null;
                    $delta = $last !== null && $prev !== null ? round($last - $prev, 2) : null;
                    $trend = attempt_trend($delta);
                    $tone  = $last === null ? 'none' : ($last >= MASTERY_MASTERED_AT ? 'mastered'
                           : ($last >= MASTERY_DEVELOPING_AT ? 'developing' : 'weak'));
                  ?>
                  <div class="ef-list-row ef-set-row">
                    <span class="ef-list-ico"><?= (int) $a['item_count'] ?></span>
                    <div class="ef-list-main">
                      <div class="ef-list-title"><?= e((string) $a['title']) ?></div>
                      <div class="ef-list-meta">
                        <?= (int) $a['item_count'] ?> questions
                        &middot; <?= e((string) $a['bloom_level']) ?>
                        <?php if ($last !== null): ?>
                          &middot; last taken <?= e(date('j M Y', strtotime((string) $a['last_completed']) ?: time())) ?>
                        <?php endif; ?>
                        <?php if ((int) $a['in_progress'] > 0): ?>
                          &middot; <strong>in progress</strong>
                        <?php endif; ?>
                      </div>
                    </div>
                    <div class="ef-set-score">
                      <?php if ($last === null): ?>
                        <span class="ef-band ef-band-none">Not Attempted Yet</span>
                      <?php else: ?>
                        <span class="ef-band ef-band-<?= e($tone) ?>"><?= round($last) ?>%</span>
                        <?php if ($delta !== null): ?>
                          <span class="ef-trend ef-trend-<?= e($trend) ?>"><?= e(attempt_trend_label($delta)) ?></span>
                        <?php endif; ?>
                      <?php endif; ?>
                    </div>
                    <a class="ef-btn ef-btn-ghost ef-btn-sm" href="practice_set.php?activity=<?= (int) $a['activity_id'] ?>">
                      <?= $last === null && (int) $a['in_progress'] === 0 ? 'Open' : 'Scores' ?>
                    </a>
                  </div>
                <?php endforeach; ?>
              </div>

              <?php if ($activities): ?>
                <p class="ef-note" style="margin-top:12px;">
                  Answers are saved as you give them. Leaving a set part way through
                  keeps your place, and finishing one recalculates the mastery of its
                  topic straight away.
                </p>
              <?php endif; ?>
            </section>
          </div>

          <div class="ef-col-fixed-360 ef-stack">
            <?php if ($reco): ?>
              <section class="ef-card ef-card-sky">
                <span class="ef-eyebrow">Recommended</span>
                <p style="font-size:15px;font-weight:600;margin:8px 0 6px;">
                  <?= e((string) $reco['topic_name']) ?>
                </p>
                <p class="ef-second" style="font-size:12.5px;line-height:1.6;">
                  <?= e((string) $reco['reason']) ?>
                </p>
                <form method="post" action="actions/practice_next.php"
                      style="margin:12px 0 0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="topic_progress_id"
                         value="<?= (int) $reco['topic_progress_id'] ?>">
                  <button class="ef-btn ef-btn-primary ef-btn-sm ef-btn-block" type="submit">
                    Practise this now
                  </button>
                </form>
                <p class="ef-note" style="margin-top:8px;">
                  Reuses a stored set if you have one you have not attempted, and
                  writes a new one only if you do not.
                </p>
              </section>
            <?php endif; ?>

            <section class="ef-card ef-card-lg">
              <div class="ef-card-title" style="margin-bottom:14px;">Your progress</div>
              <div class="ef-stats" style="grid-template-columns:1fr 1fr;">
                <div class="ef-stat">
                  <div class="ef-stat-label">Sets</div>
                  <div class="ef-stat-value"><?= count($activities) ?></div>
                </div>
                <div class="ef-stat">
                  <div class="ef-stat-label">Answers</div>
                  <div class="ef-stat-value"><?= (int) $stage['scored_items'] ?></div>
                </div>
              </div>
              <p class="ef-note" style="margin-top:12px;">
                A topic needs <?= MASTERY_MIN_ITEMS ?> scored answers before EduFlex
                puts a mastery value on it.
              </p>
            </section>

            <section class="ef-card ef-card-sky">
              <span class="ef-eyebrow">Responsible AI</span>
              <p class="ef-second" style="font-size:12.5px;margin-top:8px;line-height:1.6;">
                Questions are generated from your material and checked automatically
                before they are stored, but they can still be wrong. Report anything
                that looks incorrect rather than trusting it.
              </p>
            </section>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <script>
      document.addEventListener('DOMContentLoaded', function () {
        var CSRF = <?= json_encode(csrf_token()) ?>;

        /* Identification Practice and Mock Examination: prepare one step at a
           time. Each request makes at most one provider call and says what it
           did, so a 100-question examination shows progress instead of a
           frozen button, and no request is long enough to hit a host's time
           limit. With no script the form posts normally and the server does
           every step at once. */
        $(document).on('submit', 'form[data-assess-form]', function (e) {
          e.preventDefault();
          var $form = $(this);
          var $btn  = $form.find('button[type="submit"]');
          var $log  = $form.find('.ef-assess-progress');
          var label = $btn.text();
          var data  = {
            _csrf: CSRF,
            kind: $form.find('[name="kind"]').val(),
            resource_id: $form.find('[name="resource_id"]').val(),
            fresh: $form.find('[name="fresh"]').val() || '',
            first: '1'
          };

          $('form[data-assess-form] button[type="submit"]').prop('disabled', true);
          $btn.addClass('is-loading').attr('aria-busy', 'true');
          $log.removeAttr('hidden').empty()
              .append($('<p>').text('Checking which questions you already have...'));

          function say(text) {
            $log.append($('<p>').text(text));
            $log.scrollTop($log.prop('scrollHeight'));
          }
          function stop(text) {
            $('form[data-assess-form] button[type="submit"]').prop('disabled', false);
            $btn.removeClass('is-loading').removeAttr('aria-busy').text(label);
            $log.append($('<p class="ef-assess-error">').text(text));
          }
          function step() {
            $.post('actions/assessment_prepare.php', data)
              .done(function (res) {
                data.first = '';
                if (!res || !res.ok) { stop((res && res.error) || 'It could not be prepared.'); return; }
                say(res.message);
                if (res.done && res.url) {
                  window.location.href = res.url;
                } else if (!res.done) {
                  step();
                }
              })
              .fail(function (xhr) {
                var msg = 'Could not reach the server. Nothing was lost; press the button again.';
                try { msg = JSON.parse(xhr.responseText).error || msg; } catch (err) {}
                stop(msg);
              });
          }
          step();
        });

        /* One message per topic row, gone after 15 seconds.

           The message is inserted AFTER the row, not inside it, so the old
           cleanup ($row.find) never found it and every Retry stacked another
           copy underneath. Each note is now keyed to its topic id and the
           previous one is removed before a new one is shown. */
        var GEN_NOTE_MS = 15000;
        function genNote($row, id, text) {
          $('[data-gen-note="' + id + '"]').stop(true).remove();
          clearTimeout($row.data('genNoteTimer'));
          var $note = $('<p class="ef-note" style="margin:0 0 10px 50px;"></p>')
            .attr({ 'data-gen-note': id, 'role': 'status' })
            .text(text);
          $row.after($note);
          $row.data('genNoteTimer', setTimeout(function () {
            $note.fadeOut(400, function () { $note.remove(); });
          }, GEN_NOTE_MS));
        }

        $(document).on('click', '[data-generate]', function () {
          var $btn = $(this);
          var $row = $btn.closest('[data-topic-row]');
          var id = $btn.data('generate');

          $btn.prop('disabled', true).text('Writing...');
          $('[data-gen-note="' + id + '"]').remove();

          $.post('actions/generate_activity.php', { topic_progress_id: id, _csrf: CSRF })
            .done(function (res) {
              if (res && res.ok) {
                $btn.text('Done');
                var msg = res.items + ' questions at ' + res.bloom + ' level.';
                if (res.rejected > 0) {
                  msg += ' ' + res.rejected + ' discarded in validation.';
                }
                genNote($row, id, msg);
                // Long enough to actually read the result before the list refreshes.
                setTimeout(function () { window.location.reload(); }, 2600);
              } else {
                $btn.prop('disabled', false).text('Retry');
                genNote($row, id, (res && res.error) || 'Generation failed.');
              }
            })
            .fail(function (xhr) {
              $btn.prop('disabled', false).text('Retry');
              var msg = 'Could not reach the server.';
              try { msg = JSON.parse(xhr.responseText).error || msg; } catch (e) {}
              genNote($row, id, msg);
            });
        });
      });
      </script>

    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
