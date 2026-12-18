{{--
    Who changed what and when. Pass a model (:subject) for its history, or a list of entries (:entries).
    showSubject: also name the record each entry is about (organisation-wide activity page).
--}}
@props(['subject' => null, 'entries' => null, 'showSubject' => false, 'compact' => false])
@php
    use App\Domain\Audit\AuditLog;
    use Illuminate\Support\Str;

    $entries ??= AuditLog::with('user')
        ->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())
        ->latest('id')->limit(50)->get();
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $verbs = [
        'created' => 'created', 'updated' => 'changed', 'deleted' => 'deleted',
        'member.joined' => 'joined', 'member.updated' => 'changed the role or branch of',
        'member.deactivated' => 'deactivated', 'member.reactivated' => 'reactivated',
    ];
    $value = fn ($v) => match (true) {
        $v === null || $v === '' => '—',
        is_bool($v) => $v ? 'Yes' : 'No',
        is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE),
        default => Str::limit((string) $v, 120),
    };
@endphp

@if ($entries->isEmpty())
    <p class="text-body-secondary mb-0">No changes recorded yet.</p>
@else
    <ol {{ $attributes->class('list-unstyled mb-0') }}>
        @foreach ($entries as $entry)
            <li @class(['py-3', 'border-top' => ! $loop->first])>
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <span>
                        <span class="fw-medium">{{ $entry->user->name ?? 'System' }}</span>
                        {{ $verbs[$entry->event] ?? Str::headline($entry->event) }}
                        @if ($showSubject)
                            @php
                                $subjectName = $entry->subject && method_exists($entry->subject, 'auditName') ? $entry->subject->auditName() : ($entry->subject->name ?? null);
                            @endphp
                            <span class="fw-medium">{{ Str::headline($entry->subject_type) }}@if ($subjectName): {{ $subjectName }}@endif</span>
                        @endif
                    </span>
                    <time class="small text-body-secondary text-nowrap" datetime="{{ $entry->created_at->toIso8601String() }}">
                        {{ $entry->created_at->timezone($timezone)->format('d M Y, H:i') }}
                    </time>
                </div>
                @if ($entry->description)<div class="small text-body-secondary">{{ $entry->description }}</div>@endif
                @if ($entry->changes && ! $compact)
                    <dl class="row small mb-0 mt-1 gx-2">
                        @foreach ($entry->changes as $field => [$old, $new])
                            @php
                                // Money is stored in paise (*_minor); show it in rupees under the plain field name.
                                if (str_ends_with($field, '_minor')) {
                                    [$field, $old, $new] = [substr($field, 0, -6), $old === null ? null : \App\Support\Money::format((int) $old), $new === null ? null : \App\Support\Money::format((int) $new)];
                                }
                            @endphp
                            <dt class="col-sm-3 fw-medium text-body-secondary">{{ Str::headline($field) }}</dt>
                            <dd class="col-sm-9 mb-1">
                                @if ($entry->event !== 'created')
                                    <span class="text-body-secondary">{{ $value($old) }}</span>
                                    <x-icon name="arrow-right" /><span class="visually-hidden">changed to</span>
                                @endif
                                {{ $value($new) }}
                            </dd>
                        @endforeach
                    </dl>
                @endif
            </li>
        @endforeach
    </ol>
@endif
