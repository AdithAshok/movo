<?php

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Http\SetCurrentOrganization;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ForeignIdColumnDefinition;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentOrganization::class);
    }

    public function boot(): void
    {
        // Livewire's update requests must resolve the organisation like the page that rendered them.
        Livewire::addPersistentMiddleware([SetCurrentOrganization::class]);

        /*
         * Migration helpers: every tenant table calls $table->tenant() after $table->id(),
         * and references other tenant tables with $table->tenantForeignId('x_id', 'xs').
         * The composite key (organization_id, x_id) -> xs(organization_id, id) makes the
         * database itself reject a row that points into another organisation.
         */
        Blueprint::macro('tenant', function (): void {
            /** @var Blueprint $this */
            $this->foreignId('organization_id')->constrained()->restrictOnDelete();
            $this->unique(['organization_id', 'id']);
        });

        Blueprint::macro('tenantForeignId', function (string $column, string $table): ForeignIdColumnDefinition {
            /** @var Blueprint $this */
            $definition = $this->foreignId($column);
            $this->foreign(['organization_id', $column])->references(['organization_id', 'id'])->on($table);

            return $definition;
        });
    }
}
