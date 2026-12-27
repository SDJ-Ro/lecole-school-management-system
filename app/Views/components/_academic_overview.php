<?php
// Academic overview for admin and management. Needs $csrfField
// There is one hidden class editor and one stage editor, and academic.js moves them to the pressed button
$title    = 'Academic Overview';
$subtitle = 'Manage curriculum structure, assessment progress, and term schedules.';
require __DIR__ . '/_page_header.php';
?>

<div class="l-chart-calendar-grid l-chart-calendar-grid--tight">
  <?php if ($chartConfig !== null): ?>
    <?php require __DIR__ . '/_bar_chart.php'; ?>
  <?php endif; ?>
  <?php if ($calendarConfig !== null): ?>
    <?php require __DIR__ . '/calendar/_calendar.php'; ?>
  <?php endif; ?>
</div>

<div class="l-grade-sections">
  <?php ob_start(); ?>
  <?php require __DIR__ . '/_school_year.php'; ?>
  <?php
  $sectionContent = ob_get_clean();
  $sectionId      = 'school-year';
  $sectionTone    = 'sky';
  $sectionIcon    = 'calendar';
  $sectionTitle   = 'Academic Year';
  $sectionButton  = ['label' => 'Edit Dates', 'icon' => 'edit', 'data' => ['pop-up-open' => 'j-term-dates']];
  require __DIR__ . '/_section_box.php';
  ?>

  <?php ob_start(); ?>
  <?php if ($grades === []): ?>
    <div class="c-empty-box"><p class="c-empty-box__text"><?= e(words('No {grades} yet.')) ?></p></div>
  <?php else: ?>
    <div class="l-grade-grid">
      <?php foreach ($grades as $grade): ?>
        <?php require __DIR__ . '/_grade_card.php'; ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php require __DIR__ . '/_grade_class_editor.php'; ?>
  <?php
  $sectionContent = ob_get_clean();
  $sectionId      = 'grades';
  $sectionTone    = 'sky';
  $sectionIcon    = 'graduationCap';
  $sectionTitle   = words('{Grade} & {Class} Structure');
  $sectionButton  = ['label' => 'Add ' . word('grade'), 'data' => ['pop-up-open' => 'j-add-grade']];
  require __DIR__ . '/_section_box.php';
  ?>

  <?php ob_start(); ?>
  <?php if ($stages === []): ?>
    <div class="c-empty-box"><p class="c-empty-box__text">No curriculum stages yet.</p></div>
  <?php endif; ?>
  <div class="l-stage-grid">
    <?php foreach ($stages as $stage): ?>
      <?php
      $curriculumVariant = 'card';
      require __DIR__ . '/_curriculum_card.php';
      ?>
    <?php endforeach; ?>
    <?php
    $curriculumVariant = 'editor';
    require __DIR__ . '/_curriculum_card.php';
    ?>
  </div>
  <?php
  $sectionContent = ob_get_clean();
  $sectionId      = 'curriculum';
  $sectionTone    = 'cherry';
  $sectionIcon    = 'bookOpen';
  $sectionTitle   = words('Curriculum {Subjects}');
  $sectionButton  = ['label' => 'Add Curriculum', 'data' => ['stage-add' => '']];
  require __DIR__ . '/_section_box.php';
  ?>
</div>

<?php // Hidden until academic.js shows one on hover in a teacher picker ?>
<?php foreach ($teachers as $teacher): ?>
  <?php
  $workload = $workloads[$teacher['id']] ?? [];
  require __DIR__ . '/_teacher_workload.php';
  ?>
<?php endforeach; ?>

<?php require __DIR__ . '/_add_grade_pop_up.php'; ?>
<?php require __DIR__ . '/_term_dates_pop_up.php'; ?>
<?php if ($schoolYear['past'] !== []): ?>
  <?php require __DIR__ . '/_past_years_pop_up.php'; ?>
<?php endif; ?>

<?php
unset($grade, $stage, $teacher, $workload);
