<?php

namespace App\Domain\Telemetry\Notifications;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Telemetry\Gps;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A vehicle is moving while it has no duty in progress. */
class MovementAlert extends Notification
{
    public function __construct(private Organization $organization, private Vehicle $vehicle, private VehiclePosition $position) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        $wantsEmail = $notifiable->email !== null && ($notifiable->settings['reminder_email'] ?? true);

        return $wantsEmail ? ['database', 'mail'] : ['database'];
    }

    private function title(): string
    {
        return "{$this->vehicle->displayRegistration()} is moving with no duty running";
    }

    private function text(): string
    {
        return "{$this->position->speed_kmh} km/h at ".$this->position->fixed_at->timezone($this->organization->timezone)->format('g:i a, d M').'.';
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        return [
            'organization_id' => $this->organization->id,
            'title' => $this->title(),
            'items' => [['vehicle_id' => $this->vehicle->id, 'text' => $this->text(), 'urgent' => true]],
            'url' => route('gps.index', ['vehicle' => $this->vehicle->id]),
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->title()} · {$this->organization->name}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->title()}: {$this->text()}")
            ->action('See it on the live map', route('gps.index', ['vehicle' => $this->vehicle->id]))
            ->line('Where it was: '.Gps::mapUrl($this->position))
            ->line('You can turn off these emails on your Account & security page.');
    }
}
