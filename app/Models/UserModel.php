<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

class UserModel extends Model
{
    // Also returns the minutes left on a lock and the minutes since the last wrong password
    public function findByIdentifier(string $identifier): ?array
    {
        $statement = $this->db->prepare(
            'SELECT *, COALESCE(CEIL(TIMESTAMPDIFF(SECOND, NOW(), lock_expires_at) / 60), 0) AS minutes_locked,
                    TIMESTAMPDIFF(MINUTE, last_failed_at, NOW()) AS minutes_since_failed
             FROM user_accounts
             WHERE identifier = :identifier
             LIMIT 1'
        );
        $statement->execute(['identifier' => $this->normalise($identifier)]);

        return $statement->fetch() ?: null;
    }

    // Pauses sign-in after lock_after wrong tries, then again every lock_again_after tries
    // The count carries on through pauses, so each pause is longer than the last
    // The count starts again after reset_minutes with no wrong try
    // Returns how many minutes sign-in is paused for, or 0 for no pause
    public function recordFailedLogin(array $account): int
    {
        $rules   = config('app.login');
        $since   = $account['minutes_since_failed'];
        $failed  = ($since === null || $since >= $rules['reset_minutes'] ? 0 : (int) $account['failed_login_count']) + 1;
        $past    = $failed - $rules['lock_after'];   // 0 is the first try that locks
        $minutes = 0;

        if ($past >= 0 && $past % $rules['lock_again_after'] === 0)
        {
            $pause   = intdiv($past, $rules['lock_again_after']);   // 0 is the first pause
            $minutes = $rules['lock_minutes'][min($pause, count($rules['lock_minutes']) - 1)];
        }

        $statement = $this->db->prepare(
            'UPDATE user_accounts
             SET failed_login_count = :failed, last_failed_at = NOW(),
                 lock_expires_at = IF(:reached, NOW() + INTERVAL :minutes MINUTE, NULL)
             WHERE id = :id'
        );
        $statement->execute([
            'failed'  => $failed,
            'reached' => (int) ($minutes > 0),
            'minutes' => $minutes,
            'id'      => $account['id'],
        ]);

        return $minutes;
    }

    public function recordSuccessfulLogin(int $accountId): void
    {
        $statement = $this->db->prepare(
            'UPDATE user_accounts
             SET failed_login_count = 0, lock_expires_at = NULL, last_login_at = NOW()
             WHERE id = :id'
        );
        $statement->execute(['id' => $accountId]);
    }

    // A wrong password lock is ignored here, so someone else's guessing cannot sign the real person out
    public function canStaySignedIn(int $accountId): bool
    {
        $statement = $this->db->prepare(
            "SELECT 1 FROM user_accounts WHERE id = :id AND activation_status = 'ACTIVE'"
        );
        $statement->execute(['id' => $accountId]);

        return $statement->fetchColumn() !== false;
    }

    public function findProfile(int $accountId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT first_name, last_name, full_name, personal_email, photo_url FROM profiles WHERE account_id = :id'
        );
        $statement->execute(['id' => $accountId]);

        return $statement->fetch() ?: null;
    }

    // Ignores case and extra spaces
    public function nameMatches(int $accountId, string $typed): bool
    {
        $profile = $this->findProfile($accountId);
        $tidy    = fn (string $name): string => preg_replace('/\s+/', ' ', mb_strtolower(trim($name)));

        return $profile !== null && $tidy($typed) === $tidy($profile['full_name']);
    }

    // Only a PENDING account can be activated
    public function activate(int $accountId, string $passwordHash): bool
    {
        $statement = $this->db->prepare(
            "UPDATE user_accounts
             SET password_hash = :hash, activation_status = 'ACTIVE', activated_at = NOW(),
                 failed_login_count = 0, lock_expires_at = NULL
             WHERE id = :id AND activation_status = 'PENDING'"
        );
        $statement->execute(['hash' => $passwordHash, 'id' => $accountId]);

        return $statement->rowCount() === 1;
    }

    // Also clears any wrong-password lock
    public function resetPassword(int $accountId, string $passwordHash): bool
    {
        $statement = $this->db->prepare(
            "UPDATE user_accounts
             SET password_hash = :hash, failed_login_count = 0, lock_expires_at = NULL, first_login_required = 0
             WHERE id = :id AND activation_status = 'ACTIVE'"
        );
        $statement->execute(['hash' => $passwordHash, 'id' => $accountId]);

        return $statement->rowCount() === 1;
    }

    public function changePassword(int $accountId, string $passwordHash): void
    {
        $statement = $this->db->prepare(
            'UPDATE user_accounts SET password_hash = :hash, first_login_required = 0 WHERE id = :id'
        );
        $statement->execute(['hash' => $passwordHash, 'id' => $accountId]);
    }

    // A student's mail goes to their primary parent
    // Anyone else's goes to their personal email, or else their sign-in email
    public function emailFor(array $account): ?string
    {
        if ($account['role'] === 'student')
        {
            $statement = $this->db->prepare(
                'SELECT COALESCE(profile.personal_email, parent.identifier)
                 FROM student_parents AS link
                 JOIN user_accounts AS parent ON parent.id = link.parent_account_id
                 LEFT JOIN profiles AS profile ON profile.account_id = parent.id
                 WHERE link.student_account_id = :id
                 ORDER BY link.is_primary DESC
                 LIMIT 1'
            );
            $statement->execute(['id' => $account['id']]);

            return $statement->fetchColumn() ?: null;
        }

        $profile = $this->findProfile((int) $account['id']);

        return $profile['personal_email'] ?? (filter_var($account['identifier'], FILTER_VALIDATE_EMAIL) ?: null);
    }

    // Only these names reach the SQL
    private const PROFILE_COLUMNS = ['first_name', 'last_name', 'date_of_birth', 'gender', 'national_id', 'personal_email',
                                     'phone', 'address', 'emergency_name', 'emergency_phone'];

    // Any key not in PROFILE_COLUMNS is ignored
    public function updateProfile(int $accountId, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(self::PROFILE_COLUMNS));

        if ($fields === [])
        {
            return;
        }

        $sets = implode(', ', array_map(fn (string $column): string => "{$column} = :{$column}", array_keys($fields)));
        $this->db->prepare("UPDATE profiles SET {$sets} WHERE account_id = :id")->execute($fields + ['id' => $accountId]);
    }

    public function setPhoto(int $accountId, ?string $url): void
    {
        $this->db->prepare('UPDATE profiles SET photo_url = :url WHERE account_id = :id')->execute(['url' => $url, 'id' => $accountId]);
    }

    // An empty list means the password passes every rule
    public static function passwordProblems(string $password): array
    {
        $missing = [];

        foreach (config('app.password_rules') as [$pattern, $needs])
        {
            if (!preg_match($pattern, $password))
            {
                $missing[] = $needs;
            }
        }

        return $missing;
    }

    // A loosely typed student code is turned into the stored format
    // Emails become lower case
    private function normalise(string $identifier): string
    {
        $identifier = trim($identifier);
        $prefix     = strtok(config('white_label.academic.id_formats.student'), '-');

        if (preg_match('/^' . preg_quote($prefix, '/') . '-?(\d{4})-?(\d+)$/i', $identifier, $match))
        {
            return sprintf('%s-%s-%04d', $prefix, $match[1], (int) $match[2]);
        }

        return strtolower($identifier);
    }
}
