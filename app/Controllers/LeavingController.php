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