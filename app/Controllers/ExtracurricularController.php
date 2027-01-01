<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\AchievementModel;
use App\Models\Assignments;
use App\Models\ClassModel;
use App\Models\ExtracurricularModel;
use App\Models\PeopleModel;
use App\Models\TeamModel;
use App\Services\AcademicWatch;
use App\Services\AchievementChecks;
use App\Services\CalendarFeed;
use App\Services\Extracurriculars;
use App\Services\HonoursBoard;
use App\Services\JoinRules;
use App\Services\Notify;
use App\Services\TeacherChoices;
use Core\Controller;
use Core\Upload;
use Core\Validator;

// Clubs and sports
// Management and admin can edit every programme, but a new one from management waits for the admin's approval
// Only the admin archives and restores programmes
// A teacher in charge edits their own programme's description, cover, session details, teams and achievements
// ChildProfileController reuses the list and programme pages
class ExtracurricularController extends Controller
{
    // GET /{role}/extracurricular
    // Shows the list, or one programme when the link has an id
    public function index(string $role): void
    {
        $user     = $this->requireRole($role);
        $listPath = "/{$role}/extracurricular";
        $id       = (int) $this->queryText('id');

        if ($role === 'teacher')
        {
            $runs = (new ExtracurricularModel())->runBy($user['id']);
            $id   = in_array($id, array_column($runs, 'id'), true) ? $id : (count($runs) === 1 ? $runs[0]['id'] : 0);

            if ($id === 0)
            {
                $this->page("{$role}/extracurricular", $user, ['runs' => $runs] + $this->listPage($user, $role, $listPath, []));
                return;
            }
        }

        $data = $id !== 0 ? $this->programmePage($user, $role, $id, $listPath, []) : $this->listPage($user, $role, $listPath, []);
        $this->page("{$role}/extracurricular", $user, $data);
    }

    // POST /{role}/extracurricular/save
    // Without an id it adds a new programme, otherwise it saves one part of it
    public function save(string $role): never
    {
        $user   = $this->requireRole($role);
        $model  = new ExtracurricularModel();
        $id     = (int) $this->postText('id', 11) ?: null;
        $row    = $id === null ? null : $model->find($id);
        $part   = $id === null ? 'new' : $this->postText('part', 20);
        $back   = $id === null ? "/{$role}/extracurricular" : $this->programmeUrl($role, $id);
        $manage = can('extracurricular.manage');
        $runs   = $row !== null && $this->runs($row, $user);

        // What each form may change, and who may send it
        $fields = match (true)
        {
            $part === 'new' && $manage                => ['name', 'type', 'teacher', 'age_group_limit', 'description'],
            $part === 'programme' && $manage          => ['name', 'type', 'category', 'description', 'cover', 'uses_age_groups', 'open_to', 'lowest_grade', 'is_open',
                                                          'age_group_limit', 'teacher', 'coach_name', 'coach_specialty', 'coach_email', 'coach_phone'],
            $part === 'programme' && $runs            => ['description', 'cover'],
            $part === 'teacher' && $manage            => ['teacher'],
            $part === 'coach' && $manage              => ['coach_name', 'coach_specialty', 'coach_email', 'coach_phone'],
            $part === 'details' && ($manage || $runs) => ['schedule', 'venue'],
            default                                   => $this->refuse('You can\'t change that programme.', $back, 403),
        };

        $values  = $this->programmeValues($fields, $row, $back);
        $teacher = in_array('teacher', $fields, true) ? $values['teacher'] : false;   // False when this form has no teacher field
        unset($values['teacher']);

        if ($id === null)
        {
            $values['uses_age_groups'] = $values['type'] === 'sport' ? '1' : '0';   // A new club starts without age groups
            $approved                  = can('extracurricular.approve');
            $id       = $model->add($values, $teacher, $approved, $user['id']);
            $this->log($user, 'PROGRAMME_ADDED', $values['name'] . ($approved ? '' : ' (waits for approval)'));
            $this->setFlash('notice', $approved ? 'Programme created.' : 'Programme created. It waits for the admin\'s approval.');
            $this->redirect($this->programmeUrl($role, $id));
        }

        $this->keepingUploads(fn () => $model->update($id, $values), [$values['cover_url'] ?? null]);

        if (isset($values['cover_url']))
        {
            Upload::forget($row['cover_url']);   // Only deletes uploaded files, never the built-in photos
        }

        if ($teacher !== false && $teacher !== $row['tic_id'])
        {
            (new Assignments())->setTeacherInCharge($id, $teacher);
        }

        $this->log($user, 'PROGRAMME_UPDATED', ($values['name'] ?? $row['name']) . " ({$part})");
        $this->setFlash('notice', match ($part)
        {
            'teacher' => words('{Teacher} in Charge changed.'),
            'details' => 'Details saved.',
            default   => 'Programme saved.',
        });
        $this->redirect($this->postText('back', 10) === 'list' ? "/{$role}/extracurricular" : $back);
    }

