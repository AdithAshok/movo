<?php

namespace App\Livewire\DataTable;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A dropdown filter. Only values listed in $options are ever applied. */
final class Filter
{
    /** @param  array<string, string>  $options  value => label */
    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly array $options,
        public readonly Closure $apply,
    ) {}

    /**
     * @template TRow of Model
     *
     * @param  array<string, string>  $options
     * @param  Closure(Builder<TRow>, string): mixed  $apply
     */
    public static function make(string $key, string $label, array $options, Closure $apply): self
    {
        return new self($key, $label, $options, $apply);
    }
}
