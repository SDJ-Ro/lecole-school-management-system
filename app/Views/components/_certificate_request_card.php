<?php
// One certificate or missing record request. Needs $requestCard, $requestKind, $requestStaff and $csrfField
// $requestStaff is empty when the card is read only
// A copy can only be approved once the certificate is issued
$card  = $requestCard;
$staff = $card['status'] === 'pending' ? $requestStaff : null;
?>
<article class="c-request-card">
  <div class="c-request-card__top">
    <span class="c-request-card__id"><?= e($card['label']) ?></span>
    <span class="c-tag c-tag--round c-tag--<?= e($card['tone']) ?>"><?= e($card['state']) ?></span>
  </div>

  <?php if ($requestKind === 'copy'): ?>
    <dl class="c-request-card__fields">
      <?php foreach ($card['fields'] as $requestLabel => $requestValue): ?>
        <div><dt><?= e($requestLabel) ?>:</dt><dd><?= e($requestValue) ?></dd></div>
      <?php endforeach; ?>
    </dl>
  <?php else: ?>
    <h4 class="c-request-card__title"><?= e($card['title']) ?></h4>
    <p class="c-request-card__text"><?= e($card['text']) ?></p>
    <div class="c-request-card__box c-request-card__assigned">
      <?= icon('user', 14) ?>
      <span>Assigned to: <strong><?= e($card['assigned']) ?></strong></span>
    </div>
    <div class="c-request-card__box c-request-card__file">
      <span class="c-request-card__file-icon"><?= icon('fileText', 14) ?></span>
      <span class="c-request-card__file-name"><?= e($card['file']) ?></span>
      <?php if ($staff !== null): ?>
        <a class="c-btn c-btn--icon" href="<?= e("/{$staff['role']}/achievements/evidence?request={$card['id']}") ?>" target="_blank" rel="noopener"
           aria-label="<?= e("Open {$card['file']}") ?>"><?= icon('eye', 14) ?></a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if ($card['note'] !== null && $card['note'] !== ''): ?>
    <div class="c-request-card__box">
      <p class="c-label"><?= e($card['noteLabel']) ?></p>
      <p class="c-request-card__text"><?= e($card['note']) ?></p>
    </div>
  <?php endif; ?>

  <div class="c-request-card__section c-request-card__section--line">
    <p class="c-label">Timeline</p>
    <?php
    $activityItems = $card['activity'];
    $activitySmall = true;
    require __DIR__ . '/_activity_list.php';
    ?>
  </div>

  <?php if ($staff !== null && $requestKind === 'copy'): ?>
    <div class="c-request-card__section c-request-card__section--line c-request-card__actions">
      <?php foreach (['reject' => ['xCircle', 'Reject', 'maroon'], 'approve' => ['check', 'Approve', 'solid']] as $requestAnswer => [$requestIcon, $requestWord, $requestLook]): ?>
        <form class="c-request-card__action" id="<?= e("j-copy-{$requestAnswer}-{$card['id']}") ?>" method="post" action="<?= e("/{$staff['role']}/character-certificate/request") ?>"
              <?php if ($requestAnswer === 'reject'): ?>
                data-question-title="Reject this request?" data-question-button="Reject Request" data-question-icon="xCircle"
                data-question-extra="j-copy-reason" data-question-text="<?= e(words('The {student} sees your note.')) ?>"
              <?php endif; ?>>
          <?= $csrfField ?>
          <input type="hidden" name="student" value="<?= e($staff['code']) ?>">
          <input type="hidden" name="request" value="<?= e($card['id']) ?>">
          <input type="hidden" name="answer" value="<?= e($requestAnswer) ?>">
          <button type="submit" class="c-btn c-btn--decision c-btn--<?= e($requestLook) ?>"
                  <?php if ($requestAnswer === 'approve' && !$staff['canApprove']): ?>disabled title="Finalise the certificate first"<?php endif; ?>><?= icon($requestIcon, 14) ?><?= e($requestWord) ?></button>
        </form>
      <?php endforeach; ?>
    </div>
  <?php elseif ($staff !== null && $staff['canReview']): ?>
    <div class="c-request-card__section c-request-card__section--line">
      <button type="button" class="c-btn c-btn--outline c-btn--small" data-pop-up-open="<?= e("j-review-issue-{$card['id']}") ?>">Review</button>
    </div>
  <?php endif; ?>
</article>
<?php unset($card, $staff, $requestCard, $requestKind, $requestStaff, $requestLabel, $requestValue, $requestAnswer, $requestIcon, $requestWord, $requestLook); ?>
