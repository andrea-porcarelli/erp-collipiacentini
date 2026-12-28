@props([
    'partner' => null,
    'date' => true
])
@if($date)
    <x-card-whitelabel :title="__('whitelabel.sidebar.know_date_title')" class="card-know-date" >
        <p>{{ __('whitelabel.sidebar.know_date_subtitle') }}</p>
        <x-button :label="__('whitelabel.sidebar.select_date')" status="Secondary" emphasis="Medium" leading="fa-calendar" class="btn-open-calendar"/>
        <input type="hidden" name="filter_date" />
    </x-card-whitelabel>
@endif
<div class="d-none d-sm-block">
    <x-card-whitelabel :title="$partner->partner_name" class="card-spacing">
        {!! clean($partner->contentField('description_short'), 'wysiwyg') !!}
    </x-card-whitelabel>

    <x-card-whitelabel :title="__('whitelabel.sidebar.useful_links_title')" class="card-spacing">
        <ul class="utils">
            <li>
                <x-standalone-link trailing="fa-arrow-up-right-from-square" :label="__('whitelabel.sidebar.contacts')" :href="$partner->pageUrl('contatti') " appearance="Secondary" />
            </li>
            <li>
                <x-standalone-link trailing="fa-arrow-up-right-from-square" :label="__('whitelabel.sidebar.privacy_policy')" :href="$partner->pageUrl('privacy-policy') " appearance="Secondary" />
            </li>
            <li>
                <x-standalone-link trailing="fa-arrow-up-right-from-square" :label="__('whitelabel.sidebar.cookie_policy')" :href="$partner->pageUrl('cookie-policy') " appearance="Secondary" />
            </li>
            <li>
                <x-standalone-link trailing="fa-arrow-up-right-from-square" :label="__('whitelabel.sidebar.terms_conditions')" :href="$partner->pageUrl('termini-condizioni') " appearance="Secondary" />
            </li>
        </ul>
    </x-card-whitelabel>
</div>

<!-- Modale per la selezione della data -->
<div class="modal fade" id="datePickerModal" tabindex="-1" aria-labelledby="datePickerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="datePickerModalLabel">{{ __('whitelabel.sidebar.select_date_modal') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" data-mode="typoBody-Small typoTitle-Small">
                <div id="datepicker"></div>
            </div>
            <div class="modal-footer">
                <x-button
                    :label="__('whitelabel.sidebar.cancel')"
                    status="Primary"
                    emphasis="Low"
                    id="btn-date-cancel"
                    :dataset="['bs-dismiss' => 'modal']"
                />
                <x-button
                    :label="__('whitelabel.sidebar.save')"
                    status="Primary"
                    emphasis="High"
                    id="btn-date-save"
                />
            </div>
        </div>
    </div>
</div>

@push('scripts')
<!-- Flatpickr CSS -->
<link rel="stylesheet" href="{{ asset('whitelabel/vendor/flatpickr/flatpickr.min.css') }}">
<!-- Flatpickr JS -->
<script src="{{ asset('whitelabel/vendor/flatpickr/flatpickr.min.js') }}"></script>
<script src="{{ asset('whitelabel/vendor/flatpickr/l10n/it.js') }}"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnOpenCalendar = document.querySelector('.btn-open-calendar');
    if( btnOpenCalendar ) {
        const datePickerModal = new bootstrap.Modal(document.getElementById('datePickerModal'));
        const datepickerContainer = document.getElementById('datepicker');

        let pickerInstance = null;

        const formatSelectedDate = (date) => date.toLocaleDateString('it-IT', {
            day: 'numeric',
            month: 'long',
            year: '2-digit'
        });

        btnOpenCalendar.addEventListener('click', function() {
            datePickerModal.show();
        });
        document.getElementById('datePickerModal').addEventListener('shown.bs.modal', function() {
            const filterDateInput = document.querySelector('input[name="filter_date"]');
            const currentValue = filterDateInput && filterDateInput.value ? filterDateInput.value : 'today';
            if (!pickerInstance) {
                pickerInstance = flatpickr(datepickerContainer, {
                    inline: true,
                    mode: 'single',
                    dateFormat: 'Y-m-d',
                    locale: 'it',
                    defaultDate: currentValue,
                    minDate: 'today'
                });
            } else {
                pickerInstance.setDate(currentValue, false);
            }
        });

        // Click su "Salva": applica la data selezionata nel calendario
        document.getElementById('btn-date-save').addEventListener('click', function() {
            if (!pickerInstance || pickerInstance.selectedDates.length === 0) {
                datePickerModal.hide();
                return;
            }

            const date = pickerInstance.selectedDates[0];
            const dateFormatted = pickerInstance.formatDate(date, 'Y-m-d');

            const filterDateInput = document.querySelector('input[name="filter_date"]');
            if (filterDateInput) {
                filterDateInput.value = dateFormatted;
            }

            const currentMode = btnOpenCalendar.getAttribute('data-mode') || '';
            if (currentMode.includes('buttonEmphasis-Medium')) {
                btnOpenCalendar.setAttribute(
                    'data-mode',
                    currentMode.replace('buttonEmphasis-Medium', 'buttonEmphasis-High')
                );
            }
            btnOpenCalendar.innerHTML = '<i class="fa-regular fa-calendar icon"></i> ' + formatSelectedDate(date);

            if (typeof window.load_products === 'function') {
                window.load_products();
            }

            datePickerModal.hide();
        });
    }
    // Inizializza Flatpickr quando la modale viene mostrata

});
</script>

