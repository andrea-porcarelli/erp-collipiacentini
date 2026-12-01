@props([ 'active' => $active ?? null ])
<nav class="d-flex flex-column flex-shrink-0 sidebar">
    <img src="{{ asset('assets/images/logo-negativo.png') }}" class="logo">
    <div class="navigation-bar mt-spacing-xl">
        <x-navigation-item label="Dashboard" icon="fa fa-house"  :is_active="$active === null" route="dashboard" />
        <x-navigation-item label="Calendario" icon="fa fa-calendar-days" route="calendar.index" :is_active="$active === 'calendar'" />
        <x-navigation-item label="Ordini" icon="fa fa-receipt" route="orders.index" :is_active="$active === 'orders'"  />
        <x-navigation-item label="Prodotti" icon="fa fa-border-all" route="products.index" :is_active="$active === 'products'"  />
        @php
            $isStatsSection = is_string($active ?? null) && str_starts_with($active, 'statistics');
        @endphp
        <x-navigation-group label="Statistiche" icon="fa fa-chart-line" :is_open="$isStatsSection">
            <x-navigation-sub-item label="Fatturato" route="statistics.revenue"   :is_active="$active === 'statistics.revenue'" />
            <x-navigation-sub-item label="Ordini"    route="statistics.orders"    :is_active="$active === 'statistics.orders'" />
            <x-navigation-sub-item label="Prodotto"  route="statistics.product"   :is_active="$active === 'statistics.product'" />
            <x-navigation-sub-item label="Categoria" route="statistics.category"  :is_active="$active === 'statistics.category'" />
            <x-navigation-sub-item label="Partner"   route="statistics.partner"   :is_active="$active === 'statistics.partner'" />
            <x-navigation-sub-item label="Clienti"   route="statistics.customers" :is_active="$active === 'statistics.customers'" />
        </x-navigation-group>
        @if(Auth::user()->role == 'god')
            <x-navigation-item label="Categorie" icon="fa fa-border-all" route="categories.index" :is_active="$active === 'categories'"  />
            <x-navigation-item label="Gestione Aziende" icon="fa fa-buildings" route="companies.index" :is_active="$active === 'companies'" />
            <x-navigation-item label="Gestione Partner" icon="fa fa-buildings" route="partners.index" :is_active="$active === 'partners'" />
        @endif
        @if(in_array(Auth::user()->role, ['god', 'admin']))
            <x-navigation-item label="Gestione utenti" icon="fa fa-user-group" route="users.index" :is_active="$active === 'users'" />
            <x-navigation-item label="Fatturazione" icon="fa fa-file-invoice" route="invoices.index" :is_active="$active === 'invoices'" />
        @endif
        @if(Auth::user()->role == 'god')
            <x-navigation-item label="Impostazioni" icon="fa fa-gear" route="admin.settings" :is_active="$active === 'admin-settings'" />
            <x-navigation-item label="Strumenti di sistema" icon="fa fa-gears" route="system.tools" :is_active="$active === 'system-tools'" />
        @elseif(in_array(Auth::user()->role, ['admin', 'partner']) && Auth::user()->partner_id)
            <x-navigation-item label="Impostazioni" icon="fa fa-gear" route="settings" :is_active="$active === 'settings'" />
        @endif
        <form method="POST" action="{{ route('logout') }}" class="item">
            @csrf
            <button type="submit" class="nav-item nav-item-logout">
                <span class="fa fa-arrow-right-from-bracket"></span>
                Logout
            </button>
        </form>
    </div>
</nav>
