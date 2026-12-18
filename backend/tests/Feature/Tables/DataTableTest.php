<?php

namespace Tests\Feature\Tables;

use App\Domain\Audit\AuditLog;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Audit\ActivityTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** The shared DataTable base, exercised through its first real table (Settings > Activity). */
class DataTableTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->signInWithOrganization(['name' => 'Asha']);
        $this->organization = $this->owner->organizations()->first();
        app(CurrentOrganization::class)->set($this->organization);  // Livewire::test does not run route middleware

        AuditLog::factory()->create(['event' => 'created', 'description' => 'Branch Kochi opened', 'user_id' => $this->owner->id]);
        AuditLog::factory()->create(['event' => 'updated', 'changes' => ['name' => ['Kochi', 'Kochi Central']]]);
        AuditLog::factory()->create(['event' => 'deleted', 'description' => '100% done', 'ip_address' => '10.0.0.7']);
    }

    private function table(): Testable
    {
        return Livewire::test(ActivityTable::class);
    }

    /** @return list<int> ids shown on the current page */
    private function shownIds(Testable $table): array
    {
        return $table->viewData('rows')->pluck('id')->all();
    }

    public function test_lists_only_the_current_organisations_entries_newest_first(): void
    {
        $other = $this->createOrganization();
        app(CurrentOrganization::class)->runAs($other, fn () => AuditLog::factory()->create(['description' => 'Someone else']));

        $ids = AuditLog::orderByDesc('id')->pluck('id')->all();
        $this->assertSame($ids, $this->shownIds($this->table()->assertDontSee('Someone else')));
    }

    public function test_search_matches_people_and_changed_values_and_treats_wildcards_literally(): void
    {
        $this->assertCount(1, $this->shownIds($this->table()->set('search', 'Asha')));
        $this->assertCount(1, $this->shownIds($this->table()->set('search', 'Kochi Central')));
        $this->assertCount(1, $this->shownIds($this->table()->set('search', '100%')));
        // As SQL wildcards these would match every row; matched literally only "100% done" has a %.
        $this->assertCount(1, $this->shownIds($this->table()->set('search', '%')));
        $this->assertCount(0, $this->shownIds($this->table()->set('search', '_')->assertSee('No matches')));
    }

    public function test_sorting_only_uses_declared_columns(): void
    {
        $asc = AuditLog::orderBy('id')->pluck('id')->all();

        $this->assertSame($asc, $this->shownIds($this->table()->call('sortBy', 'created_at')));

        // Tampered values from the browser fall back to the default order instead of reaching SQL.
        $default = array_reverse($asc);
        $this->assertSame($default, $this->shownIds($this->table()->set('sort', 'id; DROP TABLE users')->set('direction', 'asc')));
        $this->assertSame($default, $this->shownIds($this->table()->call('sortBy', 'changes')));
        $this->assertSame($default, $this->shownIds($this->table()->set('sort', 'created_at')->set('direction', 'sideways')));
    }

    public function test_filters_apply_only_declared_options(): void
    {
        $this->assertCount(1, $this->shownIds($this->table()->set('filters.event', 'updated')));
        $this->assertCount(1, $this->shownIds($this->table()->set('filters.user', (string) $this->owner->id)));
        $this->assertCount(3, $this->shownIds($this->table()->set('filters.event', "updated' OR 1=1 --")));
        $this->assertCount(3, $this->shownIds($this->table()->set('filters.nonexistent', 'x')));
    }

    public function test_page_size_is_limited_to_the_allowed_sizes(): void
    {
        AuditLog::factory()->count(120)->create();

        $this->assertCount(25, $this->shownIds($this->table()));
        $this->assertCount(50, $this->shownIds($this->table()->set('perPage', 50)));
        $this->assertCount(25, $this->shownIds($this->table()->set('perPage', 100000)));
    }

    public function test_export_streams_the_filtered_rows_as_safe_csv(): void
    {
        AuditLog::factory()->create(['event' => 'updated', 'description' => '=HYPERLINK("http://evil.example","click")']);

        $response = $this->table()->set('filters.event', 'updated')->instance()->export();
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();

        $this->assertStringStartsWith("\xEF\xBB\xBFWhen,Who,What,Record,Details,\"IP address\"", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);     // formula neutralised
        $this->assertStringContainsString('Kochi', $csv);
        $this->assertStringNotContainsString('Branch Kochi opened', $csv);  // filtered out
        $this->assertStringContainsString('activity-', $response->headers->get('content-disposition'));
    }

    public function test_export_needs_the_export_permission(): void
    {
        $role = Role::query()->create(['name' => 'Auditor', 'guard_name' => 'web', 'organization_id' => $this->organization->id]);
        $role->givePermissionTo('activity.view');
        $auditor = $this->addMember($this->organization, User::factory()->create(), 'Auditor');
        $this->actingAs($auditor);
        app(CurrentOrganization::class)->set($this->organization);

        $this->table()->assertOk()->assertDontSee('Export CSV')->call('export')->assertForbidden();
    }

    public function test_the_table_itself_requires_its_permission(): void
    {
        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Accountant'));
        app(CurrentOrganization::class)->set($this->organization);

        $this->table()->assertForbidden();
    }

    public function test_activity_page_renders_the_table(): void
    {
        $this->get('/settings/activity')->assertOk()->assertSee('Export CSV')->assertSee('Kochi Central');
    }
}
