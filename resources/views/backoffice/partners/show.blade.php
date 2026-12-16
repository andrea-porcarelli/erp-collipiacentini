@extends('backoffice.layout', ['title' => 'Modifica partner', 'active' => $path])

@section('main-content')
    <div class="d-flex justify-content-between top-bar-page">
        <div class="d-flex gap-3 align-items-center">
            <div>
                <x-button :href="route('partners.index')" class="btn-success" emphasis="outlined" leading="fa-arrow-left" />
            </div>
            <div>
                <x-breadcrumb :first="['Partner', 'partners.index']" :second="[$model->partner_name]" />
                <x-header-page :title="$model->partner_name" />
            </div>
        </div>
    </div>

    @php($isGod = Auth::user()->isMiticko())

    <div class="w-100 mt-spacing-2xl">
        {{-- Tabs Navigation --}}
        <div class="d-flex gap-2 product-tabs-scroll" id="partnerTabs" role="tablist">
            <x-chip label="Informazioni" :dataset="['tab-target' => '#partner-info-panel']" />
            @if($isGod)
                <x-chip label="Commissioni" appearance="Resting" :dataset="['tab-target' => '#partner-commissions-panel']" />
                <x-chip label="Consensi utente" appearance="Resting" :dataset="['tab-target' => '#partner-consents-panel']" />
                <x-chip label="Legal"           appearance="Resting" :dataset="['tab-target' => '#partner-legal-panel']" />
            @endif
            <x-chip label="Report" appearance="Resting" :dataset="['tab-target' => '#partner-report-panel']" />
            <x-chip label="Contatti" appearance="Resting" :dataset="['tab-target' => '#partner-contacts-panel']" />
        </div>

        {{-- Tabs Content --}}
        <div class="tab-content mt-spacing-xl" id="partnerTabsContent">
            <x-backoffice.partner.tab-info        :model="$model" :hasOrders="$hasOrders" :pluginVersion="$pluginVersion ?? null" />
            <x-backoffice.partner.tab-commissions :model="$model" />
            <x-backoffice.partner.tab-policy :model="$model" type="contatti" field="contacts_content" label="Contatti" slug="contatti" panelId="partner-contacts-panel" />
            @if($isGod)
                <x-backoffice.partner.tab-legal :model="$model" />
                <x-backoffice.partner.tab-consents :model="$model" />
            @endif
            <x-backoffice.partner.tab-report :model="$model" />
        </div>
    </div>

    {{-- Modale nuovo account utente --}}
    <x-modal id="modal-user-new" title="Aggiungi utente" primary="Aggiungi" secondary="Annulla" width="640px">
        <form id="form-user-new">
            <div class="row g-3">
                <div class="col-12">
                    <x-input label="Nome utente" name="name" placeholder="es. Mario Rossi" />
                </div>
                <div class="col-12">
                    <x-input label="Email" name="email" type="email" placeholder="es. mario@example.com" trailing="fa-envelope" trailing_style="regular" required />
                </div>
                <div class="col-12">
                    <x-input label="Password" name="password" type="password" placeholder="Min. 8 caratteri" trailing="fa-lock" trailing_style="regular" required />
                </div>
                <div class="col-12 col-md-6">
                    <x-select label="Ruolo" name="role" required
                              :options="[
                                  ['id' => 'partner-collaboratore', 'label' => 'Collaboratore'],
                                  ['id' => 'partner-admin',         'label' => 'Proprietario'],
                              ]" />
                </div>
                <div class="col-12 col-md-6">
                    <x-select label="Stato account" name="is_active" required
                              :options="[['id' => 1, 'label' => 'Abilitato'],['id' => 0, 'label' => 'Disabilitato']]"
                              leading="fa-lock-open" leading_style="regular" :value="1" />
                </div>
            </div>
        </form>
    </x-modal>

    {{-- Modale traduzioni condivisa --}}
    <div class="modal" tabindex="-1" id="modal-translations">
        <div class="modal-dialog modal-xl">
            <div class="modal-content modal-miticko">
                <div class="modal-header">
                    <h1 class="modal-title">Traduci</h1>
                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                        <span class="fa-regular fa-times"></span>
                    </button>
                </div>
                <div class="modal-body w-100" id="modal-trans-body">
                    <div class="text-center py-3">
                        <i class="fa-regular fa-spinner fa-spin"></i>
                    </div>
                </div>
                <div class="modal-footer">
                    <x-button size="Small " emphasis="Low" label="annulla" :dataset="['bs-dismiss' => 'modal']" />
                    <x-button size="Small " emphasis="High" class="btn-save-translations" label="Salva" />
                </div>
            </div>
        </div>
    </div>
@endsection

