<?php

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Models\User;
use Illuminate\Notifications\Notification;

/** Something for one person to act on (a duty for the driver, a bill to approve): the bell, and the phone through Push. */
class Alert extends Notification
{
    public function __construct(private int $organizationId, private string $title, private string $text, private string $url) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        return ['organization_id' => $this->organizationId, 'title' => $this->title, 'items' => [['text' => $this->text]], 'url' => $this->url];
    }
}
