<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CertificateModel;
use App\Models\LeaveRequestModel;
use App\Models\PeopleModel;
use App\Models\SchoolYear;
use App\Models\TermMarkModel;

// Closes the accounts of students who leave or graduate.
// The closing day is worked out from saved data each time, so a changed leave takes effect at once.
// If an admin switches a closed account back on, it stays an ordinary account.
// A parent's account closes with their last child's.
final class AccountClosing
{
    private static array $known = [];   // Each student is worked out once per page
    private static bool $checked = false;

    // Returns null when the student is staying. If they both leave and graduate, the earlier date wins.
    public static function forStudent(int $studentId): ?array
    {
        if (!array_key_exists($studentId, self::$known))
        {
            self::$known[$studentId] = self::work($studentId);
        }

        return self::$known[$studentId];
    }

    // Runs on every signed-in page, so it only reads certificates issued long enough ago
    public static function closeDue(): void
    {
        if (self::$checked)
        {
            return;
        }

        self::$checked = true;
        $today  = date('Y-m-d');
        $people = new PeopleModel();

        foreach ($people->closingDue(date('Y-m-d', strtotime('-' . rule('closing.after_issue_days') . ' days'))) as $studentId)
        {
            $closes = self::forStudent($studentId)['closes_on'] ?? null;

            if ($closes === null || $closes > $today)
            {
                continue;
            }

            $alsoChanged = $people->close($studentId, $closes);
            unset(self::$known[$studentId]);
            (new AuditLog())->record('ACCOUNT_CLOSED', $studentId, 'system', 'Left the ' . strtolower(word('institution'))
                . ($alsoChanged === [] ? '' : ' + ' . implode(', ', $alsoChanged)));
        }
    }

    // The "your account closes" banner. A parent sees it for the child they are viewing.
    public static function banner(array $user): ?array
    {
        $own     = $user['role'] === 'student';
        $student = $own ? (int) $user['id'] : (int) ($user['child'] ?? 0);
        $leaving = $user['role'] === 'student' || $user['role'] === 'parent' ? self::forStudent($student) : null;

        if ($leaving === null || $leaving['from'] > date('Y-m-d'))
        {
            return null;
        }

        $date  = fn (string $day): string => date(country('date_format'), strtotime($day));
        $whose = $own ? 'Your account' : ((new PeopleModel())->childrenOf((int) $user['id'])[$student] ?? '') . "'s account";
        $text  = $leaving['closes_on'] === null
            ? "{$whose} closes " . rule('closing.after_issue_days') . " days after the certificate is issued (at the earliest {$date($leaving['earliest'])})."
            : "{$whose} closes on {$date($leaving['closes_on'])} — download the certificate and anything you need before then.";

        if (!$own && self::lastChild((int) $user['id']))
        {
            $text .= ' Your own account closes with it.';
        }

        return [
            'text'     => $text,
            'red'      => $leaving['closes_on'] !== null && $leaving['closes_on'] <= date('Y-m-d', strtotime('+' . rule('closing.red_days') . ' days')),
            'download' => $leaving['closes_on'] === null ? null : ($own ? '/student/certificates/pdf' : '/parent/child-profile/certificate-pdf'),
        ];
    }

    // Leave has started but the certificate is not issued or a request is still waiting
    public static function waitingBeforeClosing(array $row): bool
    {
        $waiting = ($row['status'] ?? 'draft') !== 'issued' || $row['waiting_requests'] > 0 || $row['waiting_records'] > 0;
        $leaving = self::forStudent((int) $row['id']);

        return $waiting && $leaving !== null && $leaving['from'] <= date('Y-m-d');
    }

    private static function work(int $studentId): ?array
    {
        // Already closed once, so an admin switched it back on
        if ((new PeopleModel())->closedDay($studentId) !== null)
        {
            return null;
        }

        $choices = [];
        $leave   = (new LeaveRequestModel())->latest($studentId);

        if ($leave !== null && $leave['status'] === 'approved')
        {
            $choices[] = ['why' => 'leaving', 'from' => substr((string) ($leave['answered_at'] ?? $leave['created_at']), 0, 10),
                          'earliest' => self::plusDays($leave['leaving_on'], rule('closing.leaver_days'))];
        }

        $lastDay = self::graduationDay($studentId);

        if ($lastDay !== null)
        {
            $choices[] = ['why' => 'graduating', 'from' => $lastDay, 'earliest' => self::plusDays($lastDay, rule('closing.graduate_days'))];
        }

        if ($choices === [])
        {
            return null;
        }

        usort($choices, fn (array $a, array $b): int => $a['earliest'] <=> $b['earliest']);
        $leaving     = $choices[0];
        $certificate = (new CertificateModel())->find($studentId);
        $issued      = ($certificate['status'] ?? '') === 'issued' ? substr((string) $certificate['issued_at'], 0, 10) : null;

        return $leaving + ['closes_on' => $issued === null ? null : max($leaving['earliest'], self::plusDays($issued, rule('closing.after_issue_days')))];
    }

    // Returns null when the student is not in the last grade or is held back
    private static function graduationDay(int $studentId): ?string
    {
        $years = (new TermMarkModel())->yearsOf($studentId);
        $last  = end($years);

        if ($last === false || (int) $last['grade_number'] < (int) config('white_label.academic.grade_numbers.last'))
        {
            return null;
        }

        $year    = (int) $last['year'];
        $average = (new TermMarkModel())->yearAverages($year)[$studentId] ?? null;

        if ($average !== null && $average < rule('no_promotion.average', $year))
        {
            return null;
        }

        return (new SchoolYear())->lastDay($year);
    }

    private static function lastChild(int $parentId): bool
    {
        return (new PeopleModel())->activeChildren($parentId) <= 1;
    }

    private static function plusDays(string $day, int $days): string
    {
        return date('Y-m-d', strtotime("{$day} +{$days} days"));
    }
}
