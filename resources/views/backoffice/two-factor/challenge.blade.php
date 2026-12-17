@extends('backoffice.layout-login', ['title' => 'Verifica in due passaggi'])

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
                            <form class="form-two-factor-challenge">
                                <div class="row">
                                    <div class="col-12 text-center">
                                        <strong>Verifica in due passaggi</strong>
                                        <p class="text-small text-secondary mt-spacing-s">
                                            Apri la tua app authenticator e inserisci il codice a 6 cifre. In alternativa usa uno dei codici di recupero.
                                        </p>
                                    </div>
                                    <div class="col-12 mt-spacing-2xl">
                                        <x-input leading="fa-mobile-screen" name="code" type="text" placeholder="Codice a 6 cifre" autocomplete="one-time-code" inputmode="numeric" maxlength="6" message="" />
                                    </div>
                                    <div class="col-12 mt-spacing-s">
                                        <a href="#" class="text-small" id="use-recovery">Non hai il telefono? Usa un codice di recupero</a>
                                    </div>
                                    <div class="col-12 mt-spacing-m d-none" id="recovery-field">
                                        <x-input leading="fa-key" name="recovery_code" type="text" placeholder="Codice di recupero" autocomplete="off" message="" />
                                    </div>
                                    <div class="col-12 mt-spacing-2xl">
                                        <x-button label="Verifica" class="w-100 btn-two-factor-challenge" emphasis="High"/>
                                    </div>
                                </div>
                            </form>
                        </x-card>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script type="module">
        import App from '/backoffice/js/app.js';

        document.getElementById('use-recovery').addEventListener('click', (e) => {
            e.preventDefault();
            document.getElementById('recovery-field').classList.remove('d-none');
            document.querySelector('[name="code"]').value = '';
        });

        document.addEventListener('click', (e) => {
            if (!e.target.closest('.btn-two-factor-challenge')) return;
            e.preventDefault();
            const data = {
                code: document.querySelector('[name="code"]').value || '',
                recovery_code: document.querySelector('[name="recovery_code"]')?.value || '',
            };
            App.ajax({ path: '/two-factor-challenge', method: 'post', data })
                .then(r => { location.href = r.url; })
                .catch(errors => App.renderErrors(errors, jQuery('.form-two-factor-challenge')));
        });
    </script>
@endsection
