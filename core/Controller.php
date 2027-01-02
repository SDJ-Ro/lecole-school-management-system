<?php

declare(strict_types=1);

namespace Core;

use App\Models\AuditLog;
use App\Models\PeopleModel;
use App\Models\UserModel;
use App\Services\AccountClosing;
use App\Services\YearEnd;
use RuntimeException;

abstract class Controller
{
    private ?array $children = null;

    protected function log(array $user, string $action, string $details): void
    {
        (new AuditLog())->record($action, $user['id'], $user['identifier'], $details);
    }
    
    protected function view(string $viewName, array $data = []): void
    {
        $viewPath = dirname(__DIR__) . '/app/Views/' . $viewName . '.php';

                if (!is_file($viewPath))
        {
            throw new RuntimeException("View file not found: {$viewName}.php");
        }

        extract($data, EXTR_SKIP);
        require $viewPath;
    }

    // Shows a signed-in page with what its sidebar and top bar need
    protected function page(string $viewName, array $user, array $data = []): void
    {
        // Stops the Back button showing the page again after sign out
        header('Cache-Control: no-store');

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        $this->view($viewName, $data + [
            'currentRole' => $user['role'],
            'currentPath' => $path === "/{$user['role']}" ? "/{$user['role']}/dashboard" : $path,   // The role's home page is its dashboard
            'userName'    => $user['first_name'] ?? '',
            'userPhoto'   => $user['photo'] ?? null,
            'csrfField'   => $this->csrfField(),
            'sessionTimeout' => $this->sessionTimeout($user['role']),
            'children'    => $user['role'] === 'parent' ? $this->children($user) : [],
            'chosenChild' => $user['child'] ?? null,
            'closingBanner' => AccountClosing::banner($user),
            // Read from a cookie, so a collapsed sidebar doesn't jump open while the page loads
            'sidebarCollapsed' => ($_COOKIE["sidebar_{$user['role']}"] ?? '') === 'collapsed',
            // Forms that show their own errors read the error first, so it never shows twice
            'flashNotice' => $this->getFlash('notice'),
            'flashError'  => $this->getFlash('error'),
        ]);
    }

