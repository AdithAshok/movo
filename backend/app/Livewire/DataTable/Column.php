<?php

namespace App\Livewire\DataTable;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/** One table column: how it renders, sorts, searches and exports. */
final class Column
{
    public ?string $sortColumn = null;

    public ?string $searchColumn = null;

    public bool $numeric = false;

    public bool $hiddenByDefault = false;

    private ?Closure $format = null;

    private ?Closure $export = null;

    private function __construct(public readonly string $key, public readonly string $label) {}

    public static function make(string $key, string $label): self
    {
        return new self($key, $label);
    }

    /** Sort by this database column (defaults to the key). Only declared columns can ever be sorted. */
    public function sortable(?string $column = null): self
    {
        $this->sortColumn = $column ?? $this->key;

        return $this;
    }

    /** Include this database column in the search box (LIKE, bound parameter). */
    public function searchable(?string $column = null): self
    {
        $this->searchColumn = $column ?? $this->key;

        return $this;
    }

    /** Right-aligned with tabular numbers. */
    public function numeric(): self
    {
        $this->numeric = true;

        return $this;
    }

    /** Hidden until the viewer turns it on (remembered in their browser). */
    public function hidden(): self
    {
        $this->hiddenByDefault = true;

        return $this;
    }

    /**
     * @template TRow of Model
     *
     * @param  Closure(TRow): (string|Htmlable|null)  $format  plain strings are escaped
     */
    public function format(Closure $format): self
    {
        $this->format = $format;

        return $this;
    }

    /**
     * @template TRow of Model
     *
     * @param  Closure(TRow): (string|int|float|null)  $export  value written to CSV (defaults to the displayed text)
     */
    public function export(Closure $export): self
    {
        $this->export = $export;

        return $this;
    }

    public function value(Model $row): string|Htmlable|null
    {
        return $this->format ? ($this->format)($row) : (string) data_get($row, $this->key);
    }

    public function exportValue(Model $row): string
    {
        $value = $this->export ? ($this->export)($row) : $this->value($row);
        $text = $value instanceof Htmlable ? trim(preg_replace('/\s+/', ' ', strip_tags($value->toHtml()))) : (string) $value;

        // CSV formula injection: spreadsheet apps run cells that start with these characters.
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}