@section('custom-css')
    <link rel="stylesheet" href="/backoffice/vendor/switchery/switchery.min.css" />
    <link rel="stylesheet" href="https://cdn.ckeditor.com/ckeditor5/43.3.1/ckeditor5.css" />
    <script type="importmap">
    {
        "imports": {
            "ckeditor5": "https://cdn.ckeditor.com/ckeditor5/43.3.1/ckeditor5.js",
            "ckeditor5/": "https://cdn.ckeditor.com/ckeditor5/43.3.1/"
        }
    }
    </script>
    <style>
        @if(Auth::user()->hasRole('partner-collaboratore'))
        /* Partner-collaboratore: nasconde i pulsanti "Salva modifiche" su tutte le card del dettaglio. */
        .btn-save-card { display: none !important; }
        @endif
        .ck.ck-editor__top .ck-sticky-panel .ck-sticky-panel__content { border: none !important; }
        .text-field .text-field-container:has(.ck-editor) { display: block; padding: 0; overflow: hidden; }
        .text-field .text-field-container .ck.ck-editor { width: 100%; border: none; box-shadow: none; }
        .text-field .text-field-container .ck.ck-toolbar {
            border: none !important;
            border-bottom: 1px solid var(--text-field-empty-border, #E6E6E6) !important;
            border-radius: 0 !important;
            background: #f9f9f9;
            box-shadow: none !important;
        }
        .text-field .text-field-container .ck.ck-editor__editable {
            border: none !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            outline: none !important;
            background: var(--text-field-empty-background, #FFF);
            color: var(--text-main);
            font-family: var(--font-font-1), serif;
            padding: var(--text-field-paddingvertical) var(--text-field-paddinghorizontal);
            min-height: 180px;
        }
        #partnerTabsContent .tab-pane { display: none; }
        #partnerTabsContent .tab-pane.show.active { display: block; }

        /* Toggle Switchery nel tab Report: wrapper con position:relative e dimensioni fisse */
        #partner-report-panel .switch-cell {
            position: relative;
            display: inline-block;
            width: 40px;
            height: 24px;
            vertical-align: middle;
        }
        #partner-report-panel .switch-cell .text-field { margin: 0; padding: 0; }
        #partner-report-panel .switch-cell .supporting-text { display: none; }

        /* Nelle tabelle Report rimetto lo switchery nel flusso normale così .align-middle del <td> lo centra verticalmente */
        #partner-report-panel table .switch-cell {
            width: auto;
            height: auto;
            position: static;
            line-height: 0;
        }
        #partner-report-panel table .switch-cell .switchery {
            position: relative !important;
            right: auto;
        }

        /* Tabella Report: header con sfondo grigio chiaro come da design */
        #partner-report-panel table.table-miticko thead th {
            background: var(--Footer-Background-color, #FAFAFA);
            font-weight: 600;
            color: #666;
            border-bottom: none;
        }

        /* Report iscritti: solo la colonna "Utente" (1a) in bold, il resto normale */
        #dt-report-subscribers-miticko tbody td:not(:first-child),
        #dt-report-subscribers-partner tbody td:not(:first-child) {
            font-weight: 400 !important;
        }

        /* Footer DataTables: riga full-width con sfondo grigio + length menu allineato a destra */
        #partner-report-panel .dt-container > .dt-layout-row:last-child,
        #partner-report-panel div.dt-container div.dt-layout-row:last-child {
            background: var(--Footer-Background-color, #FAFAFA) !important;
            padding: 14px 20px;
            margin: 0 !important;
            border-top: 1px solid #F0F0F0;
        }
        #partner-report-panel .dt-container > .dt-layout-row:last-child .dt-layout-cell {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 16px;
            background: transparent !important;
        }
        #partner-report-panel .dt-length {
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        #partner-report-panel .dt-length label {
            margin: 0;
            color: #666;
            font-size: 13px;
            font-weight: 500;
            white-space: nowrap;
        }
        #partner-report-panel .dt-length select {
            border: 1px solid #E6E6E6;
            border-radius: 6px;
            padding: 4px 24px 4px 10px;
            font-size: 13px;
            background-color: #fff;
            cursor: pointer;
            min-width: 56px;
        }

        /* Consensi: check "Obbligatorio" arancio (fill solid + check bianco) */
        .consent-required-wrap { cursor: pointer; user-select: none; }
        .consent-required-wrap.disabled { cursor: default; opacity: 0.75; }
        .consent-check-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            border-radius: 4px;
            background: transparent;
            border: 1.5px solid #d1d5db;
            transition: background 0.15s, border-color 0.15s;
        }
        .consent-check-box.checked {
            background: #FF8A50;
            border-color: #FF8A50;
        }
        .consent-check-box i {
            color: #fff;
            font-size: 12px;
        }

        /* Consensi: stato disabilitato e drag */
        .consent-item.consent-disabled .card-miticko { opacity: 0.55; }
        .consent-item.consent-disabled .consent-handle,
        .consent-item.consent-disabled .consent-disabled-badge { opacity: 1; }
        .consent-item .sortable-ghost,
        #consents-list .sortable-ghost { opacity: 0.4; background: #f1f3f5; }

        /* Link visibili dentro al rich editor (CKEditor) */
        .ck.ck-content a,
        .ck.ck-content a:visited,
        .ck-editor__editable a,
        .ck-editor__editable a:visited {
            color: #0d6efd !important;
            text-decoration: underline !important;
            text-decoration-color: #0d6efd !important;
            text-decoration-thickness: 1px !important;
        }
        .ck.ck-content a:hover,
        .ck-editor__editable a:hover {
            color: #0a58ca !important;
            text-decoration: underline !important;
        }
    </style>
