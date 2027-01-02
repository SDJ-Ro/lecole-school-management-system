<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\NotificationModel;
use Core\Controller;

// A parent's notifications are about the child they are viewing
class NotificationController extends Controller
{
    // GET /{role}/notifications/open. Marks it as read and opens its link
    // Someone else's notification or an unknown id goes to the dashboard
    public function open(string $role): never
    {
        $user = $this->requireRole($role);
        $link = (new NotificationModel())->open((int) $this->queryText('id'), (int) $user['id']);

        $this->redirect($link ?? "/{$role}");
    }

    // POST /{role}/notifications/read-all
    public function readAll(string $role): never
    {
        $user = $this->requireRole($role);
        (new NotificationModel())->readAll((int) $user['id'], (int) ($role === 'parent' ? ($user['child'] ?? 0) : $user['id']));

        $this->setFlash('notice', 'Notifications marked as read.');
        $this->redirect("/{$role}");
    }
}
