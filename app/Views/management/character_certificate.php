<?php
$tabTitle = 'Character Certificates';
$styles   = ['page-header', 'search-field', 'tabs', 'panel', 'tag', 'empty-box', 'form-field', 'certificate-card', 'certificate-sheet', 'certificates'];
$scripts  = ['certificate-sheet'];
$grids    = ['filter-bar', 'certificates'];

if (!empty($reviews))   // Needed by the Review Issue pop-ups
{
    $styles  = [...$styles, 'dropdown', 'datepicker', 'record-achievement', 'evidence-preview'];
    $scripts = [...$scripts, 'dropdown', 'datepicker'];
}

require dirname(__DIR__) . '/layouts/page_top.php';

$title    = 'Character Certificates';
$subtitle = words('Review, refine, and issue official character certificates for {students} who are leaving or graduating.');
require dirname(__DIR__) . '/components/_page_header.php';
$listUrl = "/{$role}/character-certificate";
?>
<?php if ($certificate === null): ?>
  <?php
  // Link to this list with one filter changed. Empty filters are left out.
  $certificatesLink = fn (array $change): string => $listUrl . '?' . http_build_query(array_filter($change + $filters));
  $statusNames      = config('certificates.statuses');
  ?>
  <div class="l-certificates">
    <?php if ($closingWaiting > 0): ?>
      <p class="c-banner c-banner--warning c-closing-banner"><?= icon('alertTriangle', 16) ?>
        <span class="c-closing-banner__text"><?= e("{$closingWaiting} leaving with things waiting: finish them before their accounts close.") ?></span>
      </p>
    <?php endif; ?>
    <div class="l-filter-bar">
      <form class="l-filter-bar__search" method="get" action="<?= e($listUrl) ?>" role="search">
        <label class="c-search">
          <?= icon('search', 16) ?>
          <input type="search" class="c-search__input" name="q" value="<?= e($filters['q']) ?>" placeholder="Search name, ID, or class…" aria-label="Search certificates">
        </label>
        <?php foreach (['status', 'pathway'] as $certificatesFilter): ?>
          <?php if ($filters[$certificatesFilter] !== ''): ?>
            <input type="hidden" name="<?= e($certificatesFilter) ?>" value="<?= e($filters[$certificatesFilter]) ?>">
          <?php endif; ?>
        <?php endforeach; ?>
      </form>

      <div class="l-filter-bar__selects">
        <nav class="c-tabs" aria-label="Certificate status">
          <?php foreach (['' => 'All Certificates'] + array_map(fn (array $status): string => $status[0], $statusNames) as $statusKey => $statusName): ?>
            <a class="c-tabs__tab" href="<?= e($certificatesLink(['status' => $statusKey])) ?>" aria-selected="<?= $filters['status'] === $statusKey ? 'true' : 'false' ?>">
              <?= e($statusName) ?> <span class="c-tabs__count"><?= e($counts[$statusKey]) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
      </div>
    </div>

    <div class="l-certificates__pathways">
      <nav class="c-tabs" aria-label="Pathway">
        <?php foreach (['' => 'All'] + array_map(fn (array $pathway): string => $pathway[0], config('certificates.pathways')) as $pathwayKey => $pathwayName): ?>
          <a class="c-tabs__tab" href="<?= e($certificatesLink(['pathway' => $pathwayKey])) ?>" aria-selected="<?= $filters['pathway'] === $pathwayKey ? 'true' : 'false' ?>"><?= e($pathwayName) ?></a>
        <?php endforeach; ?>
      </nav>
    </div>

    <?php
    $certificateGroups = [
        'draft'  => ['alertCircle', 'Certificates needing review', 'Pending Review'],
        'issued' => ['shieldCheck', 'Verified Certificates', 'Verified'],
        'left'   => ['logOut', 'Already Left', 'Left'],
    ];
    ?>
    <?php foreach ($certificateGroups as $groupKey => [$groupIcon, $groupTitle, $groupCount]): ?>
      <?php if ($groups[$groupKey] !== []): ?>
        <section class="l-certificates__group">
          <div class="c-certificates__group-head">
            <h2 class="c-certificates__group-title<?= $groupKey === 'draft' ? ' c-certificates__group-title--pending' : '' ?>"><?= icon($groupIcon, 18) ?><?= e($groupTitle) ?></h2>
            <span class="c-chip c-chip--round c-certificates__group-count--<?= e($groupKey) ?>"><?= e(count($groups[$groupKey]) . " {$groupCount}") ?></span>
          </div>
          <div class="l-certificates-grid">
            <?php foreach ($groups[$groupKey] as $certificateCard): ?>
              <?php
              $certificateCardLink = $listUrl;
              require dirname(__DIR__) . '/components/_certificate_card.php';
              ?>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>
    <?php endforeach; ?>

    <?php if (array_merge(...array_values($groups)) === []): ?>
      <div class="c-empty-box">
        <p class="c-empty-box__text"><?= e($counts[''] === 0 ? words('No {students} are graduating or leaving yet.') : 'No certificates match your search or filters.') ?></p>
      </div>
    <?php endif; ?>
  </div>
