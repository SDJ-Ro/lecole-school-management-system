<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AchievementModel;
use App\Models\CertificateModel;
use App\Models\LeaveRequestModel;
use App\Models\MissingRecordModel;
use App\Models\PeopleModel;
use App\Models\SchoolYear;

// A draft section uses the wording management saved, or is built from the records.
// Only management writes the Conduct section.
// Finalise saves the sections and details, so an issued certificate never changes.
// A graduating certificate can be finalised once the year's last term ends. A leaving one can be finalised any time.
final class CertificateDraft
{
    // Returns null when the account isn't a student
    public static function of(int $studentId): ?array
    {
        $person = (new PeopleModel())->find($studentId);

        if ($person === null || $person['role'] !== 'student')
        {
            return null;
        }

        $years   = new SchoolYear();
        $row     = (new CertificateModel())->find($studentId);
        $latest  = (new LeaveRequestModel())->latest($studentId);
        $leaving = ($latest['status'] ?? '') === 'approved' ? $latest : null;
        $issued  = ($row['status'] ?? 'draft') === 'issued';
        $built   = null;
        $class   = $person['class_name'] ?? '—';
        $pathway = match (true)
        {
            $leaving !== null                                                                        => 'leaving',
            (int) $person['grade_number'] === (int) config('white_label.academic.grade_numbers.last') => 'graduating',
            default                                                                                  => null,
        };

        $certificate = [
            'studentId'    => $studentId,
            'id'           => $person['code'],
            'name'         => $person['full_name'],
            'withInitials' => self::withInitials($person['full_name']),
            'class'        => $class,
            'cohort'       => $class . ($pathway === null ? '' : ' · ' . config("certificates.pathways.{$pathway}")[0]),
            'pathway'      => $pathway,
            'status'       => $issued ? 'issued' : 'draft',
            'period'       => self::period($person['admission_date'], $leaving['leaving_on'] ?? ($issued ? $row['issued_at'] : null)),
            'issuedOn'     => $issued ? $row['issued_at'] : null,
            'number'       => $issued ? "{$person['code']}/{$row['issue_number']}" : null,
            'issuePeriod'  => self::period($person['admission_date'], $leaving['leaving_on'] ?? date('Y-m-d')),   // The period Finalise saves
            'finaliseFrom' => !$issued && $pathway === 'graduating' ? $years->lastDay($years->current()) : null,
            'leaving'      => $leaving,
            'left'         => $person['activation_status'] === 'INACTIVE' || ($leaving !== null && $leaving['leaving_on'] <= date('Y-m-d')),
            'row'          => $row,
            'waitingPoints' => array_fill_keys(array_keys(config('certificates.sections')), []),
        ];

        // An issued certificate with no saved text shows the text built from the records
        foreach (array_keys(config('certificates.sections')) as $section)
        {
            $certificate[$section]           = $row[$section] ?? ($built ??= self::sections($studentId))[$section];
            $certificate['edited'][$section] = !$issued && ($row[$section] ?? null) !== null;
        }

        // Some issued certificates have no saved details, so they show the current ones
        if ($issued && $row['details'] !== null)
        {
            $certificate = array_replace($certificate, $row['details']);
        }

        // Pending missing record requests show as "Pending Review" in their section
        foreach ($issued ? [] : (new MissingRecordModel())->ofStudent($studentId) as $request)
        {
            if ($request['status'] === 'pending')
            {
                $certificate['waitingPoints'][config("achievements.request_types.{$request['record_type']}.section", 'activities')][] = $request['title'];
            }
        }

        return $certificate;
    }

    public static function sections(int $studentId): array
    {
        $academic   = array_column(RecordBook::yearAwards(feature('term_marks') ? RecordBook::forStudent($studentId) : []), 'title');
        $activities = [];

        $people = new PeopleModel();

        foreach (feature('extracurricular') ? $people->memberships($studentId) : [] as $membership)
        {
            if ($membership['status'] === 'member')
            {
                $activities[] = $membership['name'] . ($membership['position'] === null ? '' : " — {$membership['position']}")
                    . ' (' . self::period($membership['joined_on'], null) . ')';
            }
        }

        foreach (feature('extracurricular') ? $people->pastMemberships($studentId) : [] as $past)
        {
            $activities[] = "{$past['name']} (" . self::period($past['from_on'], $past['to_on']) . ')';
        }

        foreach (feature('achievements') ? (new AchievementModel())->ofStudent($studentId) : [] as $achievement)
        {
            $result = $achievement['result'] === null ? '' : "{$achievement['result']}, ";
            $point  = "{$achievement['title']} ({$result}" . substr($achievement['achieved_on'], 0, 4) . ')';

            if (AchievementTimeline::groupOf($achievement) === 'academic')
            {
                $academic[] = $point;
            }
            else
            {
                $activities[] = $point;
            }
        }

        return ['academic' => $academic, 'activities' => $activities, 'conduct' => []];
    }

    // On an issued certificate the period ends on the leaving date or today, not "present"
    public static function details(array $certificate): array
    {
        return ['period' => $certificate['issuePeriod']]
            + array_intersect_key($certificate, array_flip(['name', 'withInitials', 'class', 'cohort', 'pathway']));
    }

    // Turns "Ann Mary Smith" into "A. M. Smith"
    private static function withInitials(string $name): string
    {
        $parts = explode(' ', trim($name));
        $last  = array_pop($parts);

        return implode('', array_map(fn (string $part): string => mb_substr($part, 0, 1) . '. ', $parts)) . $last;
    }

    // A null $to means "present"
    private static function period(?string $from, ?string $to): string
    {
        $month = fn (string $date): string => date(country('month_format'), strtotime($date));

        return ($from === null ? '—' : $month($from)) . ' – ' . ($to === null ? 'present' : $month($to));
    }
}
