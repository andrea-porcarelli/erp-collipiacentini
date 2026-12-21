@extends('backoffice.layout-login', ['title' => 'Attiva verifica in due passaggi'])

@section('main-content')
    <div class="container">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-center align-items-center min-vh-100 py-5">
                    <div class="d-flex flex-column" style="width: 460px;">
                        <div class="logo text-center mb-5">
                            <img src="{{ asset('assets/images/logo-miticko.png') }}" style="width: 25%">
                        </div>
                        <x-card class="max-w-sm mx-auto">
                            <div class="row">
                                <div class="col-12 text-center">
                                    <strong>Attiva la verifica in due passaggi</strong>
                                    <p class="text-small text-secondary mt-spacing-s">
                                        @if($enforced)
                                            Per il tuo ruolo è obbligatoria. Scansiona il QR con un'app authenticator (Google Authenticator, Microsoft Authenticator, Authy, 1Password, Bitwarden) e inserisci il codice generato per confermare.
                                        @else
                                            Scansiona il QR con un'app authenticator e inserisci il codice generato per confermare.
                                        @endif
                                    </p>
                                </div>

                                <div class="col-12 d-flex justify-content-center mt-spacing-l">
                                    <div style="width: 240px; height: 240px;">{!! $qrSvg !!}</div>
                                </div>

                                <div class="col-12 mt-spacing-m">
                                    <p class="text-small text-secondary text-center mb-spacing-xs">
                                        Non riesci a scansionare? Inserisci manualmente questa chiave nell'app:
                                    </p>
                                    <div class="text-center">
                                        <code style="font-size: 0.85rem; letter-spacing: 1px; word-break: break-all;">{{ $secret }}</code>
                                    </div>
                                </div>

                                <form class="form-two-factor-enable col-12 mt-spacing-2xl">
                                    <div id="code-field">
                                        <x-input leading="fa-mobile-screen" name="code" type="text" placeholder="Codice a 6 cifre" autocomplete="one-time-code" inputmode="numeric" maxlength="6" message="" />
                                    </div>
                                    <p id="enable-feedback" class="text-small text-center mt-spacing-m mb-0" style="color:#d32f2f; display:none;"></p>
                                    <div class="mt-spacing-l">
                                        <x-button label="Attiva" class="w-100 btn-two-factor-enable" emphasis="High"/>
                                    </div>
                                </form>
                            </div>
                        </x-card>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script type="module">
        import App from '/backoffice/js/app.js';

        const feedback = document.getElementById('enable-feedback');
        const codeContainer = () => document.querySelector('#code-field .text-field-container');

        const showError = (msg) => {
            feedback.textContent = msg;
            feedback.style.display = '';
            codeContainer()?.classList.add('is-invalid');
        };

        const clearError = () => {
            feedback.textContent = '';
            feedback.style.display = 'none';
            codeContainer()?.classList.remove('is-invalid');
        };

        document.addEventListener('click', (e) => {
            if (!e.target.closest('.btn-two-factor-enable')) return;
            e.preventDefault();
            clearError();
            const code = document.querySelector('.form-two-factor-enable [name="code"]').value;
            App.ajax({ path: '/two-factor/enable', method: 'post', data: { code } })
                .then(r => { location.href = r.url; })
                .catch(errors => {
                    const payload = errors?.responseJSON ?? {};
                    showError(payload.message || 'Codice non valido. Riprova.');
                });
        });
    </script>
@endsection