@endsection

@section('custom-script')
    <script src="/backoffice/vendor/switchery/switchery.min.js"></script>
    <script src="/backoffice/vendor/datatables/dataTables.js"></script>
    <script>
        window.PARTNER_ID = {{ $model->id }};

        $(function () {
            function applySaleMethod(val) {
                $('#sale-fields-whitelabel').toggle(val !== 'none');
                $('#sale-fields-plugin').toggle(val === 'none');
                const label = val === 'whitelabel_no_domain' ? 'Link identificativo' : 'Nome dominio';
                const placeholder = val === 'whitelabel_no_domain' ? "parte finale URL" : 'es. prenota.veleiaromana.it';
                $('#domain-name-container label').first().text(label);
                $('#domain-name-container input[name="domain_name"]').attr('placeholder', placeholder);
            }

            applySaleMethod($('select[name="sale_method"]').val());

            $(document).on('change', 'select[name="sale_method"]', function () {
                applySaleMethod($(this).val());
            });

            $(document).on('click', '.btn-generate-partner-token', function (e) {
                e.preventDefault();
                $(document).trigger('sweetConfirmTrigger', [{
                    text: 'Confermi la generazione di una nuova chiave API?',
                    title: 'La chiave API attuale verrà sostituita',
                    callback: () => {
                        $(document).trigger('fetch', [{
                            path: `/partners/${window.PARTNER_ID}/generate-token`,
                            method: 'post',
                            then: (response) => {
                                $('#sale-fields-plugin input[name="token"]').val(response.token);
                                toastr.success('Chiave API generata con successo');
                            },
                            catch: () => {
                                toastr.error('Errore durante la generazione della chiave API');
                            },
                        }]);
                    }
                }]);
            });

            $(document).on('click', '.btn-generate-webhook-secret', function (e) {
                e.preventDefault();
                $(document).trigger('sweetConfirmTrigger', [{
                    text: 'Confermi la generazione di una nuova chiave segreta webhook?',
                    title: 'La chiave segreta attuale verrà sostituita',
                    callback: () => {
                        $(document).trigger('fetch', [{
                            path: `/partners/${window.PARTNER_ID}/generate-webhook-secret`,
                            method: 'post',
                            then: (response) => {
                                $('#sale-fields-plugin input[name="wordpress_webhook_secret"]').val(response.wordpress_webhook_secret);
                                toastr.success('Chiave segreta generata con successo');
                            },
                            catch: () => {
                                toastr.error('Errore durante la generazione della chiave segreta');
                            },
                        }]);
                    }
                }]);
            });

            // Tabs navigation
            const chips = document.querySelectorAll('#partnerTabs .chip-miticko');
            const panes = document.querySelectorAll('#partnerTabsContent .tab-pane');

            function showTab(target) {
                panes.forEach((pane) => {
                    pane.classList.remove('show', 'active');
                });
                const active = document.querySelector(target);
                if (active) {
                    active.classList.add('show', 'active');
                    // Lazy init Switchery per switches diventati visibili ora
                    $(document).trigger('loadSwitchTrigger', [{ container: target, options: {secondaryColor: '#cccccc', color: 'var(--toggle-on-background, #3948D3)'}}]);
                }
            }

            chips.forEach((chip) => {
                chip.addEventListener('click', function () {
                    const target = this.getAttribute('data-tab-target');
                    if (!target) return;
                    showTab(target);
                    chips.forEach((c) => c.setAttribute('data-mode', 'chipAppearance-Resting'));
                    this.setAttribute('data-mode', 'chipAppearance-Active');
                });
            });

            setTimeout(() => {
                $(document).trigger('loadSwitchTrigger', [{ container: '.switch-container', options: {secondaryColor: '#cccccc', color: 'var(--toggle-on-background, #3948D3)'}}]);
            }, 250);
        });
    </script>
    <script src="{{ asset('backoffice/js/partners.js') }}?v=2.0" type="module"></script>
@endsection
