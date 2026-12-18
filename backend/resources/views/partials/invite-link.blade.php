{{-- One-time invitation link flashed by TeamController / DriverController, with copy and WhatsApp share. --}}
@if ($invite = session('invite_link'))
    <div class="alert alert-success" role="status">
        <p class="fw-semibold mb-1">Invitation ready for {{ $invite['name'] }}.</p>
        <p class="mb-2">{{ $invite['emailed'] ? 'We emailed the link. You can also share it yourself:' : 'Send this link to them, for example on WhatsApp:' }}</p>
        <div class="input-group mb-2">
            <input type="text" class="form-control font-monospace small" value="{{ $invite['link'] }}" id="invite-link" readonly aria-label="Invitation link">
            <x-button variant="secondary" icon="copy" onclick="navigator.clipboard.writeText(document.getElementById('invite-link').value).then(() => movoToast('Link copied'))">Copy</x-button>
        </div>
        @if ($invite['phone'])
            <a class="btn btn-secondary btn-sm" target="_blank" rel="noopener"
               href="https://wa.me/{{ ltrim($invite['phone'], '+') }}?text={{ rawurlencode('You are invited to MOVO. Open this link to join: '.$invite['link']) }}">
                <x-icon name="message-circle" /> Share on WhatsApp
            </a>
        @endif
        <p class="small mb-0 mt-2">The link works once and expires in {{ \App\Domain\Identity\Models\Invitation::VALID_DAYS }} days. It is not shown again.</p>
    </div>
@endif
