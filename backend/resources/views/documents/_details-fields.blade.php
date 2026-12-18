{{-- Detail fields for a document form. $prefix keeps ids unique when the fields appear twice on a page. --}}
@php
    $prefix ??= 'upload';
    $id = fn (string $field) => "{$prefix}-{$field}";
@endphp
<div class="row">
    @unless ($fromDriver)
        <div class="col-sm-6"><x-input name="number" :id="$id('number')" label="Document number" :value="$document->number" /></div>
    @endunless
    <div class="col-sm-6"><x-input name="issued_on" :id="$id('issued_on')" label="Issued on" type="date" :value="$document->issued_on?->format('Y-m-d')" /></div>
    @if ($definition['expires'] && ! $fromDriver)
        <div class="col-sm-6"><x-input name="expires_on" :id="$id('expires_on')" label="Valid until" type="date" :value="$document->expires_on?->format('Y-m-d')" /></div>
    @endif
    @if ($definition['amount'] ?? false)
        <div class="col-sm-6"><x-input name="amount" :id="$id('amount')" label="Amount paid" prefix="₹" inputmode="decimal" class="text-end num" :value="\App\Support\Money::toInput($document->amount_minor)" /></div>
    @endif
    <div class="col-12"><x-input name="notes" :id="$id('notes')" label="Notes" type="textarea" :value="$document->notes" /></div>
</div>
