<?php

namespace App\Domain\Maintenance\Notifications;

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Daily digest of service items due soon or overdue, for one organisation. */
class ServiceReminders extends Notification
{
    /** @param list<array{vehicle_id: int, text: string, urgent: bool}> $items */
    public function __construct(private Organization $organization, private array $items) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        $wantsEmail = $notifiable->email !== null && ($notifiable->settings['reminder_email'] ?? true);

        return $wantsEmail ? ['database', 'mail'] : ['database'];
    }

    private function title(): string
    {
        $count = count($this->items);

        return $count === 1 ? '1 service item due' : "{$count} service items due";
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        return ['organization_id' => $this->organization->id, 'title' => $this->title(), 'items' => $this->items, 'url' => route('maintenance.index')];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->title()} · {$this->organization->name}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->organization->name} on MOVO:");
        foreach ($this->items as $item) {
            $mail->line('• '.$item['text']);
        }

        return $mail->action('Open maintenance', route('maintenance.index'))
            ->line('You can turn off these emails on your Account & security page.');
    }
}
