<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\NotificationModel;

// Staff get no notifications, because their own pages already list what is waiting.
// A parent is told whatever their child is told.
// A failed notification is only logged, so it never stops the save before it.
final class Notify
{
    // The page each kind of notification links to, first for the student and then for the parent
    private static function pages(): array
    {
        return [
            'marks'        => ['/student/academic', '/parent/child-profile?tab=academics'],
            'achievements' => ['/student/achievements', '/parent/child-profile?tab=achievements'],
            'feedback'     => ['/student/feedback', '/parent/feedback'],
            'clubs'        => ['/student/extracurricular', '/parent/child-profile?tab=clubs'],
            'certificate'  => ['/student/certificates', '/parent/child-profile?tab=certificate'],
            'leaving'      => ['/student/profile', '/parent/approvals'],
            'approvals'    => ['/parent/approvals', '/parent/approvals'],
            'complaints'   => ['/parent/complaints', '/parent/complaints'],
            'notices'      => [config('notices.board.student.url'), config('notices.board.parent.url')],
        ];
    }

    public static function students(array $studentIds, string $text, string $kind): void
    {
        self::send($studentIds, $text, $kind, true, true);
    }

    // For things only a parent answers or reads, such as a child asking to join a club
    public static function parents(array $studentIds, string $text, string $kind): void
    {
        self::send($studentIds, $text, $kind, false, true);
    }

    // For things parents can't see, such as feedback written to the student alone
    public static function studentsOnly(array $studentIds, string $text, string $kind): void
    {
        self::send($studentIds, $text, $kind, true, false);
    }

    private static function send(array $studentIds, string $text, string $kind, bool $toStudents, bool $toParents): void
    {
        try
        {
            $model   = new NotificationModel();
            $ids     = array_values(array_unique(array_map('intval', $studentIds)));
            $parents = $toParents ? $model->parentsOf($ids) : [];
            [$studentPage, $parentPage] = self::pages()[$kind];
            $rows    = [];

            foreach ($ids as $student)
            {
                if ($toStudents)
                {
                    $rows[] = [$student, $student, $text, $studentPage];
                }

                foreach ($parents[$student] ?? [] as $parent)
                {
                    $rows[] = [$parent, $student, $text, $parentPage];
                }
            }

            $model->add($rows);
        }
        catch (\Throwable $error)
        {
            error_log('Notify: ' . $error->getMessage());
        }
    }
}
