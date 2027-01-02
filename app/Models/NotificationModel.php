<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

class NotificationModel extends Model
{
    // Each row holds the account id, the student it is about, the text and the link
    public function add(array $rows): void
    {
        $statement = $this->db->prepare('INSERT INTO notifications (account_id, about_student, text, link) VALUES (:account, :student, :text, :link)');

        $this->transaction(function () use ($statement, $rows): void
        {
            foreach ($rows as [$account, $student, $text, $link])
            {
                $statement->execute(['account' => $account, 'student' => $student, 'text' => $text, 'link' => $link]);
            }
        });
    }

    // A parent is told whatever their child is told
    public function parentsOf(array $studentIds): array
    {
        if ($studentIds === [])
        {
            return [];
        }

        $holders   = implode(', ', array_fill(0, count($studentIds), '?'));
        $statement = $this->db->prepare("SELECT student_account_id, parent_account_id FROM student_parents WHERE student_account_id IN ({$holders})");
        $statement->execute(array_values($studentIds));
        $parents   = [];

        foreach ($statement->fetchAll() as $row)
        {
            $parents[(int) $row['student_account_id']][] = (int) $row['parent_account_id'];
        }

        return $parents;
    }

    // For a parent, the student id is the child they are viewing
    public function unread(int $accountId, int $studentId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, text, link, created_at FROM notifications
             WHERE account_id = :account AND about_student = :student AND read_at IS NULL ORDER BY created_at DESC, id DESC'
        );
        $statement->execute(['account' => $accountId, 'student' => $studentId]);

        return $statement->fetchAll();
    }

    // Marks it read and returns its link, or null when it belongs to someone else
    public function open(int $id, int $accountId): ?string
    {
        $statement = $this->db->prepare('SELECT link FROM notifications WHERE id = :id AND account_id = :account');
        $statement->execute(['id' => $id, 'account' => $accountId]);
        $link = $statement->fetchColumn();

        if ($link === false)
        {
            return null;
        }

        $this->db->prepare('UPDATE notifications SET read_at = NOW() WHERE id = :id AND read_at IS NULL')->execute(['id' => $id]);

        return $link;
    }

    public function readAll(int $accountId, int $studentId): void
    {
        $this->db->prepare('UPDATE notifications SET read_at = NOW() WHERE account_id = :account AND about_student = :student AND read_at IS NULL')
            ->execute(['account' => $accountId, 'student' => $studentId]);
    }
}
