<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

// A student can have only one open request, either waiting for the parent or approved
// Declined and cancelled requests are kept as history
class LeaveRequestModel extends Model
{
    public function latest(int $studentId): ?array
    {
        $statement = $this->db->prepare(
            "SELECT r.*, p.full_name AS asked_by_name FROM leave_requests r JOIN profiles p ON p.account_id = r.asked_by
             WHERE r.student_id = :id AND r.status <> 'cancelled' ORDER BY r.id DESC LIMIT 1"
        );
        $statement->execute(['id' => $studentId]);

        return $statement->fetch() ?: null;
    }

    // A request started by a parent is approved at once
    // Returns false when the student already has an open request
    public function ask(int $studentId, string $leavingOn, string $reason, ?string $note, int $askedBy, bool $approved): bool
    {
        return $this->transaction(function () use ($studentId, $leavingOn, $reason, $note, $askedBy, $approved): bool
        {
            // Locks the rows so two requests sent at once can't both get in
            $open = $this->db->prepare("SELECT COUNT(*) FROM leave_requests WHERE student_id = :id AND status IN ('parent', 'approved') FOR UPDATE");
            $open->execute(['id' => $studentId]);

            if ((int) $open->fetchColumn() > 0)
            {
                return false;
            }

            $this->db->prepare(
                'INSERT INTO leave_requests (student_id, leaving_on, reason, note, status, asked_by, answered_by, answered_at)
                 VALUES (:student, :leaving, :reason, :note, :status, :by, :answerer, :answered)'
            )->execute([
                'student' => $studentId, 'leaving' => $leavingOn, 'reason' => $reason, 'note' => $note, 'status' => $approved ? 'approved' : 'parent',
                'by' => $askedBy, 'answerer' => $approved ? $askedBy : null, 'answered' => $approved ? date('Y-m-d H:i:s') : null,
            ]);

            return true;
        });
    }

    // Returns false when it is no longer waiting
    public function cancel(int $requestId): bool
    {
        $statement = $this->db->prepare("UPDATE leave_requests SET status = 'cancelled' WHERE id = :id AND status = 'parent'");
        $statement->execute(['id' => $requestId]);

        return $statement->rowCount() === 1;
    }

    // Returns false when it is no longer waiting
    public function answer(int $requestId, int $parentId, bool $yes, ?string $note): bool
    {
        $statement = $this->db->prepare(
            "UPDATE leave_requests SET status = :status, answered_by = :parent, parent_note = :note, answered_at = NOW()
             WHERE id = :id AND status = 'parent'"
        );
        $statement->execute(['status' => $yes ? 'approved' : 'declined', 'parent' => $parentId, 'note' => $note, 'id' => $requestId]);

        return $statement->rowCount() === 1;
    }

    // With no leaving date given, the request is cancelled
    // Returns false when it is not approved
    public function change(int $requestId, ?string $leavingOn): bool
    {
        $statement = $leavingOn === null
            ? $this->db->prepare("UPDATE leave_requests SET status = 'cancelled' WHERE id = :id AND status = 'approved'")
            : $this->db->prepare("UPDATE leave_requests SET leaving_on = :leaving WHERE id = :id AND status = 'approved'");
        $statement->execute(['id' => $requestId] + ($leavingOn === null ? [] : ['leaving' => $leavingOn]));

        return $statement->rowCount() === 1;
    }

    public function hasParent(int $studentId): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM student_parents WHERE student_account_id = :id LIMIT 1');
        $statement->execute(['id' => $studentId]);

        return $statement->fetchColumn() !== false;
    }

    public function forParent(int $parentId): array
    {
        $statement = $this->db->prepare(
            "SELECT r.*, s.full_name AS student_name, a.full_name AS asked_by_name
             FROM leave_requests r JOIN student_parents sp ON sp.student_account_id = r.student_id
             JOIN profiles s ON s.account_id = r.student_id JOIN profiles a ON a.account_id = r.asked_by
             WHERE sp.parent_account_id = :me AND r.status <> 'cancelled' ORDER BY r.created_at DESC, r.id DESC"
        );
        $statement->execute(['me' => $parentId]);

        return $statement->fetchAll();
    }
}