    protected function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }

    protected function setFlash(string $key, mixed $message): void
    {
        $_SESSION['flash'][$key] = $message;
    }

    protected function getFlash(string $key): mixed
    {
        $message = $_SESSION['flash'][$key] ?? null;
        unset($_SESSION['flash'][$key]);
        return $message;
    }

    protected function getUser(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    protected function requireRole(string $role): array
    {
        $user = $this->getUser();

        if ($user === null)
        {
            $this->refuse('Please sign in to continue.', "/auth/{$role}", 401, 'notice');
        }

        // Close accounts of leaving students whose last day has passed
        AccountClosing::closeDue();

        // Signs out an account that was switched off after it signed in
        if (!(new UserModel())->canStaySignedIn((int) $user['id']))
        {
            $this->endSession();
            $this->refuse('This account has been deactivated. Please contact ' . school('support_email') . '.', "/auth/{$role}", 401);
        }

        if ($user['role'] !== $role)
        {
            if ($this->wantsJson())
            {
                $this->sendJson(['ok' => false, 'message' => 'That is not part of your account.', 'errors' => []], 403);
            }

            $this->redirect("/{$user['role']}");
        }

        $timeout = $this->sessionTimeout($role);

        if (time() - ($_SESSION['last_activity'] ?? 0) > $timeout)
        {
            $this->endSession();
            $this->refuse('You were signed out after ' . intdiv($timeout, 60) . ' minutes without activity.', "/auth/{$role}", 401, 'notice');
        }

        $_SESSION['last_activity'] = time();

        // Starts a new school year first, so the page reads the right classes
        YearEnd::runIfDue();

        if ($role === 'parent')
        {
            $children = $this->children($user);

            if (!isset($children[$_SESSION['user']['child'] ?? 0]))
            {
                $_SESSION['user']['child'] = array_key_first($children);   // Stays empty if the parent has no child linked yet
            }

            $user['child'] = $_SESSION['user']['child'];
        }

        // A teacher can't open a hidden tab's page by typing its address
        if ($role === 'teacher')
        {
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

            foreach (config('portals.teacher.menu') as $item)
            {
                if (isset($item['duty']) && ($path === $item['href'] || str_starts_with($path, "{$item['href']}/")) && !teacher_has_tab($item['duty']))
                {
                    $this->refuse('That page is not part of your duties this year.', '/teacher/dashboard', 403);
                }
            }
        }

        return $user;
    }

    // The parent's children, as account id and first name
    protected function children(array $user): array
    {
        return $this->children ??= (new PeopleModel())->childrenOf($user['id']);
    }

    // In seconds
    protected function sessionTimeout(string $role): int
    {
        return config("app.session_timeout.{$role}", config('app.session_timeout.default'));
    }

    // $where says how the password was changed, for the email
    protected function emailPasswordChanged(array $account, string $where): void
    {
        $users = new UserModel();
        $email = $users->emailFor($account);

        if ($email !== null)
        {
            Mailer::send($email, school('name') . ' — Your password was changed', 'message', [
                'name'  => $users->findProfile((int) $account['id'])['first_name'] ?? $account['identifier'],
                'lines' => ['The password for your ' . school('name') . " account was just changed {$where}.",
                    "If this wasn't you, contact " . school('support_email') . ' straight away.'],
            ]);
        }
    }

    // Empties the session instead of destroying it, so a flash message can still be set after
    protected function endSession(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    protected function getCsrfToken(): string
    {
        if (empty($_SESSION['_csrf_token']))
        {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    protected function csrfField(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . e($this->getCsrfToken()) . '">';
    }

    // The Router runs this on every POST
    public function checkCsrf(): void
    {
        $expected = $_SESSION['_csrf_token'] ?? '';

        // A POST that is too big arrives empty, so say it is too big instead of "expired"
        if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > ini_bytes('post_max_size'))
        {
            $this->refuse('That file is too big. Please choose a smaller one.', $this->previousPage(), 413);
        }

        if ($expected === '' || !hash_equals($expected, $this->postText('_csrf_token', 100)))
        {
            $this->refuse('Your session expired. Please try again.', $this->previousPage(), 419);
        }
    }

    // A background request gets JSON. A normal one goes back with a flash message.
    protected function refuse(string $message, string $url, int $statusCode, string $flash = 'error'): never
    {
        if ($this->wantsJson())
        {
            $this->sendJson(['ok' => false, 'message' => $message, 'errors' => []], $statusCode);
        }
        
        $this->setFlash($flash, $message);
        $this->redirect($url);
    }

    protected function wantsJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    }

    // Only the path and query, so it never sends the user to another site
    protected function previousPage(): string
    {
        $from = parse_url($_SERVER['HTTP_REFERER'] ?? '/');
        $path = $from['path'] ?? '/';

        // Browsers read "//x" and "/\x" as another site
        if (!str_starts_with($path, '/') || in_array($path[1] ?? '', ['/', '\\'], true))
        {
            return '/';
        }

        return $path . (isset($from['query']) ? "?{$from['query']}" : '');
    }

    // A list such as field[]=x becomes an empty string
    protected function postText(string $key, int $max = 255): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? trim(mb_substr($value, 0, $max)) : '';
    }

    protected function queryText(string $key, int $max = 100): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim(mb_substr($value, 0, $max)) : '';
    }

    // Not trimmed, because spaces are part of a password
    protected function postPassword(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? mb_substr($value, 0, 255) : '';
    }

    protected function postList(string $key): array
    {
        $values = $_POST[$key] ?? [];

        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }

    // Deletes the new uploads if the save fails, then rethrows
    protected function keepingUploads(callable $save, array $newUploads): mixed
    {
        try
        {
            return $save();
        }
        catch (\Throwable $error)
        {
            array_map([Upload::class, 'forget'], $newUploads);
            throw $error;
        }
    }

    protected function sendJson(array $data, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;

    }
}