    // POST /{role}/extracurricular/review
    // A rejected programme is removed, and the Audit Log keeps it with the reason
    public function review(string $role): never
    {
        $user     = $this->requireRole($role);
        $back     = "/{$role}/extracurricular";
        $model    = new ExtracurricularModel();
        $row      = $model->find((int) $this->postText('id', 11));
        $decision = $this->postText('decision', 10);
        $note     = $this->postText('note', 255);

        if ($decision === 'approve')
        {
            $model->approve($row['id'], $user['id']);
            $this->log($user, 'PROGRAMME_APPROVED', $row['name']);
            $this->setFlash('notice', 'Programme approved.');
            $this->redirect($back);
        }

        $this->log($user, 'PROGRAMME_REJECTED', "{$row['name']}: {$note}");
        $model->remove($row['id']);
        $this->setFlash('notice', 'Programme rejected.');
        $this->redirect($back);
    }

    // POST /{role}/extracurricular/archive. Sending restore brings it back
    // An archived programme is hidden from the lists and nobody can join, but its history is kept
    public function archive(string $role): never
    {
        $user    = $this->requireRole($role);
        $model   = new ExtracurricularModel();
        $row     = $model->find((int) $this->postText('id', 11));
        $restore = $this->postText('restore', 1) === '1';

        if ($restore)
        {
            $model->restore($row['id']);   // Old memberships stay ended, so students have to ask again
        }
        else
        {
            $members = array_column($model->people($row['id'], 'member'), 'id');   // Read before their memberships end
            $model->archive($row['id'], $user['id']);
            $model->endMemberships($row['id'], null, 'archived', $user['id']);
            Notify::students($members, "{$row['name']} has closed: its memberships have ended.", 'clubs');
        }

        $this->log($user, $restore ? 'PROGRAMME_RESTORED' : 'PROGRAMME_ARCHIVED', $row['name']);
        $this->setFlash('notice', $restore ? "{$row['name']} restored." : "{$row['name']} archived.");
        $this->redirect($restore ? $this->programmeUrl($role, $row['id']) : "/{$role}/extracurricular?type=archived");
    }

    // GET /{role}/extracurricular/member, answers with JSON
    // Shows one member's view of the programme
    // An unknown student and one who isn't a member get the same answer
    public function member(string $role): never
    {
        $user   = $this->requireRole($role);
        $model  = new ExtracurricularModel();
        $row    = $model->find((int) $this->queryText('id', 11));
        $person = (new PeopleModel())->find((int) $this->queryText('student', 11));
        $theirs = $row !== null && $row['archived_at'] === null && $this->looksAfter($row, $user);

        (new PeopleController())->sendProfile($person, null, '', 'club');
    }

    // Those who manage programmes also see the ones waiting for approval
    protected function listPage(array $user, string $role, string $listPath, array $listKeep): array
    {
        $types   = array_keys(config('extracurricular.types'));
        $wanted  = $this->queryText('type');
        $filters = [
            'q'    => $this->queryText('q'),
            'type' => in_array($wanted, $types, true) || ($wanted === 'archived' && can('extracurricular.approve')) ? $wanted : '',
        ];
        $archived = $filters['type'] === 'archived';
        $model    = new ExtracurricularModel();
        $rows     = $model->all(can('extracurricular.manage') || $role === 'teacher', $archived);

        if ($role === 'teacher')
        {
            $theirs = array_column($model->runBy($user['id']), 'id');
            $rows   = array_values(array_filter($rows, fn (array $row): bool => in_array($row['id'], $theirs, true)));
        }

        return [
            'programme'  => null,
            'can'        => $this->listRights(),
            'filters'    => $filters,
            'programmes' => Extracurriculars::cards($rows, $this->studentRow($user, $role), ['q' => $filters['q'], 'type' => $archived ? '' : $filters['type']]),
            'emptyText'  => match (true)
            {
                $role === 'teacher' && $rows === [] => 'You are not in charge of any programme this year.',
                $archived                           => 'No archived programmes.',
                default                             => 'No activities match your search or filters.',
            },
            'teachers'   => $this->teacherOptions(),
            'listPath'   => $listPath,
            'listKeep'   => $listKeep,   // Link values the list keeps when it reloads
            'runs'       => null,
        ];
    }

