<?php

namespace App\Domain\Parties\Http;

use App\Domain\Identity\Phone;
use App\Domain\Parties\Gstin;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\CurrentOrganization;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PartyController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('parties.index');
    }

    public function create(Request $request): View
    {
        $supplier = $request->query('role') === 'supplier';

        return view('parties.create', ['party' => new Party(['kind' => 'individual', 'is_customer' => ! $supplier, 'is_supplier' => $supplier])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $party = Party::create($this->validated($request));

        return to_route('parties.show', $party)->with('status', "{$party->name} added.");
    }

    public function show(Party $party): View
    {
        return view('parties.show', ['party' => $party]);
    }

    public function edit(Party $party): View
    {
        return view('parties.edit', ['party' => $party]);
    }

    public function update(Request $request, Party $party): RedirectResponse
    {
        $party->update($this->validated($request, $party));

        return to_route('parties.show', $party)->with('status', 'Changes saved.');
    }

    public function archive(Party $party): RedirectResponse
    {
        $party->forceFill(['archived_at' => now()])->save();

        return to_route('parties.show', $party)->with('status', "{$party->name} archived.");
    }

    public function restore(Party $party): RedirectResponse
    {
        $party->forceFill(['archived_at' => null])->save();

        return to_route('parties.show', $party)->with('status', "{$party->name} restored.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Party $party = null): array
    {
        $phone = Phone::normalize($request->input('phone'));
        $gstin = Gstin::normalize($request->input('gstin')) ?: null;
        $request->merge(['gstin' => $gstin, 'is_customer' => $request->boolean('is_customer'), 'is_supplier' => $request->boolean('is_supplier')]);

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Party::KINDS))],
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) use ($phone, $party) {
                if ($phone === null) {
                    $fail('Enter a 10-digit Indian mobile number.');
                } elseif ($other = Party::where('phone', $phone)->whereKeyNot($party?->id)->first()) {
                    $fail("{$other->name} already has this mobile number.");
                }
            }],
            'email' => ['nullable', 'email', 'max:255'],
            'gstin' => ['nullable', function (string $attribute, mixed $value, Closure $fail) use ($gstin) {
                if (! Gstin::isValid((string) $gstin)) {
                    $fail('This GSTIN is not valid. Check it against the GST certificate (15 characters, e.g. 32ABCDE1234F1Z5).');
                }
            }, Rule::unique('parties')->where('organization_id', $this->current->id())->ignore($party?->id)],
            'state_code' => ['nullable', Rule::in(array_keys(config('india.states')))],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_customer' => ['boolean'],
            'is_supplier' => ['boolean', function (string $attribute, mixed $value, Closure $fail) use ($request) {
                if (! $request->boolean('is_customer') && ! $value) {
                    $fail('Tick customer, supplier or both.');
                }
            }],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['gstin.unique' => 'Another customer or supplier already has this GSTIN.']);

        $data['phone'] = $phone;
        $data['email'] = isset($data['email']) ? Str::lower($data['email']) : null;
        // The GSTIN fixes the state (place of supply); otherwise use what was chosen.
        $data['state_code'] = $gstin ? Gstin::stateCode($gstin) : ($data['state_code'] ?? null);

        return $data;
    }
}
