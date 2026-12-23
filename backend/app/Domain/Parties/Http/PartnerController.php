<?php

namespace App\Domain\Parties\Http;

use App\Domain\Identity\Phone;
use App\Domain\Parties\Models\Partner;
use App\Domain\Parties\Models\PartnerCategory;
use App\Domain\Telemetry\Maps;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Places we know (stays, food, things to do, help for the vehicle): contacts, tie-up terms, and where they are (for trip plans). */
class PartnerController
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $categories = PartnerCategory::listed();
        $type = $categories->firstWhere('key', $request->query('type'));
        $group = isset(PartnerCategory::GROUPS[$request->query('group')]) ? $request->query('group') : $type?->group;
        $partners = Partner::query()->with('category')
            ->when(! $request->boolean('archived'), fn (Builder $b) => $b->whereNull('archived_at'))
            ->when($type, fn (Builder $b) => $b->where('type', $type->key), fn (Builder $b) => $b->when($group,
                fn (Builder $g) => $g->whereIn('type', $categories->where('group', $group)->pluck('key'))))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('name', 'like', "%{$q}%")
                ->orWhere('place', 'like', "%{$q}%")->orWhere('address', 'like', "%{$q}%")))
            ->orderBy('place')->orderByDesc('has_tie_up')->orderBy('name')->paginate(30)->withQueryString();

        return view('partners.index', ['partners' => $partners, 'q' => $q, 'type' => $type, 'group' => $group]);
    }

    public function create(Request $request): View
    {
        $type = PartnerCategory::listed()->whereNull('archived_at')->firstWhere('key', $request->query('type'))->key ?? 'hotel';

        return view('partners.form', ['partner' => new Partner(['type' => $type, 'place' => $request->query('place')]), 'categories' => PartnerCategory::listed()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $partner = Partner::create($this->validated($request));

        return to_route('partners.index', ['q' => $partner->place])->with('status', "{$partner->name} added.".$this->located($partner));
    }

    public function edit(Partner $partner): View
    {
        return view('partners.form', ['partner' => $partner, 'categories' => PartnerCategory::listed()]);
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

    /** The kinds of place: the pre-filled list plus the business's own. */
    public function categories(): View
    {
        return view('partners.categories', ['categories' => PartnerCategory::listed(),
            'counts' => Partner::whereNull('archived_at')->toBase()->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type')]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $this->category($request);
        $key = Str::slug($data['name']) ?: 'category';
        $taken = PartnerCategory::listed()->pluck('key');
        for ($n = 2; $taken->contains($key); $n++) {
            $key = Str::slug($data['name']).'-'.$n;
        }
        PartnerCategory::create(['key' => $key, ...$data]);

        return to_route('partners.categories')->with('status', "{$data['name']} added.");
    }

    public function updateCategory(Request $request, PartnerCategory $category): RedirectResponse
    {
        $category->fill($this->category($request, $category));
        $category->archived_at = $request->boolean('archived') ? ($category->archived_at ?? now()) : null;   // hidden from new partners, kept on old ones
        $category->save();

        return to_route('partners.categories')->with('status', "{$category->name} saved.");
    }

    /** @return array{name: string, group: string} */
    private function category(Request $request, ?PartnerCategory $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('partner_categories')->where('organization_id', $category->organization_id ?? app(CurrentOrganization::class)->require())->ignore($category)],
            'group' => ['required', Rule::in(array_keys(PartnerCategory::GROUPS))],
        ], ['name.unique' => 'There is already a category with this name.']);
    }

    private function located(Partner $partner): string
    {
        return $partner->latitude === null && Maps::enabled() ? ' Google could not find the address, so it shows on bookings by its town only.' : '';
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Partner $partner = null): array
    {
        $data = $request->validate([
            // An archived category is still fine for a partner that already has it.
            'type' => ['required', Rule::in(PartnerCategory::listed()->filter(fn ($c) => ! $c->archived_at || $c->key === $partner?->type)->pluck('key'))],
            'name' => ['required', 'string', 'max:255'],
            'place' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'tie_up' => ['nullable', 'string', 'max:2000'],
            'has_tie_up' => ['boolean'],
        ], ['place.required' => 'Enter the town or area, e.g. Munnar. Bookings through it then show this place.', 'type.*' => 'Choose what kind of place this is.']);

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
