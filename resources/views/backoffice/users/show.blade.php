@extends('backoffice.layout', ['title' => 'Modifica utente', 'active' => $path])

@php
    $currentUser     = Auth::user();
    $canEditAdvanced = $currentUser->can('users.manage');
    $isGod = $currentUser->isMiticko();
    // Scheda 2FA: visibile a un miticko-admin sulla scheda di un miticko-admin,
    // inclusa la propria, così lo stato è sempre consultabile. Il bottone di
    // reset viene mostrato solo se la 2FA è già attiva; l'endpoint lato
    // server è comunque ristretto allo stesso ruolo.
    $canViewTwoFactor = $currentUser->hasRole('miticko-admin')
        && $model->hasRole('miticko-admin');
@endphp

@section('main-content')
    <div class="d-flex justify-content-between">
        <div class="d-flex gap-3 align-items-center">
            <div>
                <x-button class="btn-success" emphasis="outlined" leading="fa-arrow-left" />
            </div>
            <div>
                <x-breadcrumb :first="['Utenti', 'users.index']" :second="[$model->name]" />
                <x-header-page :title="$model->name" />
            </div>
        </div>
    </div>
    <div class="w-100">
        <div class="row">
            <div class="col-12">
                <x-card title="Informazioni utente" sub_title="Dati principali dell'utente" class="position-relative">
                    <form id="form-user-info">
                        <div class="row">
                            <div class="col-12 col-sm-6">
                                <x-input :model="$model" name="name" label="Nome" required />
                            </div>
                            <div class="col-12 col-sm-6">
                                <x-input :model="$model" name="email" label="Email" required />
                            </div>
                        </div>
                    </form>
                    <div class="button-card-absolute">
                        <x-button class="btn-save-card" label="Salva modifiche" leading="fa-save" status="Disabled" />
                    </div>
                </x-card>

                @if($canEditAdvanced)
                    <x-card title="Partner e ruolo" class="mt-4 position-relative">
                        <form id="form-user-partner-role">
                            <div class="row">
                                @if($isGod)
                                    <div class="col-12 col-sm-6">
                                        <x-select name="partner_id" :options="$partners" :model="$model" label="Partner" />
                                    </div>
                                @endif
                                <div class="col-12 col-sm-6">
                                    <x-select name="role" :options="$roles" :model="$model" label="Ruolo" required />
                                </div>
                            </div>
                        </form>
                        <div class="button-card-absolute">
                            <x-button class="btn-save-card" label="Salva modifiche" leading="fa-save" status="Disabled" />
                        </div>
                    </x-card>

                    <x-card title="Modifica password" sub_title="Imposta una nuova password per questo utente" class="mt-4 position-relative">
                        <form id="form-user-password">
                            <div class="row">
                                <div class="col-12 col-sm-6">
                                    <x-input type="password" name="password" label="Nuova password" required />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <x-input type="password" name="password_confirmation" label="Conferma password" required />
                                </div>
                            </div>
                        </form>
                        <div class="button-card-absolute">
                            <x-button class="btn-save-card" label="Salva modifiche" leading="fa-save" status="Disabled" />
                        </div>
                    </x-card>
                @endif

                @if($canViewTwoFactor)
                    <x-card title="Verifica in due passaggi" sub_title="Reset della 2FA quando l'utente ha perso il dispositivo authenticator" class="mt-4 position-relative">
                        <div class="row align-items-center">
                            <div class="col-12 col-sm-8">
                                @if($model->hasTwoFactorEnabled())
                                    <p class="mb-0">
                                        <i class="fa-regular fa-shield-check text-success me-2"></i>
                                        2FA <strong>attiva</strong> dal {{ $model->two_factor_confirmed_at?->format('d/m/Y H:i') }}.
                                    </p>
                                    <p class="text-small text-secondary mb-0 mt-spacing-xs">
                                        Resettando azzeri secret e codici di recupero: al prossimo login l'utente dovrà rifare l'enrollment con un nuovo dispositivo.
                                    </p>
                                @else
                                    <p class="mb-0">
                                        <i class="fa-regular fa-shield-exclamation text-warning me-2"></i>
                                        2FA <strong>non ancora attivata</strong>. L'utente dovrà completare l'enrollment al prossimo login.
                                    </p>
                                @endif
                            </div>
                            <div class="col-12 col-sm-4 text-end">
                                @if($model->hasTwoFactorEnabled())
                                    <x-button class="btn-reset-2fa" label="Reset 2FA" leading="fa-key" emphasis="MediumLow" />
                                @else
                                    <x-button class="" label="Niente da resettare" leading="fa-key" status="Disabled" emphasis="MediumLow" />
                                @endif
                            </div>
                        </div>
                    </x-card>
                @endif
            </div>
        </div>
    </div>
@endsection

@section('custom-script')
    <script>
        window.USER_ID = {{ $model->id }};
    </script>
    <script src="{{ asset('backoffice/js/users.js') }}?v=1.0" type="module"></script>
@endsection
