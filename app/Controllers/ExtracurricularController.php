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

    // POST /student/extracurricular/interest
    // The parent is asked first, then the teacher in charge
    public function interest(string $role): never
    {
        $user    = $this->requireRole($role);
        $model   = new ExtracurricularModel();
        $row     = $model->find((int) $this->postText('id', 11));
        $back    = "/{$role}/extracurricular";
        $student = (new PeopleModel())->find($user['id']);


        
        $whyNot = JoinRules::whyNot($row, $student, AcademicWatch::of($user['id']), $model->memberBirthdays()[$row['id']] ?? []);

        
        $model->ask($row['id'], $user['id']);
        $this->log($user, 'EXTRACURRICULAR_INTEREST', $row['name']);
        Notify::parents([$user['id']], "{$user['first_name']} asked to join {$row['name']}: please answer on Approvals.", 'approvals');
        $this->setFlash('notice', words('Interest sent. Your {parent} is asked first.'));
        $this->redirect($back);
    }

    // POST /{role}/extracurricular/request. Answers a request the parent said yes to
    // It can only be accepted if there is room
    public function decide(string $role): never
    {
        $user     = $this->requireRole($role);
        $model    = new ExtracurricularModel();
        $row      = $this->membersProgramme($role, $user);
        $back     = $this->programmeUrl($role, $row['id']);
        $student  = (new PeopleModel())->find((int) $this->postText('student', 11));
        $decision = $this->postText('decision', 10);
        $note     = $this->postText('note', 255);
        $waiting  = $student !== null && ($model->statesOf($student['id'])[$row['id']]['status'] ?? null) === 'teacher';

        
        // If their age group has exactly one team they go straight into it, otherwise they wait in "Unassigned"
        $fits = $decision === 'accept' ? (new TeamModel())->forAgeGroup($row['id'], $row['uses_age_groups'] ? JoinRules::ageGroup($student['date_of_birth']) : null) : [];

        
        $this->log($user, $decision === 'accept' ? 'EXTRACURRICULAR_ACCEPTED' : 'EXTRACURRICULAR_REJECTED',
            "{$student['full_name']} → {$row['name']}" . ($decision === 'reject' ? ": {$note}" : ''));
        Notify::students([$student['id']], $decision === 'accept'
            ? "Welcome to {$row['name']}: the join request was accepted" . (count($fits) === 1 ? ' (team: ' . reset($fits) . ').' : '.')
            : "The request to join {$row['name']} was not accepted: {$note}", 'clubs');
        $this->setFlash('notice', match (true)
        {
            $decision === 'reject' => 'Join request rejected.',
            count($fits) === 1     => "{$student['full_name']} enrolled and placed in " . reset($fits) . '.',
            default                => "{$student['full_name']} enrolled.",
        });
        $this->redirect($back);
    }

    // POST /{role}/extracurricular/remove
    // No reason is asked, and the membership moves to the history
    public function remove(string $role): never
    {
        $user    = $this->requireRole($role);
        $model   = new ExtracurricularModel();
        $row     = $this->membersProgramme($role, $user);
        $back    = $this->programmeUrl($role, $row['id']);
        $student = (new PeopleModel())->find((int) $this->postText('student', 11));

        
        $model->endMemberships($row['id'], $student['id'], 'removed', $user['id']);
        $this->log($user, 'EXTRACURRICULAR_REMOVED', "{$student['full_name']} ← {$row['name']}");
        Notify::students([$student['id']], "Membership of {$row['name']} has ended.", 'clubs');
        $this->setFlash('notice', "{$student['full_name']} removed from {$row['name']}.");
        $this->redirect($back);
    }

    // POST /{role}/extracurricular/award. Without an award it adds a new one
    // It also shows on every participant's timeline
    // The 'others' field holds names of people who are not in the portal
    public function saveAward(string $role): never
    {
        $user   = $this->requireRole($role);
        $row    = $this->membersProgramme($role, $user);
        $back   = $this->programmeUrl($role, $row['id']);
        $awards = new AchievementModel();
        $award  = $this->programmeAward($awards, $row, $back, true);
        $here   = $award === null ? "{$back}&award=new" : "{$back}&award={$award['id']}&edit=1";   // Where a refusal goes back to
        $sent   = [];

        foreach (['title' => 150, 'date' => 10, 'venue' => 150, 'level' => 50, 'tournament' => 150, 'organiser' => 150, 'place' => 100,
                  'medal' => 50, 'age_group' => 20, 'representing' => 100, 'summary' => 600, 'others' => 255] as $field => $max)
        {
            $sent[$field] = $this->postText($field, $max);
        }

        $errors = Validator::check($sent, ['title' => 'required', 'date' => 'required|date', 'level' => 'required|in:' . implode(',', country('achievement_levels'))],
            ['title' => 'Achievement title', 'level' => 'Scope / level']);
        $teams  = array_column((new TeamModel())->ofProgramme($row['id']), 'name');
        $groups = $row['uses_age_groups'] ? array_keys(config('extracurricular.age_groups')) : [];

        
        // Members, or someone already on it who may have left since
        $allowed  = [...array_column((new ExtracurricularModel())->people($row['id'], 'member'), 'id'), ...array_column($award['students'] ?? [], 'id')];
        $students = array_values(array_unique(array_map('intval', $this->postList('participant'))));

        
        $clash = AchievementChecks::problem($students, $sent['title'], $sent['date'], $award['id'] ?? null);

        
        // The kept photos in their order, plus new ones, up to the limit
        $kept  = array_values(array_unique(array_map('intval', $this->postList('keep_photo'))));
        $files = Upload::each($_FILES['gallery'] ?? []);
        $limit = (int) config('extracurricular.gallery_photos');


        
        // If one photo is refused, the ones already saved are deleted again
        $saved = [];

        foreach (['cover' => [$_FILES['cover'] ?? []], 'gallery' => $files] as $kind => $chosen)
        {
            foreach ($chosen as $file)
            {
                [$url, $problem] = Upload::image($file, 'extracurricular', 'cover');

                
                if ($url !== null)
                {
                    $saved[$kind][] = $url;
                }
            }
        }

        $empty  = fn (string $value): ?string => $value === '' ? null : $value;
        $others = implode(', ', array_filter(array_map('trim', explode(',', $sent['others']))));   // Tidied into a list like "A, B"
        $values = [
            'title' => $sent['title'], 'category' => $row['name'], 'level' => $sent['level'], 'achieved_on' => $sent['date'],
            'result' => $empty($sent['place']), 'medal' => $empty($sent['medal']), 'event_name' => $empty($sent['tournament']),
            'organiser' => $empty($sent['organiser']), 'venue' => $empty($sent['venue']), 'age_group' => $empty($sent['age_group']),
            'team' => $sent['representing'] === 'Individual' ? null : $sent['representing'], 'summary' => $sent['summary'],
            'others' => $empty($others),
        ] + (isset($saved['cover']) ? ['photo_url' => $saved['cover'][0]] : []);
        $board   = HonoursBoard::value($award['level'] ?? null, $sent['level'], $this->postText('honours', 1));   // Null leaves it as it is
        $values += $board === null ? [] : ['on_honours_board' => $board];

        [$awardId, $unused] = $this->keepingUploads(fn () => $awards->save($award['id'] ?? null, $row['id'], $values, $students, $kept,
            $saved['gallery'] ?? [], $user['id']), array_merge([], ...array_values($saved)));
        array_map([Upload::class, 'forget'], $unused);   // Only deletes uploaded files, never the built-in photos

        $this->log($user, $award === null ? 'ACHIEVEMENT_ADDED' : 'ACHIEVEMENT_UPDATED', "{$sent['title']} ({$row['name']}, " . count($students) . ' participants)');

        if ($award === null)
        {
            Notify::students($students, "New achievement with {$row['name']}: {$sent['title']}.", 'achievements');
        }

        $this->setFlash('notice', $award === null ? 'Achievement added.' : 'Achievement saved.');
        $this->redirect("{$back}&award={$awardId}");
    }

    // POST /{role}/extracurricular/award-delete
    // It is also removed from every participant's timeline, and the Audit Log keeps a copy
    public function deleteAward(string $role): never
    {
        $user   = $this->requireRole($role);
        $row    = $this->membersProgramme($role, $user);
        $back   = $this->programmeUrl($role, $row['id']);
        $awards = new AchievementModel();
        $award  = $this->programmeAward($awards, $row, $back, false);

        
        array_map([Upload::class, 'forget'], $awards->delete($award['id']));
        $this->log($user, 'ACHIEVEMENT_DELETED', "{$award['title']} ({$row['name']}, {$award['achieved_on']})");
        $this->setFlash('notice', 'Achievement deleted.');
        $this->redirect($back);
    }


    private function listRights(): array
    {
        return ['manage' => can('extracurricular.manage'), 'approve' => can('extracurricular.approve'), 'join' => can('extracurricular.join')];
    }

    // The student's own, or for a parent the child's
    private function studentSeen(array $user, string $role): ?int
    {
        return $role !== 'student' ? null : ($user['role'] === 'parent' ? $user['child'] : $user['id']);
    }

    private function studentRow(array $user, string $role): ?array
    {
        $id = $this->studentSeen($user, $role);

        return $id === null ? null : (new PeopleModel())->find($id);
    }

    // Its teacher in charge this year
    private function runs(array $row, array $user): bool
    {
        return (int) $row['tic_id'] === $user['id'];
    }

    private function mayDeleteAwards(array $row, array $user): bool
    {
        return can('extracurricular.approve') || $this->runs($row, $user);
    }

    // Same message for an unknown one, an archived one and one this person doesn't look after
    private function membersProgramme(string $role, array $user): array
    {
        $row = (new ExtracurricularModel())->find((int) $this->postText('id', 11));

        
        return $row;
    }

    // One of this programme's achievements, or null for a new one when $newAllowed
    private function programmeAward(AchievementModel $awards, array $row, string $back, bool $newAllowed): ?array
    {
        $awardId = (int) $this->postText('award', 11);
        $award   = $awardId === 0 ? null : $awards->find($awardId);

        
        return $award;
    }

    private function programmeUrl(string $role, int $id): string
    {
        return "/{$role}/extracurricular?id={$id}";
    }
    

    //214-222
    if (!can('extracurricular.join') || $row === null)
        {
            $this->refuse('You can\'t join that programme.', $back, 403);
        }

        if (($model->statesOf($user['id'])[$row['id']]['status'] ?? 'declined') !== 'declined')
        {
            $this->refuse("You have already asked to join {$row['name']}.", $back, 409);
        }

    //226-229
    if ($whyNot !== null)
        {
            $this->refuse("You can't join {$row['name']} now: {$whyNot}.", $back, 422);
        }

    //251-264
    if (!$waiting)
        {
            $this->refuse('That request doesn\'t wait for you any more.', $back, 409);
        }

        if (!in_array($decision, ['accept', 'reject'], true) || ($decision === 'reject' && $note === ''))
        {
            $this->refuse($decision === 'reject' ? 'Please say why it is rejected.' : 'Please choose Accept or Reject.', $back, 422);
        }

        if ($decision === 'accept' && ($full = JoinRules::isFull($row, $student, $model->memberBirthdays()[$row['id']] ?? [])) !== null)
        {
            $this->refuse("{$row['name']} is {$full}.", $back, 422);
        }

    
    //269-272
    if (!$model->decide($row['id'], $student['id'], $decision === 'accept', $decision === 'accept' ? null : $note, count($fits) === 1 ? array_key_first($fits) : null))
        {
            $this->refuse('That request doesn\'t wait for you any more.', $back, 409);   // Someone else answered it in the meantime
        }


    //298-301
    if ($student === null || ($model->statesOf($student['id'])[$row['id']]['status'] ?? null) !== 'member')
        {
            $this->refuse('That ' . strtolower(word('student')) . ' is not a member.', $back, 409);
        }


    //454-465
    if ($errors !== [] || $sent['date'] > date('Y-m-d'))
        {
            $this->refuse($errors !== [] ? reset($errors) : 'The date can\'t be in the future.', $here, 422);
        }

        // One of the programme's teams, or 'Individual'
        // A team may go by its current name or the name it was saved with
        if (!in_array($sent['representing'], [...$teams, $award['team'] ?? 'Individual', 'Individual'], true)
            || ($sent['age_group'] !== '' && !in_array($sent['age_group'], $groups, true)))
        {
            $this->refuse('Please choose who it represents and its age group from the lists.', $here, 422);
        }

    //471-4774
    if (array_diff($students, array_map('intval', $allowed)) !== [])
        {
            $this->refuse("Please choose participants from the members of {$row['name']}.", $here, 422);
        }

    //478-481
    if ($clash !== null)
        {
            $this->refuse($clash, $here, 422);
        }

    //488-491
    if (array_diff($kept, array_map('intval', array_column($award['photos'] ?? [], 'id'))) !== [] || count($kept) + count($files) > $limit)
        {
            $this->refuse(count($kept) + count($files) > $limit ? "The gallery can hold at most {$limit} photos." : 'That photo is not in this gallery.', $here, 422);
        }

    //502-506
    if ($problem !== null)
                {
                    array_map([Upload::class, 'forget'], array_merge([], ...array_values($saved)));
                    $this->refuse($problem, $here, 422);
                }

    //552-555
    if (!$this->mayDeleteAwards($row, $user))
        {
            $this->refuse('Only the admin or the ' . strtolower(words('{teacher} in charge')) . ' can delete an achievement.', "{$back}&award={$award['id']}", 403);
        }

    //574-577
    if (!$theirs || $person === null || ($model->statesOf($person['id'])[$row['id']]['status'] ?? null) !== 'member')
        {
            $this->refuse('That account no longer exists.', "/{$role}/extracurricular", 404);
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
    {
            $this->refuse('That programme does not exist.', "/{$role}/extracurricular", 404);
        }

        if ($row !== null && $row['archived_at'] !== null)
        {
            $this->refuse('That programme is archived: restore it first.', $back, 409);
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
