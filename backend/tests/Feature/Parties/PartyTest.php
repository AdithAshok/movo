<?php

namespace Tests\Feature\Parties;

use App\Domain\Identity\Models\User;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Parties\PartyTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PartyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = $this->signInWithOrganization();
        $this->organization = $owner->organizations()->first();
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** @return array<string, mixed> */
    private function company(array $overrides = []): array
    {
        return array_merge([
            'kind' => 'company', 'name' => 'Malabar Tours Pvt Ltd', 'contact_person' => 'Anil',
            'phone' => '98470 11111', 'email' => 'Bookings@Malabar.example', 'gstin' => '27aapfu0939f1zv',
            'is_customer' => '1', 'is_supplier' => '0',
        ], $overrides);
    }

    public function test_adding_a_company_validates_and_normalises_gst_details(): void
    {
        $this->post('/parties', $this->company())->assertRedirect();

        $party = $this->inOrganization(fn () => Party::sole());
        $this->assertSame('27AAPFU0939F1ZV', $party->gstin);
        $this->assertSame('27', $party->state_code);   // taken from the GSTIN
        $this->assertSame('+919847011111', $party->phone);
        $this->assertSame('bookings@malabar.example', $party->email);

        $this->get("/parties/{$party->id}")->assertOk()->assertSee('Malabar Tours Pvt Ltd')->assertSee('Maharashtra')->assertSee('Customer');
    }

    public function test_invalid_or_duplicate_details_are_refused(): void
    {
        $this->post('/parties', $this->company());

        $this->post('/parties', $this->company(['name' => 'Copy', 'phone' => '9847022222']))
            ->assertSessionHasErrors(['gstin' => 'Another customer or supplier already has this GSTIN.']);
        $this->post('/parties', $this->company(['name' => 'Copy', 'gstin' => '', 'phone' => '+91 98470 11111']))
            ->assertSessionHasErrors(['phone' => 'Malabar Tours Pvt Ltd already has this mobile number.']);
        $this->post('/parties', $this->company(['gstin' => '27AAPFU0939F1ZW', 'phone' => '']))->assertSessionHasErrors('gstin');
        $this->post('/parties', $this->company(['gstin' => '', 'phone' => '', 'is_customer' => '0', 'is_supplier' => '0']))
            ->assertSessionHasErrors(['is_supplier' => 'Tick customer, supplier or both.']);
    }

    public function test_list_filters_customers_and_suppliers_and_searches_by_phone_or_gstin(): void
    {
        $this->inOrganization(function () {
            Party::factory()->create(['name' => 'Ravi Menon', 'phone' => '+919847011111']);
            Party::factory()->create(['name' => 'Sree Travels', 'is_customer' => false, 'is_supplier' => true, 'phone' => '+919847022222', 'gstin' => '27AAPFU0939F1ZV']);
            Party::factory()->create(['name' => 'Gone Ltd'])->forceFill(['archived_at' => now()])->save();
        });
        app(CurrentOrganization::class)->set($this->organization);

        $names = fn (array $set) => collect($set)->reduce(fn ($t, $v, $k) => $t->set($k, $v), Livewire::test(PartyTable::class))
            ->viewData('rows')->pluck('name')->all();
        $this->assertSame(['Ravi Menon', 'Sree Travels'], $names([]));
        $this->assertSame(['Sree Travels'], $names(['filters.role' => 'supplier']));
        $this->assertSame(['Gone Ltd'], $names(['filters.role' => 'archived']));
        $this->assertSame(['Ravi Menon'], $names(['search' => '98470 11111']));
        $this->assertSame(['Sree Travels'], $names(['search' => '27aapfu']));
    }

    public function test_changes_are_audited_and_permissions_apply(): void
    {
        $this->post('/parties', $this->company());
        $party = $this->inOrganization(fn () => Party::sole());
        $this->put("/parties/{$party->id}", $this->company(['is_supplier' => '1']));
        $this->get("/parties/{$party->id}")->assertSee('Customer and supplier')->assertSee('Is Supplier');

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Fleet Manager'));
        $this->get('/parties')->assertOk()->assertDontSee('Add customer');
        $this->get('/parties/create')->assertForbidden();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Booking Manager'));
        $this->get('/parties/create')->assertOk();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Driver'));
        $this->get('/parties')->assertForbidden();
    }
}
