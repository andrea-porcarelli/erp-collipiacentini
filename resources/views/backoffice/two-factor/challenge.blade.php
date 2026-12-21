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
                                    <div class="col-12 mt-spacing-2xl" id="code-field">
                                        <x-input leading="fa-mobile-screen" name="code" type="text" placeholder="Codice a 6 cifre" autocomplete="one-time-code" inputmode="numeric" maxlength="6" message="" />
                                    </div>
                                    <div class="col-12 mt-spacing-s" id="toggle-mode">
                                        <a href="#" class="text-small" id="use-recovery">Non hai il telefono? Usa un codice di recupero</a>
                                        <a href="#" class="text-small d-none" id="use-code">Usa il codice dell'app authenticator</a>
                                    </div>
                                    <div class="col-12 mt-spacing-2xl d-none" id="recovery-field">
                                        <x-input leading="fa-key" name="recovery_code" type="text" placeholder="Codice di recupero" autocomplete="off" message="" />
                                    </div>
                                    <div class="col-12 mt-spacing-m">
                                        <label class="d-flex align-items-center gap-spacing-xs text-small text-secondary" style="cursor: pointer;">
                                            <input type="checkbox" name="remember_device" value="1">
                                            Ricorda questo dispositivo per 15 giorni
                                        </label>
                                    </div>
                                    <div class="col-12 mt-spacing-m">
                                        <p id="challenge-feedback" class="text-small text-center mb-0" style="color:#d32f2f; display:none;"></p>
                                    </div>
                                    <div class="col-12 mt-spacing-l">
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

        const codeField = document.getElementById('code-field');
        const recoveryField = document.getElementById('recovery-field');
        const useRecovery = document.getElementById('use-recovery');
        const useCode = document.getElementById('use-code');

        useRecovery.addEventListener('click', (e) => {
            e.preventDefault();
            codeField.classList.add('d-none');
            recoveryField.classList.remove('d-none');
            useRecovery.classList.add('d-none');
            useCode.classList.remove('d-none');
            document.querySelector('[name="code"]').value = '';
            document.querySelector('[name="recovery_code"]')?.focus();
        });

        useCode.addEventListener('click', (e) => {
            e.preventDefault();
            recoveryField.classList.add('d-none');
            codeField.classList.remove('d-none');
            useCode.classList.add('d-none');
            useRecovery.classList.remove('d-none');
            document.querySelector('[name="recovery_code"]').value = '';
            document.querySelector('[name="code"]')?.focus();
        });

        const feedback = document.getElementById('challenge-feedback');

        const showError = (msg) => {
            feedback.textContent = msg;
            feedback.style.display = '';
            const activeId = recoveryField.classList.contains('d-none') ? 'code-field' : 'recovery-field';
            document.querySelector(`#${activeId} .text-field-container`)?.classList.add('is-invalid');
        };

        const clearError = () => {
            feedback.textContent = '';
            feedback.style.display = 'none';
            document.querySelectorAll('.text-field-container').forEach(c => c.classList.remove('is-invalid'));
        };

        document.addEventListener('click', (e) => {
            if (!e.target.closest('.btn-two-factor-challenge')) return;
            e.preventDefault();
            clearError();
            const data = {
                code: document.querySelector('[name="code"]').value || '',
                recovery_code: document.querySelector('[name="recovery_code"]')?.value || '',
                remember_device: document.querySelector('[name="remember_device"]')?.checked ? 1 : 0,
            };
            App.ajax({ path: '/two-factor-challenge', method: 'post', data })
                .then(r => { location.href = r.url; })
                .catch(errors => {
                    const payload = errors?.responseJSON ?? {};
                    // Sessione scaduta / utente non valido: il server ci dà l'url di destinazione
                    if (payload.url) {
                        showError(payload.message || 'Sessione scaduta.');
                        setTimeout(() => { location.href = payload.url; }, 1500);
                        return;
                    }
                    showError(payload.message || 'Codice non valido. Riprova.');
                });
        });
    </script>
@endsection
