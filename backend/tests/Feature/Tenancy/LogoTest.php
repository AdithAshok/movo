<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Logo;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LogoTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
    }

    /** A real 900×300 PNG with a transparent background and a solid block in the middle. */
    private function transparentPng(int $width = 900, int $height = 300): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, (int) ($width / 3), (int) ($height / 3), (int) (2 * $width / 3), (int) (2 * $height / 3), imagecolorallocatealpha($image, 11, 18, 48, 0));
        $path = tempnam(sys_get_temp_dir(), 'logo').'.png';
        imagepng($image, $path);

        return new UploadedFile($path, 'logo.png', 'image/png', null, true);
    }

    public function test_the_logo_is_stored_as_a_small_transparent_png_and_replaced_cleanly(): void
    {
        $this->get('/settings/business')->assertOk()->assertSee('No logo yet');
        $this->post('/settings/business/logo', ['logo' => $this->transparentPng()])->assertRedirect('/settings/business')->assertSessionHasNoErrors();

        $first = $this->organization->fresh()->settings['logo_path'];
        Storage::disk('local')->assertExists($first);
        $stored = imagecreatefromstring(Storage::disk('local')->get($first));
        $this->assertSame([600, 200], [imagesx($stored), imagesy($stored)]);   // scaled to the 600 px edge
        $this->assertSame(127, (imagecolorat($stored, 5, 5) >> 24) & 0x7F);    // corner still transparent
        $this->assertSame(0, (imagecolorat($stored, 300, 100) >> 24) & 0x7F);  // logo itself opaque

        $this->get('/business/logo')->assertOk()->assertHeader('content-type', 'image/png');
        $this->get('/settings/business')->assertSee('Replace logo')->assertSee('/business/logo?v=', false);

        // Replacing removes the old file; removing leaves nothing behind.
        $this->post('/settings/business/logo', ['logo' => $this->transparentPng(400, 200)])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($first);
        $this->delete('/settings/business/logo')->assertRedirect('/settings/business');
        $this->assertNull($this->organization->fresh()->settings['logo_path'] ?? null);
        $this->assertSame([], Storage::disk('local')->allFiles("orgs/{$this->organization->id}/branding"));
        $this->get('/business/logo')->assertNotFound();
    }

    public function test_unsuitable_files_are_refused(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post('/settings/business/logo', ['logo' => $svg])->assertSessionHasErrors('logo');
        $this->post('/settings/business/logo', ['logo' => $this->transparentPng(40, 20)])->assertSessionHasErrors('logo');
        $this->post('/settings/business/logo', [])->assertSessionHasErrors('logo');
        $this->assertNull(Logo::path($this->organization->fresh()));
    }

    public function test_the_logo_appears_on_pdfs_and_report_pages(): void
    {
        $this->post('/settings/business/logo', ['logo' => $this->transparentPng()]);
        $organization = $this->organization->fresh();
        [$booking, $quotation, $invoice] = app(CurrentOrganization::class)->runAs($organization, function () {
            $booking = Booking::factory()->create(['status' => 'confirmed']);

            return [$booking, Quotation::factory()->create(['booking_id' => $booking->id]), Invoice::factory()->create(['booking_id' => $booking->id, 'party_id' => $booking->party_id])];
        });
        app(CurrentOrganization::class)->set($organization);

        $vars = ['organization' => $organization, 'timezone' => 'Asia/Kolkata'];
        $this->assertStringContainsString('src="data:image/png;base64,', view('bookings.quote-pdf', $vars + ['booking' => $booking, 'quotation' => $quotation])->render());
        $this->assertStringContainsString('src="data:image/png;base64,', view('invoices.pdf', $vars + ['invoice' => $invoice->load(['lines', 'customer', 'booking'])])->render());
        $this->get("/bookings/{$booking->id}/quotations/{$quotation->id}/pdf")->assertOk();

        foreach (['/money/profit', '/money/trial-balance'] as $report) {
            $this->get($report)->assertOk()->assertSee('class="report-logo"', false)->assertSee('Print');
        }
    }

    public function test_only_settings_managers_change_it_but_every_member_sees_it(): void
    {
        $this->post('/settings/business/logo', ['logo' => $this->transparentPng()]);
        $manager = $this->addMember($this->organization, User::factory()->create(), 'Fleet Manager');

        $this->actingAs($manager)->post('/settings/business/logo', ['logo' => $this->transparentPng()])->assertForbidden();
        $this->delete('/settings/business/logo')->assertForbidden();
        $this->get('/business/logo')->assertOk();

        // Another business never gets this logo.
        $this->signInWithOrganization();
        $this->get('/business/logo')->assertNotFound();
    }
}
