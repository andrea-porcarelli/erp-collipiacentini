@extends('whitelabel.layout', compact('partner'))

@section('content')
    <div class="container mt-5" style="min-height: 600px">
        <div class="row w-100">
            <div class="col-12 col-sm-6 offset-sm-3" style="width: 600px">
                <div class="row w-100">
                    <div class="col-12 text-center hero ">
                        <h1>Il tuo carrello</h1>
                    </div>
                </div>
                @if($cart)
                    @php($isFree = (float) $cart->total <= 0)
                    <div class="button-progress mt-spacing-2xl mb-spacing-l" data-is-free="{{ $isFree ? '1' : '0' }}">
                        <button id="btn-step-riepilogo" data-mode="buttonAppearance-Neutral buttonSize-Small buttonEmphasis-MediumLow" type="button" class="bt-miticko">
                            Riepilogo
                        </button>
                        <div class="progress-connector" id="connector-dati" ></div>
                        <button id="btn-step-dati" data-mode="buttonAppearance-Disabled buttonSize-Small buttonEmphasis-High" type="button" class="bt-miticko bt-m-default" disabled>
                            Dati
                        </button>
                        @unless($isFree)
                            <div class="progress-connector" id="connector-pagamento" ></div>
                            <button id="btn-step-pagamento" data-mode="buttonAppearance-Disabled buttonSize-Small buttonEmphasis-High" type="button" class="bt-miticko bt-m-default" disabled>
                                Pagamento
                            </button>
                        @endunless
                    </div>
                    <div id="step1-card">
                    <x-card class="cart-card" h1="true" leading="fa-shopping-cart">
                        <div class="cart-item">
                            <div class="cart-item-header">
                                <h3 class="product-name">Riepilogo prodotti</h3>
                            </div>

                            <div class="cart-item-details">
                                <div class="cart-product-image">
                                    @php($cartProductImage = $cart->product->cover->first() ?? $cart->product->gallery->first())
                                    @if($cartProductImage)
                                        <img src="{{ asset('storage/' . $cartProductImage->file_path) }}" alt="{{ $cart->product->meta_title }}">
                                    @else
                                        <div class="no-image">
                                            <i class="fa-regular fa-image"></i>
                                        </div>
                                    @endif
                                </div>
                                <div class="cart-product-info">
                                    <h4 class="product-title">{{ $cart->product->meta_title }}</h4>
                                    <div class="product-meta">
                                        <div class="meta-item">
                                            <i class="fa-regular fa-calendar"></i>
                                            <span>{{ $cart->date->locale('it')->isoFormat('ddd D MMMM YYYY') }}</span>
                                        </div>
                                        <div class="meta-item">
                                            <i class="fa-regular fa-clock"></i>
                                            <span>{{ \Carbon\Carbon::parse($cart->time)->format('H:i') }}</span>
                                        </div>
                                        @if($cart->product->category)
                                            <div class="meta-item">
                                                <i class="{{ $cart->product->category->icon ?: 'fa-regular fa-flag-swallowtail' }}"></i>
                                                <span>{{ $cart->product->category->label }}</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="cart-tickets">
                                @foreach($cart->items as $item)
                                    <div class="ticket-row mt-spacing-s">
                                        <span class="ticket-type">{{ $item->quantity }} {{ $item->variant->label }} x {{ Utils::price($item->unit_price) }}</span>
                                        <span class="ticket-price">{{ Utils::price($item->subtotal) }}</span>
                                    </div>
                                @endforeach
                                <div class="ticket-row ticket-subtotal mt-spacing-m">
                                    <span class="ticket-type">Totale</span>
                                    <span class="ticket-quantity"></span>
                                    <span class="ticket-price">{{ Utils::price($cart->total) }}</span>
                                </div>
                            </div>

                            @php($editQuery = http_build_query([
                                'edit' => 1,
                                'date' => $cart->date->format('Y-m-d'),
                                'time' => \Carbon\Carbon::parse($cart->time)->format('H:i'),
                                'variants' => $cart->items->mapWithKeys(fn ($i) => [$i->product_variant_id => $i->quantity])->toArray(),
                            ]))
                            <div class="cart-item-actions">
                                <a href="{{ $cart->product->route }}?{{ $editQuery }}" class="bt-miticko border-none" data-mode="buttonAppearance-Secondary buttonSize-Medium buttonEmphasis-Low">
                                    <i class="fa-regular fa-pen-to-square"></i> Modifica
                                </a>
                                <button type="button" class="bt-miticko btn-remove-cart border-none" data-mode="buttonAppearance-Secondary buttonSize-Medium buttonEmphasis-Low" id="btn-remove-cart">
                                    <i class="fa-regular fa-trash-can"></i> Rimuovi
                                </button>
                            </div>


                        </div>

                        <div class="cart-divider mt-spacing-xl mb-spacing-xl">
                            <hr />
                        </div>
                        <div class="cart-total">
                            <span class="total-label">Totale</span>
                            <span class="total-amount">{{ Utils::price($cart->total) }}</span>
                        </div>
                    </x-card>
                    </div>

                    <div class="cart-actions" id="step1-actions">
                        <a href="{{ $cart->product->route }}" class="bt-miticko border-none text-center" style="padding-left: 15px" data-mode="buttonAppearance-Primary buttonSize-Large buttonEmphasis-Low">
                            Torna al sito
                        </a>
                        <button id="btn-checkout" type="button" class="bt-miticko btn-confirm" data-mode="buttonAppearance-Primary buttonSize-Large buttonEmphasis-High">
                            Conferma biglietti
                        </button>
                    </div>

                    {{-- Step 2: Dati anagrafici --}}
                    <div id="step2-card" style="display: none;">
                    @php($customerFieldMap = [
                        'phone'      => ['label' => 'Cellulare',              'type' => 'tel',  'payload' => 'phone'],
                        'address'    => ['label' => 'Indirizzo di residenza', 'type' => 'text', 'payload' => 'address'],
                        'birth_date' => ['label' => 'Data di nascita',        'type' => 'date', 'payload' => 'birth_date'],
                        'tax_code'   => ['label' => 'Codice fiscale',         'type' => 'text', 'payload' => 'fiscal_code'],
                    ])
                    @php($productCustomerFields = $cart->product->customerFields->sortBy('fieldType.sort_order'))
                    @php($hasTaxCode = $productCustomerFields->contains(fn ($f) => $f->fieldType->key === 'tax_code'))
                    <form id="customer-form" class="customer-form">
                        <x-card class="cart-card step-card"
                                title="Inserisci i tuoi dati"
                                sub_title="per alcuni prodotti serve emettere la fattura, assicurati che i dati siano corretti"
                                :sub_title_no_style="true">
                            <div class="cart-item" data-mode="typoBody-Medium">
                                <div class="customer-type-switch">
                                    <label class="customer-type-option">
                                        <input type="radio" name="customer_type" value="private" checked>
                                        <span>Privato</span>
                                    </label>
                                    <label class="customer-type-option">
                                        <input type="radio" name="customer_type" value="business">
                                        <span>Azienda</span>
                                    </label>
                                </div>

                                <div class="form-row" id="name-row">
                                    <div class="form-group" id="name-group"
                                         data-private-label="Nome"
                                         data-business-label="Nome azienda">
                                        <x-input name="name" label="Nome" required />
                                    </div>
                                    <div class="form-group private-only" id="surname-group">
                                        <x-input name="surname" label="Cognome" required />
                                    </div>
                                </div>

                                <div class="form-group">
                                    <x-input name="email" type="email" label="Email" required />
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <x-input name="zip_code" label="CAP" required />
                                    </div>
                                    <div class="form-group">
                                        <x-input name="city" label="Città" required />
                                    </div>
                                </div>

                                @php($defaultCountry = $countries->firstWhere('name', 'Italia') ?? $countries->first())
                                <div class="form-grid-half">
                                    <div class="form-group">
                                        <label for="country_id" id="country-label">Paese residenza<span class="required-asterisk">*</span></label>
                                        <div class="country-select-wrapper">
                                            <span class="fi fi-{{ $defaultCountry?->iso_code ?: 'xx' }} country-flag-badge" id="country-flag"></span>
                                            <select name="country_id" id="country_id" required>
                                                <option value="" data-iso="">— seleziona —</option>
                                                @foreach($countries as $country)
                                                    <option value="{{ $country->id }}"
                                                            data-iso="{{ $country->iso_code ?: '' }}"
                                                            @if($country->id === $defaultCountry?->id) selected @endif>{{ $country->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    @foreach($productCustomerFields as $field)
                                        @php($key = $field->fieldType->key)
                                        @php($cfg = $customerFieldMap[$key] ?? null)
                                        @continue(! $cfg)

                                        @if($key === 'tax_code')
                                            <div class="form-group business-only form-group-full">
                                                <x-input name="vat_number" label="Partita IVA" />
                                            </div>
                                        @endif

                                        <div class="form-group">
                                            <x-input
                                                name="{{ $cfg['payload'] }}"
                                                type="{{ $cfg['type'] }}"
                                                label="{{ $cfg['label'] }}"
                                                :required="(bool) $field->is_required"
                                            />
                                        </div>

                                        @if($key === 'tax_code')
                                            <div class="form-group business-only form-group-full">
                                                <x-input name="sdi_pec" label="Codice SDI oppure PEC" />
                                            </div>
                                        @endif
                                    @endforeach

                                    @unless($hasTaxCode)
                                        <div class="form-group business-only form-group-full">
                                            <x-input name="vat_number" label="Partita IVA" />
                                        </div>
                                        <div class="form-group business-only form-group-full">
                                            <x-input name="sdi_pec" label="Codice SDI oppure PEC" />
                                        </div>
                                    @endunless
                                </div>
                            </div>
                        </x-card>

                        <div class="consents-block">
                            @if($partnerConsents->isNotEmpty())
                                @foreach($partnerConsents as $pc)
                                    @php($pcText = $pc->contentField('content', app()->getLocale()) ?: ($pc->contentField('content', 'it') ?? ''))
                                    <div class="form-group">
                                        <label class="checkbox-label">
                                            <input type="checkbox"
                                                   class="partner-consent"
                                                   name="consents[{{ $pc->id }}]"
                                                   value="1"
                                                   data-consent-id="{{ $pc->id }}"
                                                   data-required="{{ $pc->is_required ? '1' : '0' }}"
                                                   @if($pc->is_required) required @endif>
                                            <span class="consent-text">{!! clean($pcText, 'wysiwyg') !!}</span>
                                        </label>
                                    </div>
                                @endforeach
                            @else
                                <div class="form-group">
                                    <label class="checkbox-label">
                                        <input type="checkbox" id="privacy" name="privacy" required>
                                        <span class="consent-text">Accetto la <a href="#" target="_blank">Privacy Policy</a></span>
                                    </label>
                                </div>
                                <div class="form-group">
                                    <label class="checkbox-label">
                                        <input type="checkbox" id="newsletter" name="newsletter">
                                        <span class="consent-text">Desidero ricevere comunicazioni commerciali</span>
                                    </label>
                                </div>
                            @endif
                        </div>
                    </form>
                    </div>

                    <div class="cart-actions" id="step2-actions" style="display: none;">
                        <button  style="width: 30%"   id="btn-back-step1" type="button" class="bt-miticko border-none text-center" data-mode="buttonAppearance-Primary buttonSize-Medium buttonEmphasis-Low">
                            indietro
                        </button>
                        <button id="btn-to-payment" type="button" class="bt-miticko btn-confirm" data-mode="buttonAppearance-Primary buttonSize-Large buttonEmphasis-High" data-is-free="{{ $isFree ? '1' : '0' }}">
                            {{ $isFree ? 'Completa prenotazione' : 'Conferma dati' }}
                        </button>
                    </div>

                    {{-- Step 3: Pagamento --}}
                    <div id="step3-card" style="display: none;">
                    <x-card
                        class="cart-card step-card"
                        title="Scegli il metodo di pagamento"
                        sub_title="in base al metodo selezionato potresti essere reindirizzato ad una pagina esterna per completare il pagamento"
                        :sub_title_no_style="true"
                    >
                        <div class="cart-item">
                            <div id="stripe-payment-container">
                                <div id="stripe-loading" class="stripe-loading">
                                    <i class="fa-solid fa-spinner fa-spin"></i>
                                    <span>Caricamento metodi di pagamento...</span>
                                </div>
                                <div id="payment-element"></div>
                                <div id="payment-message" class="payment-message" style="display: none;"></div>
                            </div>
                        </div>
                    </x-card>
                    </div>

                    <div class="cart-actions" id="step3-actions" style="display: none;">
                        <button  style="width: 30%" id="btn-back-step2" type="button" class="bt-miticko border-none text-center" data-mode="buttonAppearance-Primary buttonSize-Medium buttonEmphasis-Low">
                            indietro
                        </button>
                        <button id="btn-pay" type="button" class="bt-miticko bt-m-default btn-confirm" data-mode="buttonAppearance-Primary buttonSize-Large buttonEmphasis-High">
                            Paga {{ Utils::price($cart->total) }}
                        </button>
                    </div>
                @else
                    <x-card class="cart-card mt-5" h1="true" leading="fa-shopping-cart">
                        <b>Nessun prodotto nel carrello</b>
                        <br />
                        <br />
                        Sfoglia i prodotti e aggiungili al carrello
                    </x-card>

                    <a href="{{ url('/') }}" class="bt-miticko bt-m-default w-100 mt-4" data-mode="buttonAppearance-Primary buttonSize-Small buttonEmphasis-High">
                         Vai ai prodotti <i class="fa-regular fa-arrow-right icon"></i>
                    </a>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<style>
    .cart-item {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-xl);
    }

    .cart-item-header .product-name {
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-medium, 20px);
        font-weight: var(--typography-title-weight-medium, 600);
        line-height: var(--typography-title-lineheight-medium, 26px);
        color: var(--text-main, #0D0D0D);
        margin-bottom: 4px;
    }

    .cart-item-header .product-partner {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        font-weight: var(--typography-body-weight-small, 300);
        color: var(--text-secondary, #666);
        margin-bottom: 0;
    }

    .cart-item-details {
        display: flex;
        gap: 16px;
        border-radius: var(--border-radius-m, 8px);
    }

    .cart-product-image {
        flex-shrink: 0;
        width: 120px;
        height: 120px;
        border-radius: var(--border-radius-s, 8px);
        overflow: hidden;
    }

    .cart-product-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .cart-product-image .no-image {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: var(--neutral-grey-10, #E6E6E6);
        color: var(--text-disabled, #999);
        font-size: 32px;
    }

    .cart-product-info {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .cart-product-info .product-title {
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-small, 16px);
        font-weight: var(--typography-title-weight-small, 600);
        color: var(--text-main, #0D0D0D);
        margin: 0;
    }

    .cart-product-info .product-partner {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        font-weight: var(--typography-body-weight-small, 300);
        color: var(--text-secondary, #666);
        margin: 0;
    }

    .product-meta {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .meta-item {
        display: flex;
        align-items: center;
        gap: 6px;
        color: var(--foreground-text, #0D0D0D);
        font-family: var(--typography-body-font, "DM Sans"), sans-serif;
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
    }

    @media (max-width: 576px) {
        .cart-item-details {
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .cart-product-image {
            width: 100%;
            height: 180px;
        }

        .product-meta {
            align-items: center;
        }
    }

    .cart-tickets {
        border-radius: var(--border-radius-m, 8px);
    }

    .cart-tickets h4 {
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-small, 14px);
        font-weight: var(--typography-title-weight-small, 700);
        color: var(--text-main, #0D0D0D);
        margin-bottom: 12px;
    }

    .ticket-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .ticket-row:last-child {
        border-bottom: none;
    }

    .ticket-row.ticket-subtotal {
        border-bottom: none;
    }

    .ticket-row.ticket-subtotal .ticket-type {
        color: var(--text-secondary, #666);
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-small, 14px);
        font-style: normal;
        font-weight: var(--typography-title-weight-small, 700);
        line-height: var(--typography-title-line-height-small, 18px); /* 128.571% */
    }

    .ticket-row.ticket-subtotal .ticket-price {
        color: var(--text-secondary, #666);
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-small, 14px);
        font-style: normal;
        font-weight: var(--typography-title-weight-small, 700);
        line-height: var(--typography-title-line-height-small, 18px); /* 128.571% */
    }

    .cart-item-actions {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
    }


    .ticket-type {
        color: var(--text-secondary, #666);
        /* ❌ bodySmall */
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        font-style: normal;
        font-weight: var(--typography-body-weight-small, 300);
        line-height: var(--typography-body-line-height-small, 16px); /* 114.286% */
    }

    .ticket-quantity {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-medium, 16px);
        color: var(--text-secondary, #666);
        width: 60px;
        text-align: center;
    }

    .ticket-price {
        color: var(--text-secondary, #666);
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        font-style: normal;
        font-weight: var(--typography-body-weight-small, 300);
        line-height: var(--typography-body-line-height-small, 16px); /* 114.286% */
        width: 100px;
        text-align: right;
    }

    .cart-divider {
        padding: 0 !important;
        margin: var(--spacing-xl) 0 !important;
    }
    .cart-divider hr {
        padding: 0 !important;
        margin: 0 !important;
    }

    .cart-total {
        display: flex;
        justify-content: space-between;
        align-items: center;
        height: 60px;
    }

    .total-label {
        color: var(--text-main, #0D0D0D);
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-large, 28px);
        font-style: normal;
        font-weight: var(--typography-title-weight-large, 600);
        line-height: var(--typography-title-line-height-large, 34px); /* 121.429% */
    }

    .total-amount {
        color: var(--text-main, #0D0D0D);
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-large, 28px);
        font-style: normal;
        font-weight: var(--typography-title-weight-large, 600);
        line-height: var(--typography-title-line-height-large, 34px); /* 121.429% */
    }

    .cart-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 24px;
        gap: var(--spacing-s);
    }

    .empty-cart {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 48px 24px;
        text-align: center;
    }

    .empty-cart-icon {
        font-size: 64px;
        color: var(--neutral-grey-10, #E6E6E6);
        margin-bottom: 24px;
    }

    .empty-cart p {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-medium, 16px);
        color: var(--text-secondary, #666);
        margin-bottom: 24px;
    }
    .button-progress {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 0;
    }

    .button-progress .progress-connector {
        width: 32px;
        height: 1px;
        background-color: var(--neutral-grey-10, #E6E6E6);
    }
    .btn-confirm {
        width: 70% !important;
    }

    /* Form styles */
    .customer-form {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .customer-type-switch {
        display: flex;
        gap: 24px;
        padding-bottom: 8px;
    }

    .customer-type-option {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-medium, 16px);
        color: var(--text-main, #0D0D0D);
        font-weight: 400;
    }

    .customer-type-option input[type="radio"] {
        appearance: none;
        -webkit-appearance: none;
        width: 20px;
        height: 20px;
        border: 2px solid var(--neutral-grey-10, #E6E6E6);
        border-radius: 50%;
        cursor: pointer;
        position: relative;
        transition: border-color 0.2s ease;
    }

    .customer-type-option input[type="radio"]:checked {
        border-color: var(--primary-brand, #D24600);
    }

    .customer-type-option input[type="radio"]:checked::after {
        content: '';
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: var(--primary-brand, #D24600);
    }

    .customer-form.is-business .private-only,
    .customer-form:not(.is-business) .business-only {
        display: none !important;
    }

    .customer-form.is-business #name-row {
        grid-template-columns: 1fr;
    }

    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
    }

    .form-grid-half {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: var(--spacing-xl);
        row-gap: var(--spacing-xl);
    }

    .form-grid-half .form-group-full {
        grid-column: 1 / -1;
    }

    @media (max-width: 576px) {
        .form-grid-half {
            grid-template-columns: 1fr;
        }
    }

    .field-error-text {
        margin-top: 4px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .form-group label {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        font-weight: var(--typography-body-weight-medium, 500);
        color: var(--text-main, #0D0D0D);
    }

    .form-group input[type="text"],
    .form-group input[type="email"],
    .form-group input[type="tel"],
    .form-group input[type="date"] {
        display: flex;
        padding: var(--text-field-paddingvertical, 12px) var(--text-field-paddinghorizontal, 12px);
        align-items: center;
        gap: var(--text-field-spacing, 4px);
        align-self: stretch;
        border-radius: var(--text-field-borderradius, 0);
        border: var(--text-field-empty-borderwidth, 1px) solid var(--text-field-empty-border, #4D4D4D);
        background: var(--text-field-empty-background, #0D0D0D);
        overflow: hidden;
        color: var(--text-field-empty-icon, #0D0D0D);
        text-overflow: ellipsis;

        /* Body */
        font-family: var(--typography-web-body-font, Montserrat);
        font-size: var(--size, 16px);
        font-style: normal;
        font-weight: var(--weight, 400);
        line-height: var(--line-height, 22px); /* 137.5% */
    }

    .form-group input[type="text"]:focus,
    .form-group input[type="email"]:focus,
    .form-group input[type="tel"]:focus,
    .form-group input[type="date"]:focus {
        outline: none;
        border-color: var(--secondary-brand, #2A3493);
    }

    .form-group input[type="date"] {
        display: block;
    }

    .form-group input[type="date"]:not(:focus):invalid {
        color: var(--text-secondary, #666);
    }

    .form-group input.error {
        border-color: var(--error, #DC3545);
    }

    /* Country select */
    .country-select-wrapper {
        position: relative;
    }

    .country-flag-badge {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        width: 24px;
        height: 18px;
        border-radius: 2px;
        pointer-events: none;
        z-index: 1;
    }

    .country-select-wrapper select {
        width: 100%;
        padding: 14px 40px 14px 48px;
        border: 1px solid var(--neutral-grey-10, #E6E6E6);
        border-radius: 12px;
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-medium, 16px);
        color: var(--text-main, #0D0D0D);
        background-color: #FFFFFF;
        cursor: pointer;
        appearance: none;
        -webkit-appearance: none;
        -moz-appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%230D0D0D' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 16px center;
        transition: border-color 0.2s ease;
    }

    .country-select-wrapper select:focus {
        outline: none;
        border-color: var(--secondary-brand, #2A3493);
    }

    .checkbox-label {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        cursor: pointer;
        font-weight: normal !important;
    }

    .checkbox-label input[type="checkbox"] {
        width: 18px;
        height: 18px;
        margin-top: 2px;
        cursor: pointer;
    }

    .checkbox-label span {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        color: var(--text-secondary, #666);
    }

    .checkbox-label a {
        color: var(--brand-primary-brand, #D24600);

        /* Body */
        font-family: var(--typography-web-body-font), sans-serif;
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 400);
        line-height: var(--line-height, 22px);
    }

    .checkbox-label a:hover {
        color: var(--brand-primary-brandlight);
        font-family: var(--typography-web-body-font), sans-serif;
        font-size: var(--size, 14px);
        font-style: normal;
        opacity: 0.85;
    }

    .consent-text {
        display: inline;
    }

    .consent-text > p,
    .consent-text > div {
        display: inline;
        margin: 0;
    }

    .required-asterisk {
        color: var(--error, #DC3545);
        font-weight: 700;
        font-size: 18px;
        line-height: 1;
        margin-left: 3px;
        vertical-align: baseline;
    }

    .consents-block {
        margin-top: 20px;
        padding: 0 8px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .consents-block .form-group {
        margin-bottom: 0;
    }

    .step-card {
        margin-top: 0;
    }

    /* Payment step styles */
    .payment-summary {
        background-color: var(--neutral-grey-2, #F5F5F5);
        border-radius: var(--border-radius-m, 8px);
        padding: 16px;
        margin-bottom: 20px;
    }

    .payment-summary h4 {
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-small, 14px);
        font-weight: var(--typography-title-weight-small, 700);
        color: var(--text-main, #0D0D0D);
        margin-bottom: 12px;
    }

    .summary-row {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        color: var(--text-secondary, #666);
        border-bottom: 1px solid var(--neutral-grey-10, #E6E6E6);
    }

    .summary-row:last-child {
        border-bottom: none;
    }

    .summary-row.summary-total {
        padding-top: 12px;
        margin-top: 8px;
        border-top: 1px solid var(--neutral-grey-10, #E6E6E6);
        border-bottom: none;
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-medium, 16px);
        font-weight: var(--typography-title-weight-small, 600);
        color: var(--text-main, #0D0D0D);
    }

    .summary-row.summary-total span:last-child {
        color: var(--secondary-brand, #2A3493);
        font-size: var(--typography-title-size-medium, 20px);
    }

    .payment-methods h4 {
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-small, 14px);
        font-weight: var(--typography-title-weight-small, 700);
        color: var(--text-main, #0D0D0D);
        margin-bottom: 12px;
    }

    .payment-option {
        margin-bottom: 12px;
    }

    .payment-label {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 16px;
        border: 1px solid var(--neutral-grey-10, #E6E6E6);
        border-radius: var(--border-radius-s, 8px);
        cursor: pointer;
        transition: border-color 0.2s ease, background-color 0.2s ease;
    }

    .payment-label:hover {
        border-color: var(--primary-brand);
    }

    .payment-label input[type="radio"] {
        width: 20px;
        height: 20px;
        cursor: pointer;
        -webkit-appearance: none;
        -moz-appearance: none;
        appearance: none;
        border: 2px solid var(--neutral-grey-10, #E6E6E6);
        border-radius: 50%;
        outline: none;
        transition: all 0.2s ease;
        position: relative;
        flex-shrink: 0;
    }

    .payment-label input[type="radio"]:checked {
        border-color:  var(--primary-brand);
        background-color: white;
    }

    .payment-label input[type="radio"]:checked::after {
        content: '';
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 10px;
        height: 10px;
        background-color: var(--primary-brand);
        border-radius: 50%;
    }

    .payment-label:has(input[type="radio"]:checked) {
        border-color:  var(--primary-brand);
        background-color:  var(--light-background);
    }

    .payment-icon {
        font-size: 24px;
        color: var(--text-secondary, #666);
        width: 32px;
        text-align: center;
    }

    .payment-text {
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-medium, 16px);
        color: var(--text-main, #0D0D0D);
    }

    @media (max-width: 576px) {
        .form-row {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 576px) {
        .cart-actions {
            flex-direction: column;
        }

        .cart-actions .bt-miticko {
            width: 100%;
        }

        .cart-item-actions {
            justify-content: center;
        }
    }

    /* Stripe Payment Element styles */
    #stripe-payment-container {
        margin-top: 16px;
    }

    .stripe-loading {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 12px;
        padding: 32px;
        color: var(--text-secondary, #666);
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-medium, 16px);
    }

    .stripe-loading i {
        font-size: 24px;
        color: var(--primary-brand);
    }

    #payment-element {
        padding: 16px;
        background-color: var(--neutral-grey-2, #F5F5F5);
        border-radius: var(--border-radius-m, 8px);
    }

    .payment-message {
        margin-top: 16px;
        padding: 12px 16px;
        border-radius: var(--border-radius-s, 8px);
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
    }

    .payment-message.error {
        background-color: rgba(220, 53, 69, 0.1);
        color: var(--error, #DC3545);
        border: 1px solid var(--error, #DC3545);
    }

    .payment-message.success {
        background-color: rgba(40, 167, 69, 0.1);
        color: var(--success, #28a745);
        border: 1px solid var(--success, #28a745);
    }

    .payment-summary-compact {
        background-color: var(--neutral-grey-2, #F5F5F5);
        border-radius: var(--border-radius-m, 8px);
        padding: 16px;
        margin-bottom: 16px;
    }

    .payment-summary-compact .summary-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-medium, 16px);
        color: var(--text-main, #0D0D0D);
    }

    .payment-summary-compact .summary-total {
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: var(--typography-title-size-medium, 20px);
        font-weight: var(--typography-title-weight-medium, 700);
        color: var(--secondary-brand, #2A3493);
    }

    .btn-pay-loading {
        pointer-events: none;
        opacity: 0.7;
    }
    .border-none {
        border: none;
    }
</style>
@if($cart)
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Elementi
        const btnRemove = document.getElementById('btn-remove-cart');
        const btnCheckout = document.getElementById('btn-checkout');
        const btnBackStep1 = document.getElementById('btn-back-step1');
        const btnToPayment = document.getElementById('btn-to-payment');

        // Toggle Privato/Azienda nello step Dati
        const customerForm = document.getElementById('customer-form');
        if (customerForm) {
            const applyCustomerType = (type) => {
                const isBusiness = type === 'business';
                customerForm.classList.toggle('is-business', isBusiness);

                // Label dinamiche (Nome <-> Nome azienda)
                customerForm.querySelectorAll('[data-private-label][data-business-label]').forEach(group => {
                    const label = group.querySelector('label');
                    if (!label) return;
                    const newText = isBusiness ? group.dataset.businessLabel : group.dataset.privateLabel;
                    const asterisk = label.textContent.trim().endsWith('*') ? ' *' : '';
                    label.textContent = newText + asterisk;
                });

                // Label Paese residenza / sede legale
                const countryLabel = document.getElementById('country-label');
                if (countryLabel) {
                    countryLabel.innerHTML = (isBusiness ? 'Paese sede legale' : 'Paese residenza')
                        + '<span class="required-asterisk">*</span>';
                }

                // required dinamico: gli input nascosti non devono bloccare il submit
                customerForm.querySelectorAll('.private-only input, .private-only select').forEach(el => {
                    if (isBusiness) {
                        if (el.required) el.dataset.wasRequired = '1';
                        el.required = false;
                    } else if (el.dataset.wasRequired === '1') {
                        el.required = true;
                    }
                });
                customerForm.querySelectorAll('.business-only input, .business-only select').forEach(el => {
                    el.required = isBusiness;
                });
            };

            customerForm.querySelectorAll('input[name="customer_type"]').forEach(radio => {
                radio.addEventListener('change', (e) => applyCustomerType(e.target.value));
            });
            const initial = customerForm.querySelector('input[name="customer_type"]:checked');
            applyCustomerType(initial ? initial.value : 'private');

            // Flag icon sincronizzato col paese selezionato
            const countrySelect = document.getElementById('country_id');
            const countryFlag = document.getElementById('country-flag');
            if (countrySelect && countryFlag) {
                const syncFlag = () => {
                    const iso = (countrySelect.selectedOptions[0]?.dataset.iso || '').toLowerCase();
                    countryFlag.className = 'fi country-flag-badge fi-' + (iso || 'xx');
                    countryFlag.style.visibility = iso ? '' : 'hidden';
                };
                countrySelect.addEventListener('change', syncFlag);
                syncFlag();
            }
        }

        // Step cards e actions
        const step1Card = document.getElementById('step1-card');
        const step2Card = document.getElementById('step2-card');
        const step3Card = document.getElementById('step3-card');
        const step1Actions = document.getElementById('step1-actions');
        const step2Actions = document.getElementById('step2-actions');
        const step3Actions = document.getElementById('step3-actions');
        const btnBackStep2 = document.getElementById('btn-back-step2');
        const btnPay = document.getElementById('btn-pay');

        // Progress buttons e connectors
        const btnStepRiepilogo = document.getElementById('btn-step-riepilogo');
        const btnStepDati = document.getElementById('btn-step-dati');
        const btnStepPagamento = document.getElementById('btn-step-pagamento');
        const connectorDati = document.getElementById('connector-dati');
        const connectorPagamento = document.getElementById('connector-pagamento');

        // Funzione per passare allo step 2
        function goToStep2() {
            // Nascondi step 1
            if (step1Card) step1Card.style.display = 'none';
            if (step1Actions) step1Actions.style.display = 'none';

            // Mostra step 2
            if (step2Card) step2Card.style.display = 'block';
            if (step2Actions) step2Actions.style.display = 'flex';

            // Aggiorna progress bar: "Riepilogo" completato, "Dati" attivo
            if (btnStepRiepilogo) {
                btnStepRiepilogo.removeAttribute('disabled');
                btnStepRiepilogo.setAttribute('data-mode', 'buttonAppearance-Primary buttonSize-Small buttonEmphasis-Medium');
                btnStepRiepilogo.innerHTML = '<i class="fa fa-check icon"></i> Riepilogo';
            }
            if (btnStepDati) {
                btnStepDati.removeAttribute('disabled');
                btnStepDati.setAttribute('data-mode', 'buttonAppearance-Neutral buttonSize-Small buttonEmphasis-MediumLow');
            }
        }

        // Funzione per tornare allo step 1
        function goToStep1() {
            // Mostra step 1
            if (step1Card) step1Card.style.display = 'block';
            if (step1Actions) step1Actions.style.display = 'flex';

            // Nascondi step 2 e 3
            if (step2Card) step2Card.style.display = 'none';
            if (step2Actions) step2Actions.style.display = 'none';
            if (step3Card) step3Card.style.display = 'none';
            if (step3Actions) step3Actions.style.display = 'none';

            // Aggiorna progress bar: "Riepilogo" attivo, "Dati" e "Pagamento" disabilitati
            if (btnStepRiepilogo) {
                btnStepRiepilogo.classList.add('bt-m-default');
                btnStepRiepilogo.setAttribute('data-mode', 'buttonAppearance-Neutral buttonSize-Small buttonEmphasis-MediumLow');
                btnStepRiepilogo.innerHTML = 'Riepilogo';
            }
            if (btnStepDati) {
                btnStepDati.classList.remove('bt-m-default');
                btnStepDati.setAttribute('disabled', 'disabled');
                btnStepDati.setAttribute('data-mode', 'buttonAppearance-Disabled buttonSize-Small buttonEmphasis-High');
                btnStepDati.innerHTML = 'Dati';
            }
            if (btnStepPagamento) {
                btnStepPagamento.setAttribute('disabled', 'disabled');
                btnStepPagamento.setAttribute('data-mode', 'buttonAppearance-Disabled buttonSize-Small buttonEmphasis-High');
            }
        }

        // Funzione per passare allo step 3
        function goToStep3() {
            // Nascondi step 2
            if (step2Card) step2Card.style.display = 'none';
            if (step2Actions) step2Actions.style.display = 'none';

            // Mostra step 3
            if (step3Card) step3Card.style.display = 'block';
            if (step3Actions) step3Actions.style.display = 'flex';

            // Aggiorna progress bar: "Dati" completato, "Pagamento" attivo
            if (btnStepDati) {
                btnStepDati.classList.remove('bt-m-default');
                btnStepDati.setAttribute('data-mode', 'buttonAppearance-Primary buttonSize-Small buttonEmphasis-Medium');
                btnStepDati.innerHTML = '<i class="fa fa-check icon"></i> Dati';
            }
            if (btnStepPagamento) {
                btnStepPagamento.classList.add('bt-m-default');
                btnStepPagamento.removeAttribute('disabled');
                btnStepPagamento.setAttribute('data-mode', 'buttonAppearance-Neutral buttonSize-Small buttonEmphasis-MediumLow');
            }
        }

        // Funzione per tornare allo step 2
        function goBackToStep2() {
            // Nascondi step 3
            if (step3Card) step3Card.style.display = 'none';
            if (step3Actions) step3Actions.style.display = 'none';

            // Mostra step 2
            if (step2Card) step2Card.style.display = 'block';
            if (step2Actions) step2Actions.style.display = 'flex';

            // Aggiorna progress bar: "Dati" attivo, "Pagamento" disabilitato
            if (btnStepDati) {
                btnStepDati.classList.add('bt-m-default');
                btnStepDati.innerHTML = 'Dati';
                btnStepPagamento.setAttribute('data-mode', 'buttonAppearance-Neutral buttonSize-Small buttonEmphasis-MediumLow');
            }
            if (btnStepPagamento) {
                btnStepPagamento.classList.remove('bt-m-default');
                btnStepPagamento.setAttribute('disabled', 'disabled');
                btnStepPagamento.setAttribute('data-mode', 'buttonAppearance-Disabled buttonSize-Small buttonEmphasis-High');
            }
        }

        // Event listener per "Conferma biglietti"
        if (btnCheckout) {
            btnCheckout.addEventListener('click', goToStep2);
        }

        // Event listener per "Indietro"
        if (btnBackStep1) {
            btnBackStep1.addEventListener('click', goToStep1);
        }

        // Event listener per click su "Riepilogo" nel progress
        if (btnStepRiepilogo) {
            btnStepRiepilogo.addEventListener('click', function() {
                if (!this.hasAttribute('disabled')) {
                    goToStep1();
                }
            });
        }

        // Event listener per click su "Dati" nel progress
        if (btnStepDati) {
            btnStepDati.addEventListener('click', function() {
                if (!this.hasAttribute('disabled')) {
                    goToStep2();
                }
            });
        }

        // Event listener per "Procedi al pagamento"
        function clearFieldErrors(form) {
            form.querySelectorAll('.field-error-text').forEach(el => el.remove());
            form.querySelectorAll('.error').forEach(el => el.classList.remove('error'));
        }

        function showFieldError(input, message) {
            if (!input) return;
            input.classList.add('error');
            const group = input.closest('.form-group');
            if (!group) return;
            let box = group.querySelector('.field-error-text');
            if (!box) {
                box = document.createElement('div');
                box.className = 'field-error-text';
                const inner = document.createElement('div');
                inner.className = 'supporting-text danger';
                inner.innerHTML = '<i class="supporting-text-icon fa-regular fa-circle-xmark"></i><span></span>';
                box.appendChild(inner);
                group.appendChild(box);
            }
            box.querySelector('.supporting-text span').textContent = message;
        }

        if (btnToPayment) {
            btnToPayment.addEventListener('click', function() {
                const form = document.getElementById('customer-form');
                const privacy = document.getElementById('privacy');
                const newsletter = document.getElementById('newsletter');

                clearFieldErrors(form);

                let hasError = false;

                form.querySelectorAll('input[required]:not([type="checkbox"]), select[required]').forEach(input => {
                    if (!input.value.trim()) {
                        showFieldError(input, 'Campo obbligatorio');
                        hasError = true;
                    }
                });

                const partnerConsents = form.querySelectorAll('.partner-consent');
                const usingPartnerConsents = partnerConsents.length > 0;
                const consents = {};

                if (usingPartnerConsents) {
                    partnerConsents.forEach(cb => {
                        const id = cb.dataset.consentId;
                        const required = cb.dataset.required === '1';
                        consents[id] = cb.checked ? 1 : 0;
                        if (required && !cb.checked) {
                            cb.classList.add('error');
                            hasError = true;
                        }
                    });
                    if (hasError) {
                        alert('Devi accettare tutti i consensi obbligatori per procedere');
                    }
                } else if (!privacy || !privacy.checked) {
                    alert('Devi accettare la Privacy Policy per procedere');
                    hasError = true;
                }

                if (hasError) {
                    return;
                }

                const customerType = form.querySelector('input[name="customer_type"]:checked')?.value || 'private';
                const payload = {
                    privacy: usingPartnerConsents ? true : !!(privacy && privacy.checked),
                    consents,
                    customer_type: customerType,
                };
                if (!usingPartnerConsents) {
                    payload.newsletter = !!(newsletter && newsletter.checked);
                }
                const scopeSelector = customerType === 'business' ? '.private-only' : '.business-only';
                form.querySelectorAll('input[name], select[name]').forEach(input => {
                    if (input.type === 'checkbox' || input.type === 'radio') return;
                    if (input.name === 'privacy' || input.name === 'newsletter') return;
                    if (input.name.startsWith('consents[')) return;
                    if (input.closest(scopeSelector)) return;
                    payload[input.name] = input.value.trim();
                });

                const btn = this;
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Salvataggio...';

                fetch('/cart/customer', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                })
                .then(response => response.json().then(data => ({ status: response.status, data })))
                .then(({ status, data }) => {
                    if (status === 422 && data.errors) {
                        Object.entries(data.errors).forEach(([field, messages]) => {
                            const input = form.querySelector(`[name="${field}"]`);
                            showFieldError(input, Array.isArray(messages) ? messages[0] : messages);
                        });
                        btn.disabled = false;
                        btn.innerHTML = btn.dataset.isFree === '1' ? 'Completa prenotazione' : 'Conferma dati';
                        return;
                    }

                    if (!data.success) {
                        alert(data.error || 'Errore durante il salvataggio dei dati');
                        btn.disabled = false;
                        btn.innerHTML = btn.dataset.isFree === '1' ? 'Completa prenotazione' : 'Conferma dati';
                        return;
                    }

                    // Carrello gratuito: crea direttamente l'ordine senza Stripe
                    if (btn.dataset.isFree === '1') {
                        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creazione prenotazione...';
                        return fetch('/order/complete-free', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            }
                        })
                        .then(r => r.json())
                        .then(res => {
                            if (res.success && res.redirect_url) {
                                window.location.href = res.redirect_url;
                            } else {
                                alert(res.error || 'Errore durante la creazione della prenotazione');
                                btn.disabled = false;
                                btn.innerHTML = 'Completa prenotazione';
                            }
                        });
                    }

                    // Flusso normale (a pagamento): vai allo step 3
                    goToStep3();
                    btn.disabled = false;
                    btn.innerHTML = 'Conferma dati';
                })
                .catch(error => {
                    console.error('Errore:', error);
                    alert('Errore durante il salvataggio dei dati');
                    btn.disabled = false;
                    btn.innerHTML = btn.dataset.isFree === '1' ? 'Completa prenotazione' : 'Conferma dati';
                });
            });
        }

        // Event listener per "Indietro" dallo step 3
        if (btnBackStep2) {
            btnBackStep2.addEventListener('click', goBackToStep2);
        }

        // Event listener per click su "Pagamento" nel progress
        if (btnStepPagamento) {
            btnStepPagamento.addEventListener('click', function() {
                if (!this.hasAttribute('disabled')) {
                    goToStep3();
                }
            });
        }

        // Rimozione carrello
        if (btnRemove) {
            btnRemove.addEventListener('click', function() {
                if (!confirm('Sei sicuro di voler rimuovere il prodotto dal carrello?')) {
                    return;
                }

                this.disabled = true;
                this.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Rimozione...';

                fetch('/cart/remove', {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.redirect_url) {
                        window.location.href = data.redirect_url;
                    } else {
                        alert(data.error || 'Errore durante la rimozione');
                        this.disabled = false;
                        this.innerHTML = '<i class="fa-regular fa-trash-can"></i> Rimuovi';
                    }
                })
                .catch(error => {
                    console.error('Errore:', error);
                    alert('Errore durante la rimozione');
                    this.disabled = false;
                    this.innerHTML = '<i class="fa-regular fa-trash-can"></i> Rimuovi';
                });
            });
        }

        // Stripe Payment Element
        let stripe = null;
        let elements = null;
        let paymentElement = null;
        let clientSecret = null;
        let stripeInitialized = false;

        // Inizializza Stripe quando si arriva allo step 3
        async function initializeStripe() {
            if (stripeInitialized) return;

            const stripeLoading = document.getElementById('stripe-loading');
            const paymentElementContainer = document.getElementById('payment-element');
            const paymentMessage = document.getElementById('payment-message');

            try {
                // Crea PaymentIntent sul server
                const response = await fetch('/payment/create-intent', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                });

                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.error || 'Errore nella creazione del pagamento');
                }

                clientSecret = data.clientSecret;

                // Inizializza Stripe
                stripe = Stripe('{{ config('services.stripe.key') }}');

                // Crea Elements
                elements = stripe.elements({
                    clientSecret: clientSecret,
                    appearance: {
                        theme: 'stripe',
                        variables: {
                            colorPrimary: getComputedStyle(document.documentElement).getPropertyValue('--primary-brand').trim() || '#2A3493',
                            colorBackground: '#ffffff',
                            colorText: '#0D0D0D',
                            colorDanger: '#DC3545',
                            fontFamily: '"DM Sans", sans-serif',
                            borderRadius: '8px',
                        },
                    },
                    locale: 'it'
                });

                // Monta il Payment Element
                paymentElement = elements.create('payment', {
                    layout: 'tabs'
                });

                // Nascondi loading e mostra payment element
                if (stripeLoading) stripeLoading.style.display = 'none';
                paymentElement.mount('#payment-element');

                stripeInitialized = true;

            } catch (error) {
                console.error('Errore inizializzazione Stripe:', error);
                if (stripeLoading) stripeLoading.style.display = 'none';
                showPaymentMessage(error.message || 'Errore nel caricamento dei metodi di pagamento', 'error');
            }
        }

        // Mostra messaggio di errore/successo
        function showPaymentMessage(message, type = 'error') {
            const paymentMessage = document.getElementById('payment-message');
            if (paymentMessage) {
                paymentMessage.textContent = message;
                paymentMessage.className = 'payment-message ' + type;
                paymentMessage.style.display = 'block';
            }
        }

        // Nascondi messaggio
        function hidePaymentMessage() {
            const paymentMessage = document.getElementById('payment-message');
            if (paymentMessage) {
                paymentMessage.style.display = 'none';
            }
        }

        // Gestisci click sul bottone Paga
        if (btnPay) {
            btnPay.addEventListener('click', async function() {
                if (!stripe || !elements) {
                    showPaymentMessage('Sistema di pagamento non inizializzato. Riprova.', 'error');
                    return;
                }

                hidePaymentMessage();

                // Disabilita il bottone
                btnPay.disabled = true;
                btnPay.classList.add('btn-pay-loading');
                btnPay.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Elaborazione...';

                try {
                    // Conferma il pagamento con Stripe
                    const { error, paymentIntent } = await stripe.confirmPayment({
                        elements,
                        confirmParams: {
                            return_url: window.location.origin + '/cart',
                        },
                        redirect: 'if_required'
                    });

                    if (error) {
                        // Errore di pagamento
                        let errorMessage = 'Si è verificato un errore durante il pagamento.';

                        if (error.type === 'card_error' || error.type === 'validation_error') {
                            errorMessage = error.message;
                        }

                        showPaymentMessage(errorMessage, 'error');
                        btnPay.disabled = false;
                        btnPay.classList.remove('btn-pay-loading');
                        btnPay.innerHTML = 'Paga {{ Utils::price($cart->total) }}';
                        return;
                    }

                    // Pagamento riuscito o in elaborazione
                    if (paymentIntent && (paymentIntent.status === 'succeeded' || paymentIntent.status === 'processing')) {
                        // Conferma l'ordine sul server
                        const confirmResponse = await fetch('/payment/confirm', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                payment_intent_id: paymentIntent.id
                            })
                        });

                        const confirmData = await confirmResponse.json();

                        if (confirmData.success && confirmData.redirect_url) {
                            showPaymentMessage('Pagamento completato! Reindirizzamento...', 'success');
                            window.location.href = confirmData.redirect_url;
                        } else {
                            throw new Error(confirmData.error || 'Errore nella conferma dell\'ordine');
                        }
                    } else {
                        showPaymentMessage('Stato del pagamento: ' + (paymentIntent?.status || 'sconosciuto'), 'error');
                        btnPay.disabled = false;
                        btnPay.classList.remove('btn-pay-loading');
                        btnPay.innerHTML = 'Paga {{ Utils::price($cart->total) }}';
                    }

                } catch (error) {
                    console.error('Errore pagamento:', error);
                    showPaymentMessage(error.message || 'Errore durante il pagamento', 'error');
                    btnPay.disabled = false;
                    btnPay.classList.remove('btn-pay-loading');
                    btnPay.innerHTML = 'Paga {{ Utils::price($cart->total) }}';
                }
            });
        }

        // Modifica la funzione goToStep3 per inizializzare Stripe
        const originalGoToStep3 = goToStep3;
        goToStep3 = function() {
            originalGoToStep3();
            // Inizializza Stripe quando si arriva allo step 3
            initializeStripe();
        };
    });
</script>
@endif
@endpush