<?php else: ?>
  <?php
  [$statusName, $statusTone] = config("certificates.statuses.{$certificate['status']}");
  $isIssued   = $certificate['status'] === 'issued';
  $studentKey = ['student' => $certificate['id']];
  ?>
  <div class="l-certificates">
    <div class="l-certificates__toolbar">
      <a class="c-btn c-btn--back" href="<?= e($listUrl) ?>"><?= icon('chevronLeft', 16) ?><span>Back</span></a>
      <a class="c-btn c-btn--solid c-btn--compact" href="<?= e("{$listUrl}/pdf?" . http_build_query($studentKey)) ?>" target="_blank">
        <?= icon('printer', 14) ?><?= $isIssued ? 'Print Certificate' : 'Print Draft' ?>
      </a>
    </div>

    <section class="c-certificate-panel">
      <header class="c-certificate-panel__head">
        <div class="c-certificate-panel__who">
          <span class="c-avatar c-avatar--medium"><?= e(initials($certificate['name'])) ?></span>
          <div>
            <h2 class="c-certificate-panel__name"><?= e($certificate['name']) ?> <span class="c-tag c-tag--round c-tag--<?= e($statusTone) ?>"><?= e($statusName) ?></span></h2>
            <p class="c-certificate-panel__line"><?= e("{$certificate['id']} · {$certificate['cohort']}") ?></p>
          </div>
        </div>
        <div class="c-control-row">
          <button type="button" class="c-btn c-btn--sky c-btn--compact c-certificate-panel__requests" data-pop-up-open="j-certificate-requests">
            <?= icon('message', 14) ?><?= e(words('{Student} Requests')) ?>
            <?php if ($waitingCount > 0): ?>
              <span class="c-certificate-panel__count"><?= e($waitingCount) ?></span>
            <?php endif; ?>
          </button>
          <?php if (!$isIssued): ?>
            <button type="button" class="c-btn c-btn--outline c-btn--compact j-certificate-edit" aria-pressed="false">
              <?= icon('edit', 14) ?><span class="j-certificate-edit-label">Edit Wording</span>
            </button>
            <form method="post" action="<?= e("{$listUrl}/finalise") ?>" data-question-title="Issue this certificate?" data-question-icon="send" data-question-tone="success"
                  data-question-button="Finalise" data-question-text="<?= e(words('Its words are frozen and numbered; the {student} and their {parents} can download it.')) ?>">
              <?= $csrfField ?>
              <input type="hidden" name="student" value="<?= e($certificate['id']) ?>">
              <?php if ($certificate['finaliseFrom'] !== null && $certificate['finaliseFrom'] > date('Y-m-d')): ?>
                <button type="submit" class="c-btn c-btn--maroon c-btn--compact" disabled
                        title="<?= e('Graduating: from ' . date(country('date_format'), strtotime($certificate['finaliseFrom']))) ?>"><?= icon('send', 14) ?>Finalise</button>
              <?php else: ?>
                <button type="submit" class="c-btn c-btn--maroon c-btn--compact"><?= icon('send', 14) ?>Finalise</button>
              <?php endif; ?>
            </form>
          <?php else: ?>
            <form method="post" action="<?= e("{$listUrl}/reopen") ?>" data-question-title="Reopen this certificate?" data-question-icon="edit" data-question-tone="warning"
                  data-question-button="Reopen" data-question-text="It goes back to a draft; finalising it again gives it the next number.">
              <?= $csrfField ?>
              <input type="hidden" name="student" value="<?= e($certificate['id']) ?>">
              <button type="submit" class="c-btn c-btn--outline c-btn--compact"><?= icon('edit', 14) ?>Reopen</button>
            </form>
          <?php endif; ?>
        </div>
      </header>

      <div class="c-certificate-panel__paper">
        <?php
        $sheet         = $certificate;
        $sheetFor      = 'screen';
        $sheetEditable = !$isIssued;
        require dirname(__DIR__) . '/components/_certificate_sheet.php';
        ?>
      </div>
    </section>

    <?php // Not hidden, because unsaved-changes.js only watches forms that are on the page ?>
    <form id="j-certificate-wording" method="post" action="<?= e("{$listUrl}/wording") ?>" data-warn-unsaved>
      <?= $csrfField ?>
      <input type="hidden" name="student" value="<?= e($certificate['id']) ?>">
    </form>

    <?php if ($comments !== []): ?>
      <section class="c-card c-certificates__activity">
        <h2 class="c-panel__title"><?= e(words('Comments over the Years')) ?></h2>
        <?php
        $activityItems = $comments;
        $activityWords = true;
        require dirname(__DIR__) . '/components/_activity_list.php';
        ?>
      </section>
    <?php endif; ?>

    <?php if ($activity !== []): ?>
      <section class="c-card c-certificates__activity">
        <h2 class="c-panel__title">Certificate Activity</h2>
        <?php
        $activityItems = $activity;
        require dirname(__DIR__) . '/components/_activity_list.php';
        ?>
      </section>
    <?php endif; ?>
  </div>
  <?php require dirname(__DIR__) . '/components/_certificate_requests_pop_up.php'; ?>
  <?php foreach ($reviews as $review): ?>
    <?php
    $recordVariant = 'review';
    $recordStudent = $reviewStudent;
    $recordValues  = $review;
    $recordRole    = $role;
    require dirname(__DIR__) . '/components/_record_achievement_pop_up.php';
    ?>
  <?php endforeach; ?>
<?php endif; ?>
<?php
unset($certificate, $filters, $counts, $groups, $certificatesLink, $statusNames, $certificatesFilter, $statusKey, $statusName, $statusTone,
    $pathwayKey, $pathwayName, $certificateGroups, $groupKey, $groupIcon, $groupTitle, $groupCount, $listUrl, $isIssued, $studentKey,
    $comments, $activity, $waitingCount, $reviews, $reviewStudent, $review);
require dirname(__DIR__) . '/layouts/page_bottom.php';
