<?php
/**
 * EduFlex — My Examination
 *
 * GENERATED FILE. Edit the template in build_pages.py, not this file.
 * Every page inside /app is gated: auth_require_login() sends anyone who is
 * not signed in back to the login screen before a single byte is output.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracks.php';
require_once __DIR__ . '/../includes/starters.php';
auth_require_login();

$user   = auth_user();
$active = 'exam_track';
$title  = 'My Examination';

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
$mine      = track_user_list($uid);
$active    = track_active($uid);
$available = tracks_available($uid);
$trackOk   = flash_get('track_ok');
$trackEr   = flash_get('track_error');
$chosenIds = array_map(static fn(array $r): int => (int) $r['exam_track_id'], $mine);
?>
      <div class="ef-content">

        <div class="ef-page-head">
          <div>
            <h2>My Examination</h2>
            <p>Tell EduFlex which examination you are preparing for. Your practice
               still comes from your own uploaded reviewer; the examination only
               decides how your topics are grouped and weighted.</p>
          </div>
        </div>

        <?php if ($trackOk): ?><div class="ef-alert ef-alert-ok"><?= e((string) $trackOk) ?></div><?php endif; ?>
        <?php if ($trackEr): ?><div class="ef-alert ef-alert-error"><?= e((string) $trackEr) ?></div><?php endif; ?>

        <?php /* The one claim EduFlex must never soften. Items are written from
                 the learner's own material and are not official questions. */ ?>
        <div class="ef-alert ef-alert-note" role="note">
          <strong>EduFlex does not hold official examination questions.</strong>
          Every practice item is written by AI from the material you upload, and
          EduFlex is not affiliated with or endorsed by the PRC, the Civil Service
          Commission, the Insurance Commission, UP or any certifying body.
        </div>

        <?php if ($active !== null): $count = $active['countdown']; ?>
          <section class="ef-card ef-track-active">
            <div class="ef-track-active-head">
              <div>
                <span class="ef-chip">Preparing for</span>
                <h3><?= e((string) $active['name']) ?></h3>
                <p class="ef-second">
                  <?= e(track_category_label((string) $active['category'])) ?>
                  <?php if (trim((string) $active['governing_body']) !== ''): ?>
                    &middot; <?= e((string) $active['governing_body']) ?>
                  <?php endif; ?>
                  &middot; <?= (int) $active['area_count'] ?> subject areas
                </p>
              </div>
              <?php if ($count !== null): ?>
                <div class="ef-countdown ef-countdown-<?= e((string) $count['band']) ?>">
                  <?php if ($count['days'] > 1): ?>
                    <span class="ef-countdown-num"><?= (int) $count['days'] ?></span>
                    <span class="ef-countdown-unit">days to go</span>
                  <?php else: ?>
                    <span class="ef-countdown-word"><?= e((string) $count['label']) ?></span>
                  <?php endif; ?>
                  <span class="ef-countdown-date">
                    <?= e(date('j F Y', strtotime((string) $active['target_exam_date']) ?: time())) ?>
                  </span>
                </div>
              <?php else: ?>
                <div class="ef-countdown ef-countdown-none">
                  <span class="ef-countdown-word">No date set</span>
                  <span class="ef-countdown-date">Add one below</span>
                </div>
              <?php endif; ?>
            </div>

            <?php $areas = track_areas((int) $active['exam_track_id']); ?>
            <?php if ($areas !== []): ?>
              <table class="ef-table ef-track-areas">
                <thead><tr><th>Subject area</th><th class="ef-num">Weight</th></tr></thead>
                <tbody>
                  <?php foreach ($areas as $area): ?>
                    <tr>
                      <td><?= e((string) $area['name']) ?></td>
                      <td class="ef-num"><?= number_format((float) $area['weight_percent'], 2) ?>%</td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>

            <?php if ((int) $active['to_verify'] === 1): ?>
              <p class="ef-note ef-note-warn"><?= e(track_verify_notice()) ?></p>
            <?php endif; ?>
          </section>
        <?php endif; ?>

        <?php if ($active !== null): $starters = starters_for_track((int) $active['exam_track_id'], $uid); ?>
          <?php if ($starters !== []): ?>
            <section class="ef-card">
              <h3>Nothing to practise yet? Start with one of these</h3>
              <p class="ef-second">Ready-made reviewers for this examination. Adding one
                 puts a copy in your own library with its topics already sorted into
                 subject areas, so you can practise straight away. It costs nothing and
                 uses none of your allowance.</p>

              <?php /* The claim that must never be softened. These are study notes,
                       not examination papers. */ ?>
              <p class="ef-note ef-note-warn">
                These are revision notes, not examination questions. EduFlex holds no
                official examination questions and is not affiliated with any
                governing body. Practice items are still written by AI from the text.
              </p>

              <div class="ef-track-grid">
                <?php foreach ($starters as $starter): $taken = $starter['adopted_resource_id'] !== null; ?>
                  <form method="post" action="actions/starter_add.php" class="ef-track-card">
                    <?= csrf_field() ?>
                    <input type="hidden" name="starter_material_id"
                           value="<?= (int) $starter['starter_material_id'] ?>">
                    <h5><?= e((string) $starter['title']) ?></h5>
                    <?php if (trim((string) $starter['summary']) !== ''): ?>
                      <p class="ef-second"><?= e((string) $starter['summary']) ?></p>
                    <?php endif; ?>
                    <p class="ef-second">
                      <?= (int) $starter['topic_count'] ?> topics &middot;
                      <?= (int) $starter['chunk_count'] ?> sections
                    </p>
                    <?php /* Where the words came from, and why EduFlex may hand them
                             out. A panelist will ask, and the answer is stored rather
                             than improvised. */ ?>
                    <p class="ef-second ef-starter-source">
                      <strong>Source:</strong> <?= e((string) $starter['source_note']) ?><br>
                      <strong>Licence:</strong> <?= e((string) $starter['licence_note']) ?>
                    </p>
                    <?php if ($taken): ?>
                      <button class="ef-btn ef-btn-sm" type="submit" disabled>Already in your library</button>
                    <?php else: ?>
                      <button class="ef-btn ef-btn-primary ef-btn-sm ef-btn-block" type="submit">
                        Add to my library</button>
                    <?php endif; ?>
                  </form>
                <?php endforeach; ?>
              </div>
            </section>
          <?php else: ?>
            <?php /* A blank space here reads as a page that failed to load.
                     starter_none_notice() says which kind of track this is and
                     what to do instead. */ ?>
            <section class="ef-card">
              <h3>Nothing to practise yet?</h3>
              <p class="ef-second"><?= e(starter_none_notice($active)) ?></p>
              <a class="ef-btn ef-btn-sm" href="materials.php">Upload material</a>
            </section>
          <?php endif; ?>
        <?php endif; ?>

        <?php if ($active !== null): $ready = readiness_for($uid); ?>
          <?php if ($ready['ok']): $nextArea = readiness_next_area($ready); ?>
            <section class="ef-card">
              <div class="ef-track-active-head">
                <div>
                  <h3>Exam readiness</h3>
                  <p class="ef-second">Your mastery in each subject area, weighted by how
                     much of the examination that area is worth.</p>
                </div>
                <div class="ef-readiness ef-readiness-<?= e((string) $ready['band']) ?>">
                  <?php if ($ready['readiness'] === null): ?>
                    <span class="ef-countdown-word">No data yet</span>
                    <span class="ef-countdown-date">Answer <?= (int) MASTERY_MIN_ITEMS ?> questions in an area</span>
                  <?php else: ?>
                    <span class="ef-countdown-num"><?= number_format((float) $ready['readiness'], 0) ?></span>
                    <span class="ef-countdown-unit"><?= e(mastery_band_label((string) $ready['band'])) ?></span>
                    <span class="ef-countdown-date">
                      covering <?= number_format($ready['coverage'], 0) ?>% of the paper
                    </span>
                  <?php endif; ?>
                </div>
              </div>

              <?php /* The coverage figure is the honest half of the score. A
                       readiness of 72 over 40 per cent of the paper is a very
                       different claim from 72 over all of it. */ ?>
              <?php if ($ready['readiness'] !== null && $ready['coverage'] < 99.995): ?>
                <p class="ef-note ef-note-warn">
                  This score speaks for <?= number_format($ready['coverage'], 0) ?>% of the
                  examination. The subject areas marked "No data" are left out of it
                  rather than counted as zero, because not having started an area is
                  not the same as being weak at it.
                </p>
              <?php endif; ?>

              <table class="ef-table">
                <thead>
                  <tr>
                    <th>Subject area</th><th class="ef-num">Weight</th>
                    <th class="ef-num">Topics</th><th class="ef-num">Answered</th>
                    <th class="ef-num">Mastery</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($ready['areas'] as $area): ?>
                    <tr>
                      <td>
                        <?= e((string) $area['name']) ?>
                        <?php if ($nextArea !== null
                                  && (int) $nextArea['subject_area_id'] === (int) $area['subject_area_id']): ?>
                          <span class="ef-chip">Study this next</span>
                        <?php endif; ?>
                      </td>
                      <td class="ef-num"><?= number_format((float) $area['weight_percent'], 2) ?>%</td>
                      <td class="ef-num"><?= (int) $area['topics'] ?></td>
                      <td class="ef-num"><?= (int) $area['scored_items'] ?></td>
                      <td class="ef-num">
                        <?php if ($area['mastery'] === null): ?>
                          <span class="ef-band ef-band-none">No data</span>
                        <?php else: ?>
                          <span class="ef-band ef-band-<?= e((string) $area['band']) ?>">
                            <?= number_format((float) $area['mastery'], 2) ?>
                          </span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>

              <?php if ($nextArea !== null): ?>
                <p class="ef-note">
                  <strong>Next:</strong> <?= e((string) $nextArea['name']) ?>.
                  <?php if (!$nextArea['has_data']): ?>
                    You have not answered enough here yet, and it is worth
                    <?= number_format((float) $nextArea['weight_percent'], 0) ?>% of the paper.
                  <?php else: ?>
                    It is your weakest area once its
                    <?= number_format((float) $nextArea['weight_percent'], 0) ?>% share of the
                    paper is taken into account.
                  <?php endif; ?>
                </p>
              <?php endif; ?>

              <?php if ($ready['unmapped'] > 0): ?>
                <p class="ef-note ef-note-warn">
                  <?= (int) $ready['unmapped'] ?>
                  of your topics <?= $ready['unmapped'] === 1 ? 'is' : 'are' ?>
                  not under any subject area of this examination, so
                  <?= $ready['unmapped'] === 1 ? 'it counts' : 'they count' ?>
                  towards nothing above. Place <?= $ready['unmapped'] === 1 ? 'it' : 'them' ?>
                  below, or leave <?= $ready['unmapped'] === 1 ? 'it' : 'them' ?>
                  out on purpose.
                </p>
              <?php endif; ?>
            </section>
          <?php endif; ?>
        <?php endif; ?>

        <?php if ($active !== null): $view = topic_map_overview($uid, (int) $active['exam_track_id']); ?>
          <section class="ef-card">
            <div class="ef-track-active-head">
              <div>
                <h3>Your topics, under this examination</h3>
                <p class="ef-second">EduFlex places each topic it found in your uploads
                   under a subject area by matching their words. It is a suggestion:
                   move anything it got wrong, and it will not change it back.</p>
              </div>
              <form method="post" action="actions/track_remap.php" style="margin:0;">
                <?= csrf_field() ?>
                <button class="ef-btn ef-btn-sm" type="submit">Re-check unplaced topics</button>
              </form>
            </div>

            <?php $allAreas = track_areas((int) $active['exam_track_id']); ?>
            <?php
            /* One select, reused for every row. Written once here so the
               markup for a topic row stays short and the options cannot
               drift between the placed and unplaced lists. */
            $areaSelect = static function (array $topic) use ($allAreas): string {
                $out = '<select class="ef-input ef-input-sm" name="subject_area_id">'
                     . '<option value="">Unassigned</option>';
                foreach ($allAreas as $a) {
                    $sel = (int) ($topic['subject_area_id'] ?? 0) === (int) $a['subject_area_id'];
                    $out .= sprintf('<option value="%d"%s>%s</option>',
                        (int) $a['subject_area_id'],
                        $sel ? ' selected' : '',
                        e((string) $a['name']));
                }
                return $out . '</select>';
            };
            ?>

            <?php foreach ($view['areas'] as $area): ?>
              <h4 class="ef-track-cat">
                <?= e((string) $area['name']) ?>
                &middot; <?= number_format((float) $area['weight_percent'], 2) ?>%
                &middot; <?= count($area['topics']) ?> topic<?= count($area['topics']) === 1 ? '' : 's' ?>
              </h4>
              <?php if ($area['topics'] === []): ?>
                <p class="ef-second ef-map-empty">Nothing of yours covers this yet.
                   Upload material on this subject, or move a topic here.</p>
              <?php else: ?>
                <table class="ef-table ef-map-table">
                  <tbody>
                    <?php foreach ($area['topics'] as $topic): ?>
                      <tr>
                        <td>
                          <?= e((string) $topic['topic_name']) ?>
                          <?php if ((string) $topic['mapped_by'] === 'learner'): ?>
                            <span class="ef-chip ef-chip-ok">You placed this</span>
                          <?php endif; ?>
                          <br><span class="ef-second"><?= e((string) $topic['resource_title']) ?></span>
                        </td>
                        <td class="ef-row-actions">
                          <form method="post" action="actions/track_map.php" class="ef-inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="topic_progress_id"
                                   value="<?= (int) $topic['topic_progress_id'] ?>">
                            <?= $areaSelect($topic) ?>
                            <button class="ef-btn ef-btn-sm" type="submit">Move</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              <?php endif; ?>
            <?php endforeach; ?>

            <?php /* Never hidden when empty elsewhere: a topic nobody has placed
                     counts towards no subject area, and that is worth seeing. */ ?>
            <h4 class="ef-track-cat">Unassigned &middot; <?= count($view['unassigned']) ?></h4>
            <?php if ($view['unassigned'] === []): ?>
              <p class="ef-second ef-map-empty">Every topic is placed.</p>
            <?php else: ?>
              <p class="ef-second">These did not match any subject area closely enough
                 for EduFlex to place them, so it left them to you rather than guessing.</p>
              <table class="ef-table ef-map-table">
                <tbody>
                  <?php foreach ($view['unassigned'] as $topic): ?>
                    <tr>
                      <td>
                        <?= e((string) $topic['topic_name']) ?>
                        <br><span class="ef-second"><?= e((string) $topic['resource_title']) ?></span>
                      </td>
                      <td class="ef-row-actions">
                        <form method="post" action="actions/track_map.php" class="ef-inline-form">
                          <?= csrf_field() ?>
                          <input type="hidden" name="topic_progress_id"
                                 value="<?= (int) $topic['topic_progress_id'] ?>">
                          <?= $areaSelect($topic) ?>
                          <button class="ef-btn ef-btn-sm" type="submit">Place</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </section>
        <?php endif; ?>

        <?php if ($mine !== []): ?>
          <section class="ef-card">
            <h3>Your examinations</h3>
            <p class="ef-second">One is active at a time. The active one is what the
               dashboard counts down to and what your topics are grouped against.</p>
            <table class="ef-table">
              <thead>
                <tr><th>Examination</th><th>Date</th><th>Countdown</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($mine as $row): $isActive = (int) $row['is_active'] === 1; ?>
                  <tr<?= $isActive ? ' class="is-active-row"' : '' ?>>
                    <td>
                      <?= e((string) $row['name']) ?>
                      <?php if ($isActive): ?><span class="ef-chip ef-chip-ok">Active</span><?php endif; ?>
                      <?php if ($row['is_custom']): ?><span class="ef-chip">Your own</span><?php endif; ?>
                      <br><span class="ef-second"><?= e(track_category_label((string) $row['category'])) ?></span>
                    </td>
                    <td>
                      <form method="post" action="actions/track_date.php" class="ef-inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="track_id" value="<?= (int) $row['exam_track_id'] ?>">
                        <input class="ef-input ef-input-sm" type="date" name="exam_date"
                               value="<?= e((string) ($row['target_exam_date'] ?? '')) ?>">
                        <button class="ef-btn ef-btn-sm" type="submit">Save</button>
                      </form>
                    </td>
                    <td><?= $row['countdown'] === null ? '<span class="ef-second">Not set</span>'
                                                       : e((string) $row['countdown']['label']) ?></td>
                    <td class="ef-row-actions">
                      <?php if (!$isActive): ?>
                        <form method="post" action="actions/track_active.php" style="display:inline;">
                          <?= csrf_field() ?>
                          <input type="hidden" name="track_id" value="<?= (int) $row['exam_track_id'] ?>">
                          <button class="ef-btn ef-btn-sm" type="submit">Make active</button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="actions/track_remove.php" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="track_id" value="<?= (int) $row['exam_track_id'] ?>">
                        <button class="ef-btn ef-btn-sm ef-btn-ghost" type="submit"
                                data-confirm="Stop preparing for <?= e((string) $row['name']) ?>? Your topics and scores are kept.">
                          Remove</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </section>
        <?php endif; ?>

        <section class="ef-card">
          <h3><?= $mine === [] ? 'Choose your examination' : 'Add another examination' ?></h3>
          <p class="ef-second">Every one of these was named in the project adviser's
             revision sheet. If yours is not here, describe it yourself below.</p>

          <?php foreach ($available as $category => $tracks): ?>
            <?php if ($tracks === []) { continue; } ?>
            <h4 class="ef-track-cat"><?= e(track_category_label((string) $category)) ?></h4>
            <div class="ef-track-grid">
              <?php foreach ($tracks as $track): $already = in_array((int) $track['exam_track_id'], $chosenIds, true); ?>
                <form method="post" action="actions/track_choose.php" class="ef-track-card">
                  <?= csrf_field() ?>
                  <input type="hidden" name="track_id" value="<?= (int) $track['exam_track_id'] ?>">
                  <h5><?= e((string) $track['name']) ?></h5>
                  <?php if (trim((string) $track['governing_body']) !== ''): ?>
                    <p class="ef-second"><?= e((string) $track['governing_body']) ?></p>
                  <?php endif; ?>
                  <?php if (trim((string) ($track['description'] ?? '')) !== ''): ?>
                    <p class="ef-second"><?= e((string) $track['description']) ?></p>
                  <?php endif; ?>
                  <p class="ef-second"><?= (int) $track['area_count'] ?> subject areas</p>
                  <?php if ($already): ?>
                    <button class="ef-btn ef-btn-sm" type="submit" disabled>Already chosen</button>
                  <?php else: ?>
                    <label class="ef-label ef-label-sm" for="d<?= (int) $track['exam_track_id'] ?>">
                      Examination date (optional)</label>
                    <input class="ef-input ef-input-sm" type="date" name="exam_date"
                           id="d<?= (int) $track['exam_track_id'] ?>">
                    <button class="ef-btn ef-btn-primary ef-btn-sm ef-btn-block" type="submit">
                      Prepare for this</button>
                  <?php endif; ?>
                </form>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </section>

        <section class="ef-card">
          <h3>Not listed? Describe it yourself</h3>
          <p class="ef-second">The adviser's sheet ends with "etc.". Give the examination
             a name and its subject areas, one per line, and EduFlex will weight them
             evenly until you know the official split.</p>
          <form method="post" action="actions/track_custom.php">
            <?= csrf_field() ?>
            <div class="ef-field">
              <label class="ef-label" for="custom_name">Examination name</label>
              <input class="ef-input" id="custom_name" name="name" type="text"
                     maxlength="<?= (int) TRACK_NAME_MAX ?>"
                     placeholder="e.g. Criminologist Licensure Examination" required>
            </div>
            <div class="ef-field">
              <label class="ef-label" for="custom_areas">Subject areas, one per line</label>
              <textarea class="ef-input" id="custom_areas" name="areas" rows="6" required
                        placeholder="Criminal Jurisprudence&#10;Law Enforcement Administration&#10;Criminalistics"></textarea>
              <p class="ef-second">Between <?= (int) TRACK_CUSTOM_MIN_AREAS ?> and
                 <?= (int) TRACK_CUSTOM_MAX_AREAS ?> areas.</p>
            </div>
            <button class="ef-btn ef-btn-primary" type="submit">Create this examination</button>
          </form>
        </section>

      </div>


    </div>
</div>

<script src="../assets/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= asset('../assets/js/eduflex.js') ?>"></script>
</body>
</html>
