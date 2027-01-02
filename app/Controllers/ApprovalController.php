<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ExtracurricularModel;
use App\Models\LeaveRequestModel;
use App\Models\PermissionModel;
use App\Services\Notify;
use Core\Controller;

// A parent says yes or no before their child joins a club or sport, goes on a trip, or leaves the school
// Leave requests are answered in LeavingController::answer()
class ApprovalController extends Controller
{
    // Each status has a label, a card colour and an icon
    private const STATUSES = [
        'pending'  => ['Awaiting Your Decision', 'sunshine', 'clock'],
        'approved' => ['Approved by You', 'moss', 'checkCircle2'],
        'declined' => ['Declined by You', 'maroon', 'close'],
    ];

    // GET /parent/approvals
    public function index(): void
    {
        $user     = $this->requireRole('parent');
        $status   = array_key_exists($this->queryText('status'), self::STATUSES) ? $this->queryText('status') : 'pending';
        // Only the child being viewed, with leave requests first
        $mine     = fn (array $row): bool => (int) $row['student_id'] === $user['child'];
        $requests = [
            ...array_map([$this, 'leaveCard'], array_filter((new LeaveRequestModel())->forParent($user['id']), $mine)),
            ...array_map([$this, 'tripCard'], (new PermissionModel())->forStudent((int) $user['child'])),
            ...array_map([$this, 'card'], array_filter((new ExtracurricularModel())->forParent($user['id']), $mine)),
        ];
        $tabs     = [];

        foreach (self::STATUSES as $key => [$label, $color, $icon])
        {
            $tabs[] = [
                'label'  => $label,
                'color'  => $color,
                'icon'   => $icon,
                'value'  => count(array_filter($requests, fn (array $request): bool => $request['status'] === $key)),
                'href'   => "/parent/approvals?status={$key}",
                'chosen' => $key === $status,
            ];
        }

        $this->page('parent/approvals', $user, [
            'subtitle' => words('Review consent requests from the {institution} — approve or decline trips, club and sport enrolments and leaving for ')
                . ($this->children($user)[$user['child']] ?? words('your {student}')) . '.',
            'tabs'     => $tabs,
            'status'   => $status,
            'requests' => array_values(array_filter($requests, fn (array $request): bool => $request['status'] === $status)),
        ]);
    }

    // POST /parent/approvals/permission. Answers a trip the viewed child is invited to
    // Only until the reply-by date. After that it is decided in person
    // A second answer replaces the first
    public function answerPermission(): never
    {
        $user   = $this->requireRole('parent');
        $back   = '/parent/approvals';
        $answer = $this->postText('answer', 10);
        $notice = (int) $this->postText('notice', 11);
        $trip   = array_values(array_filter((new PermissionModel())->forStudent((int) ($user['child'] ?? 0)),
            fn (array $row): bool => (int) $row['notice_id'] === $notice))[0] ?? null;

        if ($trip === null || !in_array($answer, ['approve', 'decline'], true))
        {
            $this->refuse('That request isn\'t one for your ' . strtolower(word('student')) . '.', $back, 404);   // Same message for one that never existed
        }

        if ($trip['reply_by'] < date('Y-m-d'))
        {
            $this->refuse('The reply-by date has passed: please speak to the ' . strtolower(word('institution')) . '.', $back, 409);
        }
           
        (new PermissionModel())->answer($notice, (int) $user['child'], (int) $user['id'], $answer === 'approve');
        $this->log($user, 'PERMISSION_ANSWERED', "{$trip['title']} — " . ($answer === 'approve' ? 'yes' : 'no') . ' for ' . ($this->children($user)[$user['child']] ?? ''));
        $this->setFlash('notice', $answer === 'approve' ? 'Permission given.' : 'Permission declined.');
        $this->redirect($back . ($answer === 'approve' ? '?status=approved' : '?status=declined'));
    }

    // No answer by the reply-by date counts as No
    // Until then the parent may change their answer
    private function tripCard(array $row): array
    {
        $day    = fn (string $date): string => date(country('date_format'), strtotime($date));
        $open   = $row['reply_by'] >= date('Y-m-d');
        $status = match ($row['answer'])
        {
            'yes'   => 'approved',
            'no'    => 'declined',
            default => $open ? 'pending' : 'declined',
        };

        return [
            'kind'        => 'Permission',
            'key'         => "trip-{$row['notice_id']}",
            'action'      => '/parent/approvals/permission',
            'fields'      => ['notice' => $row['notice_id']],
            'declineText' => 'Your ' . strtolower(word('student')) . " won't go to {$row['title']}.",
            'status'      => $status,
            'change'      => $open && $row['answer'] !== null,
            'title'       => $row['title'],
            'meta'        => implode(' · ', array_filter([$day($row['trip_on']), $row['place'], $row['cost']])),
            'description' => $row['body'] . ' ' . ($open
                ? 'Reply by ' . $day($row['reply_by']) . ': no answer counts as No.'
                : ($row['answer'] === null ? 'No answer was given by ' . $day($row['reply_by']) . ', so it counts as No.' : 'The reply-by date has passed.')),
            'from'        => $row['author_name'] ?? school('name'),
            'date'        => $day($row['answered_at'] ?? $row['reply_by']),
            'note'        => null,
            'noteLabel'   => '',
        ];
    }

    }
}
