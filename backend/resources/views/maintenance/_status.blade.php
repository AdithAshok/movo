{{-- Status badge for a schedule item. Needs $state (overdue | due_soon | unknown | ok). --}}
<x-status :tone="['overdue' => 'danger', 'due_soon' => 'warning', 'unknown' => 'neutral', 'ok' => 'success'][$state]"
    :icon="['overdue' => 'circle-alert', 'due_soon' => 'clock', 'unknown' => 'circle-help', 'ok' => 'circle-check'][$state]">{{ \App\Domain\Maintenance\Maintenance::STATES[$state] }}</x-status>
