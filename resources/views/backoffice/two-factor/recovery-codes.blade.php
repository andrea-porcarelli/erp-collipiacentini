@extends('backoffice.layout-login', ['title' => 'Codici di recupero'])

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
                                    <strong>Codici di recupero</strong>
                                    <p class="text-small text-secondary mt-spacing-s">
                                        Questi codici ti permettono di rientrare se perdi l'accesso al telefono. <strong>Salvali subito in un posto sicuro (password manager o foglio stampato)</strong>: non li rivedrai mai più. Ogni codice è usabile una sola volta.
                                    </p>
                                </div>

                                <div class="col-12 mt-spacing-l">
                                    <div class="d-flex flex-wrap gap-2 justify-content-center" style="font-family: ui-monospace, Menlo, Consolas, monospace;">
                                        @foreach($codes as $code)
                                            <div class="px-3 py-2" style="background: #f5f5f5; border-radius: 6px; font-size: 1rem; letter-spacing: 1px;">{{ $code }}</div>
                                        @endforeach
                                    </div>
                                </div>

                                <div class="col-12 mt-spacing-2xl d-flex gap-2">
                                    <x-button label="Scarica .txt" class="w-50 btn-download-codes" emphasis="MediumLow"/>
                                    <a href="{{ route('dashboard') }}" class="w-50">
                                        <x-button label="Ho salvato i codici" class="w-100" emphasis="High"/>
                                    </a>
                                </div>
                            </div>
                        </x-card>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.querySelector('.btn-download-codes')?.addEventListener('click', (e) => {
            e.preventDefault();
            const content = @json($codes).join('\n') + '\n';
            const blob = new Blob([content], { type: 'text/plain' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'miticko-2fa-recovery-codes.txt';
            a.click();
        });
    </script>
@endsection
