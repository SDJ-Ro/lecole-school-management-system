<?php
// Shows the two newest unread notifications. View All opens the rest in a pop-up
// Needs $notifications, $currentRole and $csrfField
$notificationList  = $notifications ?? [];
$notificationCount = count($notificationList);
$notificationPill  = "{$notificationCount} new";   // The CSS shows it in capitals
?>
<section class="c-panel c-notifications-card">
  <div class="c-panel__head">
    <h2 class="c-panel__title c-notifications-card__title">
      <span class="c-notifications-card__bell" aria-hidden="true"><?= icon('bell', 18) ?></span>
      <span>Notifications</span>
    </h2>
    <div class="c-notifications-card__actions">
      <span class="c-tag c-tag--round c-tag--cherry"><?= e($notificationPill) ?></span>
      <button type="button" class="c-label c-notifications-card__view-all" data-pop-up-open="j-notifications-pop-up" aria-label="View all notifications">View All</button>
    </div>
  </div>

  <div class="c-notifications-card__list">
    <?php foreach (array_slice($notificationList, 0, 2) as $notification): ?>
      <a class="c-notifications-card__item" href="<?= e($notification['link']) ?>">
        <h3 class="c-notifications-card__item-title"><?= e($notification['title']) ?></h3>
        <p class="c-notifications-card__item-text"><?= e($notification['text']) ?></p>
      </a>
    <?php endforeach; ?>

    <?php if ($notificationCount <= 1): ?>
      <div class="c-notifications-card__empty">
        <h3 class="c-notifications-card__empty-title">Nothing else new</h3>
        <p class="c-notifications-card__empty-text">You are up to date.</p>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php
// The View All pop-up
ob_start();
?>
    <div class="c-notifications-pop-up__header">
      <div class="c-notifications-pop-up__title-group">
        <span class="c-notifications-card__bell" aria-hidden="true"><?= icon('bell', 20) ?></span>
        <h2 class="c-pop-up__title c-notifications-pop-up__title" id="j-notifications-pop-up-title">Notifications</h2>
        <span class="c-tag c-tag--round c-tag--cherry"><?= e($notificationPill) ?></span>
      </div>
      <button type="button" class="c-btn c-btn--close j-pop-up-close" aria-label="Close notifications">
        <?= icon('x', 16) ?>
      </button>
    </div>

    <div class="c-notifications-pop-up__body">
      <div class="c-notifications-card__list">
        <?php foreach ($notificationList as $notification): ?>
          <a class="c-notifications-card__item" href="<?= e($notification['link']) ?>">
            <h3 class="c-notifications-card__item-title"><?= e($notification['title']) ?></h3>
            <p class="c-notifications-card__item-text"><?= e($notification['text']) ?></p>
          </a>
        <?php endforeach; ?>

        <?php if ($notificationCount === 0): ?>
          <p class="c-notifications-pop-up__empty">No new notifications.</p>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($notificationCount > 0): ?>
      <?php // Notices stay unread until the Notice Board is opened. This button clears the rest ?>
      <form class="c-pop-up__footer" method="post" action="<?= e("/{$currentRole}/notifications/read-all") ?>">
        <?= $csrfField ?>
        <button type="submit" class="c-btn c-btn--outline"><?= icon('check', 14) ?>Mark All as Read</button>
      </form>
    <?php endif; ?>
<?php
$popUpContent = ob_get_clean();
$popUpShape   = 'plain';
$popUpId      = 'j-notifications-pop-up';
$popUpVariant = 'notifications';
require __DIR__ . '/_pop_up.php';
unset($notificationList, $notificationCount, $notificationPill, $notification);
?>
