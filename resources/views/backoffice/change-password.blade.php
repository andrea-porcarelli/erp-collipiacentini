@extends('backoffice.layout-login', ['title' => 'Cambia password'])

@section('main-content')
    <div class="container">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-center align-items-center min-vh-100">
                    <div class="d-flex flex-column" style="width:420px">
                        <div class="logo text-center mb-5">
                            <img src="{{ asset('assets/images/logo-miticko.png') }}" style="width: 25%">
                        </div>
                        <x-card class="max-w-sm mx-auto">
                            <form class="form-change-password" autocomplete="on">
                                <div class="row">
                                    <div class="col-12 text-center">
                                        <strong>Aggiorna la password</strong>
                                        <p class="text-small text-secondary mt-spacing-s">
                                            Per motivi di sicurezza devi scegliere una nuova password prima di continuare. Minimo 10 caratteri, con lettere maiuscole, minuscole e numeri.
                                        </p>
                                    </div>
                                    <div class="d-flex flex-column gap-spacing-l mt-spacing-2xl">
                                        <x-input leading="fa-lock" name="current_password" type="password" placeholder="Password attuale" autocomplete="current-password" message="" />
                                        <x-input leading="fa-key" name="password" type="password" placeholder="Nuova password" autocomplete="new-password" message="" />
                                        <x-input leading="fa-key" name="password_confirmation" type="password" placeholder="Conferma nuova password" autocomplete="new-password" message="" />
                                    </div>
                                    <div class="col-12 mt-spacing-2xl">
                                        <x-button label="Aggiorna password" class="w-100 btn-reset-password" emphasis="High"/>
                                    </div>
                                </div>
                            </form>
                        </x-card>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
