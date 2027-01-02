<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AchievementModel;

// Checks run on every achievement save.
// An achievement can't be dated before the student joined.
// The same title on the same day is refused, so two people don't record one medal twice.
final class AchievementChecks
{
    // $exceptId is the achievement being edited, or null for a new one
    public static function problem(array $studentIds, string $title, string $date, ?int $exceptId = null): ?string
    {
        $achievements = new AchievementModel();
        $late         = $achievements->admittedAfter($studentIds, $date);

        if ($late !== [])
        {
            return implode(', ', $late) . ' joined the ' . strtolower(word('institution')) . ' after this date. An achievement can\'t be dated before that.';
        }

        $same = $achievements->sameAs($studentIds, $title, $date, $exceptId);

        if ($same !== [])
        {
            $who = array_map(fn (array $row): string => $row['name'] . ($row['recorded_by'] === null ? '' : " (recorded by {$row['recorded_by']})"), $same);

            return 'Already recorded: "' . $title . '" on this date for ' . implode(', ', $who) . '.';
        }

        return null;
    }
}
