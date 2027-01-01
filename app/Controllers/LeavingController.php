<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\LeaveRequestModel;
use App\Models\PeopleModel;
use App\Models\SchoolYear;
use App\Services\Notify;
use Core\Controller;
use Core\Validator;

// Leave School
// A student's request waits for their parent to answer it on Approvals
// A parent's own request is approved straight away
// The account is switched off on the leaving day, and nothing is ever deleted
class LeavingController extends Controller
{
    // POST /student/leaving
    public function ask(): never
    {
        $user     = $this->requireRole('student');
        $back     = '/student/profile';
        $requests = new LeaveRequestModel();
        $values   = $this->sentValues($back);

        $this->log($user, 'LEAVE_REQUESTED', "{$values['date']} ({$values['reason']})");
        Notify::parents([$user['id']], "{$user['first_name']} asked to leave on " . date(country('date_format'), strtotime($values['date'])) . ': please answer on Approvals.', 'approvals');
        $this->setFlash('notice', words('Leave request sent to your {parent}.'));
        $this->redirect($back);
    }

    // POST /student/leaving/cancel. Only their own, while it waits for the parent
    public function cancel(): never
    {
        $user     = $this->requireRole('student');
        $back     = '/student/profile';
        $requests = new LeaveRequestModel();
        $latest   = $requests->latest($user['id']);

        $this->log($user, 'LEAVE_CANCELLED', $latest['leaving_on']);
        $this->setFlash('notice', 'Leave request cancelled.');
        $this->redirect($back);
    }

    // POST /parent/leaving. For the child being viewed, approved straight away
    public function start(): never
    {
        $user   = $this->requireRole('parent');
        $back   = '/parent/child-profile';
        $child  = $user['child'] ?? $this->refuse(words('No {student} is linked to your account yet.'), $back, 422);
        $values = $this->sentValues($back);

        $this->log($user, 'LEAVE_APPROVED', $this->children($user)[$child] . " — {$values['date']} ({$values['reason']})");
        $this->setFlash('notice', 'Leaving date saved.');
        $this->redirect($back);
    }

    // POST /parent/approvals/leaving. Only their own child's waiting request
    // One that never existed gets the same message
    public function answer(): never
    {
        $user    = $this->requireRole('parent');
        $back    = '/parent/approvals';
        $answer  = $this->postText('answer', 10);
        $models  = new LeaveRequestModel();
        $request = array_values(array_filter($models->forParent($user['id']),
            fn (array $row): bool => (int) $row['id'] === (int) $this->postText('id', 11) && $row['status'] === 'parent'))[0] ?? null;

        $yes  = $answer === 'approve';
        $note = $yes ? null : ($this->postText('note') ?: null);

        $this->log($user, $yes ? 'LEAVE_APPROVED' : 'LEAVE_DECLINED', "{$request['student_name']} — {$request['leaving_on']}" . ($note ? ": {$note}" : ''));
        Notify::studentsOnly([(int) $request['student_id']], $yes
            ? 'Your ' . strtolower(word('parent')) . ' approved leaving on ' . date(country('date_format'), strtotime($request['leaving_on'])) . '.'
            : 'Your ' . strtolower(word('parent')) . ' declined the leave request' . ($note ? ": {$note}" : '.'), 'leaving');
        $this->setFlash('notice', $yes ? 'Request approved.' : 'Request declined.');
        $this->redirect($back . ($yes ? '?status=approved' : '?status=declined'));
    }

        return $date;
    }
}
