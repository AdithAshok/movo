{{-- Header bell: notifications about the current organisation only. --}}
@php
    $organizationId = app(\App\Domain\Tenancy\CurrentOrganization::class)->id();
    $recent = $organizationId ? auth()->user()->notificationsFor($organizationId)->latest()->limit(8)->get() : collect();
    $unread = $organizationId ? auth()->user()->notificationsFor($organizationId)->whereNull('read_at')->count() : 0;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()?->timezone ?? config('app.timezone');
@endphp
@if ($organizationId)
    <div class="dropdown">
        <button type="button" class="btn btn-ghost btn-icon position-relative" data-bs-toggle="dropdown" aria-expanded="false"
                aria-label="Notifications{{ $unread ? ", {$unread} unread" : '' }}" title="Notifications">
            <x-icon name="bell" size="20" />
            @if ($unread)
                <span class="position-absolute top-0 end-0 badge rounded-pill bg-danger" aria-hidden="true" style="font-size: .625rem">{{ $unread > 9 ? '9+' : $unread }}</span>
            @endif
        </button>
        <div class="dropdown-menu dropdown-menu-end p-0" style="width: min(360px, 90vw)">
            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                <h2 class="h5 mb-0">Notifications</h2>
                @if ($unread)
                    <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button type="submit" class="btn btn-link btn-sm p-0">Mark all as read</button></form>
                @endif
            </div>
            @forelse ($recent as $notification)
                <a href="{{ route('notifications.open', $notification->id) }}" @class(['dropdown-item py-2 text-wrap', 'fw-medium' => ! $notification->read_at])>
                    <div class="d-flex justify-content-between gap-2">
                        <span>{{ $notification->data['title'] ?? 'Notification' }}</span>
                        @unless ($notification->read_at)<span class="badge bg-primary-subtle text-primary-emphasis">New</span>@endunless
                    </div>
                    @if (! empty($notification->data['items']))
                        <div class="small text-body-secondary fw-normal">{{ \Illuminate\Support\Str::limit($notification->data['items'][0]['text'], 90) }}</div>
                    @endif
                    <div class="small text-body-tertiary fw-normal">{{ $notification->created_at->timezone($timezone)->format('d M, H:i') }}</div>
                </a>
            @empty
                <p class="text-body-secondary small px-3 py-3 mb-0">Nothing new. Document reminders arrive here.</p>
            @endforelse
        </div>
    </div>
@endif
