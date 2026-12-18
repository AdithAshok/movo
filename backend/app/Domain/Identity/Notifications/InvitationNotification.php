<?php

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification
{
    public function __construct(private Invitation $invitation, private string $link) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $organization = app(CurrentOrganization::class)->get()->name ?? 'a business';

        return (new MailMessage)
            ->subject("You are invited to {$organization} on MOVO")
            ->greeting("Hello {$this->invitation->name},")
            ->line("You have been invited to join {$organization} on MOVO.")
            ->action('Accept invitation', $this->link)
            ->line('This link works once and expires in '.Invitation::VALID_DAYS.' days.');
    }
}
