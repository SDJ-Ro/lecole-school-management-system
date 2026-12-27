<?php
// One grade card with its classes. Needs $grade, $teacherOptions, $subjectTeachers, $pageUrl and $csrfField
// Delete asks which classes to remove
// A class with students or past records can't be ticked, and the server checks this again
$cardName    = grade_name($grade['number']);
$cardClasses = count($grade['classes']);
$cardFormId  = "j-delete-grade-{$grade['id']}";
$studentWord = fn (int $count): string => $count . ' ' . strtolower($count === 1 ? word('student') : plural('student'));
// Why a class can't be deleted, or empty if it can
$cardReason  = fn (array $row): string => match (true)
{
    $row['students'] > 0      => $studentWord($row['students']),
    $row['past_students'] > 0 => "Kept: earlier years' records point to it",
    default                   => '',
};
$cardFree    = array_filter($grade['classes'], fn (array $class): bool => $cardReason($class) === '');
$cardBlocked = $cardFree === [] && $cardReason($grade) !== ''
    ? "Nothing in {$cardName} can be deleted: its " . strtolower(plural('class')) . ' have ' . strtolower(plural('student')) . " or earlier years' records."
    : '';
?>
<article class="c-card c-grade-card" id="grade-<?= e($grade['id']) ?>">
  <div class="c-grade-card__head">
    <div>
      <h3 class="c-grade-card__name"><?= e($cardName) ?></h3>
      <p class="c-grade-card__meta">
        <?= icon('usersRound', 14) ?>
        <?= e($studentWord($grade['students']) . ' · ' . $cardClasses . ' ' . strtolower($cardClasses === 1 ? word('class') : plural('class'))) ?>
      </p>
    </div>

    <div class="c-grade-card__actions">
      <button type="button" class="c-btn c-btn--sky c-btn--small j-class-add"
              data-class="<?= e(json_encode(['id' => '', 'grade_id' => $grade['id'], 'prefix' => class_prefix($grade['number']), 'section' => '', 'capacity' => '', 'teacher' => ''])) ?>">
        <?= icon('plus', 13) ?><?= e('Add ' . word('class')) ?>
      </button>

      <form method="post" action="<?= e("{$pageUrl}/grades/delete") ?>" id="<?= e($cardFormId) ?>"
            data-question-title="<?= e("Delete {$cardName}") ?>"
            data-question-text="Choose the whole <?= e(strtolower(word('grade'))) ?>, or the <?= e(strtolower(plural('class'))) ?> you want to remove."
            data-question-button="Delete Selected" data-question-extra="<?= e("{$cardFormId}-choices") ?>"
            data-question-blocked="<?= e($cardBlocked) ?>">
        <?= $csrfField ?>
        <input type="hidden" name="grade_id" value="<?= e($grade['id']) ?>">
        <button type="submit" class="c-btn c-btn--danger c-btn--small"><?= icon('trash', 13) ?>Delete</button>
      </form>
    </div>
  </div>

  <div class="c-grade-card__classes">
    <?php foreach ($grade['classes'] as $classIndex => $class): ?>
      <?php
      $assigned = $subjectTeachers[$class['id']] ?? [];
      require __DIR__ . '/_grade_class_row.php';
      ?>
    <?php endforeach; ?>
  </div>

  <?php // Copied into the delete question. The boxes belong to the form above ?>
  <template id="<?= e("{$cardFormId}-choices") ?>">
    <div class="c-question__choices">
      <span class="c-label"><?= e(word('grade')) ?></span>
      <div class="c-question__pills">
        <label class="c-question__pill"<?= $cardReason($grade) !== '' ? ' title="' . e($cardReason($grade)) . '"' : '' ?>>
          <input type="checkbox" name="whole" value="1" form="<?= e($cardFormId) ?>" <?= $cardReason($grade) !== '' ? 'disabled' : '' ?>>
          <?= icon('trash', 13) ?><?= e("All of {$cardName}") ?>
        </label>
      </div>
    </div>
    <div class="c-question__choices">
      <span class="c-label"><?= e(plural('class') . " ({$cardClasses})") ?></span>
      <div class="c-question__pills">
        <?php foreach ($grade['classes'] as $class): ?>
          <label class="c-question__pill"<?= $cardReason($class) !== '' ? ' title="' . e($cardReason($class)) . '"' : '' ?>>
            <input type="checkbox" name="classes[]" value="<?= e($class['id']) ?>" form="<?= e($cardFormId) ?>" <?= $cardReason($class) !== '' ? 'disabled' : '' ?>>
            <?= e(word('class') . " {$class['name']}") ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
  </template>
</article>
<?php unset($cardName, $cardClasses, $cardFormId, $cardReason, $cardFree, $cardBlocked, $studentWord, $class, $classIndex, $assigned); ?>
