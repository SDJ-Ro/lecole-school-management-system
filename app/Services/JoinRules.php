<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SchoolYear;
use DateTime;

// Who may ask to join a club or sport. Both the cards and the save check here.
final class JoinRules
{
    // Worked out once per page, because it is needed for every member
    private static ?DateTime $cutoff = null;

    // The age group comes from the student's age on this school year's cut-off day
    public static function ageGroup(?string $dateOfBirth): ?string
    {
        if ($dateOfBirth === null)
        {
            return null;
        }

        self::$cutoff ??= new DateTime((new SchoolYear())->current() . '-' . rule('age_cutoff'));
        $age            = (new DateTime($dateOfBirth))->diff(self::$cutoff)->y;

        foreach (config('extracurricular.age_groups') as $group => $under)
        {
            if ($under === null || $age < $under)
            {
                return $group;
            }
        }

        return null;
    }

    // Returns null if they may ask to join.
    // $birthdays are the members' dates of birth. Only members count toward the limit.
    public static function whyNot(array $programme, array $student, ?array $watch, array $birthdays): ?string
    {
        $full = self::isFull($programme, $student, $birthdays);

        return match (true)
        {
            $programme['archived_at'] !== null                                          => 'Archived',
            $programme['review'] !== 'approved'                                         => 'Waiting for approval',
            !$programme['is_open']                                                      => 'Intake closed',
            $programme['open_to'] === 'boys' && $student['gender'] !== 'Male'          => 'Boys only',
            $programme['open_to'] === 'girls' && $student['gender'] !== 'Female'       => 'Girls only',
            $programme['lowest_grade'] !== null && ($student['grade_number'] ?? 0) < $programme['lowest_grade'] => 'From ' . grade_name((int) $programme['lowest_grade']),
            $full !== null                                                              => $full,
            ($watch['locked'] ?? false)                                                 => 'Academic Watch',
            default                                                                     => null,
        };
    }

    // Without age groups the whole club counts toward the limit. Accepting a member checks this again.
    public static function isFull(array $programme, array $student, array $birthdays): ?string
    {
        $group = $programme['uses_age_groups'] ? self::ageGroup($student['date_of_birth']) : null;
        $limit = $programme['age_group_limit'] ?? rule('age_group_limit');
        $taken = $group === null ? count($birthdays) : count(array_filter($birthdays, fn (?string $birthday): bool => self::ageGroup($birthday) === $group));

        return $taken < $limit ? null : 'Full' . ($group !== null ? " ({$group})" : '');
    }
}
