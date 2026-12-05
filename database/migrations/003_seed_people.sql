<div class="c-student-card__actions">
      <?php if ($studentCardVariant === 'marks'): ?>
        <button type="button" class="c-student-card__button c-student-card__button--view c-student-card__button--edit j-marks-open"
                data-panel="<?= e($studentCardTarget) ?>" aria-controls="<?= e($studentCardTarget) ?>" aria-expanded="false">
          <?= icon('edit', 14) ?><span>Edit Marks</span>
        </button>
      <?php else: ?>
        <a class="c-student-card__button c-student-card__button--view" href="<?= e($studentCardLink . rawurlencode($card['code'])) ?>">
          <?= icon('eye', 14) ?><span>View</span>
        </a>
        <?php if ($card['recordUrl'] === null): ?>
          <button type="button" class="c-student-card__button c-student-card__button--record j-record-open">
            <?= icon('edit', 14) ?><span>Record</span>
          </button>
        <?php else: ?>
          <a class="c-student-card__button c-student-card__button--record" href="<?= e($card['recordUrl']) ?>">
            <?= icon('edit', 14) ?><span>Record</span>
          </a>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </article>
<?php else: ?>
  <article class="c-student-card c-student-card--banner j-student-card"
           data-name="<?= e($card['name']) ?>" data-code="<?= e($card['code']) ?>" data-from="<?= e($card['from']) ?>" data-initials="<?= e($initials) ?>">
    <header class="c-student-card__banner">
      <div class="c-student-card__who">
        <?php if ($card['photo'] !== ''): ?>
          <img class="c-avatar c-avatar--medium c-student-card__avatar" src="<?= e($card['photo']) ?>" alt="">
        <?php else: ?>
          <span class="c-avatar c-avatar--medium c-student-card__avatar c-student-card__avatar--initials" aria-hidden="true"><?= e($initials) ?></span>
        <?php endif; ?>
        <div>
          <h2 class="c-student-card__name">
            <?= e($card['name']) ?>
            <span class="c-tag c-tag--seaglass">Finalised</span>
          </h2>
          <p class="c-student-card__code"><?= e($card['code']) ?></p>
        </div>
      </div>

      <div class="c-student-card__actions">
        <?php foreach ($studentCardIssues ?? [] as $issueNumber => $issueId): ?>
          <button type="button" class="c-student-card__button c-student-card__button--issue" data-pop-up-open="j-review-issue-<?= e($issueId) ?>">
            <?= icon('alertTriangle', 14) ?><span><?= e('View Issue' . (count($studentCardIssues) > 1 ? ' ' . ($issueNumber + 1) : '')) ?></span>
          </button>
        <?php endforeach; ?>
        <?php if ($card['recordUrl'] === null): ?>
          <button type="button" class="c-student-card__button c-student-card__button--record j-record-open">
            <?= icon('edit', 14) ?><span>Record Achievement</span>
          </button>
        <?php else: ?>
          <a class="c-student-card__button c-student-card__button--record" href="<?= e($card['recordUrl']) ?>">
            <?= icon('edit', 14) ?><span>Record Achievement</span>
          </a>
        <?php endif; ?>
      </div>
    </header>

    <div class="c-student-card__body">
      <?= $studentCardContent ?>
    </div>
  </article>
<?php endif; ?>
<?php unset($card, $cardIssue, $initials, $studentCard, $studentCardVariant, $studentCardContent, $studentCardTarget, $studentCardLink, $studentCardIssues, $issueNumber, $issueId); ?>
