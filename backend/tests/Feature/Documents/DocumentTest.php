<?php

namespace Tests\Feature\Documents;

use App\Domain\Documents\Models\Document;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Documents\ComplianceTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(10, 0));
        $this->owner = $this->signInWithOrganization(['name' => 'Asha']);
        $this->organization = $this->owner->organizations()->first();
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function vehicleDocument(string $type): Document
    {
        return $this->inOrganization(function () use ($type) {
            $vehicle = Vehicle::first() ?? Vehicle::factory()->create();

            return Document::where('documentable_type', 'vehicle')->where('documentable_id', $vehicle->id)->where('type', $type)->firstOrFail();
        });
    }

    public function test_required_documents_start_as_missing_placeholders(): void
    {
        $vehicle = $this->inOrganization(fn () => Vehicle::factory()->create());

        $types = $this->inOrganization(fn () => $vehicle->documents()->pluck('type')->sort()->values()->all());
        $this->assertSame(['fitness', 'insurance', 'puc', 'rc', 'tax'], $types);

        $this->get("/vehicles/{$vehicle->id}")->assertOk()->assertSee('Insurance')->assertSee('Missing');
    }

    public function test_uploading_stores_a_private_fingerprinted_copy_and_sets_the_details(): void
    {
        $insurance = $this->vehicleDocument('insurance');
        $pdf = UploadedFile::fake()->createWithContent('policy.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        $this->post("/documents/{$insurance->id}/versions", [
            'file' => $pdf, 'number' => 'POL-2026-118', 'issued_on' => '2026-03-01', 'expires_on' => '2027-02-28', 'amount' => '18,500',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $insurance = $this->inOrganization(fn () => $insurance->fresh('currentVersion'));
        $version = $insurance->currentVersion;
        $this->assertSame('POL-2026-118', $insurance->number);
        $this->assertSame('2027-02-28', $insurance->expires_on->toDateString());
        $this->assertSame(1850000, $insurance->amount_minor);
        $this->assertSame('application/pdf', $version->mime);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($version->path)), $version->sha256);
        $this->assertStringStartsWith("orgs/{$this->organization->id}/documents/{$insurance->id}/", $version->path);
        $this->assertSame('valid', $this->inOrganization(fn () => $insurance->status()->value));

        $this->get("/documents/{$insurance->id}/versions/{$version->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_photos_of_documents_are_re_encoded_and_other_files_refused(): void
    {
        $rc = $this->vehicleDocument('rc');

        $this->post("/documents/{$rc->id}/versions", ['file' => UploadedFile::fake()->image('rc.jpg', 3000, 2000)])->assertSessionHasNoErrors();
        $version = $this->inOrganization(fn () => $rc->fresh('currentVersion')->currentVersion);
        $this->assertSame('image/jpeg', $version->mime);
        $this->assertSame(2400, getimagesizefromstring(Storage::disk('local')->get($version->path))[0]);

        // A real file (fakes take their type from the name): a script renamed to .pdf is caught by content sniffing.
        $script = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($script, "<?php echo 'x';\n");
        $this->post("/documents/{$rc->id}/versions", ['file' => new UploadedFile($script, 'rc.pdf', 'application/pdf', null, true)])
            ->assertSessionHasErrors('file');
        $this->post("/documents/{$rc->id}/versions", ['file' => UploadedFile::fake()->create('rc.exe', 10)])->assertSessionHasErrors('file');
    }

    public function test_a_renewal_keeps_the_old_copy_and_clears_verification(): void
    {
        $insurance = $this->vehicleDocument('insurance');
        $this->post("/documents/{$insurance->id}/versions", ['file' => UploadedFile::fake()->image('2025.jpg'), 'expires_on' => '2026-02-28']);
        $this->post("/documents/{$insurance->id}/verify")->assertRedirect();
        $old = $this->inOrganization(fn () => $insurance->fresh()->current_version_id);

        $this->post("/documents/{$insurance->id}/versions", ['file' => UploadedFile::fake()->image('2026.jpg'), 'expires_on' => '2027-02-28']);

        $insurance = $this->inOrganization(fn () => $insurance->fresh());
        $this->assertNotSame($old, $insurance->current_version_id);
        $this->assertNull($insurance->verified_at);
        $this->assertSame(2, $this->inOrganization(fn () => $insurance->versions()->count()));
        $this->get("/documents/{$insurance->id}/versions/{$old}")->assertOk();   // old copy still downloadable
        $this->get("/documents/{$insurance->id}")->assertSee('2025.jpg')->assertSee('2026.jpg')->assertSee('valid until 28 Feb 2026');
    }

    public function test_the_driver_profile_is_the_source_of_the_licence_number_and_expiry(): void
    {
        $driver = $this->inOrganization(fn () => Driver::factory()->create(['licence_no' => 'KL0720110012345', 'licence_expiry' => '2026-12-10']));
        $licence = $this->inOrganization(fn () => $driver->documents()->where('type', 'licence')->sole());
        $this->assertSame('KL0720110012345', $licence->number);
        $this->assertSame('expiring', $this->inOrganization(fn () => $licence->status()->value));

        // Upload ignores a typed expiry: the driver profile owns it.
        $this->post("/documents/{$licence->id}/versions", ['file' => UploadedFile::fake()->image('dl.jpg'), 'expires_on' => '2040-01-01']);
        $this->assertSame('2026-12-10', $this->inOrganization(fn () => $licence->fresh()->expires_on->toDateString()));

        $this->inOrganization(fn () => $driver->update(['licence_expiry' => '2031-12-10']));
        $this->assertSame('2031-12-10', $this->inOrganization(fn () => $licence->fresh()->expires_on->toDateString()));
    }

    public function test_compliance_list_orders_by_urgency_filters_by_status_and_hides_archived_records(): void
    {
        $this->inOrganization(function () {
            $vehicle = Vehicle::factory()->create();
            $doc = fn (string $type) => $vehicle->documents()->where('type', $type)->sole();
            $doc('insurance')->forceFill(['expires_on' => '2026-11-20', 'current_version_id' => null])->save();  // expired
            $doc('puc')->forceFill(['expires_on' => '2026-12-10'])->save();                                       // expiring
            $archived = Vehicle::factory()->create(['registration_no' => 'KL99ZZ9999']);
            $archived->forceFill(['archived_at' => now()])->save();
        });
        app(CurrentOrganization::class)->set($this->organization);

        $labels = fn (string $status) => Livewire::test(ComplianceTable::class)->set('filters.status', $status)
            ->viewData('rows')->getCollection()->map->label()->all();
        $this->assertSame(['Insurance'], $labels('expired'));
        $this->assertSame(['Pollution certificate (PUC)'], $labels('expiring'));
        $this->assertSame(['Fitness certificate', 'Registration certificate (RC)', 'Road tax'], collect($labels('missing'))->sort()->values()->all());

        Livewire::test(ComplianceTable::class)->assertDontSee('KL 99 ZZ 9999');
        $this->assertSame(5, Livewire::test(ComplianceTable::class)->viewData('rows')->total());
    }

    public function test_required_documents_cannot_be_removed_but_optional_ones_can(): void
    {
        $vehicle = $this->inOrganization(fn () => Vehicle::factory()->create());
        $insurance = $this->vehicleDocument('insurance');
        $this->delete("/documents/{$insurance->id}")->assertForbidden();

        $this->post('/documents', ['documentable_type' => 'vehicle', 'documentable_id' => $vehicle->id, 'type' => 'permit_state'])->assertRedirect();
        $permit = $this->inOrganization(fn () => Document::where('type', 'permit_state')->sole());
        $this->post("/documents/{$permit->id}/versions", ['file' => UploadedFile::fake()->image('permit.jpg')]);
        $path = $this->inOrganization(fn () => $permit->fresh('currentVersion')->currentVersion->path);

        $this->delete("/documents/{$permit->id}")->assertRedirect("/vehicles/{$vehicle->id}");
        $this->assertNull($this->inOrganization(fn () => Document::find($permit->id)));
        Storage::disk('local')->assertMissing($path);

        $this->post('/documents', ['documentable_type' => 'vehicle', 'documentable_id' => $vehicle->id, 'type' => 'licence'])->assertSessionHasErrors('type');
    }

    public function test_access_needs_document_permissions(): void
    {
        $insurance = $this->vehicleDocument('insurance');
        $this->post("/documents/{$insurance->id}/versions", ['file' => UploadedFile::fake()->image('p.jpg')]);
        $version = $this->inOrganization(fn () => $insurance->fresh()->current_version_id);

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Accountant'));
        $this->get("/documents/{$insurance->id}")->assertOk()->assertDontSee('Upload a renewed');
        $this->get("/documents/{$insurance->id}/versions/{$version}")->assertOk();
        $this->post("/documents/{$insurance->id}/verify")->assertForbidden();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Driver'));
        $this->get("/documents/{$insurance->id}/versions/{$version}")->assertForbidden();

        $this->post('/logout');
        $this->get("/documents/{$insurance->id}/versions/{$version}")->assertRedirect('/login');
    }
}
