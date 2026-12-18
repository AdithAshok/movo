<?php

namespace App\Domain\Documents\Notifications;

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Daily digest of document reminders for one organisation. */
class DocumentReminders extends Notification
{
    private const MAIL_ITEMS = 15;

    /** @param list<array{document_id: int, text: string, urgent: bool}> $items */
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

        return $count === 1 ? '1 document needs attention' : "{$count} documents need attention";
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        return [
            'organization_id' => $this->organization->id,
            'title' => $this->title(),
            'items' => $this->items,
            'url' => route('documents.index'),
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->title()} · {$this->organization->name}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->organization->name} on MOVO:");

        foreach (array_slice($this->items, 0, self::MAIL_ITEMS) as $item) {
            $mail->line('• '.$item['text']);
        }
        if (count($this->items) > self::MAIL_ITEMS) {
            $mail->line('…and '.(count($this->items) - self::MAIL_ITEMS).' more.');
        }

        return $mail->action('Open documents', route('documents.index'))
            ->line('You can turn off these emails on your Account & security page.');
    }
}
