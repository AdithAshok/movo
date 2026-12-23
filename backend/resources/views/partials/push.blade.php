{{-- Alerts on this phone. resources/js/app.js shows it and picks the line for the state: off, on or blocked.
     $mode 'ask' (home pages: hidden once on, blocked or put off) or 'settings' (Account: always shown). --}}
@if (config('services.webpush.public_key'))
    <div @class(['push-box mb-3', 'card card-body' => ($mode ?? 'ask') === 'ask']) data-push="{{ $mode ?? 'ask' }}" hidden>
        <x-icon name="bell-ring" size="22" class="text-primary flex-shrink-0" />
        <div class="flex-grow-1 small">
            <strong class="d-block" data-when="off">Get alerts on this phone</strong>
            <strong class="d-block" data-when="on">Alerts are on for this phone</strong>
            <strong class="d-block" data-when="blocked">Alerts are blocked on this phone</strong>
            <span class="text-body-secondary" data-when="off">{{ $why ?? 'New duties, bills and enquiries, even when MOVO is closed.' }}</span>
            <span class="text-body-secondary" data-when="blocked">Allow notifications for MOVO in the phone's settings, then open this page again.</span>
        </div>
        <button type="button" class="btn btn-primary btn-sm flex-shrink-0" data-when="off" data-push-on>Turn on</button>
        <button type="button" class="btn btn-outline-secondary btn-sm flex-shrink-0" data-when="on" data-push-off>Turn off</button>
        @if (($mode ?? 'ask') === 'ask')
            <button type="button" class="btn-close flex-shrink-0" data-when="off" data-push-later aria-label="Not now"></button>
        @endif
    </div>
@endif
