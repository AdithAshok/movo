<?php

namespace App\Domain\Billing\Http;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Models\Receipt;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Ledger\Models\Account;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReceiptController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('receipts.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->current->require();
        $data = $request->validate([
            'party_id' => ['required', Rule::exists('parties', 'id')->where('organization_id', $organization)],
            'booking_id' => ['nullable', Rule::exists('bookings', 'id')->where('organization_id', $organization)],
            'received_on' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()],
            'amount' => ['required', 'string', 'max:20'],
            'method' => ['required', Rule::in(array_keys(Receipt::METHODS))],
            'into' => ['required', 'string', 'regex:/^(account|driver):\d+$/'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['received_on.before_or_equal' => 'The date cannot be in the future.', 'into.required' => 'Choose where the money went.']);

        $amount = Money::toMinor($data['amount']) ?: throw ValidationException::withMessages(['amount' => 'Enter an amount in rupees, for example 5000.']);
        if (isset($data['booking_id']) && Booking::whereKey($data['booking_id'])->value('party_id') !== (int) $data['party_id']) {
            throw ValidationException::withMessages(['booking_id' => 'That booking belongs to another customer.']);
        }
        [$kind, $id] = explode(':', $data['into']);
        $valid = $kind === 'account' ? Account::money()->whereKey($id)->exists() : Driver::whereKey($id)->exists();
        if (! $valid) {
            throw ValidationException::withMessages(['into' => 'Choose where the money went.']);
        }

        $receipt = Billing::receive([
            'party_id' => (int) $data['party_id'], 'booking_id' => isset($data['booking_id']) ? (int) $data['booking_id'] : null,
            'received_on' => substr($data['received_on'], 0, 10), 'amount_minor' => $amount, 'method' => $data['method'],
            'account_id' => $kind === 'account' ? (int) $id : null, 'collected_by_driver_id' => $kind === 'driver' ? (int) $id : null,
            'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
        ], $request->user());

        return back()->with('status', "Receipt {$receipt->number} recorded: ".Money::format($amount).'.');
    }

    public function show(Receipt $receipt): View
    {
        return view('receipts.show', ['receipt' => $receipt->load(['customer', 'booking', 'account', 'collector', 'recorder']), 'entry' => Billing::entryFor($receipt)]);
    }

    public function cancel(Request $request, Receipt $receipt): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:255']]);
        Billing::cancelReceipt($receipt, $data['cancel_reason'], $request->user());

        return to_route('receipts.show', $receipt)->with('status', 'Receipt cancelled.');
    }
}
