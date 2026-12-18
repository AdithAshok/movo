<?php

namespace App\Domain\Documents;

use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\ReminderDelivery;
use App\Domain\Documents\Notifications\DocumentReminders;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds document reminders due in one organisation and sends one digest per recipient.
 * Run inside the organisation (CurrentOrganization::runAs).
 */
final class Reminders
{
    public const DEFAULT_DAYS = [30, 15, 7, 1, 0];

    /** @return int number of new reminder items sent */
    public static function send(Organization $organization, CarbonImmutable $today): int
    {
        $items = self::due($organization, $today);
        if ($items->isEmpty()) {
            return 0;
        }

        $recipients = self::recipients($organization);
        if ($recipients->isEmpty()) {
            return 0;   // not marked as sent: whoever gets the permission later still hears about it
        }

        DB::transaction(function () use ($items, $recipients) {
            foreach ($items as $item) {
                ReminderDelivery::create([
                    'document_id' => $item['document']->id,
                    'kind' => $item['kind'],
                    'due_on' => $item['due_on'],
                    'recipients' => $recipients->count(),
                ]);
            }
        });

        foreach ($recipients as $user) {
            $user->notify(new DocumentReminders($organization, $items->map(fn (array $i) => [
                'document_id' => $i['document']->id,
                'text' => $i['text'],
                'urgent' => $i['urgent'],
            ])->values()->all()));
        }

        return $items->count();
    }

    /**
     * Reminder items not sent yet. Each document is at its most urgent stage reached; a stage is
     * sent once per expiry date, overdue and missing documents once a week.
     *
     * @return Collection<int, array{document: Document, kind: string, due_on: string, text: string, urgent: bool}>
     */
    public static function due(Organization $organization, CarbonImmutable $today): Collection
    {
        $offsets = collect($organization->settings['reminder_days'] ?? self::DEFAULT_DAYS)->map(fn ($d) => (int) $d)->sort()->values();

        $documents = Documents::ofActiveRecords()->with('documentable')->get();

        $items = $documents->map(function (Document $document) use ($offsets, $today) {
            $owner = self::ownerName($document);
            $label = $document->label();

            if ($document->definition()['expires'] && $document->expires_on) {
                $expires = CarbonImmutable::parse($document->expires_on->toDateString(), $today->timezone);
                $days = (int) $today->diffInDays($expires, false);
                $date = $expires->format('d M Y');

                if ($days < 0) {
                    return self::item($document, 'overdue:'.intdiv(-$days - 1, 7), $expires,
                        "{$label} for {$owner} expired ".abs($days).' day'.(abs($days) === 1 ? '' : 's')." ago ({$date}).", true);
                }

                $stage = $offsets->first(fn (int $offset) => $days <= $offset);
                if ($stage !== null) {
                    $when = match ($days) {
                        0 => 'today', 1 => 'tomorrow', default => "in {$days} days"
                    };

                    return self::item($document, "expiry:{$stage}", $expires, "{$label} for {$owner} expires {$when} ({$date}).", $days <= 7);
                }
            }

            if ($document->definition()['required'] && $document->status() === ExpiryStatus::Missing) {
                $created = CarbonImmutable::parse($document->created_at->toDateString(), $today->timezone);
                $what = $document->definition()['expires'] && ! $document->expires_on ? 'has no expiry date recorded' : 'has no copy uploaded';

                return self::item($document, 'missing:'.intdiv((int) $created->diffInDays($today), 7), $created, "{$label} for {$owner} {$what}.", false);
            }

            return null;
        })->filter();

        if ($items->isEmpty()) {
            return collect();
        }

        $sent = ReminderDelivery::whereIn('document_id', $items->pluck('document.id'))->get()
            ->map(fn (ReminderDelivery $d) => $d->document_id.'|'.$d->kind.'|'.substr((string) $d->getRawOriginal('due_on'), 0, 10))
            ->flip();

        return $items->reject(fn (array $i) => $sent->has($i['document']->id.'|'.$i['kind'].'|'.$i['due_on']))
            ->sortByDesc('urgent')->values();
    }

    /** @return array{document: Document, kind: string, due_on: string, text: string, urgent: bool} */
    private static function item(Document $document, string $kind, CarbonImmutable $dueOn, string $text, bool $urgent): array
    {
        return ['document' => $document, 'kind' => $kind, 'due_on' => $dueOn->toDateString(), 'text' => $text, 'urgent' => $urgent];
    }

    private static function ownerName(Document $document): string
    {
        $owner = $document->documentable;

        return match (true) {
            $owner instanceof Vehicle => $owner->displayRegistration(),
            $owner instanceof Driver => $owner->name,
            default => 'a record',
        };
    }

    /** @return Collection<int, User> active members whose role receives document reminders */
    private static function recipients(Organization $organization): Collection
    {
        return $organization->users()->wherePivot('status', 'active')->get()
            ->filter(fn (User $user) => $user->unsetRelation('roles')->unsetRelation('permissions')->can('documents.reminders'))
            ->values();
    }
}
