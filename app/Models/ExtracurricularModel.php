<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

// A programme made by management waits for the admin, but the admin's own is approved at once
// A rejected programme is removed
// An approved programme is never deleted, only archived with its history kept, and it can be restored
// A join request first waits for a parent to say yes
// After that, a student the school asked becomes a member at once
// A student who asked to join waits for the teacher in charge next
class ExtracurricularModel extends Model
{
    // Only these names reach the SQL
    private const COLUMNS = ['name', 'type', 'category', 'description', 'cover_url', 'coach_name', 'coach_specialty', 'coach_email',
        'coach_phone', 'schedule', 'venue', 'age_group_limit', 'uses_age_groups', 'open_to', 'lowest_grade', 'is_open'];

    // tic_email is the teacher's sign-in identifier
    private const SELECT = 'SELECT x.*, tic.teacher_id AS tic_id, t.full_name AS tic_name, t.photo_url AS tic_photo, tu.identifier AS tic_email,
                                   t.phone AS tic_phone, ts.subjects AS tic_subjects
                            FROM extracurriculars x
                            LEFT JOIN current_teachers_in_charge tic ON tic.extracurricular_id = x.id
                            LEFT JOIN profiles t ON t.account_id = tic.teacher_id
                            LEFT JOIN user_accounts tu ON tu.id = tic.teacher_id
                            LEFT JOIN staff_details ts ON ts.account_id = tic.teacher_id';

    public function all(bool $withWaiting, bool $archived): array
    {
        return $this->db->query(self::SELECT
            . ' WHERE x.archived_at IS ' . ($archived ? 'NOT NULL' : 'NULL')
            . ($withWaiting ? '' : " AND x.review = 'approved'")
            . ' ORDER BY x.name')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $statement = $this->db->prepare(self::SELECT . ' WHERE x.id = :id');
        $statement->execute(['id' => $id]);

        return $statement->fetch() ?: null;
    }

    public function runBy(int $teacherId): array
    {
        $statement = $this->db->prepare(
            'SELECT x.id, x.name FROM current_teachers_in_charge tic JOIN extracurriculars x ON x.id = tic.extracurricular_id
             WHERE tic.teacher_id = :me AND x.archived_at IS NULL ORDER BY x.name'
        );
        $statement->execute(['me' => $teacherId]);

        return $statement->fetchAll();
    }

    // The student's membership row for each programme
    public function statesOf(int $studentId): array
    {
        $statement = $this->db->prepare(
            'SELECT extracurricular_id, status, declined_by, parent_note, teacher_note, joined_on
             FROM extracurricular_members WHERE student_id = :id'
        );
        $statement->execute(['id' => $studentId]);

        return array_column($statement->fetchAll(), null, 'extracurricular_id');
    }

    // The status 'teacher' gives the requests waiting for the teacher in charge
    public function people(int $id, string $status): array
    {
        $statement = $this->db->prepare(
            'SELECT u.id, p.full_name AS name, p.code, p.photo_url AS photo, p.date_of_birth, g.sort_order AS grade_number,
                    m.joined_on, COALESCE(m.parent_answered_at, m.updated_at) AS asked_on
             FROM extracurricular_members m
             JOIN user_accounts u ON u.id = m.student_id
             JOIN profiles p ON p.account_id = u.id
             LEFT JOIN current_class_students cs ON cs.student_id = u.id
             LEFT JOIN classes c ON c.id = cs.class_id
             LEFT JOIN grades g ON g.id = c.grade_id
             WHERE m.extracurricular_id = :id AND m.status = :status
             ORDER BY p.first_name, p.last_name'
        );
        $statement->execute(['id' => $id, 'status' => $status]);

        return $statement->fetchAll();
    }

