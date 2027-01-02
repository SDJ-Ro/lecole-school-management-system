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

    // POST /{role}/leaving. Sets a new leaving date, or cancels it
    public function change(string $role): never
    {
        $user     = $this->requireRole($role);
        $back     = "/{$role}/people";
        $requests = new LeaveRequestModel();
        $student  = (new PeopleModel())->find((int) $this->postText('student', 11));
        $latest   = $student === null ? null : $requests->latest($student['id']);

        $date = $this->postText('action', 10) === 'cancel' ? null : $this->sentDate($back);
        $requests->change($latest['id'], $date);

        $this->log($user, $date === null ? 'LEAVE_CANCELLED' : 'LEAVE_DATE_CHANGED', "{$student['full_name']} — " . ($date ?? $latest['leaving_on']));
        $this->setFlash('notice', $date === null ? 'Leaving cancelled.' : 'Leaving date changed.');
        $this->redirect($back);
    }

    // POST /{role}/leaving/left. For a student who left without asking, so no parent approval is needed
    // The date is the day they last came, today or earlier this school year
    public function leftWithoutNotice(string $role): never
    {
        $user    = $this->requireRole($role);
        $back    = "/{$role}/people";
        $student = (new PeopleModel())->find((int) $this->postText('student', 11));
        $date    = $this->postText('date', 10);
        $years   = new SchoolYear();
        $first   = $years->terms($years->current())[1]['starts_on'] ?? date('Y-01-01');   // This school year's first day

        $note = $this->postText('note', 500);

        $this->log($user, 'LEFT_WITHOUT_NOTICE', "{$student['full_name']} — {$date}" . ($note !== '' ? ": {$note}" : ''));
        Notify::parents([$student['id']], 'The ' . strtolower(word('institution')) . " recorded that {$student['first_name']} left on "
            . date(country('date_format'), strtotime($date)) . '.', 'leaving');
        $this->setFlash('notice', 'Leaving saved.');
        $this->redirect($back);
    }

    private function sentValues(string $back): array
    {
        $values = ['date' => $this->sentDate($back), 'reason' => $this->postText('reason', 30), 'note' => $this->postText('note', 500)];

        return ['note' => $values['note'] === '' ? null : $values['note']] + $values;
    }

    private function sentDate(string $back): string
    {
        $date     = $this->postText('date', 10);
        $earliest = date('Y-m-d', strtotime('+1 day'));
        $latest   = date('Y-m-d', strtotime('+' . config('leaving.latest_days') . ' days'));

        return $date;
    }
}
//28-36
if (!$requests->hasParent($user['id']))
        {
            $this->refuse(words('No {parent} is linked to your account yet. Please contact the {institution} office.'), $back, 422);
        }

    if (!$requests->ask($user['id'], $values['date'], $values['reason'], $values['note'], $user['id'], false))
        {
            $this->refuse('You have a leave request already.', $back, 409);
        }
        //52-55
        if ($latest === null || (int) $latest['id'] !== (int) $this->postText('id', 11) || !$requests->cancel($latest['id']))
        {
            $this->refuse('That request no longer waits.', $back, 409);
        }
    //70-73
    if (!(new LeaveRequestModel())->ask($child, $values['date'], $values['reason'], $values['note'], $user['id'], true))
        {
            $this->refuse(words('This {student} has a leave request already. Answer it on Approvals.'), $back, 409);
        }
    //91-94
    if (!in_array($answer, ['approve', 'decline'], true))
        {
            $this->refuse('Please choose Approve or Decline.', $back, 422);
        }
    //99-102
    if ($request === null || !$models->answer($request['id'], $user['id'], $yes, $note))
        {
            $this->refuse('That request no longer needs your answer.', $back, 409);
        }
    //121-124
    if ($latest === null || $latest['status'] !== 'approved')
        {
            $this->refuse('That ' . strtolower(word('student')) . ' has no leaving date.', $back, 404);
        }
        //145-153
        if ($student === null || $student['role'] !== 'student')
        {
            $this->refuse('That account no longer exists.', $back, 404);
        }
        if (Validator::check(['date' => $date], ['date' => 'required|date']) !== [] || $date > date('Y-m-d') || $date < $first)
        {
            $this->refuse('Please choose the day they left: today, or earlier this ' . strtolower(word('institution')) . ' year.', $back, 422);
        }
        //157-160
        if (!(new LeaveRequestModel())->ask($student['id'], $date, 'Left without notice', $note === '' ? null : $note, $user['id'], true))
        {
            $this->refuse('This ' . strtolower(word('student')) . ' has a leave request already.', $back, 409);
        }
        //172-177
                $errors = Validator::check($values, ['reason' => 'required|in:' . implode(',', config('leaving.reasons'))], ['reason' => 'Reason']);
if ($errors !== [])
        {
            $this->refuse(reset($errors), $back, 422);
        }
        //188-191
        if (Validator::check(['date' => $date], ['date' => 'required|date']) !== [] || $date < $earliest || $date > $latest)
        {
            $this->refuse('Please choose a leaving date from tomorrow up to ' . config('leaving.latest_days') . ' days ahead.', $back, 422);
        }