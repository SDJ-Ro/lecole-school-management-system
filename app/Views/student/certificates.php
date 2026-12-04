<?php
$tabTitle = 'Character Certificate';
$styles   = ['page-header', 'panel', 'tag', 'empty-box', 'dropdown', 'form-field', 'certificate-sheet', 'certificates', 'my-requests'];
$scripts  = ['dropdown', 'certificate-sheet', 'file-box', 'missing-record'];
$grids    = ['certificates'];

require dirname(__DIR__) . '/layouts/page_top.php';

$title     = 'Character Certificate';
$subtitle  = words('Review and verify {student} achievements and conduct records.');
$isIssued  = $certificate['status'] === 'issued';
ob_start();
?>
<div class="c-certificates__header-buttons">
  <?php if ($isIssued): ?>
    <a class="c-btn c-btn--outline c-btn--compact" href="/student/certificates/pdf" target="_blank"><?= icon('printer', 16) ?>Download / Print</a>
  <?php else: ?>
    <button type="button" class="c-btn c-btn--outline c-btn--compact" disabled title="Available once issued"><?= icon('printer', 16) ?>Download / Print</button>
  <?php endif; ?>
  <button type="button" class="c-btn c-btn--maroon c-btn--compact" data-pop-up-open="j-certificate-request"><?= icon('fileCheck', 16) ?>Request Character Certificate</button>
</div>
<?php
$headerContent = ob_get_clean();
require dirname(__DIR__) . '/components/_page_header.php';
?>
<div class="l-certificate-own">
  <div class="l-certificate-own__main">
    <?php
    $sheet    = $certificate;
    $sheetFor = 'screen';
    require dirname(__DIR__) . '/components/_certificate_sheet.php';
    ?>
    <p class="c-card c-certificates__note">
      <?= icon('info', 20) ?>
      <?php if ($isIssued): ?>
        <span><?= e("Issued certificate no. {$certificate['number']}. ") ?>Download it and keep a copy: it doesn't change any more.</span>
      <?php else: ?>
        <span>Final certificate will be available once the <?= e(strtolower(word('institution'))) ?> issues it. This document is a <strong>Preview Draft</strong> based on current records.</span>
      <?php endif; ?>
    </p>
  </div>

  <div class="l-certificate-own__side">
    <?php
    $myRequestsVariant = 'student';
    $myRequestsIssued  = $isIssued;
    require dirname(__DIR__) . '/components/_my_requests.php';
    ?>
  </div>
</div>
<?php
require dirname(__DIR__) . '/components/_certificate_request_pop_up.php';

if (feature('achievements'))
{
    require dirname(__DIR__) . '/components/_missing_record_pop_up.php';
}

unset($certificate, $isIssued);
require dirname(__DIR__) . '/layouts/page_bottom.php';
