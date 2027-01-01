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
