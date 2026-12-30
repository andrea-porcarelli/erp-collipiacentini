@extends('whitelabel.layout', compact('partner'))

@section('head')
    @include('whitelabel.partials.seo', ['seo' => $seo])
@endsection

@section('content')
    <div class="container mt-5">
        <div class="row w-100">
            <aside class="col-12 col-sm-3 sidebar">
                <x-whitelabel.sidebar :partner="$partner" :date="false" />
            </aside>
            <div class="col-12 col-sm-9">
                <x-card
                    :pre_title="$product->partner?->partner_name"
                    :title="$product->contentField('long_title')"
                    class="product-card"
                    h1="true"
                    leading="fa-shield-check"
                    leading_style="fa-solid"
                    cardTitle="Large"
                >
                    {!! $product->product_tags !!}
                    @if(! $product->is_available)
                        <div class="product-unavailable" role="status" aria-live="polite">
                            <div class="product-unavailable-icon">
                                <i class="fa-regular fa-calendar-xmark"></i>
                            </div>
                            <div class="product-unavailable-content">
                                <h3 class="product-unavailable-title">Al momento non prenotabile</h3>
                                <p class="product-unavailable-text">Non ci sono date disponibili per questa esperienza. Torna a esplorare le altre esperienze del partner.</p>
                                <a href="/shop" class="product-unavailable-cta">
                                    <i class="fa-regular fa-arrow-left"></i>
                                    Vedi tutte le esperienze
                                </a>
                            </div>
                        </div>
                    @else
                        <div class="button-progress">
                            <x-button label="Data" id="btn-date" emphasis="MediumLow" class="btn-create-category" size="Small" leading="fa-calendar" class="btn-date " />
                            <div class="progress-connector"></div>
                            <x-button label="Orario" id="btn-time" emphasis="High" status="Disabled" class="btn-create-category" size="Small" leading="fa-clock-three" class="btn-date " />
                            <div class="progress-connector"></div>
                            <x-button label="Visitatori" id="btn-visitors" emphasis="High" status="Disabled" class="btn-create-category" size="Small" leading="fa-user" class="btn-date " />
                        </div>
                        <div id="calendar-container" class="w-100 mt-3">
                            <div id="calendar" class="w-100"></div>
                        </div>
                        <div id="time-slots" class="time-slots-grid w-100 mt-3" style="display: none;"></div>
                        <div id="ticket-selection" class="w-100 mt-3" style="display: none;">
                            <div id="ticket-quantity"></div>
                        </div>
                    @endif
                </x-card>
                <x-card
                    title="Galleria"
                    class="product-card"
                    h2="true"
                    leading="fa-shield-check"
                    cardTitle="Large"
                >
                    @livewire('product-gallery', ['product' => $product])
                </x-card>
                @if($product->features->count() > 0)
                    @php($grouped = $product->features->groupBy('category'))
                    <x-card title="Servizi disponibili" class="product-card" h2="true" leading="fa-shield-check">
                        <div class="row">
                            @foreach(\App\Models\ProductFeature::CATEGORIES as $category => $categoryLabel)
                                @if(isset($grouped[$category]))
                                    <div class="col-12 mb-3" >
                                        <h6 class="mb-spacing-l service-category" data-mode="typoTitle-Small">{{ $categoryLabel }}</h6>
                                        <ul class="list-unstyled mb-0">
                                            @foreach($grouped[$category]->sortBy('sort_order') as $feature)
                                                <li class="d-flex align-items-center product-service" data-mode="typoBody-Small">
                                                    <i class="fa-solid {{ $feature->icon ?? 'fa-check' }}"></i>
                                                    <span>{{ $feature->translated_label }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </x-card>
                @endif

                <x-card title="Descrizione" class="product-card" h2="true" leading="fa-shield-check" cardTitle="Large">
                    <div class="product-description">
                        {!! clean($product->description, 'wysiwyg') !!}
                    </div>
                </x-card>
                @if($product->relatedProducts->count() > 0)
                    <x-card title="Altri prodotti" class="product-card" h2="true" leading="fa-shield-check" cardTitle="Large">
                        <ul class="list-unstyled mb-0">
                            @foreach($product->relatedProducts as $related)
                                <li class="border-bottom py-2">
                                    <a href="{{ $related->relatedProduct->route }}" class="text-decoration-none fw-medium">
                                        {{ $related->relatedProduct->meta_title }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif
                @if($product->faqs->count() > 0)
                    <x-card title="Domande frequenti" class="product-card" h2="true" leading="fa-shield-check" cardTitle="Large">
                        <div class="accordion" id="faq-accordion">
                            @foreach($product->faqs as $faq)
                                <div class="accordion-item border-0 border-bottom">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed px-0 fw-medium"
                                                type="button"
                                                data-bs-toggle="collapse"
                                                data-bs-target="#faq-{{ $faq->id }}"
                                                aria-expanded="false"
                                                aria-controls="faq-{{ $faq->id }}">
                                            {{ $faq->contentField('question') }}
                                        </button>
                                    </h2>
                                    <div id="faq-{{ $faq->id }}" class="accordion-collapse collapse" data-bs-parent="#faq-accordion">
                                        <div class="accordion-body">
                                            {!! clean(nl2br($faq->contentField('answer')), 'wysiwyg') !!}
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </x-card>
                @endif

            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    const availableDates = @json($product->getSharedAvailabilities()->pluck('date')->unique()->values()->toArray());
    const productId = @json($product->id);
    const maxTicketsPerSession = @json($product->max_tickets_per_session);

    // Variabili per memorizzare la selezione
    let selectedDate = null;
    let selectedTime = null;
    let selectedSlotType = null;
    let selectedSlotId = null;
    let selectedVariants = [];   // [{id, label, price}] dal server per lo slot scelto
    let variantQuantities = {};  // {variantId: quantity}
    let maxAvailability = 0;

    function getMaxTickets() {
        return maxTicketsPerSession ? Math.min(maxAvailability, maxTicketsPerSession) : maxAvailability;
    }
</script>
<style>
    .product-description img {
        max-width: 100%;
        height: auto;
        display: block;
    }

    .flatpickr-calendar.inline {
        width: 100% !important;
        max-width: none !important;
        box-shadow: none !important;
    }

    .flatpickr-calendar .flatpickr-months, .flatpickr-wrapper {
        width: 100% !important;
    }

    /* Disabilita i dropdown di mese e anno */
    .flatpickr-calendar .flatpickr-monthDropdown-months,
    .flatpickr-calendar .numInputWrapper {
        pointer-events: none !important;
        cursor: default !important;
    }

    /* Nascondi i dropdown select */
    .flatpickr-calendar select.flatpickr-monthDropdown-months,
    .flatpickr-calendar .numInput.cur-year {
        pointer-events: none !important;
        -webkit-appearance: none !important;
        -moz-appearance: none !important;
        appearance: none !important;
        cursor: default !important;
    }

    /* Stile per mese e anno */
    .flatpickr-calendar .flatpickr-current-month .flatpickr-monthDropdown-months,
    .flatpickr-calendar .flatpickr-current-month .numInputWrapper .numInput.cur-year {
        color: var(--text-main, #0D0D0D) !important;
        text-align: center !important;
        font-family: var(--font-font-1, "DM Sans"), sans-serif !important;
        font-size: var(--typography-title-size-small, 14px) !important;
        font-style: normal !important;
        font-weight: var(--typography-title-weight-small, 700) !important;
        line-height: var(--typography-title-lineheight-small, 18px) !important;
    }

    .flatpickr-calendar .flatpickr-current-month .flatpickr-monthDropdown-months {
        background: transparent !important;
        border: none !important;
    }

    .flatpickr-calendar .flatpickr-current-month .numInputWrapper {
        background: transparent !important;
        width: 5ch !important;
    }

    .flatpickr-calendar .flatpickr-innerContainer {
        width: 100% !important;
        display: block !important;
    }

    .flatpickr-calendar .flatpickr-rContainer {
        width: 100% !important;
    }

    .flatpickr-calendar .flatpickr-days {
        width: 100% !important;
    }

    .flatpickr-calendar .dayContainer {
        width: 100% !important;
        min-width: 100% !important;
        max-width: none !important;
        display: flex !important;
        flex-wrap: wrap !important;
        justify-content: space-between !important;
    }

    .flatpickr-calendar .flatpickr-day {
        flex: 0 0 calc(14.28% - 2px) !important;
        max-width: calc(14.28% - 2px) !important;
        height: 50px !important;
        line-height: 50px !important;
        margin: 1px !important;
        font-weight: var(--weight, 700);

    }

    .flatpickr-calendar .flatpickr-weekdays {
        width: 100% !important;
    }

    .flatpickr-calendar .flatpickr-weekday {
        flex: 0 0 14.28% !important;
        max-width: 14.28% !important;
        color: var(--text-secondary, #B2B2B2);
        text-align: center;

        /* Body */
        font-family: var(--typography-web-body-font, Montserrat), sans-serif !important;
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px); /* 114.286% */
    }

    /* Stile per date non disponibili (escluso il giorno corrente) */
    .flatpickr-calendar .flatpickr-day.flatpickr-disabled:not(.today),
    .flatpickr-calendar .flatpickr-day.flatpickr-disabled:not(.today):hover {
        color: var(--text-disabled, #808080);
        text-align: center;

        /* ❌ bodyMedium */
        font-family: var(--font-font-2, "DM Sans"), sans-serif !important;
        font-size: var(--typography-body-size-medium, 16px);
        font-style: normal;
        font-weight: var(--typography-body-weight-medium, 400);
        line-height: var(--typography-body-line-height-medium, 22px); /* 137.5% */
        text-decoration-line: line-through;
        cursor: not-allowed !important;
    }

    /* Giorno corrente senza disponibilità: mantiene lo stile "today" e aggiunge solo il tratto */
    .flatpickr-calendar .flatpickr-day.today.flatpickr-disabled,
    .flatpickr-calendar .flatpickr-day.today.flatpickr-disabled:hover {
        text-decoration-line: line-through !important;
        cursor: not-allowed !important;
    }

    /* Linea di progresso tra i bottoni */
    .button-progress {
        display: grid;
        grid-template-columns: 1fr auto 1fr auto 1fr;
        align-items: center;
        padding: 10px 0;
        gap: 0;
    }

    .button-progress > button,
    .button-progress > a {
        justify-self: stretch;
        width: 100%;
    }

    .button-progress .progress-connector {
        width: 8px;
        height: 1px;
        background-color: var(--card-background, #E6E6E6);
        justify-self: stretch;
    }

    /* Stili per gli orari */
    #time-slots,
    .time-slots-grid {
        display: grid !important;
        grid-template-columns: repeat(4, 1fr) !important;
        gap: var(--spacing-xs, 4px); !important;
        padding: 16px 0 !important;
        width: 100% !important;
        box-sizing: border-box !important;
    }

    @media (min-width: 768px) {
        #time-slots,
        .time-slots-grid {
            gap: var(--spacing-xs, 4px); !important;
        }
    }

    .time-slot {
        padding: var(--spacing-m);
        border: 1px solid var(--background-global-paper2, #E6E6E6);
        text-align: center;
        cursor: pointer;
        transition: all 0.2s ease;
        border-radius: var(--border-radius-s, 8px);
        background: var(--background-global-paper2, #FAFAFA);
    }

    @media (min-width: 768px) {
        .time-slot {
            padding: 12px 16px;
        }
    }

    .time-slot:hover {
        border-color: var(--primary-main, #007bff);
        background-color: var(--primary-light, #e7f3ff);
    }

    .time-slot.selected {
        border-radius: var(--border-radius-s, 8px);
        background: var(--brand-secondary-brand, #3948D3);
        color: var(--brand-secondary-onbrand, #FFF);

    }
    .flatpickr-day.selected {
        border-radius: var(--border-radius-xs, 4px);
        border: 1px solid var(--secondary-brand, #2A3493);
        background: var(--secondary-brand, #2A3493);
        font-family: var(--font-font-1, "DM Sans"), sans-serif !important;
        font-size: var(--typography-title-size-small, 14px);
        font-style: normal;
        font-weight: var(--typography-title-weight-small, 600);
        line-height: var(--typography-title-lineheight-small, 18px);
    }

    .time-slot .time {
        color: var(--text-main, #FFF);

        /* Title */
        font-family: var(--typography-web-title-font, Montserrat), sans-serif;
        font-size: var(--size, 16px);
        font-style: normal;
        font-weight: var(--weight, 600);
        line-height: var(--line-height, 20px); /* 125% */
    }
    .time-slot.selected .time {

        color: var(--brand-secondary-onbrand, #FFF) !important;
    }

    .time-slot .availability {
        color: var(--text-disabled, #999);
        /* bodySmall */
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        font-style: normal;
        font-weight: var(--typography-body-weight-small, 300);
        line-height: var(--typography-body-lineheight-small, 16px);
    }

    @media (min-width: 768px) {
        .time-slot .time {
            font-size: 16px;
        }
    }

    .time-slot.selected .availability {
        color: var(--brand-secondary-onbrand, #FFF) !important;

    }
    .time-slot.selected .availability {
        color: var(--brand-secondary-onbrand, #FFF) !important;

    }

    .time-slot.disabled {
        border-radius: var(--border-radius-s, 8px);
        background: var(--page-paper, #FFF);
        border-color: var(--page-paper, #FFF);
        color: var(--text-disabled, #999);
    }


    .time-slot.disabled .availability {
        color: var(--text-disabled, #999);
    }


    #ticket-quantity {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .quantity-control {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        row-gap: 4px;
    }

    .quantity-control .variant-remaining {
        flex-basis: 100%;
        text-align: right;
        color: var(--error, #DC3545);
        font-family: var(--typography-web-body-font, "DM Sans"), sans-serif;
        font-size: 14px;
        font-weight: 400;
        line-height: 18px;
    }

    .quantity-control .variant-remaining:empty {
        display: none;
    }

    .quantity-control .label {
        font-weight: 700;
        font-size: var(--typography-body-size-medium, 16px);
        color: var(--text-main, #0D0D0D);
    }

    .quantity-control .controls {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .quantity-control .btn-quantity {
        width: 40px;
        height: 40px;
        border-radius: var(--corner-radius, 12px);
        border: var(--button-resting-border-width, 0) solid var(--button-resting-border-color, rgba(255, 255, 255, 0.00));
        background: var(--button-resting-background, #EAEEFA);
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s ease;
        color: var(--button-resting-foreground, #EDF7FF) !important;
    }

    .quantity-control .btn-quantity:hover:not(:disabled) {
        border-radius: var(--corner-radius, 12px);
        border: var(--button-hover-border-width, 0) solid var(--button-hover-border-color, rgba(255, 255, 255, 0.00));
        background: var(--button-hover-background, #C6D1F2);
        color: white;
    }

    .quantity-control .btn-quantity:disabled {
        opacity: 0.4;
        cursor: not-allowed;
    }

    .quantity-control .quantity-value {
        min-width: 40px;
        text-align: center;
        color: var(--text-main, #0D0D0D);

        /* Title */
        font-family: var(--typography-web-title-font, "DM Sans"), sans-serif;
        font-size: var(--size, 24px);
        font-style: normal;
        font-weight: var(--weight, 600);
        line-height: var(--line-height, 30px); /* 125% */
    }
    .quantity-control .price {
        color: var(--text-secondary, #666);
        /* bodySmall */
        font-family: var(--typography-web-body-font, "DM Sans"), sans-serif;
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 300);
        line-height: var(--line-height, 16px);
    }

    .max-tickets-hint {
        margin-top: 12px;
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: var(--typography-body-size-small, 14px);
        font-weight: 300;
        color: var(--text-secondary, #666);
        text-align: center;
    }

    .total-info {
        margin-top: 16px;
        padding: 16px;
        border-radius: var(--corner-radius-m, 12px);
        background: var(--background-global-paper2, #FAFAFA);
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .total-info .total-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
    }

    .total-info .total-row .label,
    .total-info .total-row .amount {
        color: var(--text-secondary, #666);

        /* Title */
        font-family: var(--typography-web-title-font, "DM Sans"), sans-serif;
        font-size: var(--size, 24px);
        font-style: normal;
        font-weight: var(--weight, 600);
        line-height: var(--line-height, 30px); /* 125% */
    }

    .total-info.has-tickets .total-row .label,
    .total-info.has-tickets .total-row .amount {
        color: var(--text-main, #0D0D0D);
    }

    .total-info .total-summary {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .total-info .total-summary:empty {
        display: none;
    }

    .total-info .total-summary .summary-row {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 12px;
        color: var(--text-secondary, #666);
        font-family: var(--typography-web-body-font, "DM Sans"), sans-serif;
        font-size: 16px;
        line-height: 22px;
    }

    /* Banner "prodotto non prenotabile" */
    .product-unavailable {
        margin-top: 16px;
        padding: 20px;
        display: flex;
        gap: 16px;
        align-items: flex-start;
        border-radius: var(--border-radius-m, 12px);
        background: #FFF6E5;
        border: 1px solid #F5C876;
    }

    .product-unavailable-icon {
        flex: 0 0 auto;
        width: 44px;
        height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: #F59E0B;
        color: #FFF;
        font-size: 20px;
    }

    .product-unavailable-content {
        flex: 1 1 auto;
        min-width: 0;
    }

    .product-unavailable-title {
        margin: 0 0 4px;
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: 18px;
        font-weight: 700;
        color: #7A4B00;
        line-height: 1.3;
    }

    .product-unavailable-text {
        margin: 0 0 12px;
        font-family: var(--font-font-2, "DM Sans"), sans-serif;
        font-size: 14px;
        color: #7A4B00;
        line-height: 1.5;
    }

    .product-unavailable-cta {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 16px;
        border-radius: var(--border-radius-s, 8px);
        background: #FFF;
        border: 1px solid #F5C876;
        color: #7A4B00;
        font-family: var(--font-font-1, "DM Sans"), sans-serif;
        font-size: 14px;
        font-weight: 600;
        text-decoration: none;
        transition: background 120ms ease, color 120ms ease;
    }

    .product-unavailable-cta:hover,
    .product-unavailable-cta:focus-visible {
        background: #F59E0B;
        color: #FFF;
        outline: none;
    }

    @media (max-width: 575.98px) {
        .product-unavailable {
            flex-direction: column;
            padding: 16px;
            gap: 12px;
        }
        .product-unavailable-icon {
            width: 40px;
            height: 40px;
            font-size: 18px;
        }
        .product-unavailable-title {
            font-size: 16px;
        }
        .product-unavailable-cta {
            width: 100%;
            justify-content: center;
        }
    }

    .flatpickr-calendar {
        background: var(--button-resting-background, rgba(255, 255, 255, 0.00)) !important;
    }
    .flatpickr-calendar .flatpickr-day {
        color: var(--text-main, #FFF);
        text-align: center;

        /* Title */
        font-family: var(--typography-web-title-font, Montserrat), sans-serif;
        font-size: var(--size, 14px);
        font-style: normal;
        font-weight: var(--weight, 700);
        line-height: var(--line-height, 18px); /* 128.571% */
    }
    .flatpickr-months .flatpickr-prev-month,
    .flatpickr-months .flatpickr-next-month {
        color: var(--text-main, #0D0D0D);
        opacity: 1;
    }
    .flatpickr-months .flatpickr-prev-month svg,
    .flatpickr-months .flatpickr-next-month svg,
    .flatpickr-months .flatpickr-prev-month svg path,
    .flatpickr-months .flatpickr-next-month svg path {
        fill: var(--text-main, #0D0D0D) !important;
    }
    .flatpickr-months .flatpickr-prev-month:hover svg,
    .flatpickr-months .flatpickr-next-month:hover svg,
    .flatpickr-months .flatpickr-prev-month:hover svg path,
    .flatpickr-months .flatpickr-next-month:hover svg path {
        fill: var(--secondary-brand, #2A3493) !important;
    }

</style>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Prodotto non prenotabile: niente calendario da inizializzare.
        if (!document.getElementById('calendar')) return;

        // Modalità "Modifica dal carrello": precompila data/orario/visitatori e salta agli step.
        const editMode = (() => {
            const params = new URLSearchParams(window.location.search);
            if (params.get('edit') !== '1') return null;
            const variants = {};
            params.forEach((value, key) => {
                const m = key.match(/^variants\[(\d+)\]$/);
                if (m) variants[m[1]] = parseInt(value, 10) || 0;
            });
            return {
                date: params.get('date'),
                time: params.get('time'),
                variants,
            };
        })();

        // Configurazione italiana
        const Italian = {
            weekdays: {
                shorthand: ["Dom", "Lun", "Mar", "Mer", "Gio", "Ven", "Sab"],
                longhand: ["Domenica", "Lunedì", "Martedì", "Mercoledì", "Giovedì", "Venerdì", "Sabato"]
            },
            months: {
                shorthand: ["Gen", "Feb", "Mar", "Apr", "Mag", "Giu", "Lug", "Ago", "Set", "Ott", "Nov", "Dic"],
                longhand: ["Gennaio", "Febbraio", "Marzo", "Aprile", "Maggio", "Giugno", "Luglio", "Agosto", "Settembre", "Ottobre", "Novembre", "Dicembre"]
            },
            firstDayOfWeek: 1,
            ordinal: function() {
                return "°";
            },
            rangeSeparator: " al ",
            weekAbbreviation: "Se",
            scrollTitle: "Scrolla per aumentare",
            toggleTitle: "Clicca per cambiare"
        };

        const todayStr = flatpickr.formatDate(new Date(), "Y-m-d");
        const firstAvailable = availableDates
            .filter(d => d >= todayStr)
            .sort()[0];

        const fp = flatpickr("#calendar", {
            inline: true,
            locale: Italian,
            dateFormat: "Y-m-d",
            minDate: "today",
            static: true,
            disableMobile: true,
            enable: availableDates.length > 0 ? availableDates : [],
            defaultDate: firstAvailable || null,
            onChange: function(selectedDates, dateStr, instance) {
                console.log('Data selezionata:', dateStr);
                loadAvailableTimes(dateStr);
            },
            onReady: function(selectedDates, dateStr, instance) {
                // Rimuovi gli stili inline che limitano la larghezza
                const calendar = instance.calendarContainer;
                calendar.style.width = '';
                const dayContainer = calendar.querySelector('.dayContainer');
                if (dayContainer) {
                    dayContainer.style.width = '';
                    dayContainer.style.minWidth = '';
                    dayContainer.style.maxWidth = '';
                }

                // defaultDate posiziona il mese ma seleziona anche la data:
                // togliamo la selezione lasciando il mese visualizzato.
                if (firstAvailable) {
                    instance.clear(false);
                    instance.jumpToDate(firstAvailable);
                }

                // Edit dal carrello: salta direttamente agli orari della data memorizzata.
                if (editMode && editMode.date) {
                    const d = editMode.date;
                    editMode.date = null;
                    loadAvailableTimes(d);
                }
            }
        });

        // Aggiungi evento click al bottone Data per tornare al calendario
        const btnDateElement = document.getElementById('btn-date');
        if (btnDateElement) {
            btnDateElement.addEventListener('click', function() {
                const calendarContainer = document.getElementById('calendar-container');
                const timeSlotsContainer = document.getElementById('time-slots');
                const ticketSelectionContainer = document.getElementById('ticket-selection');
                const btnTime = document.getElementById('btn-time');
                const btnVisitors = document.getElementById('btn-visitors');

                // Mostra il calendario e nascondi orari e selezione biglietti
                if (calendarContainer) calendarContainer.style.display = 'block';
                if (timeSlotsContainer) timeSlotsContainer.style.setProperty('display', 'none', 'important');
                if (ticketSelectionContainer) ticketSelectionContainer.style.display = 'none';

                // Ripristina il bottone Data allo stato iniziale
                this.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-MediumLow  buttonAppearance-Primary');
                this.innerHTML = '<i class="fa-regular fa-calendar icon"></i>Data';

                // Ripristina il bottone Orario a disabled
                if (btnTime) {
                    btnTime.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-High  buttonAppearance-Disabled');
                    btnTime.setAttribute('disabled', 'disabled');
                    btnTime.innerHTML = '<i class="fa-regular fa-clock-three icon"></i>Orario';
                }

                // Ripristina il bottone Visitatori a disabled
                if (btnVisitors) {
                    btnVisitors.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-High  buttonAppearance-Disabled');
                    btnVisitors.setAttribute('disabled', 'disabled');
                    btnVisitors.innerHTML = '<i class="fa-regular fa-user icon"></i>Visitatori';
                }

                // Reset delle variabili
                selectedDate = null;
                selectedTime = null;
                selectedSlotType = null;
                selectedSlotId = null;
                selectedVariants = [];
                variantQuantities = {};
                maxAvailability = 0;
            });
        }

        // Aggiungi evento click al bottone Orario per tornare alla selezione orari
        const btnTimeElement = document.getElementById('btn-time');
        if (btnTimeElement) {
            btnTimeElement.addEventListener('click', function() {
                // Solo se non è disabled
                if (!this.hasAttribute('disabled')) {
                    const timeSlotsContainer = document.getElementById('time-slots');
                    const ticketSelectionContainer = document.getElementById('ticket-selection');
                    const btnVisitors = document.getElementById('btn-visitors');

                    // Mostra gli orari e nascondi la selezione biglietti
                    if (timeSlotsContainer) timeSlotsContainer.style.display = 'grid';
                    if (ticketSelectionContainer) ticketSelectionContainer.style.display = 'none';

                    // Ripristina il bottone Orario a outlined
                    this.innerHTML = '<i class="fa-regular fa-clock-three icon"></i>Orario';

                    // Ripristina il bottone Visitatori a disabled
                    if (btnVisitors) {
                        btnVisitors.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-High  buttonAppearance-Disabled');
                        btnVisitors.setAttribute('disabled', 'disabled');
                    }
                    btnTimeElement.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-MediumLow  buttonAppearance-Primary');

                    // Reset delle quantità biglietti
                    variantQuantities = {};
                    selectedVariants.forEach(v => { variantQuantities[v.id] = 0; });
                }
            });
        }

        // Funzione per formattare la data in italiano (es: "14 Gen 26")
        function formatDateItalian(dateStr) {
            const months = ['Gen', 'Feb', 'Mar', 'Apr', 'Mag', 'Giu', 'Lug', 'Ago', 'Set', 'Ott', 'Nov', 'Dic'];
            const date = new Date(dateStr);
            const day = date.getDate();
            const month = months[date.getMonth()];
            const year = String(date.getFullYear()).slice(-2);
            return `${day} ${month} ${year}`;
        }

        // Funzione per caricare gli orari disponibili
        function loadAvailableTimes(date) {
            const timeSlotsContainer = document.getElementById('time-slots');
            const calendarContainer = document.getElementById('calendar-container');
            const btnDate = document.getElementById('btn-date');
            const btnTime = document.getElementById('btn-time');

            if (!timeSlotsContainer || !calendarContainer || !btnDate || !btnTime) {
                console.error('Elementi non trovati nel DOM');
                return;
            }

            // Salva la data selezionata
            selectedDate = date;

            // Nascondi il calendario e mostra la sezione orari
            calendarContainer.style.display = 'none';
            timeSlotsContainer.style.display = 'grid';
            timeSlotsContainer.innerHTML = '<p>Caricamento orari...</p>';

            // Aggiorna il bottone Data
            btnDate.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-Medium  buttonAppearance-Primary');
            // Aggiorna il testo del bottone con la data selezionata
            const dateText = formatDateItalian(date);
            const btnDateIcon = btnDate.querySelector('i');
            btnDate.innerHTML = '';
            if (btnDateIcon) {
                btnDate.appendChild(btnDateIcon.cloneNode(true));
                btnDate.appendChild(document.createTextNode(' '));
            }
            btnDate.appendChild(document.createTextNode(dateText));

            // Chiamata AJAX per recuperare gli orari
            fetch(`/product/${productId}/available-times?date=${date}`)
                .then(response => response.json())
                .then(data => {
                    if (data.times && data.times.length > 0) {
                        timeSlotsContainer.innerHTML = '';
                        data.times.forEach(timeSlot => {
                            const slotElement = document.createElement('div');
                            slotElement.className = 'time-slot';

                            if (!timeSlot.is_available) {
                                slotElement.classList.add('disabled');
                            }

                            const availLabel = timeSlot.availability === null ? '∞' : timeSlot.availability;
                            slotElement.innerHTML = `
                                <div class="time">${timeSlot.time}</div>
                                <div class="availability"><span class="far fa-user"></span> ${availLabel}</div>
                            `;

                            if (timeSlot.is_available) {
                                slotElement.addEventListener('click', function() {
                                    document.querySelectorAll('.time-slot:not(.disabled)').forEach(slot => {
                                        slot.classList.remove('selected');
                                    });
                                    this.classList.add('selected');

                                    selectedTime     = timeSlot.time;
                                    selectedSlotType = timeSlot.slot_type;
                                    selectedSlotId   = timeSlot.slot_id;
                                    selectedVariants = timeSlot.variants;
                                    maxAvailability  = timeSlot.availability === null ? Infinity : timeSlot.availability;

                                    showTicketSelection();
                                });
                            }

                            timeSlotsContainer.appendChild(slotElement);
                        });

                        // Aggiorna il bottone Orario: da disabled a secondary outlined
                        btnTime.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-MediumLow  buttonAppearance-Primary');
                        btnTime.removeAttribute('disabled');

                        // Edit dal carrello: seleziona l'orario memorizzato se ancora disponibile.
                        if (editMode && editMode.time) {
                            const wanted = editMode.time;
                            editMode.time = null;
                            const target = Array.from(timeSlotsContainer.querySelectorAll('.time-slot:not(.disabled)'))
                                .find(el => el.querySelector('.time')?.textContent.trim() === wanted);
                            if (target) target.click();
                        }
                    } else {
                        timeSlotsContainer.innerHTML = '<p>Nessun orario disponibile per questa data.</p>';
                    }
                })
                .catch(error => {
                    console.error('Errore nel caricamento degli orari:', error);
                    timeSlotsContainer.innerHTML = '<p>Errore nel caricamento degli orari.</p>';
                });
        }

        // Funzione per mostrare la selezione biglietti
        function showTicketSelection() {
            const timeSlotsContainer = document.getElementById('time-slots');
            const ticketSelectionContainer = document.getElementById('ticket-selection');
            const btnTime = document.getElementById('btn-time');
            const btnVisitors = document.getElementById('btn-visitors');

            // Nascondi gli orari e mostra la selezione biglietti
            if (timeSlotsContainer) timeSlotsContainer.style.setProperty('display', 'none', 'important');
            if (ticketSelectionContainer) ticketSelectionContainer.style.display = 'block';

            // Aggiorna il bottone Orario
            if (btnTime) {
                btnTime.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-Medium  buttonAppearance-Primary');
                // Aggiorna il testo del bottone con l'orario selezionato
                btnTime.innerHTML = `<i class="fa-regular fa-clock-three icon"></i> ${selectedTime}`;
            }

            // Abilita il bottone Visitatori
            if (btnVisitors) {
                btnVisitors.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-MediumLow  buttonAppearance-Primary');
                btnVisitors.removeAttribute('disabled');
            }


            // Crea i controlli per ogni variante restituita dall'API
            const quantityContainer = document.getElementById('ticket-quantity');

            variantQuantities = {};
            console.log(selectedVariants)
            selectedVariants.forEach(v => { variantQuantities[v.id] = 0; });

            let ticketTypesHTML = selectedVariants.map(v => `
                <div class="quantity-control" data-variant-id="${v.id}">
                    <div>
                        <div class="label">${v.label}</div>
                    </div>
                    <div class="controls">
                        <div>
                            <div class="price">€ ${parseFloat(v.price).toFixed(2)}</div>
                        </div>
                        <button class="btn-quantity btn-decrease-variant" data-mode="iconbuttonSize-Medium iconbuttonEmphasis-Medium iconbuttonAppearance-Secondary" type="button" data-variant-id="${v.id}" disabled>
                            <i class="fa-solid fa-minus"></i>
                        </button>
                        <span class="quantity-value" id="qty-variant-${v.id}">0</span>
                        <button class="btn-quantity btn-increase-variant" data-mode="iconbuttonSize-Medium iconbuttonEmphasis-Medium iconbuttonAppearance-Secondary" type="button" data-variant-id="${v.id}">
                            <i class="fa-solid fa-plus"></i>
                        </button>
                    </div>
                    <div class="variant-remaining" id="remaining-variant-${v.id}"></div>
                </div>
            `).join('');

            if (maxTicketsPerSession) {
                ticketTypesHTML += `
                    <div class="max-tickets-hint">Massimo ${maxTicketsPerSession} biglietti per prenotazione</div>
                `;
            }

            ticketTypesHTML += `
                <div class="total-info" data-mode="typoTitle-Large">
                    <div class="total-summary" id="total-summary"></div>
                    <div class="total-row">
                        <div class="label">Totale</div>
                        <div class="amount" id="total-amount">€ 0.00</div>
                    </div>
                </div>
                <button id="btn-purchase" data-mode="buttonSize-Large buttonAppearance-Primary buttonEmphasis-High" type="button" class="bt-miticko btn-purchase bt-m-default" disabled>
                    Acquista
                </button>
            `;

            quantityContainer.innerHTML = ticketTypesHTML;

            function getTotalTickets() {
                return Object.values(variantQuantities).reduce((s, q) => s + q, 0);
            }

            function calculateTotal() {
                const total = selectedVariants.reduce((s, v) => s + (variantQuantities[v.id] * parseFloat(v.price)), 0);
                document.getElementById('total-amount').textContent = `€ ${total.toFixed(2)}`;

                const summary = document.getElementById('total-summary');
                if (summary) {
                    summary.innerHTML = selectedVariants
                        .filter(v => variantQuantities[v.id] > 0)
                        .map(v => {
                            const qty = variantQuantities[v.id];
                            const subtotal = qty * parseFloat(v.price);
                            return `
                                <div class="summary-row">
                                    <span class="label">${v.label} x ${qty}</span>
                                    <span class="amount">€ ${subtotal.toFixed(2)}</span>
                                </div>
                            `;
                        })
                        .join('');
                }
            }

            function updateAllButtons() {
                const total = getTotalTickets();
                const cap = getMaxTickets();
                const variantMap = Object.fromEntries(selectedVariants.map(v => [v.id, v]));
                document.querySelectorAll('.btn-decrease-variant').forEach(btn => {
                    btn.disabled = variantQuantities[btn.dataset.variantId] <= 0;
                });
                document.querySelectorAll('.btn-increase-variant').forEach(btn => {
                    const vid = btn.dataset.variantId;
                    const variantCap = variantMap[vid]?.max_quantity;
                    const atVariantCap = variantCap != null && variantQuantities[vid] >= variantCap;
                    btn.disabled = total >= cap || atVariantCap;
                });
                selectedVariants.forEach(v => {
                    const remainingEl = document.getElementById(`remaining-variant-${v.id}`);
                    if (!remainingEl) return;
                    if (v.max_quantity == null) {
                        remainingEl.textContent = '';
                        return;
                    }
                    const remaining = Math.max(0, v.max_quantity - (variantQuantities[v.id] || 0));
                    remainingEl.textContent = remaining < 3
                        ? (remaining === 1 ? '1 posto rimanente' : `${remaining} posti rimanenti`)
                        : '';
                });
                const btnPurchase = document.getElementById('btn-purchase');
                const isDisabled = total <= 0;
                btnPurchase.disabled = isDisabled;
                btnPurchase.setAttribute('data-mode', isDisabled ? 'buttonSize-Large buttonEmphasis-High  buttonAppearance-Disabled' : 'buttonSize-Large buttonEmphasis-High buttonAppearance-Primary');
                document.querySelector('.total-info')?.classList.toggle('has-tickets', total > 0);
            }

            document.querySelectorAll('.btn-decrease-variant').forEach(btn => {
                btn.addEventListener('click', function() {
                    const vid = this.dataset.variantId;
                    if (variantQuantities[vid] > 0) {
                        variantQuantities[vid]--;
                        document.getElementById(`qty-variant-${vid}`).textContent = variantQuantities[vid];
                        calculateTotal();
                        updateAllButtons();
                    }
                });
            });

            document.querySelectorAll('.btn-increase-variant').forEach(btn => {
                btn.addEventListener('click', function() {
                    const vid = this.dataset.variantId;
                    if (getTotalTickets() < getMaxTickets()) {
                        variantQuantities[vid]++;
                        document.getElementById(`qty-variant-${vid}`).textContent = variantQuantities[vid];
                        calculateTotal();
                        updateAllButtons();
                    }
                });
            });

            // Edit dal carrello: precarica le quantità memorizzate (consumo one-shot).
            if (editMode && editMode.variants) {
                const cap = getMaxTickets();
                const variantCaps = Object.fromEntries(selectedVariants.map(v => [v.id, v.max_quantity]));
                let running = 0;
                Object.entries(editMode.variants).forEach(([vid, qty]) => {
                    if (variantQuantities[vid] === undefined) return;
                    const vCap = variantCaps[vid] ?? Infinity;
                    const allowed = Math.max(0, Math.min(qty, vCap, cap - running));
                    variantQuantities[vid] = allowed;
                    running += allowed;
                    const qtyEl = document.getElementById(`qty-variant-${vid}`);
                    if (qtyEl) qtyEl.textContent = allowed;
                });
                calculateTotal();
                updateAllButtons();
                editMode.variants = null;
            }

            // Event listener per il bottone Acquista
            document.getElementById('btn-purchase').addEventListener('click', function() {
                if (this.disabled) return;

                const btn = this;
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Caricamento...';

                fetch('/cart/add', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        product_id: productId,
                        date: selectedDate,
                        time: selectedTime,
                        items: Object.entries(variantQuantities)
                            .filter(([, qty]) => qty > 0)
                            .map(([vid, qty]) => ({ variant_id: parseInt(vid), quantity: qty }))
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.redirect_url) {
                        window.location.href = data.redirect_url;
                    } else {
                        alert(data.error || 'Errore durante l\'aggiunta al carrello');
                        btn.disabled = false;
                        btn.innerHTML = 'Acquista';
                    }
                })
                .catch(error => {
                    console.error('Errore:', error);
                    alert('Errore durante l\'aggiunta al carrello');
                    btn.disabled = false;
                    btn.innerHTML = 'Acquista';
                });
            });

            updateAllButtons();
        }
    });

    // Gallery thumbnails scroll management
    document.addEventListener('livewire:initialized', () => {
        Livewire.hook('commit', ({ component, commit, respond, succeed, fail }) => {
            succeed(({ snapshot, effect }) => {
                // Dopo ogni aggiornamento Livewire, scorri al thumbnail attivo
                setTimeout(() => {
                    const activeThumbnail = document.querySelector('.thumbnail-item.active');
                    const thumbnailsContainer = document.querySelector('.gallery-thumbnails');

                    if (activeThumbnail && thumbnailsContainer) {
                        const scrollLeft = activeThumbnail.offsetLeft - (thumbnailsContainer.offsetWidth / 2) + (activeThumbnail.offsetWidth / 2);
                        thumbnailsContainer.scrollTo({
                            left: scrollLeft,
                            behavior: 'smooth'
                        });
                    }
                }, 100);
            });
        });
    });
</script>
@endpush
