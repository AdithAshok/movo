<?php

namespace App\Domain\Parties\Http;

use App\Domain\Identity\Phone;
use App\Domain\Parties\Models\Partner;
use App\Domain\Telemetry\Maps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Hotels and restaurants we know: contacts, tie-up terms, and where they are (for trip plans). */
class PartnerController
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $type = $request->query('type');
        $partners = Partner::query()
            ->when(! $request->boolean('archived'), fn (Builder $b) => $b->whereNull('archived_at'))
            ->when(isset(Partner::TYPES[$type]), fn (Builder $b) => $b->where('type', $type))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('name', 'like', "%{$q}%")
                ->orWhere('place', 'like', "%{$q}%")->orWhere('address', 'like', "%{$q}%")))
            ->orderBy('place')->orderByDesc('has_tie_up')->orderBy('name')->paginate(30)->withQueryString();

        return view('partners.index', ['partners' => $partners, 'q' => $q, 'type' => $type]);
    }

    public function create(Request $request): View
    {
        return view('partners.form', ['partner' => new Partner(['type' => $request->query('type') === 'restaurant' ? 'restaurant' : 'hotel', 'place' => $request->query('place')])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $partner = Partner::create($this->validated($request));

        return to_route('partners.index', ['q' => $partner->place])->with('status', "{$partner->name} added.".$this->located($partner));
    }

    public function edit(Partner $partner): View
    {
        return view('partners.form', ['partner' => $partner]);
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        $partner->update($this->validated($request, $partner));

        return to_route('partners.index', ['q' => $partner->place])->with('status', 'Changes saved.'.$this->located($partner));
    }

    public function archive(Partner $partner): RedirectResponse
    {
        $partner->forceFill(['archived_at' => $partner->archived_at ? null : now()])->save();

        return to_route('partners.index')->with('status', $partner->archived_at ? "{$partner->name} archived." : "{$partner->name} restored.");
    }

    private function located(Partner $partner): string
    {
        return $partner->latitude === null && Maps::enabled() ? ' Google could not find the address, so it shows on bookings by its town only.' : '';
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Partner $partner = null): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Partner::TYPES))],
            'name' => ['required', 'string', 'max:255'],
            'place' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'tie_up' => ['nullable', 'string', 'max:2000'],
            'has_tie_up' => ['boolean'],
        ], ['place.required' => 'Enter the town or area, e.g. Munnar. Bookings through it then show this '.($request->input('type') === 'restaurant' ? 'restaurant.' : 'hotel.')]);

        if (filled($data['phone'] ?? null)) {
            $data['phone'] = Phone::normalize($data['phone']) ?? $data['phone'];   // landlines stay as typed
        }
        $data['has_tie_up'] = $request->boolean('has_tie_up');
        // Find it on the map again only when where it is changed.
        if (! $partner || $partner->address !== ($data['address'] ?? null) || $partner->place !== $data['place'] || $partner->latitude === null) {
            $point = Maps::geocode(implode(', ', array_filter([$data['name'], $data['address'] ?? null, $data['place']])))
                ?? Maps::geocode(implode(', ', array_filter([$data['address'] ?? null, $data['place']])));
            $data['latitude'] = $point['lat'] ?? null;
            $data['longitude'] = $point['lng'] ?? null;
        }

        return $data;
    }
}
