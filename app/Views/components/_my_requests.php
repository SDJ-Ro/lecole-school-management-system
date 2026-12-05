<?php
// The requests panel. Needs $requests, $myRequestsVariant, and $myRequestsIssued for students
// It shows the first 3 of each kind, and View All opens the rest
// With nothing to show there is no panel
// Parents can only read it
// Students see the Submit button greyed out once the certificate is issued
$panelAsk     = feature('achievements');
$panelGroups  = ['record' => 'Missing Records', 'copy' => 'Certificate Requests'];
$panelAll     = [...$requests['record'], ...$requests['copy']];
$panelWaiting = count(array_filter($panelAll, fn (array $card): bool => $card['status'] === 'pending'));
?>
<?php if ($panelAsk || $panelAll !== []): ?>
  <aside class="c-card c-my-requests">
    <?php if ($panelAsk): ?>
      <h2 class="c-panel__title c-my-requests__title">Something missing?</h2>
      <?php if ($myRequestsVariant === 'student' && ($myRequestsIssued ?? false)): ?>
        <p class="c-my-requests__text">Your certificate is already issued. If something is missing, please ask the office.</p>
        <button type="button" class="c-btn c-btn--solid c-btn--large c-my-requests__submit" disabled>Submit Missing Record Request</button>
      <?php elseif ($myRequestsVariant === 'student'): ?>
        <p class="c-my-requests__text"><?= e(words("If an achievement or position isn't appearing, send a request: your {Class} {Teacher} or the {teacher} in charge will check it.")) ?></p>
        <button type="button" class="c-btn c-btn--solid c-btn--large c-my-requests__submit" data-pop-up-open="j-missing-record">Submit Missing Record Request</button>
      <?php else: ?>
        <p class="c-my-requests__text">If an achievement or position isn't appearing, your child can send a request from their account.</p>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($panelAll !== []): ?>
      <div class="c-my-requests__head<?= $panelAsk ? ' c-my-requests__head--line' : '' ?>">
        <h2 class="c-panel__title c-my-requests__title"><?= e($myRequestsVariant === 'student' ? 'Your Requests' : 'Requests') ?></h2>
        <?php if ($panelWaiting > 0): ?>
          <span class="c-tag c-tag--round c-tag--<?= e(config('certificates.request_states.pending')[1]) ?>"><?= e("{$panelWaiting} Pending") ?></span>
        <?php endif; ?>
      </div>

      <?php foreach ($panelGroups as $panelKind => $panelHeading): ?>
        <?php if ($requests[$panelKind] !== []): ?>
          <section class="c-my-requests__group">
            <h3 class="c-label c-my-requests__group-title"><?= e($panelHeading) ?></h3>
            <ul class="c-my-requests__list">
              <?php foreach (array_slice($requests[$panelKind], 0, 3) as $panelCard): ?>
                <li class="c-my-requests__row">
                  <span class="c-my-requests__row-title"><?= e($panelCard['title']) ?></span>
                  <span class="c-tag c-tag--round c-tag--<?= e($panelCard['tone']) ?>"><?= e($panelCard['state']) ?></span>
                  <span class="c-my-requests__row-date"><?= e("Sent {$panelCard['sent']}") ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          </section>
        <?php endif; ?>
      <?php endforeach; ?>

      <button type="button" class="c-btn c-btn--outline c-btn--small c-my-requests__all" data-pop-up-open="j-certificate-requests"><?= e('View All (' . count($panelAll) . ')') ?></button>
    <?php endif; ?>
  </aside>

  <?php
  if ($panelAll !== [])
  {
      $requestsStaff = null;
      require __DIR__ . '/_certificate_requests_pop_up.php';
  }
  ?>
<?php endif; ?>
<?php unset($requests, $myRequestsVariant, $myRequestsIssued, $panelAsk, $panelGroups, $panelAll, $panelWaiting, $panelKind, $panelHeading, $panelCard); ?>