    // A student, or a parent through their child, sees only approved programmes that are open
    // A teacher sees the ones they run
    protected function programmePage(array $user, string $role, int $id, string $listPath, array $listKeep): array
    {
        $listUrl = url_with($listPath, $listKeep);
        $row     = (new ExtracurricularModel())->find($id);
        $visible = $row !== null && match ($role)
        {
            'student' => $row['review'] === 'approved' && $row['archived_at'] === null,
            'teacher' => $this->runs($row, $user) && $row['archived_at'] === null,
            default   => can('extracurricular.manage'),
        };

        $studentId = $this->studentSeen($user, $role);
        $current   = $studentId === null ? null : ((new ExtracurricularModel())->statesOf($studentId)[$id] ?? null);
        $member    = $role !== 'student' || ($current['status'] ?? null) === 'member';   // Members see the coach's contact and the roster
        $programme = Extracurriculars::page($row, $current, $member, $studentId, $this->queryText('age'), $user);
        $archived  = $row['archived_at'] !== null;

        $can = [
            'edit'        => !$archived && $this->looksAfter($row, $user),
            'editAll'     => !$archived && can('extracurricular.manage'),        // Name, type, category, who can join and staff
            'editStaff'   => !$archived && can('extracurricular.manage'),        // The teacher in charge and the coach
            'archive'     => can('extracurricular.approve') && $row['review'] === 'approved',
            'deleteAward' => !$archived && $this->mayDeleteAwards($row, $user),
        ];

        $programmeUrl = url_with($listPath, $listKeep + ['id' => $id]);
        $awardUrl     = $programmeUrl . '&award=';
        $wanted       = $this->queryText('award', 11);
        $award        = Extracurriculars::award($programme, $wanted, $can['edit']);

        return [
            'programme'      => $programme,
            'award'          => $award,
            'editing'        => $award !== null && ($award['id'] === 'new' || $this->queryText('edit') === '1') && $can['edit'],
            'honours'        => HonoursBoard::mayPick(),
            'can'            => $can,
            'teachers'       => $this->teacherOptions(),
            'gradeOptions'   => array_map(fn (array $grade): array => ['value' => (string) $grade['number'], 'label' => grade_name($grade['number'])],
                (new ClassModel())->grades()),
            'listUrl'        => $role === 'teacher' && count((new ExtracurricularModel())->runBy($user['id'])) < 2 ? null : $listUrl,
            'listPath'       => $listPath,
            'listKeep'       => $listKeep,
            'programmeUrl'   => $programmeUrl,
            'awardUrl'       => $awardUrl,
            'calendarConfig' => feature('calendar') ? CalendarFeed::config($user, "extracurricular:{$id}") : null,
        ];
    }

    // Members, teams and achievements
    private function looksAfter(array $row, array $user): bool
    {
        return can('extracurricular.manage') || $this->runs($row, $user);
    }

    private function teacherOptions(): array
    {
        return TeacherChoices::options((new ClassModel())->teachers(), false);
    }

    // The teacher is an id, or null when nobody is chosen yet
    // The cover is only included when a photo was chosen
    private function programmeValues(array $fields, ?array $row, string $back): array
    {
        $sent   = [];
        $rules  = [
            'name'            => 'required|max:100',
            'type'            => 'required|in:' . implode(',', array_keys(config('extracurricular.types'))),
            'category'        => 'in:' . implode(',', config('extracurricular.categories')),
            'description'     => 'max:1000',
            'age_group_limit' => 'number|between:1,1000',
            'uses_age_groups' => 'in:0,1',
            'open_to'         => 'in:everyone,boys,girls',
            'lowest_grade'    => 'in:' . implode(',', array_column((new ClassModel())->grades(), 'number')),
            'is_open'         => 'in:0,1',
            'coach_name'      => 'max:150',
            'coach_specialty' => 'max:150',
            'coach_email'     => 'email|max:191',
            'coach_phone'     => 'max:30',
            'schedule'        => 'max:150',
            'venue'           => 'max:150',
        ];

        foreach (array_diff($fields, ['teacher', 'cover']) as $field)
        {
            $sent[$field] = $this->postText($field, 1000);
        }

        $labels = ['age_group_limit' => 'Limit of ' . strtolower(plural('student')) . ' per age group', 'coach_email' => 'Coach email',
                   'lowest_grade' => 'Lowest ' . strtolower(word('grade'))];
        // Only check what was filled in, and the required ones
        $checked = array_filter($sent, fn (string $value, string $field): bool => $value !== '' || str_contains($rules[$field], 'required'), ARRAY_FILTER_USE_BOTH);

        // Empty optional fields are saved as null
        // A setting that must have a value keeps its old one when it comes back empty
        foreach (['age_group_limit', 'lowest_grade', 'category'] as $optional)
        {
            if (array_key_exists($optional, $sent) && $sent[$optional] === '')
            {
                $sent[$optional] = null;
            }
        }

        foreach (['uses_age_groups', 'open_to', 'is_open'] as $setting)
        {
            if (($sent[$setting] ?? null) === '')
            {
                unset($sent[$setting]);
            }
        }

        if (($sent['type'] ?? $row['type'] ?? '') === 'sport' && array_key_exists('uses_age_groups', $sent))
        {
            $sent['uses_age_groups'] = '1';
        }

        return $sent;
    }
}
