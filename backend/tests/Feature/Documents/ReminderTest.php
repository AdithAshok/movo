<?php

namespace Tests\Feature\Documents;

use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentVersion;
use App\Domain\Documents\Models\ReminderDelivery;
use App\Domain\Documents\Notifications\DocumentReminders;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Http\SetCurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 24)->setTime(9, 0));   // 09:00 in Kochi
        $this->owner = $this->signInWithOrganization(['name' => 'Asha', 'email' => 'asha@example.com']);
        $this->organization = $this->owner->organizations()->first();
        $this->vehicle = $this->inOrganization(fn () => Vehicle::factory()->create(['registration_no' => 'KL07CD4521']));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function document(string $type): Document
    {
        return $this->inOrganization(fn () => $this->vehicle->documents()->where('type', $type)->sole());
    }

    /** Give every required document a copy and a far-off date, so only what a test sets up is due. */
    private function allInOrder(): void
    {
        $this->inOrganization(fn () => $this->vehicle->documents()->get()->each(fn (Document $d) => $d->forceFill([
            'current_version_id' => DocumentVersion::factory()->create(['document_id' => $d->id])->id,
            'expires_on' => $d->definition()['expires'] ? '2028-01-01' : null,
        ])->save()));
    }

    /** @return list<string> reminder texts of the last digest sent to $user */
    private function lastDigest(User $user): array
    {
        $notification = $user->notifications()->latest()->first();

        return array_column($notification?->data['items'] ?? [], 'text');
    }

    public function test_an_expiring_document_is_reminded_once_per_stage(): void
    {
        $this->allInOrder();
        $this->inOrganization(fn () => $this->document('insurance')->update(['expires_on' => '2026-12-06']));   // 12 days

        $this->artisan('movo:send-reminders')->expectsOutputToContain('sent: 1')->assertSuccessful();
        $this->assertSame(['Insurance for KL 07 CD 4521 expires in 12 days (06 Dec 2026).'], $this->lastDigest($this->owner));

        // Same day again: nothing new.
        $this->artisan('movo:send-reminders')->expectsOutputToContain('sent: 0');
        $this->assertSame(1, $this->owner->notifications()->count());

        // Next stages: 7 days, then the day itself (the hourly run, from 08:00 local time).
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 29)->setTime(8, 5));
        $this->artisan('movo:send-reminders')->expectsOutputToContain('sent: 1');
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 12, 6)->setTime(8, 5));
        $this->artisan('movo:send-reminders')->expectsOutputToContain('sent: 1');
        $this->assertSame(['Insurance for KL 07 CD 4521 expires today (06 Dec 2026).'], $this->lastDigest($this->owner));
        $this->assertSame(['expiry:15', 'expiry:7', 'expiry:0'], $this->inOrganization(fn () => ReminderDelivery::orderBy('id')->pluck('kind')->all()));
    }

    public function test_changing_the_expiry_date_re_arms_reminders(): void
    {
        $this->allInOrder();
        $this->inOrganization(fn () => $this->document('puc')->update(['expires_on' => '2026-11-30']));
        $this->artisan('movo:send-reminders')->expectsOutputToContain('sent: 1');

        $this->inOrganization(fn () => $this->document('puc')->update(['expires_on' => '2026-12-01']));   // corrected by a day
        $this->artisan('movo:send-reminders')->expectsOutputToContain('sent: 1');
    }

    public function test_overdue_documents_are_repeated_weekly_and_missing_ones_reminded(): void
    {
        $this->inOrganization(fn () => $this->document('fitness')->update(['expires_on' => '2026-11-20']));

        $this->artisan('movo:send-reminders')->assertSuccessful();
        $texts = $this->lastDigest($this->owner);
        $this->assertSame('Fitness certificate for KL 07 CD 4521 expired 4 days ago (20 Nov 2026).', $texts[0]);   // urgent first
        $this->assertContains('Registration certificate (RC) for KL 07 CD 4521 has no copy uploaded.', $texts);
        $this->assertContains('Insurance for KL 07 CD 4521 has no expiry date recorded.', $texts);
        $this->assertCount(5, $texts);

        $this->artisan('movo:send-reminders', ['--date' => '2026-11-26'])->expectsOutputToContain('sent: 0');
        $this->artisan('movo:send-reminders', ['--date' => '2026-11-28'])->expectsOutputToContain('sent: 1');   // overdue week 2
        $this->artisan('movo:send-reminders', ['--date' => '2026-12-01'])->expectsOutputToContain('sent: 4');   // missing week 2
    }

    public function test_nothing_is_sent_before_eight_in_the_morning_local_time(): void
    {
        $this->travelTo(now('Asia/Kolkata')->setTime(7, 30));

        $this->artisan('movo:send-reminders')->expectsOutputToContain('sent: 0');
        $this->assertSame(0, $this->owner->notifications()->count());
    }

    public function test_recipients_follow_the_reminder_permission_and_email_preference(): void
    {
        Notification::fake();
        $manager = $this->addMember($this->organization, User::factory()->create(['email' => 'ravi@example.com']), 'Fleet Manager');
        $accountant = $this->addMember($this->organization, User::factory()->create(), 'Accountant');
        $driver = $this->addMember($this->organization, User::factory()->create(['email' => null, 'phone' => '+919847055555']), 'Driver');
        $manager->forceFill(['settings' => ['reminder_email' => false]])->save();

        $this->artisan('movo:send-reminders');

        Notification::assertSentTo($this->owner, DocumentReminders::class, fn ($n, $channels) => $channels === ['database', 'mail']);
        Notification::assertSentTo($manager, DocumentReminders::class, fn ($n, $channels) => $channels === ['database']);
        Notification::assertNotSentTo($accountant, DocumentReminders::class);
        Notification::assertNotSentTo($driver, DocumentReminders::class);
    }

    public function test_reminders_stay_within_their_business_and_skip_archived_vehicles(): void
    {
        $other = $this->createOrganization(['name' => 'Other Travels']);
        $stranger = $this->addMember($other, User::factory()->create());
        app(CurrentOrganization::class)->runAs($other, fn () => Vehicle::factory()->create(['registration_no' => 'TN01AA0001']));
        $this->inOrganization(fn () => $this->vehicle->forceFill(['archived_at' => now()])->save());

        $this->artisan('movo:send-reminders');

        $this->assertSame(0, $this->owner->notifications()->count());   // own vehicle archived
        $this->assertStringContainsString('TN 01 AA 0001', implode(' ', $this->lastDigest($stranger)));
    }

    public function test_the_bell_shows_only_this_business_and_marks_read(): void
    {
        $this->artisan('movo:send-reminders');
        $other = $this->createOrganization(['name' => 'Other Travels']);
        $this->addMember($other, $this->owner);
        $this->owner->notify(new DocumentReminders($other, [['document_id' => 1, 'text' => 'Other business item', 'urgent' => false]]));

        $this->withSession([SetCurrentOrganization::SESSION_KEY => $this->organization->id]);
        $this->get('/')->assertSee('Notifications, 1 unread')->assertSee('5 documents need attention')->assertDontSee('Other business item');

        $notification = $this->owner->notificationsFor($this->organization->id)->sole();
        $this->get("/notifications/{$notification->id}")->assertRedirect(route('documents.index'));
        $this->assertNotNull($notification->fresh()->read_at);

        $foreign = $this->owner->notificationsFor($other->id)->sole();
        $this->get("/notifications/{$foreign->id}")->assertNotFound();
    }

    public function test_an_optional_document_that_was_reminded_can_still_be_removed(): void
    {
        $this->allInOrder();
        $this->post('/documents', ['documentable_type' => 'vehicle', 'documentable_id' => $this->vehicle->id, 'type' => 'permit_state']);
        $permit = $this->inOrganization(fn () => Document::where('type', 'permit_state')->sole());
        $this->inOrganization(fn () => $permit->update(['expires_on' => '2026-11-30']));
        $this->artisan('movo:send-reminders')->expectsOutputToContain('sent: 1');

        $this->delete("/documents/{$permit->id}")->assertRedirect();

        $this->assertSame(0, $this->inOrganization(fn () => ReminderDelivery::count()));
    }

    public function test_email_reminders_can_be_switched_off(): void
    {
        $this->put('/account/notifications', ['reminder_email' => '0'])->assertRedirect('/account/security');
        $this->assertFalse($this->owner->fresh()->settings['reminder_email']);
        $this->get('/account/security')->assertSee('Email me document reminders');
    }
}
