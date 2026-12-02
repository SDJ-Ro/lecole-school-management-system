<?php
// One person's profile, sent as JSON into the People pop-up
// A tab whose feature is switched off is left out
// The edit boxes only show while the content has data-editing set to true
$membershipStatus = ['member' => 'Active', 'parent' => words('Waiting for the {parent}'), 'teacher' => words('Waiting for the {teacher}'), 'declined' => 'Declined'];
?>
<?php
$headerOnPage = false;
require __DIR__ . '/_person_header.php';
?>

<div class="c-person__body">
  <?php if (($student['watch'] ?? null) !== null): ?>
    <?php $watch = $student['watch']; ?>
    <div class="c-banner c-banner--warning c-person__notice">
      <?= icon('alertCircle', 20) ?>
      <div class="c-person__notice-body">
        <?php if ($watch['locked']): ?>
          <span><strong>Academic Watch</strong> · <?= e("{$watch['low']} " . strtolower(plural('subject')) . ' under ' . rule('pass_mark') . ' in ' . word('term') . " {$watch['term']}, {$watch['year']}") ?> · can't join new clubs or sports.</span>
        <?php else: ?>
          <span><?= e("Lock lifted by {$watch['lifted']['lifted_by_name']} on " . date(country('date_format'), strtotime($watch['lifted']['lifted_at'])) . ": \"{$watch['lifted']['reason']}\", until the next published " . strtolower(word('term')) . '.') ?></span>
        <?php endif; ?>
        <form class="c-person__notice-form" method="post" action="<?= e($watch['url']) ?>">
          <?= $csrfField ?>
          <input type="hidden" name="student" value="<?= e($id) ?>">
          <?php if ($watch['locked']): ?>
            <input type="hidden" name="action" value="lift">
            <input type="text" class="c-field__input c-field__input--small" name="reason" maxlength="255" required placeholder="Why it is lifted…" aria-label="Why the lock is lifted">
            <button type="submit" class="c-btn c-btn--dark c-btn--small">Lift Lock</button>
          <?php else: ?>
            <input type="hidden" name="action" value="lock">
            <button type="submit" class="c-btn c-btn--dark c-btn--small">Lock Again</button>
          <?php endif; ?>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <?php if (($student['leaving'] ?? null) !== null): ?>
    <?php $leaving = $student['leaving']; ?>
    <div class="c-banner c-banner--warning c-person__notice">
      <?= icon('logOut', 20) ?>
      <div class="c-person__notice-body">
        <span><strong><?= e('Leaving on ' . date(country('date_format'), strtotime($leaving['leaving_on']))) ?></strong> · <?= e("{$leaving['reason']} · asked by {$leaving['asked_by_name']}" . ($leaving['note'] ? " · \"{$leaving['note']}\"" : '')) ?></span>
        <?php if ($leaving['changeUrl'] !== null): ?>
          <form class="c-person__notice-form" method="post" action="<?= e($leaving['changeUrl']) ?>">
            <?= $csrfField ?>
            <input type="hidden" name="student" value="<?= e($id) ?>">
            <input type="date" class="c-field__input c-field__input--small" name="date" required value="<?= e($leaving['leaving_on']) ?>"
                   min="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>" aria-label="New leaving date">
            <button type="submit" class="c-btn c-btn--dark c-btn--small">Change Date</button>
            <button type="submit" class="c-btn c-btn--outline c-btn--small" name="action" value="cancel" formnovalidate>Cancel Leaving</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if (($student['leftUrl'] ?? null) !== null): ?>
    <?php // For a student who stopped coming. The office records it without parent approval ?>
    <details class="c-person__left">
      <summary class="c-btn c-btn--outline c-btn--small"><?= icon('logOut', 13) ?>Left Without Notice</summary>
      <form class="c-person__notice-form" method="post" action="<?= e($student['leftUrl']) ?>">
        <?= $csrfField ?>
        <input type="hidden" name="student" value="<?= e($id) ?>">
        <input type="date" class="c-field__input c-field__input--small" name="date" required max="<?= e(date('Y-m-d')) ?>" aria-label="The day they left">
        <input class="c-field__input c-field__input--small" name="note" maxlength="500" placeholder="What happened (optional)" aria-label="Note">
        <button type="submit" class="c-btn c-btn--dark c-btn--small">Save Leaving</button>
      </form>
    </details>
  <?php endif; ?>

  <?php if ($student !== null && count($student['tabs']) > 1): ?>
    <div class="c-tabs c-tabs--sub" role="tablist" aria-label="Profile">
      <?php foreach ($student['tabs'] as $panel => $panelLabel): ?>
        <button type="button" class="c-tabs__tab j-person-tab" role="tab" data-panel="<?= e($panel) ?>" aria-selected="<?= $panel === 'information' ? 'true' : 'false' ?>"><?= e($panelLabel) ?></button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form class="c-person__panel" data-panel="information" id="j-person-form" method="post" action="<?= e($saveUrl ?? '') ?>">
    <?php if ($saveUrl !== null): ?>
      <?= $csrfField ?>
      <input type="hidden" name="id" value="<?= e($id) ?>">
    <?php endif; ?>
    <?php
    $infoCardForm = 'j-person-form';
    require __DIR__ . '/_person_sections.php';
    ?>
  </form>

  <?php if (($student['book'] ?? null) !== null): ?>
    <div class="c-person__panel" data-panel="academics" hidden>
      <?php
      ['records' => $records, 'year' => $year, 'term' => $term, 'exportUrl' => $exportUrl] = $student['book'];
      require __DIR__ . '/_digital_record_book.php';   // Only the marks, without the total card, chart or Export PDF
      ?>
    </div>
  <?php endif; ?>

  <?php if (($student['memberships'] ?? null) !== null): ?>
    <div class="c-person__panel" data-panel="extracurriculars" hidden>
      <h3 class="c-person__section-title"><?= icon('trophy', 16) ?>Extracurricular Involvement</h3>
      <div class="c-person__items">
        <?php foreach ($student['memberships'] as $membership): ?>
          <article class="c-person__item">
            <p class="c-person__item-title"><?= e($membership['name']) ?></p>
            <p class="c-person__item-meta"><?= e(($membership['position'] ?: 'Member') . ' · ' . $membershipStatus[$membership['status']]) ?></p>
          </article>
        <?php endforeach; ?>
      </div>
      <?php if ($student['memberships'] === []): ?>
        <p class="c-person__none">No clubs or sports yet.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if (($student['timeline'] ?? null) !== null): ?>
    <div class="c-person__panel" data-panel="achievements" hidden>
      <?php
      // Only the timeline, without its card
      $timeline        = $student['timeline'];
      $timelineVariant = 'plain';
      require __DIR__ . '/_achievements_timeline.php';
      ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($saveUrl !== null): ?>
  <footer class="c-pop-up__footer c-person__footer">
    <button type="button" class="c-btn c-btn--dark c-person__view-only j-person-edit"><?= icon('edit', 15) ?>Edit Profile</button>
    <button type="button" class="c-btn c-btn--ghost c-person__edit-only j-person-cancel">Cancel</button>
    <button type="submit" class="c-btn c-btn--sky c-person__edit-only" form="j-person-form"><?= icon('check', 15) ?>Save Changes</button>
  </footer>
<?php endif; ?>
<?php unset($membershipStatus, $watch, $panel, $panelLabel, $infoCardForm, $records, $year, $term, $exportUrl, $membership, $timeline, $leaving); ?>
