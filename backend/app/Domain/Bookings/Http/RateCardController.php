<?php

namespace App\Domain\Bookings\Http;

use App\Domain\Bookings\Models\RateCard;
use App\Domain\Fleet\Enums\VehicleCategory;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Settings > Rate cards. Quotes copy the figures, so changing a card never changes a sent quote. */
class RateCardController
{
    public function index(): View
    {
        return view('settings.rate-cards', ['rateCards' => RateCard::orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('settings.rate-card', ['rateCard' => new RateCard(['basis' => 'trip', 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        RateCard::create($this->validated($request));

        return to_route('rate-cards.index')->with('status', 'Rate card added.');
    }

    public function edit(RateCard $rateCard): View
    {
        return view('settings.rate-card', ['rateCard' => $rateCard]);
    }

    public function update(Request $request, RateCard $rateCard): RedirectResponse
    {
        $rateCard->update($this->validated($request));

        return to_route('rate-cards.index')->with('status', 'Rate card saved. Quotes already sent keep their old figures.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $money = function (string $attribute, mixed $value, Closure $fail) {
            if (Money::toMinor(is_scalar($value) ? (string) $value : null) === null) {
                $fail('Enter an amount in rupees, for example 4000 or 23.');
            }
        };

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'vehicle_category' => ['nullable', Rule::enum(VehicleCategory::class)],
            'basis' => ['required', Rule::in(array_keys(RateCard::BASES))],
            'base' => ['required', $money],
            'included_km' => ['required', 'integer', 'between:0,10000'],
            'extra_km' => ['required', $money],
            'driver_bata' => ['nullable', $money],
            'night_halt' => ['nullable', $money],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return [
            'name' => $data['name'],
            'vehicle_category' => $data['vehicle_category'] ?? null,
            'basis' => $data['basis'],
            'base_minor' => Money::toMinor($data['base']),
            'included_km' => (int) $data['included_km'],
            'extra_km_minor' => Money::toMinor($data['extra_km']),
            'driver_bata_minor' => Money::toMinor($data['driver_bata'] ?? null) ?? 0,
            'night_halt_minor' => Money::toMinor($data['night_halt'] ?? null) ?? 0,
            'notes' => $data['notes'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
