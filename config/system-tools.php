<?php

return [
    // ------------------------------------------------------------------
    // Driver attivo
    // ------------------------------------------------------------------
    // Il driver sceglie come il pannello si integra nel backoffice host:
    //
    //   blade    → view Bootstrap 3 + jQuery (Inspinia-like), rotte web
    //              e auto-inject della voce sidebar via @stack.
    //              Pensato per host tipo quiquoqua / beetroot-community.
    //
    //   miticko  → view adattata al design system "Miticko" (componenti
    //              <x-button>, <x-breadcrumb>, <x-navigation-item>).
    //              Rotte web registrate, voce sidebar da aggiungere a
    //              mano nel <x-sidebar> dell'host (nessun @stack).
    //
    //   filament → nessuna rotta web, nessun auto-inject. Il pacchetto
    //              espone una Filament Page che l'host registra nel
    //              proprio Panel. Richiede filament/filament ^3.0.
    //
    'driver' => env('SYSTEM_TOOLS_DRIVER', 'miticko'),

    // ------------------------------------------------------------------
    // Prefisso URL + middleware (applicati solo ai driver con rotte web:
    // 'blade' e 'miticko'. Il driver 'filament' li ignora.)
    // ------------------------------------------------------------------
    'route_prefix' => env('SYSTEM_TOOLS_ROUTE_PREFIX', 'backoffice/system'),

    // Middleware applicati al gruppo di rotte. L'host aggiunge qui il proprio
    // middleware di autorizzazione (es. 'super_admin').
    'route_middleware' => ['web', 'auth', 'role:miticko-admin'],

    // ------------------------------------------------------------------
    // Comandi consentiti
    // ------------------------------------------------------------------
    // L'allowlist è la sola difesa contro l'esecuzione arbitraria: qualsiasi
    // valore fuori da qui viene rifiutato con 422. L'host può ridurre la lista.
    'allowed_commands' => ['git_pull', 'migrate', 'clear_all', 'composer_install'],

    // Binario Composer per 'composer_install'. Default: 'composer' dal PATH.
    // In produzione, se composer non è nel PATH del PHP-FPM user, imposta
    // il path assoluto (es. '/usr/local/bin/composer' o 'php /path/to/composer.phar').
    'composer_bin' => env('SYSTEM_TOOLS_COMPOSER_BIN', 'composer'),

    // ------------------------------------------------------------------
    // Configurazione per-driver
    // ------------------------------------------------------------------
    'drivers' => [

        'blade' => [
            // Layout Blade che la view del pannello estenderà.
            'layout' => env('SYSTEM_TOOLS_LAYOUT', 'backoffice.layout'),

            // View renderizzata da GET {route_prefix}/tools.
            'view'   => 'system-tools::tools',

            // Auto-injection della voce sidebar: il pacchetto registra un
            // View::composer sulla view 'inject_into' che pusha un <li>
            // nello stack 'stack'. Nel partial del sidebar host serve una
            // sola volta `@stack('<stack>')` dentro l'<ul> del menu.
            // Disattiva 'auto_inject' se preferisci `@include('system-tools::sidebar-item')`.
            'sidebar' => [
                'enabled'      => true,
                'auto_inject'  => true,
                'inject_into'  => 'backoffice.components.nav-bar',
                'stack'        => 'backoffice-sidebar-items',
                'label'        => 'Strumenti di sistema',
                'icon'         => 'fa-cogs',
                'route'        => 'system.tools',
            ],
        ],

        'miticko' => [
            // Layout del backoffice Miticko.
            'layout' => env('SYSTEM_TOOLS_LAYOUT', 'backoffice.layout'),

            // View renderizzata da GET {route_prefix}/tools.
            // Usa componenti Miticko: <x-button>, <x-breadcrumb>.
            'view'   => 'system-tools::miticko.tools',

            // Il sidebar Miticko è un <x-sidebar> con voci hard-coded,
            // non c'è @stack dove iniettare. Aggiungi la voce a mano:
            //
            //   <x-navigation-item label="Strumenti di sistema"
            //                      icon="fa fa-gears"
            //                      route="system.tools"
            //                      :is_active="$active === 'system-tools'" />
            'sidebar' => [
                'enabled' => false,
            ],
        ],

        'filament' => [
            // Configurazione della Filament Page esposta dal pacchetto
            // (AndreaPorcarelli\LaravelSystemTools\Filament\Pages\SystemToolsPage).
            // L'host la registra nel proprio Panel:
            //
            //   ->pages([\AndreaPorcarelli\LaravelSystemTools\Filament\Pages\SystemToolsPage::class])
            //
            'page' => [
                'navigation_label' => 'Strumenti di sistema',
                'navigation_icon'  => 'heroicon-o-cog-6-tooth',
                'navigation_group' => 'Sistema',
                'navigation_sort'  => 99,
                'slug'             => 'system-tools',
                'title'            => 'Strumenti di sistema',
                'cluster'          => null,

                // Callback eseguita in SystemToolsPage::canAccess(). Null = sempre accessibile
                // (delegato ai middleware del Panel Filament). Esempio con spatie/laravel-permission:
                //
                //   'authorize' => fn () => auth()->user()?->hasRole('super_admin'),
                //
                'authorize' => null,
            ],
        ],

    ],
];