<style>
.btn-open-calendar.date-selected {
    background-color: #28a745 !important;
    border-color: #28a745 !important;
    color: white !important;
}

#datePickerModal .modal-content {
    border: 0;
    border-radius: var(--corner-radius-2xl, 20px);
    padding: var(--spacing-xs, 8px);
}

@media (max-width: 767.98px) {
    #datePickerModal .modal-dialog {
        width: auto;
        max-width: none;
        margin: var(--spacing-s, 8px);
    }
}

#datePickerModal .modal-header {
    border-bottom: 0;
    padding: var(--spacing-m, 16px) var(--spacing-l, 20px) var(--spacing-xs, 4px);
}

#datePickerModal .modal-title {
    color: var(--text-main, #0D0D0D);
    font-family: var(--font-font-1, "DM Sans"), sans-serif;
    font-size: var(--typography-title-size-small, 22px);
    font-weight: var(--typography-title-weight-small, 700);
    line-height: 1.2;
}

#datePickerModal .btn-close {
    opacity: 0.6;
}

#datePickerModal .modal-body {
    display: flex;
    justify-content: center;
    padding: var(--spacing-s, 8px) var(--spacing-l, 20px) var(--spacing-l, 20px);
}

#datePickerModal .modal-footer {
    border-top: 0;
    padding: var(--spacing-xs, 4px) var(--spacing-l, 20px) var(--spacing-m, 16px);
    gap: var(--spacing-s, 8px);
}

#datepicker {
    width: 100%;
    max-width: 420px;
}

#datepicker .flatpickr-calendar {
    position: static !important;
    box-shadow: none !important;
    background: transparent !important;
    width: 100% !important;
    max-width: none !important;
    display: block !important;
    font-family: var(--font-font-1, "DM Sans"), sans-serif;
}

/* -------- Header: < Mese Anno > -------- */
#datePickerModal .flatpickr-months {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: var(--spacing-s, 8px) !important;
    padding: 0 var(--spacing-xs, 4px) var(--spacing-s, 8px) !important;
}

#datePickerModal .flatpickr-prev-month,
#datePickerModal .flatpickr-next-month {
    position: static !important;
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    padding: 0 !important;
    color: var(--text-main, #0D0D0D) !important;
    fill: var(--text-main, #0D0D0D) !important;
    border-radius: var(--corner-radius-m, 8px);
    cursor: pointer;
    transition: background 120ms ease;
}

#datePickerModal .flatpickr-prev-month:hover,
#datePickerModal .flatpickr-next-month:hover {
    background: var(--background-global-paper2, #F5F5F5);
}

#datePickerModal .flatpickr-prev-month svg,
#datePickerModal .flatpickr-next-month svg {
    width: 14px;
    height: 14px;
    fill: inherit !important;
}

#datePickerModal .flatpickr-current-month {
    position: static !important;
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    gap: var(--spacing-xs, 4px);
    flex: 1 1 auto;
    width: auto !important;
    height: auto !important;
    padding: 0 !important;
}

#datePickerModal .flatpickr-current-month .cur-month,
#datePickerModal .flatpickr-current-month .flatpickr-monthDropdown-months,
#datePickerModal .flatpickr-current-month .numInput.cur-year {
    color: var(--text-main, #0D0D0D) !important;
    font-family: var(--font-font-1, "DM Sans"), sans-serif !important;
    font-size: var(--typography-title-size-small, 18px) !important;
    font-weight: var(--typography-title-weight-small, 700) !important;
    line-height: 1.2 !important;
    text-align: center;
    background: transparent !important;
    border: 0 !important;
}

#datePickerModal .flatpickr-monthDropdown-months {
    pointer-events: none;
    -webkit-appearance: none;
    appearance: none;
    padding: 0 !important;
}

