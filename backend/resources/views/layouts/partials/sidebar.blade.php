{{-- Modules add their links here as they go live; no links to pages that do not exist yet. --}}
<nav class="sidebar-nav" aria-label="Main">
    <ul class="nav flex-column gap-1">
        <li class="nav-item"><x-nav-link route="dashboard" icon="layout-dashboard">{{ auth()->user()?->can('dashboard.view') ? 'Dashboard' : 'Home' }}</x-nav-link></li>
        {{-- Everyone, drivers included, can send a trip enquiry. --}}
        <li class="nav-item"><x-nav-link route="bookings.create" icon="circle-plus">New enquiry</x-nav-link></li>
        {{-- Anyone linked to a driver record, an owner who also drives included. --}}
        @if (auth()->check() && \App\Domain\People\Models\Driver::where('user_id', auth()->id())->whereNull('archived_at')->exists())
            <li class="nav-item"><x-nav-link route="my.duties" active="my.*" icon="navigation">My duties</x-nav-link></li>
        @endif
        @can('ai.use')<li class="nav-item"><x-nav-link route="ai.index" icon="sparkles">MOVO AI</x-nav-link></li>@endcan
    </ul>

    @canany(['bookings.view', 'parties.view', 'duties.view', 'expenses.view', 'gps.view'])
        <div class="sidebar-section">Business</div>
        <ul class="nav flex-column gap-1">
            @can('bookings.view')
                <li class="nav-item"><x-nav-link route="bookings.index" active="bookings.index|bookings.show|bookings.edit" icon="book-open">Bookings</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="plan" icon="signpost">Plan a trip</x-nav-link></li>
            @endcan
            @can('duties.view')
                <li class="nav-item"><x-nav-link route="calendar" active="calendar" icon="calendar">Calendar</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="trips.index" active="trips.*|duties.*" icon="clipboard-check">Trips</x-nav-link></li>
            @endcan
            @can('gps.view')
                <li class="nav-item"><x-nav-link route="gps.index" active="gps.index|gps.history" icon="map-pin">Live map</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="gps.report" icon="route">GPS report</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="gps.analytics" icon="chart-line">GPS analytics</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="insights.index" icon="lightbulb">Insights</x-nav-link></li>
            @endcan
            @can('expenses.view')
                <li class="nav-item"><x-nav-link route="expenses.index" active="expenses.*" icon="receipt">Expenses</x-nav-link></li>
            @endcan
            @can('parties.view')
                <li class="nav-item"><x-nav-link route="parties.index" active="parties.*" icon="contact">Customers & suppliers</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="partners.index" active="partners.*" icon="bed-double">Hotels & restaurants</x-nav-link></li>
            @endcan
        </ul>
    @endcanany

    @canany(['billing.view', 'money.view'])
        <div class="sidebar-section">Money</div>
        <ul class="nav flex-column gap-1">
            @can('billing.view')
                <li class="nav-item"><x-nav-link route="invoices.index" active="invoices.*" icon="file-check">Invoices</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="receipts.index" active="receipts.*" icon="banknote">Payments received</x-nav-link></li>
            @endcan
            @can('money.view')
                <li class="nav-item"><x-nav-link route="money.profit" icon="chart-column">Profit</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.accounts" active="money.accounts*|money.entries.*" icon="wallet">Money accounts</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.drivers" active="money.drivers*" icon="hand-coins">Driver accounts</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.incomes" active="money.incomes*" icon="banknote">Income</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.by-category" active="money.by-category|money.categories*" icon="chart-pie">By category</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.pnl" icon="trending-up">Profit and loss</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.balance-sheet" icon="landmark">Balance sheet</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.receivables" active="money.receivables|money.statement" icon="clock">Customers who owe</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.trial-balance" icon="scale">Trial balance</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="money.day-book" icon="book-open">Day book</x-nav-link></li>
            @endcan
        </ul>
    @endcanany

    @canany(['vehicles.view', 'drivers.view', 'documents.view', 'maintenance.view'])
        <div class="sidebar-section">Fleet</div>
        <ul class="nav flex-column gap-1">
            @can('vehicles.view')
                <li class="nav-item"><x-nav-link route="vehicles.index" active="vehicles.*" icon="bus">Vehicles</x-nav-link></li>
            @endcan
            @can('drivers.view')
                <li class="nav-item"><x-nav-link route="drivers.index" active="drivers.*" icon="id-card">Drivers</x-nav-link></li>
            @endcan
            @can('maintenance.view')
                <li class="nav-item"><x-nav-link route="maintenance.index" active="maintenance.*" icon="wrench">Maintenance</x-nav-link></li>
            @endcan
            @can('documents.view')
                <li class="nav-item"><x-nav-link route="documents.index" active="documents.*" icon="file-text">Documents</x-nav-link></li>
            @endcan
        </ul>
    @endcanany

    @canany(['users.view', 'roles.manage', 'activity.view', 'settings.manage'])
        <div class="sidebar-section">Settings</div>
        <ul class="nav flex-column gap-1">
            @can('settings.manage')
                <li class="nav-item"><x-nav-link route="settings.business" active="settings.business*" icon="building-2">Business profile</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="rate-cards.index" active="rate-cards.*" icon="badge-indian-rupee">Rate cards</x-nav-link></li>
                <li class="nav-item"><x-nav-link route="gps.settings" active="gps.settings*" icon="satellite">GPS tracking</x-nav-link></li>
            @endcan
            @can('users.view')
                <li class="nav-item"><x-nav-link route="team.index" active="team.*" icon="users">Team</x-nav-link></li>
            @endcan
            @can('roles.manage')
                <li class="nav-item"><x-nav-link route="roles.index" active="roles.*" icon="shield-check">Roles</x-nav-link></li>
            @endcan
            @can('activity.view')
                <li class="nav-item"><x-nav-link route="activity.index" icon="history">Activity</x-nav-link></li>
            @endcan
        </ul>
    @endcanany

    @if (Route::has('styleguide'))
        <div class="sidebar-section">Developer</div>
        <ul class="nav flex-column gap-1">
            <li class="nav-item"><x-nav-link route="styleguide" icon="palette">Styleguide</x-nav-link></li>
        </ul>
    @endif
</nav>
