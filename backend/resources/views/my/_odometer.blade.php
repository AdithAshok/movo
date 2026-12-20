{{-- Odometer reading with the camera button beside it (design). Field names: reading_km, photo. --}}
<div x-data="{ photo: '' }" class="mb-3">
    <label for="reading_km" class="form-label fw-semibold small mb-1">Odometer now (km)</label>
    <div class="d-flex gap-2">
        <input id="reading_km" name="reading_km" value="{{ old('reading_km') }}" inputmode="numeric" pattern="[0-9]*" required autocomplete="off"
            @class(['form-control form-control-lg num flex-grow-1', 'is-invalid' => $errors->has('reading_km')])
            @error('reading_km') aria-invalid="true" aria-describedby="reading_km-error" @enderror>
        <label class="btn m-icon-btn" style="width: 52px; height: 52px" :class="photo ? 'btn-success' : 'btn-secondary'">
            <x-icon name="camera" size="22" />
            <span class="visually-hidden">Photo of the odometer</span>
            <input type="file" id="photo" name="photo" accept="image/*" capture="environment" required class="visually-hidden"
                @change="photo = $event.target.files[0]?.name || ''" @error('photo') aria-invalid="true" aria-describedby="photo-error" @enderror>
        </label>
    </div>
    @error('reading_km')<div class="small text-danger-emphasis mt-1" id="reading_km-error">{{ $message }}</div>@enderror
    @error('photo')<div class="small text-danger-emphasis mt-1" id="photo-error">{{ $message }}</div>@enderror
    <p class="m-sub" x-text="photo ? 'Photo of the odometer added.' : 'Tap the camera for a photo of the odometer.'" aria-live="polite">Tap the camera for a photo of the odometer.</p>
</div>
