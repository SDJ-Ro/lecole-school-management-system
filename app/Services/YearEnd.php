<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Assignments;
use App\Models\AuditLog;
use App\Models\ClassModel;
use App\Models\ExtracurricularModel;
use App\Models\SchoolYear;
use App\Models\TermMarkModel;

// Starts the new school year. It runs by itself before every page, so there is no button.
// On the first day every student moves up once, for example from 8-A to 9-A.
// A student who is held back stays in the same grade, and the last grade graduates.
// A class may end up too full. Staff fix that by hand afterwards.
final class YearEnd
{
    public static function runIfDue(): void
    {
        try
        {
            self::fillDates();
            self::startYear();
            self::endLeaversMemberships();
        }
        catch (\Throwable $error)
        {
            error_log('Year-end: ' . $error->getMessage());   // Nothing was saved, so the next page tries again
        }
    }

    // Fills in the usual term dates if nobody typed them, so the new year still starts
    private static function fillDates(): void
    {
        $years = new SchoolYear();
        $next  = $years->current() + 1;
        $ends  = $years->lastDay($next - 1);

        if ($ends === null || $ends >= date('Y-m-d') || $years->terms($next) !== [])
        {
            return;
        }

        $years->saveTerms([$next => self::usualTerms($next)], true);
        (new AuditLog())->record('TERM_DATES_FILLED', null, 'system', "{$next}: from the usual dates (nobody had typed them)");
    }

    // Ended memberships are kept, because the leaving certificate lists them
    private static function endLeaversMemberships(): void
    {
        $programmes = new ExtracurricularModel();

        foreach ($programmes->membersWhoLeft() as $studentId)
        {
            $programmes->endMemberships(null, $studentId, 'left_school', null);
        }
    }

    public static function usualTerms(int $year): array
    {
        $terms = [];

        foreach (config('white_label.academic.usual_terms') as $index => [$starts, $ends])
        {
            $terms[$index + 1] = ['starts_on' => "{$year}-{$starts}", 'ends_on' => "{$year}-{$ends}"];
        }

        return $terms;
    }

    private static function startYear(): void
    {
        $assignments = new Assignments();
        $year        = (new SchoolYear())->current();

        if ($assignments->yearStarted($year))
        {
            return;
        }

        $counts = [];
        $done   = $assignments->startYear($year, function () use ($assignments, $year, &$counts): array
        {
            return $counts = self::moveUp($assignments, $year - 1);
        });

        if ($done)
        {
            (new AuditLog())->record('YEAR_STARTED', null, 'system', "{$year}: {$counts['promoted']} moved up, {$counts['held_back']} held back, "
                . "{$counts['graduated']} graduated");
        }
    }

    private static function moveUp(Assignments $assignments, int $from): array
    {
        $averages = (new TermMarkModel())->yearAverages($from);
        $mark     = rule('no_promotion.average', $from);   // A changed mark only counts from the next year
        $last     = (int) config('white_label.academic.grade_numbers.last');
        $counts   = ['promoted' => 0, 'held_back' => 0, 'graduated' => 0];
        $news     = [];   // Each message with the students who get it

        foreach ($assignments->continuingStudents($from) as $student)
        {
            $grade   = (int) $student['grade_number'];
            $section = class_section($grade, $student['class_name']);
            $held    = isset($averages[$student['student_id']]) && $averages[$student['student_id']] < $mark;

            if (!$held && $grade >= $last)
            {
                // A graduate gets no class next year. Their account closes later.
                (new ExtracurricularModel())->endMemberships(null, (int) $student['student_id'], 'left_school', null);
                $counts['graduated']++;
                $news['Congratulations on graduating!'][] = (int) $student['student_id'];
                continue;
            }

            $assignments->placeStudent((int) $student['student_id'], self::classFor($held ? $grade : $grade + 1, $section));
            $counts[$held ? 'held_back' : 'promoted']++;
            $news[$held ? 'The new year has started: ' . grade_name($grade) . ' again this year.' : 'The new year has started: welcome to ' . grade_name($grade + 1) . '!'][]
                = (int) $student['student_id'];
        }

        $assignments->carryOverTeachers($from);

        foreach ($news as $text => $students)
        {
            Notify::students($students, $text, 'marks');
        }

        return $counts;
    }

    // Picks the class with the same letter, or else the one with the most free places.
    // If the grade has no classes, a new one is made.
    // The free places already count the students placed so far in this year change.
    private static function classFor(int $gradeNumber, string $section): int
    {
        $classes = new ClassModel();
        $grade   = array_values(array_filter($classes->grades(), fn (array $row): bool => (int) $row['number'] === $gradeNumber))[0] ?? null;

        if ($grade === null)
        {
            $classes->addGrade($gradeNumber);

            return self::classFor($gradeNumber, $section);
        }

        if ($grade['classes'] === [])
        {
            return $classes->saveClass(null, (int) $grade['id'], class_name($gradeNumber, $section), (int) config('white_label.academic.class_size.max'), null);
        }

        $same = array_filter($grade['classes'], fn (array $class): bool => $class['name'] === class_name($gradeNumber, $section));

        if ($same !== [])
        {
            return (int) reset($same)['id'];
        }

        usort($grade['classes'], fn (array $a, array $b): int => ($b['capacity'] - $b['students']) <=> ($a['capacity'] - $a['students']));

        return (int) $grade['classes'][0]['id'];
    }
}