#datePickerModal .numInputWrapper {
    width: auto !important;
    min-width: 5ch !important;
    background: transparent !important;
    pointer-events: none;
    display: inline-flex !important;
    align-items: center;
}

#datePickerModal .numInputWrapper input.cur-year {
    width: 4.5ch !important;
    min-width: 4.5ch !important;
    padding: 0 !important;
    margin: 0 !important;
    text-align: left;
}

#datePickerModal .numInputWrapper .arrowUp,
#datePickerModal .numInputWrapper .arrowDown {
    display: none !important;
}

/* -------- Weekdays (Lun Mar Mer ...) -------- */
#datePickerModal .flatpickr-weekdays {
    width: 100% !important;
    height: auto !important;
    background: transparent !important;
    padding: var(--spacing-s, 8px) 0 var(--spacing-xs, 4px) !important;
}

#datePickerModal .flatpickr-weekdaycontainer {
    display: grid !important;
    grid-template-columns: repeat(7, 1fr) !important;
    width: 100% !important;
}

#datePickerModal .flatpickr-weekday {
    flex: unset !important;
    max-width: none !important;
    color: var(--text-secondary, #666) !important;
    background: transparent !important;
    text-align: center;
    font-family: var(--typography-web-body-font, "DM Sans"), sans-serif !important;
    font-size: var(--typography-body-size-small, 14px) !important;
    font-weight: var(--typography-body-weight-small, 400) !important;
    text-transform: capitalize;
}

/* -------- Grid giorni -------- */
#datePickerModal .flatpickr-innerContainer,
#datePickerModal .flatpickr-rContainer {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    min-width: 0 !important;
    overflow: visible !important;
}

#datePickerModal .flatpickr-days {
    width: 100% !important;
    max-width: none !important;
    min-width: 0 !important;
    border: 0 !important;
    overflow: visible !important;
}

#datePickerModal .dayContainer {
    width: 100% !important;
    min-width: 0 !important;
    max-width: none !important;
    display: grid !important;
    grid-template-columns: repeat(7, 1fr) !important;
    gap: var(--spacing-xs, 4px) !important;
    padding: var(--spacing-xs, 4px) 0 0 !important;
    justify-content: stretch !important;
}

#datePickerModal .flatpickr-day {
    flex: unset !important;
    width: 100% !important;
    max-width: none !important;
    min-width: 0 !important;
    height: 44px !important;
    line-height: 1 !important;
    margin: 0 !important;
    border: 0 !important;
    border-radius: var(--corner-radius-m, 8px) !important;
    background: transparent !important;
    color: var(--text-main, #0D0D0D) !important;
    font-family: var(--font-font-1, "DM Sans"), sans-serif !important;
    font-size: var(--size, 14px);
    font-weight: var(--weight, 700);
    text-decoration: none !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    transition: background 120ms ease, color 120ms ease;
}

#datePickerModal .flatpickr-day:hover {
    background: var(--background-global-paper2, #F5F5F5) !important;
    color: var(--text-main, #0D0D0D) !important;
}

#datePickerModal .flatpickr-day.today,
#datePickerModal .flatpickr-day.today:hover {
    background: var(--background-global-paper2, #F5F5F5) !important;
    color: var(--text-main, #0D0D0D) !important;
}

#datePickerModal .flatpickr-day.selected,
#datePickerModal .flatpickr-day.selected:hover,
#datePickerModal .flatpickr-day.today.selected {
    background: var(--brand-secondary-brandlight, #EAEEFA) !important;
    color: var(--brand-secondary-brand, #2A3493) !important;
    border: 0 !important;
}

#datePickerModal .flatpickr-day.flatpickr-disabled,
#datePickerModal .flatpickr-day.flatpickr-disabled:hover,
#datePickerModal .flatpickr-day.today.flatpickr-disabled,
#datePickerModal .flatpickr-day.today.flatpickr-disabled:hover {
    background: transparent !important;
    color: var(--text-disabled, #B2B2B2) !important;
    text-decoration-line: line-through !important;
    cursor: not-allowed !important;
}

#datePickerModal .flatpickr-day.prevMonthDay,
#datePickerModal .flatpickr-day.nextMonthDay,
#datePickerModal .flatpickr-day.prevMonthDay:hover,
#datePickerModal .flatpickr-day.nextMonthDay:hover {
    color: var(--text-disabled, #B2B2B2) !important;
    background: transparent !important;
    font-weight: var(--typography-body-weight-small, 400) !important;
    text-decoration: none !important;
}
</style>
@endpush
