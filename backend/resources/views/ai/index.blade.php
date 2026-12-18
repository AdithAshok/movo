@php
    $examples = ['What was my profit last month?', 'Which customers owe me money, and for how long?', 'Which documents expire in the next 30 days?', 'Is any vehicle due for service?'];
@endphp

<x-layouts::app title="MOVO AI">
    <x-page-header title="MOVO AI">
        <x-slot:description>Ask about your business in plain words. Answers come only from your own reports, and each one links to the report it used.</x-slot:description>
    </x-page-header>

    @unless ($enabled)
        <x-card title="Add an AI key" class="mb-4" style="max-width: 720px">
            <p>MOVO AI uses Claude, by Anthropic. It needs an API key, kept on the server only:</p>
            <ol class="mb-2">
                <li>Create an account at console.anthropic.com and add billing.</li>
                <li>Create an API key and put it in the server's <code>.env</code> as <code>ANTHROPIC_API_KEY=…</code>.</li>
                <li>Optional: set <code>MOVO_AI_MONTHLY_TOKENS</code> to cap use per month (default 2,000,000 tokens).</li>
            </ol>
            <p class="small text-body-secondary mb-0">Questions send report figures (totals, customer and vehicle names), never phone numbers, addresses or documents.</p>
        </x-card>
    @else
        <form method="POST" action="{{ route('ai.store') }}" class="card mb-4" novalidate>
            @csrf
            <div class="card-body">
                <x-input name="question" label="Your question" type="textarea" required maxlength="500" />
                <div class="d-flex flex-wrap gap-2 mb-3" aria-label="Example questions">
                    @foreach ($examples as $example)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-fill="#question" data-value="{{ $example }}">{{ $example }}</button>
                    @endforeach
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <x-button type="submit" icon="sparkles">Ask</x-button>
                    <span class="small text-body-secondary">This month: {{ number_format($used) }} of {{ number_format($allowance) }} tokens used. An answer can take up to a minute.</span>
                </div>
            </div>
        </form>
    @endunless

    @foreach ($history as $item)
        <x-card class="mb-3">
            <p class="fw-semibold mb-2">{{ $item->question }}</p>
            <div @class(['mb-2', 'text-body-secondary' => $item->status !== 'answered'])>{!! nl2br(e($item->answer)) !!}</div>
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                @if ($item->verified())
                    <x-status tone="success" icon="check">Every number matches your reports</x-status>
                @elseif ($item->status === 'answered')
                    <x-status tone="warning" icon="triangle-alert">Check: {{ implode(', ', $item->unverified) }} not found in the reports used</x-status>
                @endif
                @foreach (collect($item->tool_calls ?? [])->pluck('output.report_url')->filter()->unique() as $url)
                    <a href="{{ $url }}">{{ ucfirst(str_replace(['_', '-'], ' ', (string) collect($item->tool_calls)->firstWhere('output.report_url', $url)['name'])) }}</a>
                @endforeach
                <span class="text-body-secondary ms-auto">{{ $item->created_at->diffForHumans() }}</span>
            </div>
        </x-card>
    @endforeach
</x-layouts::app>
