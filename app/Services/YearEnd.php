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
