<?php

namespace App\Livewire\DataTable;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Base for every list screen: search, filters, sorting, pagination, column choice and CSV export.
 *
 * Livewire public properties come from the browser and can be tampered with, so every one is
 * checked against the declared columns, filters and page sizes before it touches the query.
 *
 * @template TModel of Model
 */
abstract class DataTable extends Component
{
    use WithPagination;

    public const PAGE_SIZES = [25, 50, 100];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var array<string, string> */
    #[Url(except: [])]
    public array $filters = [];

    #[Url(except: '')]
    public string $sort = '';

    #[Url(except: '')]
    public string $direction = '';

    #[Url(except: 25)]
    public int $perPage = 25;

    /** Permission needed to see the table at all; re-checked on every Livewire request. */
    protected string $permission;

    /** Default order: a column key from columns() or a database column, and its direction. */
    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected string $emptyTitle = 'Nothing here yet';

    protected string $emptyText = '';

    /** @return Builder<TModel> base query; tenant scoping comes from the model */
    abstract protected function query(): Builder;

    /** @return list<Column> */
    abstract protected function columns(): array;

    /** @return list<Filter> */
    protected function filters(): array
    {
        return [];
    }

    protected function exportName(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public function boot(): void
    {
        abort_unless(auth()->user()?->can($this->permission), 403);
    }

    public function updating(string $name): void
    {
        if ($name === 'search' || $name === 'perPage' || str_starts_with($name, 'filters')) {
            $this->resetPage();
        }
    }

    public function sortBy(string $key): void
    {
        if (! $this->sortableColumn($key)) {
            return;
        }

        $this->direction = $this->sort === $key && $this->direction === 'asc' ? 'desc' : 'asc';
        $this->sort = $key;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
    }

    public function export(): StreamedResponse
    {
        abort_unless(auth()->user()->can('data.export'), 403);

        $columns = $this->columns();
        $query = $this->filteredQuery();

        return response()->streamDownload(function () use ($columns, $query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");  // UTF-8 BOM so Excel shows ₹ and Indian-language names correctly
            fputcsv($out, array_map(fn (Column $c) => $c->label, $columns));
            foreach ($query->lazy(500) as $row) {
                fputcsv($out, array_map(fn (Column $c) => $c->exportValue($row), $columns));
            }
            fclose($out);
        }, $this->exportName().'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(): View
    {
        $columns = $this->columns();
        [$sortKey, $direction] = $this->activeSort();

        return view('tables.data-table', [
            'rows' => $this->paginate(),
            'columns' => $columns,
            'filterDefinitions' => $this->filters(),
            'sortKey' => $sortKey,
            'sortDirection' => $direction,
            'isFiltered' => trim($this->search) !== '' || $this->activeFilterValues() !== [],
            'canExport' => auth()->user()->can('data.export'),
            'tableKey' => $this->exportName(),
            'hasSearch' => collect($columns)->contains(fn (Column $c) => $c->searchColumn !== null) || $this->searchIsCustom(),
            'emptyTitle' => $this->emptyTitle,
            'emptyText' => $this->emptyText,
        ]);
    }

    /** @return LengthAwarePaginator<int, TModel> */
    protected function paginate(): LengthAwarePaginator
    {
        $perPage = in_array($this->perPage, self::PAGE_SIZES, true) ? $this->perPage : self::PAGE_SIZES[0];

        return $this->filteredQuery()->paginate($perPage);
    }

    /** @return Builder<TModel> query with only validated search, filters and sort applied */
    public function filteredQuery(): Builder
    {
        $query = $this->query();

        $term = trim(mb_substr($this->search, 0, 100));
        if ($term !== '') {
            $this->applySearch($query, $term);
        }

        $definitions = collect($this->filters())->keyBy('key');
        foreach ($this->activeFilterValues() as $key => $value) {
            ($definitions[$key]->apply)($query, $value);
        }

        [$sortKey, $direction] = $this->activeSort();
        $column = $this->sortableColumn($sortKey)->sortColumn ?? $this->defaultSort;
        $query->orderBy($column, $direction);
        $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);  // stable paging on ties

        return $query;
    }

    /**
     * Default search: OR of LIKE over searchable columns, with % and _ in the term matched literally.
     *
     * @param  Builder<TModel>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $columns = collect($this->columns())->pluck('searchColumn')->filter()->values();
        if ($columns->isEmpty()) {
            return;
        }

        $like = $this->likePattern($term);
        $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'like', $like);
            }
        });
    }

    /** Override and return true when applySearch() is overridden without searchable columns. */
    protected function searchIsCustom(): bool
    {
        return false;
    }

    protected function likePattern(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }

    /** @return array<string, string> only filters whose value is one of their declared options */
    protected function activeFilterValues(): array
    {
        $active = [];
        foreach ($this->filters() as $filter) {
            $value = $this->filters[$filter->key] ?? null;
            if (is_scalar($value) && $value !== '' && array_key_exists((string) $value, $filter->options)) {
                $active[$filter->key] = (string) $value;
            }
        }

        return $active;
    }

    /** @return array{0: string, 1: 'asc'|'desc'} */
    protected function activeSort(): array
    {
        $key = $this->sortableColumn($this->sort) ? $this->sort : '';
        $direction = $key === '' ? $this->defaultDirection : ($this->direction === 'asc' ? 'asc' : 'desc');

        return [$key, $direction === 'asc' ? 'asc' : 'desc'];
    }

    private function sortableColumn(string $key): ?Column
    {
        return collect($this->columns())->first(fn (Column $c) => $c->key === $key && $c->sortColumn !== null);
    }
}
