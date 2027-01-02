<?php
// Leave school box. Needs $leaveRequest, $leaveFor, $leaveName and $csrfField
// With no request, or a declined one, it shows the Danger Zone
// A waiting request is answered by the {parent} on the Approvals page
// Once approved, the account closes on the leaving day
$leave    = $leaveRequest;
$isParent = $leaveFor === 'parent';
$leaveOn  = $leave === null ? '' : date(country('date_format'), strtotime($leave['leaving_on']));
?>
<div class="c-leave-school">
  <?php if (($leave['status'] ?? '') === 'approved'): ?>
    <div class="c-banner c-banner--warning" role="note">
      <?= icon('alertTriangle', 18) ?>
      <p class="c-leave-school__text">
        <strong><?= e(($isParent ? "{$leaveName} leaves" : 'You leave') . " the " . strtolower(word('institution')) . " on {$leaveOn}") ?></strong>
        <?= e("({$leave['reason']}). This account closes that day: download " . (feature('certificates') ? 'the character certificate and ' : '') . 'any documents you need before then.') ?>
      </p>
    </div>
  <?php elseif (($leave['status'] ?? '') === 'parent'): ?>
    <div class="c-banner c-banner--info" role="note">
      <?= icon('clock', 18) ?>
      <p class="c-leave-school__text">
        <?= e($isParent ? "{$leaveName} asked to leave on {$leaveOn} ({$leave['reason']}). Answer it on Approvals." : words("Waiting for your {parent} to approve leaving on ") . "{$leaveOn} ({$leave['reason']}).") ?>
      </p>
      <?php if ($isParent): ?>
        <a class="c-btn c-btn--outline c-btn--small" href="/parent/approvals">Open Approvals</a>
      <?php else: ?>
        <form method="post" action="/student/leaving/cancel" data-question-title="Cancel your leave request?" data-question-button="Cancel Request"
              data-question-text="<?= e(words('Your {parent} will no longer be asked.')) ?>">
          <?= $csrfField ?>
          <input type="hidden" name="id" value="<?= e($leave['id']) ?>">
          <button type="submit" class="c-btn c-btn--outline c-btn--small">Cancel Request</button>
        </form>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <?php if (($leave['status'] ?? '') === 'declined'): ?>
      <div class="c-banner c-banner--error" role="note">
        <?= icon('message', 18) ?>
        <p class="c-leave-school__text"><?= e(words('Leaving on ') . "{$leaveOn} was declined" . ($leave['parent_note'] ? ": {$leave['parent_note']}" : '.')) ?></p>
      </div>
    <?php endif; ?>
    <?php
    $dangerZone = [
        'text'   => words($isParent
            ? 'Tell the {institution} your child is leaving: the date and why. Their records are kept; the account closes on that day.'
            : 'Ask to leave the {institution}: your {parent} approves it first. Your records are kept; the account closes on that day.'),
        'button' => 'Leave ' . word('institution'),
        'popUp'  => 'j-leave-school',
    ];
    require __DIR__ . '/_danger_zone.php';
    ?>
  <?php endif; ?>
</div>

<?php if (!in_array($leave['status'] ?? '', ['approved', 'parent'], true)): ?>
  <?php ob_start(); ?>
  <form class="c-pop-up__form" method="post" action="<?= e($isParent ? '/parent/leaving' : '/student/leaving') ?>">
    <?= $csrfField ?>
    <div class="c-pop-up__body">
      <div class="c-field-pair">
        <div class="c-field">
          <span class="c-label c-field__label">Leaving Date <span class="c-field__required c-field__required--terracotta">*</span></span>
          <?php
          $datepickerId  = 'j-leave-school-date';
          $name          = 'date';
          $selectedValue = '';
          $placeholder   = 'Select date';
          $tone          = 'maroon';
          $minDate       = date('Y-m-d', strtotime('+1 day'));
          $maxDate       = date('Y-m-d', strtotime('+' . config('leaving.latest_days') . ' days'));
          require __DIR__ . '/_datepicker.php';
          ?>
        </div>
        <div class="c-field">
          <span class="c-label c-field__label">Reason <span class="c-field__required c-field__required--terracotta">*</span></span>
          <?php
          $dropdownId    = 'j-leave-school-reason';
          $dropdownLabel = 'Reason';
          $name          = 'reason';
          $options       = config('leaving.reasons');
          $placeholder   = 'Select a reason…';
          $required      = 'Please select a reason.';
          require __DIR__ . '/_dropdown.php';
          ?>
        </div>
      </div>

      <label class="c-field">
        <span class="c-label c-field__label">Note</span>
        <textarea class="c-field__input c-field__input--area" name="note" rows="3" maxlength="500"
                  placeholder="<?= e(words('Anything the {institution} should know (optional)…')) ?>"></textarea>
      </label>

      <p class="c-banner c-banner--info"><?= icon('info', 16) ?>
        <span><?= e($isParent
            ? words('The {class} {teacher}, the {teachers} in charge and the {institution} office are told at once.')
            : words('Your {parent} approves it first; then your {class} {teacher} and the {institution} office are told.')) ?></span>
      </p>
    </div>

    <div class="c-pop-up__footer">
      <button type="button" class="c-btn c-btn--outline j-pop-up-close">Cancel</button>
      <button type="submit" class="c-btn c-btn--maroon"><?= e($isParent ? 'Save Leaving Date' : 'Send Request') ?></button>
    </div>
  </form>
  <?php
  $popUpContent     = ob_get_clean();
  $popUpId          = 'j-leave-school';
  $popUpSize        = 'wide';
  $popUpIcon        = 'logOut';
  $popUpEyebrow     = words($isParent ? '{Parent} Portal · Leave {Institution}' : '{Student} Portal · Leave {Institution}');
  $popUpTitle       = 'Leave ' . word('institution');
  $popUpDescription = $isParent ? "When {$leaveName} leaves, and why." : 'When you leave, and why.';
  require __DIR__ . '/_pop_up.php';
  ?>
<?php endif; ?>
<?php unset($leave, $isParent, $leaveOn, $leaveRequest, $leaveFor, $leaveName); ?>
