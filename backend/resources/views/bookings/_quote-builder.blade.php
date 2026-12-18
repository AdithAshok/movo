@php use App\Support\Money; @endphp
<div>
    <form wire:submit="save" novalidate>
        <div class="row">
            @if ($rateCards->isNotEmpty())
                <div class="col-md-6">
                    <label for="q-rate-card" class="form-label">Start from rate card</label>
                    <select id="q-rate-card" class="form-select mb-3" wire:model.live="rateCardId">
                        <option value="">Previous quote / manual</option>
                        @foreach ($rateCards as $card)<option value="{{ $card->id }}">{{ $card->name }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-6">
                <x-input name="basis" id="q-basis" label="Base fare applies" type="select" wire:model.live="basis" :error="$errors->first('basis')">
                    @foreach (\App\Domain\Bookings\Models\RateCard::BASES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </x-input>
            </div>
        </div>
        <div class="row">
            <div class="col-sm-4"><x-input name="base" id="q-base" label="Base fare" prefix="₹" inputmode="decimal" class="text-end num" wire:model.live.debounce.400ms="base" :error="$errors->first('base')" help="Change it for an agreed package price." /></div>
            <div class="col-sm-4"><x-input name="includedKm" id="q-included" label="Includes (km)" inputmode="numeric" class="text-end num" wire:model.live.debounce.400ms="includedKm" :error="$errors->first('includedKm')" /></div>
            <div class="col-sm-4"><x-input name="extraKm" id="q-extra" label="Each extra km" prefix="₹" inputmode="decimal" class="text-end num" wire:model.live.debounce.400ms="extraKm" :error="$errors->first('extraKm')" /></div>
            <div class="col-sm-4"><x-input name="estimatedKm" id="q-km" label="Estimated km" inputmode="numeric" class="text-end num" wire:model.live.debounce.400ms="estimatedKm" :error="$errors->first('estimatedKm')" help="Garage to garage." /></div>
            <div class="col-sm-4"><x-input name="days" id="q-days" label="Days" inputmode="numeric" class="text-end num" wire:model.live.debounce.400ms="days" :error="$errors->first('days')" /></div>
            <div class="col-sm-4"><x-input name="nights" id="q-nights" label="Nights out" inputmode="numeric" class="text-end num" wire:model.live.debounce.400ms="nights" :error="$errors->first('nights')" /></div>
            <div class="col-sm-4"><x-input name="bata" id="q-bata" label="Driver bata per day" prefix="₹" inputmode="decimal" class="text-end num" wire:model.live.debounce.400ms="bata" :error="$errors->first('bata')" /></div>
            <div class="col-sm-4"><x-input name="nightHalt" id="q-night" label="Night halt per night" prefix="₹" inputmode="decimal" class="text-end num" wire:model.live.debounce.400ms="nightHalt" :error="$errors->first('nightHalt')" /></div>
            <div class="col-sm-4"><x-input name="permit" id="q-permit" label="Interstate permit / border tax" prefix="₹" inputmode="decimal" class="text-end num" wire:model.live.debounce.400ms="permit" :error="$errors->first('permit')" help="Estimate, if crossing states." /></div>
            <div class="col-sm-4"><x-input name="discount" id="q-discount" label="Discount" prefix="₹" inputmode="decimal" class="text-end num" wire:model.live.debounce.400ms="discount" :error="$errors->first('discount')" /></div>
            <div class="col-sm-4"><x-input name="validUntil" id="q-valid" label="Valid until" type="date" wire:model="validUntil" :error="$errors->first('validUntil')" /></div>
        </div>
        <x-input name="terms" id="q-terms" label="Terms printed on the quote" type="textarea" wire:model="terms" :error="$errors->first('terms')" />

        <div class="border rounded p-3 mb-3 bg-body-tertiary" aria-live="polite">
            <table class="table table-sm mb-0 bg-transparent">
                <tbody>
                    @foreach ($preview['lines'] as $line)
                        <tr>
                            <td>{{ $line['label'] }}<div class="small text-body-secondary">{{ $line['detail'] }}</div></td>
                            <td class="num">{{ Money::format($line['amount_minor']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="fw-semibold"><td>Total</td><td class="num">{{ Money::format($preview['total_minor']) }}</td></tr>
                </tbody>
            </table>
            <p class="small text-body-secondary mb-0 mt-2">Toll, parking and permits are charged at actuals and are not included.</p>
        </div>

        <x-button type="submit" icon="file-text" wire:loading.attr="disabled" wire:target="save">Save quote</x-button>
    </form>
</div>