    // The members' dates of birth for each programme, used to count age groups
    public function memberBirthdays(): array
    {
        $birthdays = [];

        foreach ($this->db->query("SELECT m.extracurricular_id, p.date_of_birth FROM extracurricular_members m
                                   JOIN profiles p ON p.account_id = m.student_id WHERE m.status = 'member'")->fetchAll() as $row)
        {
            $birthdays[$row['extracurricular_id']][] = $row['date_of_birth'];
        }

        return $birthdays;
    }

    // The parent is asked first
    // After any no, the same row is used again
    public function ask(int $id, int $studentId): void
    {
        $this->db->prepare(
            "INSERT INTO extracurricular_members (extracurricular_id, student_id, status, requested_by) VALUES (:id, :student, 'parent', 'student')
             ON DUPLICATE KEY UPDATE status = 'parent', requested_by = 'student', parent_id = NULL, parent_answered_at = NULL,
                                     parent_note = NULL, declined_by = NULL, teacher_note = NULL"
        )->execute(['id' => $id, 'student' => $studentId]);
    }

    // Returns false when someone else answered first
    // A declined student may ask again
    public function decide(int $id, int $studentId, bool $accept, ?string $note, ?int $teamId = null): bool
    {
        return $this->transaction(function () use ($id, $studentId, $accept, $note, $teamId): bool
        {
            $statement = $this->db->prepare(
                "UPDATE extracurricular_members
                 SET status = IF(:accept, 'member', 'declined'), joined_on = IF(:accept2, CURDATE(), NULL),
                     declined_by = IF(:accept3, NULL, 'teacher'), teacher_note = :note
                 WHERE extracurricular_id = :id AND student_id = :student AND status = 'teacher'"
            );
            $statement->execute(['accept' => (int) $accept, 'accept2' => (int) $accept, 'accept3' => (int) $accept, 'note' => $note, 'id' => $id, 'student' => $studentId]);
            $answered = $statement->rowCount() === 1;

            if ($answered && $accept && $teamId !== null)
            {
                (new TeamModel())->assign($teamId, $studentId);
            }

            return $answered;
        });
    }

    // Members move to the history, and waiting requests are removed
    // The reason is removed, archived or left_school
    // With no person given, the system did it, for example when a leaving date passed
    public function endMemberships(?int $id, ?int $studentId, string $why, ?int $by): void
    {
     
    
        $where  = implode(' AND ', array_filter([$id !== null ? 'extracurricular_id = :id' : null, $studentId !== null ? 'student_id = :student' : null]));
        $values = array_filter(['id' => $id, 'student' => $studentId], fn (?int $value): bool => $value !== null);

        $this->transaction(function () use ($where, $values, $why, $by): void
        {
            $members = $this->db->prepare("SELECT extracurricular_id, student_id FROM extracurricular_members WHERE status = 'member' AND {$where}");
            $members->execute($values);

            foreach ($members->fetchAll() as $member)
            {
                (new TeamModel())->leaveAll($member['extracurricular_id'], $member['student_id']);
            }

            $this->db->prepare(
                "INSERT INTO extracurricular_member_history (extracurricular_id, student_id, joined_on, left_on, left_why, ended_by)
                 SELECT extracurricular_id, student_id, joined_on, CURDATE(), :why, :by
                 FROM extracurricular_members WHERE status = 'member' AND {$where}"
            )->execute($values + ['why' => $why, 'by' => $by]);

            $this->db->prepare("DELETE FROM extracurricular_members WHERE {$where}")->execute($values);
        });
    }
    //143-146
    if ($id === null && $studentId === null)
        {
            throw new \LogicException('endMemberships() needs a programme, a student, or both.');   // Never ends everyone's memberships at once
        }


    // Running programmes and members only
    public function classActivity(int $classId): array
    {
        $statement = $this->db->prepare(
            "SELECT
                SUM(sport > 0 AND club = 0) AS sports, SUM(club > 0 AND sport = 0) AS clubs, SUM(sport > 0 AND club > 0) AS both_kinds,
                SUM(sport = 0 AND club = 0) AS none_of_them
             FROM (SELECT cs.student_id,
                          COUNT(CASE WHEN x.type = 'sport' THEN 1 END) AS sport, COUNT(CASE WHEN x.type = 'club' THEN 1 END) AS club
                   FROM current_class_students cs
                   LEFT JOIN extracurricular_members m ON m.student_id = cs.student_id AND m.status = 'member'
                   LEFT JOIN extracurriculars x ON x.id = m.extracurricular_id AND x.review = 'approved' AND x.archived_at IS NULL
                   WHERE cs.class_id = :class
                   GROUP BY cs.student_id) AS kinds"
        );
        $statement->execute(['class' => $classId]);
        $row = $statement->fetch();

        return ['Sports only' => (int) $row['sports'], 'Clubs only' => (int) $row['clubs'], 'Both' => (int) $row['both_kinds'], 'None' => (int) $row['none_of_them']];
    }

    public function classProgrammes(int $classId): array
    {
        $statement = $this->db->prepare(
            "SELECT x.name, COUNT(*) AS members
             FROM current_class_students cs
             JOIN extracurricular_members m ON m.student_id = cs.student_id AND m.status = 'member'
             JOIN extracurriculars x ON x.id = m.extracurricular_id AND x.review = 'approved' AND x.archived_at IS NULL
             WHERE cs.class_id = :class
             GROUP BY x.id, x.name ORDER BY members DESC, x.name"
        );
        $statement->execute(['class' => $classId]);

        return $statement->fetchAll();
    }

    // Students still in a programme or waiting to join, although their leaving date has passed
    public function membersWhoLeft(): array
    {
        return array_map('intval', $this->db->query(
            "SELECT DISTINCT m.student_id FROM extracurricular_members m
             JOIN leave_requests l ON l.student_id = m.student_id AND l.status = 'approved' AND l.leaving_on <= CURDATE()"
        )->fetchAll(\PDO::FETCH_COLUMN));
    }

        public function watchLift(int $studentId, int $year, int $term): ?array
    {
        $statement = $this->db->prepare(
            'SELECT l.reason, l.lifted_at, p.full_name AS lifted_by_name FROM academic_watch_lifts l LEFT JOIN profiles p ON p.account_id = l.lifted_by
             WHERE l.student_id = :student AND l.year = :year AND l.term = :term'
        );
        $statement->execute(['student' => $studentId, 'year' => $year, 'term' => $term]);

        return $statement->fetch() ?: null;
    }

    // Waits for the admin unless it is approved already
    public function add(array $values, ?int $teacherId, bool $approved, int $by): int
    {
        return $this->transaction(function () use ($values, $teacherId, $approved, $by): int
        {
            $values  = array_intersect_key($values, array_flip(self::COLUMNS)) + ['review' => $approved ? 'approved' : 'pending', 'created_by' => $by];
            $columns = array_keys($values);

            $this->db->prepare('INSERT INTO extracurriculars (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($values);
            $id = (int) $this->db->lastInsertId();

            (new Assignments())->setTeacherInCharge($id, $teacherId);

            return $id;
        });
    }

    // A new name also renames the honours board tag on its achievements
    public function update(int $id, array $values): void
    {
        $values = array_intersect_key($values, array_flip(self::COLUMNS));

        if ($values === [])
        {
            return;
        }

        $this->transaction(function () use ($id, $values): void
        {
            $sets = implode(', ', array_map(fn (string $column): string => "{$column} = :{$column}", array_keys($values)));
            $this->db->prepare("UPDATE extracurriculars SET {$sets} WHERE id = :id")->execute($values + ['id' => $id]);

            if (isset($values['name']))
            {
                $this->db->prepare('UPDATE achievements SET category = :name WHERE extracurricular_id = :id')->execute(['name' => $values['name'], 'id' => $id]);
            }
        });
    }

    public function approve(int $id, int $by): void
    {
        $this->db->prepare("UPDATE extracurriculars SET review = 'approved', reviewed_by = :by, reviewed_at = NOW() WHERE id = :id AND review = 'pending'")
            ->execute(['by' => $by, 'id' => $id]);
    }

    public function archive(int $id, int $by): void
    {
        $this->db->prepare('UPDATE extracurriculars SET archived_at = NOW(), archived_by = :by WHERE id = :id AND archived_at IS NULL')
            ->execute(['by' => $by, 'id' => $id]);
    }

    public function restore(int $id): void
    {
        $this->db->prepare('UPDATE extracurriculars SET archived_at = NULL, archived_by = NULL WHERE id = :id')->execute(['id' => $id]);
    // A rejected programme never ran, so nothing depends on it
    // The audit log keeps the reason
    public function remove(int $id): void
    {
        $this->db->prepare("DELETE FROM extracurriculars WHERE id = :id AND review = 'pending'")->execute(['id' => $id]);
    }

    // Requests waiting for any parent of their children, plus the ones this parent already answered
    public function forParent(int $parentId): array
    {
        $statement = $this->db->prepare(
            "SELECT m.extracurricular_id, m.student_id, m.status, m.requested_by, m.parent_note, m.declined_by, m.teacher_note, m.updated_at,
                    m.parent_answered_at, x.name AS extracurricular_name, x.description, x.schedule,
                    t.full_name AS teacher_name, s.full_name AS student_name
             FROM extracurricular_members m
             JOIN student_parents sp ON sp.student_account_id = m.student_id AND sp.parent_account_id = :parent
             JOIN extracurriculars x ON x.id = m.extracurricular_id
             JOIN profiles s ON s.account_id = m.student_id
             LEFT JOIN current_teachers_in_charge tic ON tic.extracurricular_id = x.id
             LEFT JOIN profiles t ON t.account_id = tic.teacher_id
             WHERE m.status = 'parent' OR m.parent_id = :answeredBy
             ORDER BY COALESCE(m.parent_answered_at, m.updated_at) DESC"
        );
        $statement->execute(['parent' => $parentId, 'answeredBy' => $parentId]);

        return $statement->fetchAll();
    }

    // Returns false when the other parent answered first
    public function answer(int $extracurricularId, int $studentId, int $parentId, bool $yes, ?string $note): bool
    {
        $statement = $this->db->prepare(
            "UPDATE extracurricular_members
             SET status = IF(:yes, IF(requested_by = 'student', 'teacher', 'member'), 'declined'),
                 declined_by = IF(:yes2, NULL, 'parent'), joined_on = IF(:yes3 AND requested_by = 'school', CURDATE(), NULL),
                 parent_id = :parent, parent_answered_at = NOW(), parent_note = :note
             WHERE extracurricular_id = :extracurricular AND student_id = :student AND status = 'parent'"
        );
        $statement->execute(['yes' => (int) $yes, 'yes2' => (int) $yes, 'yes3' => (int) $yes, 'parent' => $parentId, 'note' => $note,
            'extracurricular' => $extracurricularId, 'student' => $studentId]);

        return $statement->rowCount() === 1;
    }

        public function memberCounts(): array
    {
        return $this->db->query(
            "SELECT x.id, x.name, x.type, COUNT(em.student_id) AS members
             FROM extracurriculars x LEFT JOIN extracurricular_members em ON em.extracurricular_id = x.id AND em.status = 'member'
             WHERE x.review = 'approved' AND x.archived_at IS NULL
             GROUP BY x.id, x.name, x.type ORDER BY members DESC, x.name"
        )->fetchAll();
    }

    // For each grade, its students this year and how many are in a programme of this type
    public function membersByGradeOfType(string $type): array
    {
        $statement = $this->db->prepare(
            "SELECT g.sort_order AS grade, COUNT(cs.student_id) AS total,
                    COALESCE(SUM(EXISTS (SELECT 1 FROM extracurricular_members em JOIN extracurriculars x ON x.id = em.extracurricular_id
                                         WHERE em.student_id = cs.student_id AND em.status = 'member' AND x.type = :type AND x.archived_at IS NULL)), 0) AS members
             FROM grades g LEFT JOIN classes c ON c.grade_id = g.id LEFT JOIN current_class_students cs ON cs.class_id = c.id
             GROUP BY g.id, g.sort_order ORDER BY g.sort_order"
        );
        $statement->execute(['type' => $type]);

        return $statement->fetchAll();
    }

    // The number of members in each grade
    public function membersByGrade(int $id): array
    {
        $statement = $this->db->prepare(
            "SELECT g.sort_order AS grade, COUNT(*) AS members
             FROM extracurricular_members em JOIN current_class_students cs ON cs.student_id = em.student_id
             JOIN classes c ON c.id = cs.class_id JOIN grades g ON g.id = c.grade_id
             WHERE em.extracurricular_id = :id AND em.status = 'member'
             GROUP BY g.sort_order ORDER BY g.sort_order"
        );
        $statement->execute(['id' => $id]);

        return $statement->fetchAll(\PDO::FETCH_KEY_PAIR);
    
    }
}

//238-248
// Ignores case, and archived programmes still hold their name
    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM extracurriculars WHERE LOWER(name) = LOWER(:name) AND id <> :except');
        $statement->execute(['name' => $name, 'except' => $exceptId ?? 0]);

        return (bool) $statement->fetchColumn();
    }

    // Waits for the admin unless it is approved already
    public function add(array $values, ?int $teacherId, bool $approved, int $by): int