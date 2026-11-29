<?php
// Each tab is a link, so only the chosen tab is drawn
$tabTitle = 'Child Profile';
$styles   = ['page-header', 'panel', 'tabs', 'tag', 'empty-box', 'info-card', 'person-profile',
             'dropdown', 'export-pdf-button', 'record-book', 'academic-section',
             'search-field', 'extracurricular-card', 'extracurricular-hero', 'programme-panel', 'award-card', 'award-page', 'staff-card',
             'squad-roster', 'notice-card', 'calendar/calendar', 'calendar/day-card', 'calendar/day-card-popup',
             'metric-card', 'achievements-timeline', 'form-field', 'danger-zone', 'datepicker', 'leave-school',
             'certificates', 'my-requests', 'certificate-sheet'];
$scripts  = ['dropdown', 'export-pdf', 'record-book', 'academic-section', 'calendar/calendar', 'achievements-timeline', 'datepicker', 'certificate-sheet'];
$grids    = ['child-profile', 'academic', 'filter-bar', 'extracurricular', 'notice', 'metric-cards', 'certificates'];
require dirname(__DIR__) . '/layouts/page_top.php';

$title    = 'Child Profile';
$subtitle = "Welcome back, {$userName}.";
require dirname(__DIR__) . '/components/_page_header.php';
?>
<?php if ($profile === null): ?>
  <div class="c-empty-box">
    <p class="c-empty-box__text"><?= e(words('No {student} is linked to your account yet. Ask the {institution} office to link them.')) ?></p>
  </div>
<?php else: ?>
  <div class="l-child-profile__top">
    <?php
    $header       = $profile['header'];
    $headerOnPage = true;
    require dirname(__DIR__) . '/components/_person_header.php';
    ?>

    <nav class="c-tabs c-tabs--wide" aria-label="Child profile">
      <?php foreach ($tabs as $tabKey => $tabName): ?>
        <a class="c-tabs__tab" href="<?= e(url_with('/parent/child-profile', ['tab' => $tabKey])) ?>" aria-selected="<?= $tab === $tabKey ? 'true' : 'false' ?>"><?= e($tabName) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>

  <?php if ($tab === 'information'): ?>
    <div class="c-card c-person__body">
      <?php
      $sections     = $profile['sections'];
      $infoCardForm = null;   // Parents cannot edit these details
      require dirname(__DIR__) . '/components/_person_sections.php';
      ?>
    </div>
    <?php if ($leaving !== null): ?>
      <div class="l-child-profile__leaving">
        <?php
        $leaveRequest = $leaving['request'];
        $leaveFor     = 'parent';
        $leaveName    = $leaving['name'];
        require dirname(__DIR__) . '/components/_leave_school.php';
        ?>
      </div>
    <?php endif; ?>
  <?php elseif ($tab === 'academics'): ?>
    <?php require dirname(__DIR__) . '/components/_academic_section.php'; ?>
  <?php elseif ($tab === 'clubs'): ?>
    <?php require dirname(__DIR__) . '/components/' . ($programme === null ? '_extracurricular_list.php' : '_student_programme_view.php'); ?>
  <?php elseif ($tab === 'certificate'): ?>
    <div class="l-certificate-own">
      <div class="l-certificate-own__main">
        <?php
        $sheet    = $certificate;
        $sheetFor = 'screen';
        require dirname(__DIR__) . '/components/_certificate_sheet.php';
        ?>
        <div class="c-card c-certificates__note">
          <?= icon('info', 20) ?>
          <?php if ($certificate['status'] === 'issued'): ?>
            <span><?= e("Issued certificate no. {$certificate['number']}.") ?></span>
            <a class="c-btn c-btn--outline c-btn--compact" href="/parent/child-profile/certificate-pdf" target="_blank"><?= icon('printer', 16) ?>Download / Print</a>
          <?php else: ?>
            <span>A <strong>Preview Draft</strong> based on current records: it can be downloaded once the <?= e(strtolower(word('institution'))) ?> issues it.</span>
          <?php endif; ?>
        </div>
      </div>

      <div class="l-certificate-own__side">
        <?php
        $myRequestsVariant = 'parent';
        require dirname(__DIR__) . '/components/_my_requests.php';
        ?>
      </div>
    </div>
  <?php else: ?>
    <div class="l-metric-cards-grid l-metric-cards-grid--four l-metric-cards-grid--tight">
      <?php foreach ($metrics as $card): ?>
        <?php require dirname(__DIR__) . '/components/_metric_card.php'; ?>
      <?php endforeach; ?>
    </div>
    <?php
    $timelineVariant = 'panel';
    require dirname(__DIR__) . '/components/_achievements_timeline.php';
    ?>
  <?php endif; ?>
<?php endif; ?>
<?php
unset($header, $tabKey, $tabName, $sections, $infoCardForm, $card, $timelineVariant, $leaving, $certificate);
require dirname(__DIR__) . '/layouts/page_bottom.php';
