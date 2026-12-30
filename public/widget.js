/**
 * Miticko booking widget — stand-alone, zero dependencies, Shadow DOM.
 *
 * Usage (su pagina partner WordPress):
 *   <div data-miticko-widget data-miticko-product-id="ERP-PROD-17"></div>
 *   <script src="https://widget.miticko.com/widget.js" async></script>
 *
 * Carica dinamicamente CSS e JS necessari. Isola completamente lo stile dalla pagina ospite
 * via Shadow DOM, quindi non entra in conflitto con il tema WordPress.
 */
(function () {
    'use strict';

    const MITICKO_BASE = (document.currentScript && new URL(document.currentScript.src).origin)
        || 'https://widget.miticko.com';
    const API_PUBLIC = MITICKO_BASE + '/api/v1/public';
    const API_WIDGET = MITICKO_BASE + '/api/v1/widget';

    const CSS_URLS = [
        MITICKO_BASE + '/backoffice/css/Miticko.css',
        MITICKO_BASE + '/backoffice/css/helpers.css',
        MITICKO_BASE + '/whitelabel/whitelabel.css',
        MITICKO_BASE + '/whitelabel/responsive.css',
        MITICKO_BASE + '/backoffice/vendor/flatpickr/flatpickr.min.css',
        MITICKO_BASE + '/whitelabel/widget-booking.css',
        // Flag icons: va caricato PRIMA di cart.css, altrimenti `.fi { position: relative }`
        // sovrascrive `.country-flag-badge { position: absolute }` (stessa specificita', ultimo vince)
        // e il flag esce dalla select.
        MITICKO_BASE + '/whitelabel/vendor/flag-icons/css/flag-icons.min.css',
        // Stili del carrello whitelabel (estratti da cart.blade.php): includono
        // customer-type-switch, form-row/form-group, country-select-wrapper, ecc.
        // Servono per avere nel widget gli stessi componenti/token della pagina /cart.
        MITICKO_BASE + '/whitelabel/cart.css',
    ];

    // Font Awesome: stesso kit usato dal whitelabel (contiene le icone Pro usate nelle categorie).
    // Il kit JS inietta <style>/<link> in document.head; la Shadow DOM non le eredita, quindi
    // le rispecchiamo manualmente dentro lo shadow (vedi mirrorFontAwesomeIntoShadow).
    const FA_KIT_SRC = 'https://kit.fontawesome.com/0708d92bf1.js';

    const FLATPICKR_JS = [
        MITICKO_BASE + '/backoffice/vendor/flatpickr/flatpickr.min.js',
        MITICKO_BASE + '/backoffice/vendor/flatpickr/l10n/it.js',
    ];
    // Stripe.js senza Subresource Integrity: Stripe aggiorna /v3/ per security patch e NON pubblica hash SRI
    // (vedi https://docs.stripe.com/js/including). Qualunque hash fisso romperebbe il widget ad ogni loro update.
    const STRIPE_JS = 'https://js.stripe.com/v3/';

    // ---------------------------------------------------------------------------
    // Dependency loader (cached)
    // ---------------------------------------------------------------------------
    const scriptPromises = {};
    function loadScript(src) {
        if (scriptPromises[src]) return scriptPromises[src];
        return scriptPromises[src] = new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = src; s.async = true;
            s.onload = resolve;
            s.onerror = () => reject(new Error('Impossibile caricare ' + src));
            document.head.appendChild(s);
        });
    }
    async function loadFlatpickr() {
        if (window.flatpickr && window.flatpickr.l10ns && window.flatpickr.l10ns.it) return;
        for (const url of FLATPICKR_JS) await loadScript(url);
    }
    async function loadStripe() {
        if (window.Stripe) return;
        await loadScript(STRIPE_JS);
    }

    function injectCssLinks(shadowRoot) {
        const promises = CSS_URLS.map(url => new Promise((resolve) => {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = url;
            link.onload = resolve;
            link.onerror = resolve; // non bloccare se un CSS fallisce
            shadowRoot.appendChild(link);
        }));
        // Font Google: iniettati sia nello Shadow Root (per i nodi al suo interno) sia
        // in document.head (perche' <dialog>.showModal() promuove l'elemento al top-layer
        // del browser, e in alcuni engine i font registrati solo nello shadow non sono
        // garantiti nel rendering top-layered). Idempotente: se un link uguale esiste già,
        // non lo duplica.
        const fontUrls = [
            'https://fonts.googleapis.com/css2?family=Work+Sans:ital,wght@0,100..900;1,100..900&display=swap',
            'https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600;700&display=swap',
            'https://fonts.googleapis.com/css2?family=Montserrat:ital,wght@0,100..900;1,100..900&display=swap',
            // Poppins non ha variable font su Google Fonts: usare weights discreti (axis 100..900 ritorna 400).
            'https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap',
        ];
        fontUrls.forEach(url => {
            const shadowLink = document.createElement('link');
            shadowLink.rel = 'stylesheet';
            shadowLink.href = url;
            shadowRoot.appendChild(shadowLink);
            if (!document.head.querySelector('link[href="' + url + '"]')) {
                const headLink = document.createElement('link');
                headLink.rel = 'stylesheet';
                headLink.href = url;
                document.head.appendChild(headLink);
            }
        });
        mountFontAwesome(shadowRoot);
        return Promise.all(promises);
    }

    // Font Awesome Kit: lo script bootstrapper inietta <style>/<link> in document.head, ma la
    // Shadow DOM non li eredita. Carichiamo il kit nel main doc (idempotente) e usiamo un
    // MutationObserver per clonare ogni foglio FA che appare in head dentro lo shadowRoot.
    function mountFontAwesome(shadowRoot) {
        if (!document.querySelector('script[src="' + FA_KIT_SRC + '"]')) {
            const s = document.createElement('script');
            s.src = FA_KIT_SRC;
            s.crossOrigin = 'anonymous';
            document.head.appendChild(s);
        }

        const mirrored = new WeakSet();
        const isFaNode = node => {
            if (!node || node.nodeType !== 1) return false;
            if (node.tagName !== 'STYLE' && node.tagName !== 'LINK') return false;
            // Match sugli attributi del kit e sugli URL fontawesome.com; copre sia webfont che svg mode.
            const attrs = node.getAttributeNames().join(' ');
            if (/\bdata-fa-|fontawesome/i.test(attrs)) return true;
            const href = node.getAttribute('href') || '';
            if (/fontawesome\.com|ka-f\.fontawesome|use\.fontawesome/i.test(href)) return true;
            if (node.tagName === 'STYLE') {
                const txt = (node.textContent || '').slice(0, 2000);
                if (/font\s*awesome|fa-primary|fa-secondary|\.fa-|@font-face[\s\S]{0,200}FontAwesome/i.test(txt)) return true;
            }
            return false;
        };
        const mirror = node => {
            if (mirrored.has(node)) return;
            mirrored.add(node);
            const clone = node.cloneNode(true);
            shadowRoot.appendChild(clone);
        };

        document.head.querySelectorAll('style, link[rel="stylesheet"]').forEach(n => {
            if (isFaNode(n)) mirror(n);
        });

        const observer = new MutationObserver(mutations => {
            mutations.forEach(m => {
                m.addedNodes.forEach(n => {
                    if (isFaNode(n)) mirror(n);
                });
            });
        });
        observer.observe(document.head, { childList: true, subtree: false });
    }

    // ---------------------------------------------------------------------------
    // SVG icons (evitiamo Font Awesome kit che non funziona in Shadow DOM)
    // ---------------------------------------------------------------------------
    const ICON = {
        calendar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:middle"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
        clock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:middle"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        user: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:middle"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
        id: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:middle"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M15 8h3M15 12h3M7 16h10"/></svg>',
        card: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:middle"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
        check: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:48px;height:48px;color:#1a7f37"><circle cx="12" cy="12" r="10"/><polyline points="8 12 11 15 16 9"/></svg>',
        close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;vertical-align:middle"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
        edit: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>',
        trash: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>',
        ticket: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:middle"><path d="M2 9a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V9z"/><line x1="13" y1="5" x2="13" y2="19"/></svg>',
    };

    const STEP_ICONS = { date: ICON.calendar, time: ICON.clock, visitors: ICON.user };

    const CUSTOM_STYLE = `
        :host { all: initial; display: block; width: 100%; font-family: 'Work Sans', system-ui, sans-serif; color: var(--text-main, #0d0d0d); }
        * { box-sizing: border-box; }
        .mw-root { width: 100%; max-width: 520px; margin: 0 auto; padding: 8px; color: var(--text-main, #0d0d0d); }

        /* Progress dei 3 step: tre tracce 1fr uguali + connettori 8px. I bottoni devono
           riempire la cella (width:100% + justify-self:stretch) altrimenti si dimensionano
           al contenuto e "Data" cambia larghezza ad ogni step perché il data-mode cambia
           border-width (MediumLow=1px, High=0px). min-width:0 impedisce al contenuto di
           far crescere la cella oltre la quota 1fr. */
        .mw-root .button-progress {
            display: grid !important;
            grid-template-columns: 1fr 8px 1fr 8px 1fr !important;
            align-items: center !important;
            gap: 0 !important;
            width: 100% !important;
        }
        .mw-root .button-progress > button,
        .mw-root .button-progress > a {
            width: 100% !important;
            min-width: 0 !important;
            justify-self: stretch !important;
            margin: 0 !important;
        }
        .mw-root .button-progress > .progress-connector {
            width: 8px !important;
            height: 1px !important;
            justify-self: stretch !important;
        }
        .mw-error {
            padding: 12px 14px;
            background: var(--colors-brand-error-light-mode-brandlight, #fdecea);
            color: var(--colors-brand-error-light-mode-brandtext, #b32d2e);
            border-radius: 8px; font-size: 14px; margin-top: 12px; font-family: 'DM Sans', sans-serif;
        }
        .mw-empty { padding: 20px; text-align: center; color: var(--text-secondary, #808080); font-family: 'DM Sans', sans-serif; font-size: 14px; }
        .mw-cta-wrap { margin-top: 16px; }
        .mw-field { display: flex; flex-direction: column; gap: 4px; margin-bottom: 12px; }
        .mw-field label { font-family: 'DM Sans', sans-serif; font-size: 13px; color: var(--text-secondary, #808080); }
        .mw-field input {
            padding: 10px 12px;
            border: var(--text-field-empty-borderwidth, 1px) solid var(--text-field-empty-border, #e6e6e6);
            background: var(--text-field-empty-background, #ffffff);
            color: var(--text-main, #0d0d0d);
            border-radius: var(--text-field-borderradius, 8px);
            font-family: 'DM Sans', sans-serif; font-size: 14px;
        }
        .mw-field input:focus {
            outline: none;
            border-color: var(--text-field-focus-border, var(--brand-primary-brand, #2A3493));
            background: var(--text-field-focus-background, var(--text-field-empty-background, #ffffff));
        }
        .mw-field.required label::after { content: " *"; color: var(--error, #b32d2e); }

        /* Fix overflow nelle grid del form Dati dentro la modale:
           min-width: auto (default) permette al contenuto intrinseco di spingere
           il track 1fr oltre il 50%; min-width: 0 lo blocca. Stessa cosa sugli input/select
           per fissare il cap al container. */
        .form-row > .form-group,
        .form-grid-half > .form-group,
        .form-grid-half > .form-group > .country-select-wrapper { min-width: 0; }
        .form-group input, .country-select-wrapper select { min-width: 0; max-width: 100%; }

        .mw-consent { display: flex; align-items: flex-start; gap: 8px; margin-bottom: 8px; font-family: 'DM Sans', sans-serif; font-size: 13px; color: var(--text-secondary, #666); }
        .mw-consent input { margin-top: 3px; }
        .mw-consent .consent-text { line-height: 1.4; }
        .mw-consent .consent-text p { margin: 0; }
        .mw-consent .consent-text p + p { margin-top: 4px; }
        .mw-summary { padding: 12px 14px; background: var(--background-global-paper2, #fafafa); border-radius: 8px; margin-bottom: 12px; font-family: 'DM Sans', sans-serif; font-size: 14px; color: var(--text-main, #0d0d0d); }
        .mw-summary-row { display: flex; justify-content: space-between; padding: 2px 0; }
        .mw-summary-total { margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--border-default, #e6e6e6); font-weight: 600; }
        .mw-stripe-mount { padding: 12px; border: 1px solid var(--border-default, #e6e6e6); border-radius: 8px; min-height: 80px; margin-bottom: 12px; background: var(--background-global-paper1, #fff); }
        /* Lo slot contiene il mount Stripe nel light DOM (Stripe non supporta Shadow DOM). */
        ::slotted(.mw-stripe-mount) {
            display: block; padding: 12px; border: 1px solid var(--border-default, #e6e6e6);
            border-radius: 8px; min-height: 80px; margin-bottom: 12px;
            background: var(--background-global-paper1, #fff);
        }
        .mw-success { padding: 24px; text-align: center; font-family: 'DM Sans', sans-serif; color: var(--text-main, #0d0d0d); }
        .mw-loading { padding: 40px; text-align: center; color: var(--text-secondary, #808080); font-family: 'DM Sans', sans-serif; }

        /* ---- Calendario (flatpickr inline): si adatta alla larghezza della card ---- */
        #calendar-container { display: block; }
        #calendar { width: 100%; }
        .flatpickr-calendar.inline {
            width: 100% !important;
            max-width: 100%;
            box-shadow: none;
            border: 1px solid var(--border-default, #e6e6e6);
            border-radius: 10px;
        }
        .flatpickr-calendar.inline .flatpickr-days,
        .flatpickr-calendar.inline .dayContainer {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
        }
        .flatpickr-calendar.inline .dayContainer {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
        }
        .flatpickr-calendar.inline .flatpickr-day {
            max-width: none;
            width: auto;
            height: 40px;
            line-height: 38px;
            border-radius: 8px;
        }
        @media (max-width: 420px) {
            .flatpickr-calendar.inline .flatpickr-day { height: 44px; line-height: 42px; }
        }

        /* ---- Griglia orari: colonne 2 su mobile, 3-4 su desktop.
               auto-fit (non auto-fill) così con pochi slot le tracce vuote collassano
               e l'elemento si espande al 100% della larghezza disponibile. ---- */
        .time-slots-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(96px, 1fr));
            gap: 8px;
        }
        .time-slots-grid .time-slot {
            padding: var(--spacing-m);
            border: 1px solid var(--background-global-paper2, #E6E6E6);
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            border-radius: var(--border-radius-s, 8px);
            background: var(--background-global-paper2, #FAFAFA);
        }
        .time-slots-grid .time-slot.selected {
            border-radius: var(--border-radius-s, 8px);
            background: var(--brand-secondary-brand, #3948D3);
            color: var(--brand-secondary-onbrand, #FFF);
        }
        .time-slots-grid .time { font-weight: 600; font-size: 15px;  }
        .time-slots-grid .availability { font-size: 11px;  margin-top: 2px; }

        .time-slots-grid .time-slot.selected .time,  .time-slots-grid .time-slot.selected .availability {
           color: var(--brand-secondary-onbrand, #FFF) !important;
        }
        /* ---- Riepilogo nello step Visitatori (prima del Continua) ---- */
        /* Allineato 1:1 a whitelabel/product.blade.php .total-info */
        .mw-visitors-total {
            display: flex; flex-direction: column; gap: 8px;
            margin-top: 16px; padding: 16px;
            border-radius: var(--corner-radius-m, 12px);
            background: var(--background-global-paper2, #FAFAFA);
            font-family: var(--typography-web-title-font, 'DM Sans'), sans-serif;
        }
        .mw-visitors-total.mw-empty-total {
            flex-direction: row; justify-content: center; align-items: center;
            color: var(--text-secondary, #808080);
            font-size: 14px;
        }
        .mw-visitors-breakdown { display: flex; flex-direction: column; gap: 4px; }
        .mw-visitors-breakdown:empty { display: none; }
        .mw-visitors-breakdown-row {
            display: flex; justify-content: space-between; align-items: baseline; gap: 12px;
            color: var(--text-secondary, #666);
            font-family: var(--typography-web-body-font, 'DM Sans'), sans-serif;
            font-size: 16px; line-height: 22px;
        }
        .mw-visitors-total-row {
            display: flex; justify-content: space-between; align-items: center; gap: 12px;
        }
        .mw-visitors-total-row .mw-visitors-total-label,
        .mw-visitors-total-row .mw-visitors-total-amount {
            color: var(--text-main, #0D0D0D);
            font-size: 24px; font-weight: 600; line-height: 30px;
        }

        /* ---- Modale checkout (Riepilogo · Dati · Pagamento) ----
           Usa <dialog>: showModal() porta l'elemento nel top-layer del browser,
           che scavalca ogni z-index/stacking context (admin bar WP, menu fissi, ecc.).
           NON serve z-index manuale. */
        dialog.mw-modal-overlay {
            border: 0; padding: 40px 16px; background: transparent;
            max-width: 100vw; max-height: 100vh; width: 100%; height: 100%;
            margin: 0; inset: 0;
            overflow-y: auto; font-family: 'DM Sans', sans-serif;
            color: var(--text-main, #0d0d0d);
        }
        dialog.mw-modal-overlay[open] {
            display: flex; align-items: flex-start; justify-content: center;
        }
        dialog.mw-modal-overlay::backdrop {
            background: rgba(0,0,0,.55);
        }
        .mw-modal {
            background: var(--background-global-paper1, #fff);
            color: var(--text-main, #0d0d0d);
            border-radius: var(--card-border-radius, 24px);
            border: var(--card-border-width, 1px) solid var(--card-border-color, #F2F2F2);
            width: 100%;
            max-width: 640px;
            box-shadow: 0 20px 60px rgba(0,0,0,.3);
            padding: var(--card-padding, 24px);
            position: relative;
        }
        .mw-modal-close {
            position: absolute; top: 12px; right: 12px; background: none; border: 0;
            cursor: pointer; color: var(--text-secondary, #666); padding: 6px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
        }
        .mw-modal-close:hover { background: var(--background-global-paper2, #f1f1f1); color: var(--text-main, #000); }
        .mw-modal-steps {
            display: flex; justify-content: center; align-items: center; gap: 0;
            padding: 4px 0 16px;
        }
        .mw-modal-steps .progress-connector {
            width: 8px; height: 1px; background: var(--border-default, #e6e6e6);
        }
        .mw-modal-panel { padding-top: 4px; }

        .mw-cart-card {
            background: var(--background-global-paper1, transparent);
            border-radius: 10px;
            display: flex; flex-direction: column;
        }
        .mw-cart-header h3 {
            margin: 0 0 4px;
            color: var(--card-title, #0D0D0D);
            font-family: var(--title-font-type, "DM Sans");
            font-size: var(--title-font-size, 18px);
            font-style: normal;
            font-weight: var(--title-font-weight, 700);
            line-height: var(--title-font-line-height, 24px);
            margin-bottom: var(--card-padding, 24px)
        }
        .mw-cart-header p { margin: 0; font-size: 13px; color: var(--text-secondary, #666); }

        .mw-cart-details { display: flex; gap: 16px; }
        .mw-cart-image {
            flex-shrink: 0; width: 96px; height: 96px; border-radius: 8px;
            overflow: hidden;
            background: var(--background-global-paper2, #f1f1f1);
            color: var(--text-disabled, #999);
            display: flex;
            align-items: center; justify-content: center; font-size: 24px;
        }
        .mw-cart-image img { width: 100%; height: 100%; object-fit: cover; }
        .mw-cart-info { flex: 1; display: flex; flex-direction: column; gap: 6px; }
        .mw-cart-info h4 { margin: 0; font-size: 15px; font-weight: 600; color: var(--text-main, #0d0d0d); }
        .mw-cart-meta { display: flex; flex-direction: column; gap: 4px; color: var(--text-main, #333); font-size: 13px; }
        .mw-cart-meta-item { display: flex; align-items: center; gap: 6px; }

        .mw-cart-tickets {
            padding: var(--spacing-xl) 0;
            display: flex;
            flex-direction: column;
            gap: var(--spacing-s) 0;
        }
        .mw-ticket-row {
            display: flex;
            justify-content:
            space-between;
            align-items: center;
            font-family: var(--typography-web-body-font, "DM Sans");
            font-size: var(--size, 14px);
            color: var(--text-secondary, #666);
        }
        .mw-ticket-row.mw-ticket-subtotal {
            padding-top: 10px; font-weight: 600; color: var(--text-main, #333);
        }

        .mw-cart-actions-inline {
            display: flex;
            justify-content:
            flex-end;
            gap: var(--spacing-s);
            margin-bottom: var(--spacing-xl);
        }
        .mw-cart-total {
            display: flex; justify-content: space-between; align-items: center;
            padding-top: 12px; border-top: 1px solid var(--border-default, #e6e6e6); margin-top: 4px;
        }
        .mw-cart-total-label, .mw-cart-total-amount {

            color: var(--text-main, #0D0D0D);
            /* Title */
            font-family: var(--typography-web-title-font, "DM Sans");
            font-size: var(--size, 24px);
            font-style: normal;
            font-weight: var(--weight, 600);
            line-height: var(--line-height, 30px); /* 125% */
        }

        .mw-modal-actions {
            display: flex; justify-content: space-between; align-items: center;
            gap: 12px; margin-top: 20px;
        }
        .mw-modal-actions .bt-miticko { flex: 1; }
        /* Regola per i footer a 2 bottoni (Riepilogo, Dati, Pagamento):
           il "back" si adatta al contenuto, la CTA primaria prende lo spazio restante. */
        .mw-modal-actions [data-ref="modalBtnBackWidget"],
        .mw-modal-actions [data-ref="modalBtnBackSummary"],
        .mw-modal-actions [data-ref="modalBtnBackCustomer"] { flex: 0 0 auto; }
        .mw-modal-actions [data-ref="modalBtnToCustomer"],
        .mw-modal-actions [data-ref="modalBtnToPayment"],
        .mw-modal-actions [data-ref="modalPayCta"] { flex: 1 1 auto; }

        .mw-pay-summary {
            display: flex; justify-content: space-between; align-items: center;
            padding: 14px 16px;
            background: var(--background-global-paper2, #fafafa);
            border-radius: 8px; margin-bottom: 16px;
        }
        .mw-pay-summary-label { font-size: 14px; color: var(--text-secondary, #666); }
        .mw-pay-summary-amount { font-size: 20px; font-weight: 700; color: var(--text-main, #0d0d0d); }

        @media (max-width: 520px) {
            .mw-modal { padding: 16px 16px 20px; }
            .mw-cart-details { flex-direction: column; align-items: center; text-align: center; }
            .mw-cart-image { width: 100%; height: 160px; }
            .mw-cart-meta { align-items: center; }
            .mw-modal-actions { flex-direction: column; }
            .mw-modal-actions .bt-miticko { width: 100%; }
        }
    `;

    function widgetSkeleton() {
        return `
            <div class="mw-root">
                <div class="button-progress" data-ref="progress">
                    <button type="button" data-step="date" data-mode="buttonSize-Small buttonEmphasis-MediumLow buttonAppearance-Primary" class="bt-miticko btn-date">${ICON.calendar} Data</button>
                    <div class="progress-connector"></div>
                    <button type="button" data-step="time" disabled data-mode="buttonSize-Small buttonEmphasis-High buttonAppearance-Disabled" class="bt-miticko btn-date disabled">${ICON.clock} Orario</button>
                    <div class="progress-connector"></div>
                    <button type="button" data-step="visitors" disabled data-mode="buttonSize-Small buttonEmphasis-High buttonAppearance-Disabled" class="bt-miticko btn-date disabled">${ICON.user} Visitatori</button>
                </div>

                <div class="mw-panel" data-panel="date">
                    <div id="calendar-container" class="w-100 mt-3"><div id="calendar" class="w-100"></div></div>
                </div>
                <div class="mw-panel" data-panel="time" style="display:none">
                    <div id="time-slots" class="time-slots-grid w-100 mt-3"></div>
                </div>
                <div class="mw-panel" data-panel="visitors" style="display:none">
                    <div id="ticket-selection" class="w-100 mt-3">
                        <div id="ticket-quantity"></div>
                        <div class="mw-visitors-total mw-empty-total" data-ref="visitorsTotal">
                            <span>Seleziona la quantità di biglietti</span>
                        </div>
                        <div class="mw-cta-wrap">
                            <button type="button" data-ref="nextVisitors" disabled data-mode="buttonSize-Large buttonEmphasis-High buttonAppearance-Disabled" class="bt-miticko disabled" style="width:100%">Acquista</button>
                        </div>
                    </div>
                </div>
                <div class="mw-panel" data-panel="success" style="display:none">
                    <div class="mw-success">
                        ${ICON.check}
                        <h2 style="font-family:'DM Sans',sans-serif">Prenotazione confermata!</h2>
                        <p>Ti abbiamo inviato un'email con il biglietto QR.<br>Ordine: <strong data-ref="orderNumber"></strong></p>
                    </div>
                </div>
                <div class="mw-error" data-ref="error" style="display:none"></div>
            </div>

            <dialog class="mw-modal-overlay" data-ref="modalOverlay">
                <div class="mw-modal" data-ref="modal" data-mode="cardTitle-Large cardSize-Medium cardAppearance-White">
                    <button type="button" class="mw-modal-close" data-ref="modalClose" aria-label="Chiudi">${ICON.close}</button>

                    <div class="mw-modal-steps" data-ref="modalProgress">
                        <button type="button" data-modal-step="summary" data-mode="buttonSize-Small buttonEmphasis-MediumLow buttonAppearance-Primary" class="bt-miticko btn-date">Riepilogo</button>
                        <div class="progress-connector"></div>
                        <button type="button" data-modal-step="customer" disabled data-mode="buttonSize-Small buttonEmphasis-High buttonAppearance-Disabled" class="bt-miticko btn-date disabled">Dati</button>
                        <div class="progress-connector" data-ref="modalConnectorPayment"></div>
                        <button type="button" data-modal-step="payment" disabled data-mode="buttonSize-Small buttonEmphasis-High buttonAppearance-Disabled" class="bt-miticko btn-date disabled" data-ref="modalBtnPaymentStep">Pagamento</button>
                    </div>

                    <div class="mw-modal-panel" data-modal-panel="summary">
                        <div class="mw-cart-card">
                            <div class="mw-cart-header">
                                <h3>Riepilogo prodotti</h3>
                            </div>
                            <div class="mw-cart-details">
                                <div class="mw-cart-image" data-ref="modalImage"></div>
                                <div class="mw-cart-info">
                                    <h4 data-ref="modalProductName"></h4>
                                    <div class="mw-cart-meta" data-ref="modalMeta"></div>
                                </div>
                            </div>
                            <div class="mw-cart-tickets" data-ref="modalTickets"></div>
                            <div class="mw-cart-actions-inline">
                                <button type="button" data-ref="modalBtnEdit" class="bt-miticko" data-mode="buttonAppearance-Secondary buttonSize-Medium buttonEmphasis-Low"><i class="fa fa-pen"></i> Modifica</button>
                                <button type="button" data-ref="modalBtnRemove" class="bt-miticko" data-mode="buttonAppearance-Secondary buttonSize-Medium buttonEmphasis-Low"><i class="fa fa-trash-can"></i> Rimuovi</button>
                            </div>
                            <div class="mw-cart-total" data-mode="typoTitle-Large">
                                <span class="mw-cart-total-label">Totale</span>
                                <span class="mw-cart-total-amount" data-ref="modalCartTotal"></span>
                            </div>
                        </div>
                        <div class="mw-modal-actions">
                            <button type="button" data-ref="modalBtnBackWidget" class="bt-miticko" data-mode="buttonSize-Medium buttonEmphasis-Low buttonAppearance-Primary">Torna al prodotto</button>
                            <button type="button" data-ref="modalBtnToCustomer" class="bt-miticko" data-mode="buttonSize-Medium buttonEmphasis-High buttonAppearance-Primary">Conferma biglietti</button>
                        </div>
                    </div>

                    <div class="mw-modal-panel" data-modal-panel="customer" style="display:none">
                        <form data-ref="modalCustomerForm">
                            <!-- Allineato a x-card del whitelabel: card-miticko + card-header + card-body con token design-system. -->
                            <div class="card-miticko cart-card step-card" data-mode="cardTitle-Medium cardSize-Medium cardAppearance-White">
                                <div class="card-header">
                                    <h2 class="mb-0">Inserisci i tuoi dati</h2>
                                    <p class="mt-spacing-m">per alcuni prodotti serve emettere la fattura, assicurati che i dati siano corretti</p>
                                </div>
                                <div class="card-body">
                                    <div data-ref="modalCustomerFields"></div>
                                </div>
                            </div>
                            <div class="consents-block" data-ref="modalConsents"></div>
                            <div class="mw-modal-actions">
                                <button type="button" data-ref="modalBtnBackSummary" class="bt-miticko" data-mode="buttonSize-Medium buttonEmphasis-Low buttonAppearance-Primary">indietro</button>
                                <button type="submit" data-ref="modalBtnToPayment" class="bt-miticko" data-mode="buttonSize-Medium buttonEmphasis-High buttonAppearance-Primary">Conferma dati</button>
                            </div>
                        </form>
                    </div>

                    <div class="mw-modal-panel" data-modal-panel="payment" style="display:none">
                        <div class="mw-cart-card">
                            <div class="mw-cart-header">
                                <h3>Completa il pagamento</h3>
                                <p>inserisci i dati della carta per completare l'acquisto</p>
                            </div>
                            <div class="mw-pay-summary">
                                <span class="mw-pay-summary-label">Totale da pagare</span>
                                <span class="mw-pay-summary-amount" data-ref="modalPayTotal"></span>
                            </div>
                            <slot name="stripe-mount"></slot>
                        </div>
                        <div class="mw-modal-actions">
                            <button type="button" data-ref="modalBtnBackCustomer" class="bt-miticko" data-mode="buttonSize-Medium buttonEmphasis-Low buttonAppearance-Primary">Indietro</button>
                            <button type="button" data-ref="modalPayCta" disabled class="bt-miticko disabled" data-mode="buttonSize-Medium buttonEmphasis-High buttonAppearance-Disabled">Paga ora</button>
                        </div>
                    </div>

                    <div class="mw-modal-panel" data-modal-panel="success" style="display:none">
                        <div class="mw-success">
                            ${ICON.check}
                            <h2 style="font-family:'DM Sans',sans-serif">Prenotazione confermata!</h2>
                            <p>Ti abbiamo inviato un'email con il biglietto QR.<br>Ordine: <strong data-ref="modalOrderNumber"></strong></p>
                            <div style="margin-top:16px">
                                <button type="button" data-ref="modalBtnCloseSuccess" class="bt-miticko" data-mode="buttonSize-Medium buttonEmphasis-High buttonAppearance-Primary">Chiudi</button>
                            </div>
                        </div>
                    </div>

                    <div class="mw-error" data-ref="modalError" style="display:none"></div>
                </div>
            </dialog>
        `;
    }

    // ---------------------------------------------------------------------------
    // HTML sanitizer per i testi dei consensi (redatti via WYSIWYG lato admin).
    // Allowlist minima — qualunque altro tag/attributo viene strippato. Rifiuta
    // esplicitamente href con schema javascript:/data:.
    // ---------------------------------------------------------------------------
    const CONSENT_ALLOWED_TAGS = new Set(['A', 'B', 'STRONG', 'I', 'EM', 'U', 'BR', 'P', 'SPAN', 'UL', 'OL', 'LI']);
    const CONSENT_ALLOWED_ATTRS_A = new Set(['href', 'target', 'rel', 'title']);
    function sanitizeConsentHtml(raw) {
        const doc = new DOMParser().parseFromString('<div>' + (raw || '') + '</div>', 'text/html');
        const root = doc.body.firstChild;
        const scrub = (node) => {
            const children = Array.from(node.childNodes);
            for (const child of children) {
                if (child.nodeType === 1) {
                    if (!CONSENT_ALLOWED_TAGS.has(child.tagName)) {
                        while (child.firstChild) node.insertBefore(child.firstChild, child);
                        node.removeChild(child);
                        continue;
                    }
                    const allowed = child.tagName === 'A' ? CONSENT_ALLOWED_ATTRS_A : null;
                    for (const attr of Array.from(child.attributes)) {
                        if (!allowed || !allowed.has(attr.name.toLowerCase())) {
                            child.removeAttribute(attr.name);
                        }
                    }
                    if (child.tagName === 'A') {
                        const href = (child.getAttribute('href') || '').trim();
                        if (/^\s*(javascript|data|vbscript):/i.test(href)) {
                            child.removeAttribute('href');
                        }
                    }
                    scrub(child);
                }
            }
        };
        scrub(root);
        return root.innerHTML;
    }

    // ---------------------------------------------------------------------------
    // Widget class
    // ---------------------------------------------------------------------------
    class MitickoWidget {
        constructor(container) {
            this.container = container;
            this.productId = container.getAttribute('data-miticko-product-id');
            if (!this.productId) throw new Error('data-miticko-product-id mancante');
            this.hostPartnerId = container.getAttribute('data-miticko-host-partner-id') || '';
            this.shadow = container.attachShadow({mode: 'open'});
            this.state = {
                step: 'date',
                modalStep: null,
                date: null, time: null, slotType: null, slotId: null,
                availability: {}, product: null, variants: {},
                cartId: null, widgetToken: null,
                paymentIntentId: null, stripe: null, elements: null,
                isFree: false,
                countries: null,
            };
        }

        async init() {
            this.shadow.innerHTML = '<div class="mw-loading" style="font-family:system-ui;padding:40px;text-align:center;color:#888">Caricamento disponibilità…</div>';
            await injectCssLinks(this.shadow);

            // Custom style per il widget (compat con host)
            const style = document.createElement('style');
            style.textContent = CUSTOM_STYLE;
            this.shadow.appendChild(style);

            // Fetch prodotto per conoscere brand del partner
            try {
                this.state.product = await this.api(API_PUBLIC + '/products/' + encodeURIComponent(this.productId) + this.hostQuery());
            } catch (e) {
                this.shadow.innerHTML = '<div class="mw-error">Impossibile caricare il prodotto: ' + e.message + '</div>';
                return;
            }

            const partner = this.state.product.partner || {};
            // Whitelist: il design system accetta solo questi brand (vedi Partner::CSS_STYLES).
            // Qualunque valore fuori lista (incluso un payload API manipolato) cade su Miticko,
            // evitando di iniettare stringhe arbitrarie nell'attributo data-mode.
            // Tenere allineato con la mappa CSS_STYLES del modello Partner.
            const ALLOWED_BRANDS = ['Miticko', 'Veleia', 'Vigoleno', 'Tocqueville', 'CP', 'CS', 'CPA', 'CPI', 'CB'];
            const brandCamel = ALLOWED_BRANDS.includes(partner.css_style) ? partner.css_style : 'Miticko';
            const layoutMode = (partner.default_layout_mode === 'dark') ? 'Dark' : 'Light';

            // Monta skeleton
            const wrapper = document.createElement('div');
            wrapper.innerHTML = widgetSkeleton();
            // Il data-mode guida i CSS variables del design system (brand + light/dark del partner).
            // Va messo SIA sul .mw-root SIA sulla modale: la modale è un sibling, non ne
            // eredita l'attributo, quindi senza questo form e bottoni dentro la modale
            // restano sullo stile default invece di prendere il brand del partner.
            const brandMode = brandCamel + ' ' + layoutMode + ' Desktop White';
            const rootNode = wrapper.querySelector('.mw-root');
            const modalNode = wrapper.querySelector('.mw-modal-overlay');
            if (rootNode) rootNode.setAttribute('data-mode', brandMode);
            if (modalNode) modalNode.setAttribute('data-mode', brandMode);
            // Rimuovi placeholder loading
            this.shadow.querySelectorAll('.mw-loading').forEach(el => el.remove());
            // Appende TUTTI i nodi radice (widget + modale checkout), non solo il primo.
            while (wrapper.firstElementChild) {
                this.shadow.appendChild(wrapper.firstElementChild);
            }
            // Il mount Stripe vive nel light DOM (fuori dal shadow) via <slot>: perché i
            // CSS variables del brand lo raggiungano, serve il data-mode anche lì.
            // Verrà aggiunto in init() dopo la creazione di this.stripeMount.
            this.brandMode = brandMode;

            // Refs
            this.refs = {
                progress: this.q('[data-ref="progress"]'),
                error: this.q('[data-ref="error"]'),
                calendar: this.q('#calendar'),
                timeSlots: this.q('#time-slots'),
                ticketQuantity: this.q('#ticket-quantity'),
                visitorsTotal: this.q('[data-ref="visitorsTotal"]'),
                nextVisitors: this.q('[data-ref="nextVisitors"]'),
                orderNumber: this.q('[data-ref="orderNumber"]'),
                panels: this.shadow.querySelectorAll('.mw-panel'),
                // Modale
                modalOverlay: this.q('[data-ref="modalOverlay"]'),
                modalClose: this.q('[data-ref="modalClose"]'),
                modalProgress: this.q('[data-ref="modalProgress"]'),
                modalPanels: this.shadow.querySelectorAll('.mw-modal-panel'),
                modalError: this.q('[data-ref="modalError"]'),
                // Summary step
                modalImage: this.q('[data-ref="modalImage"]'),
                modalProductName: this.q('[data-ref="modalProductName"]'),
                modalMeta: this.q('[data-ref="modalMeta"]'),
                modalTickets: this.q('[data-ref="modalTickets"]'),
                modalCartTotal: this.q('[data-ref="modalCartTotal"]'),
                modalBtnEdit: this.q('[data-ref="modalBtnEdit"]'),
                modalBtnRemove: this.q('[data-ref="modalBtnRemove"]'),
                modalBtnBackWidget: this.q('[data-ref="modalBtnBackWidget"]'),
                modalBtnToCustomer: this.q('[data-ref="modalBtnToCustomer"]'),
                // Customer step
                modalCustomerForm: this.q('[data-ref="modalCustomerForm"]'),
                modalCustomerFields: this.q('[data-ref="modalCustomerFields"]'),
                modalConsents: this.q('[data-ref="modalConsents"]'),
                modalBtnBackSummary: this.q('[data-ref="modalBtnBackSummary"]'),
                modalBtnToPayment: this.q('[data-ref="modalBtnToPayment"]'),
                // Payment step
                modalPayTotal: this.q('[data-ref="modalPayTotal"]'),
                modalPayCta: this.q('[data-ref="modalPayCta"]'),
                modalBtnBackCustomer: this.q('[data-ref="modalBtnBackCustomer"]'),
                modalConnectorPayment: this.q('[data-ref="modalConnectorPayment"]'),
                modalBtnPaymentStep: this.q('[data-ref="modalBtnPaymentStep"]'),
                // Success step
                modalOrderNumber: this.q('[data-ref="modalOrderNumber"]'),
                modalBtnCloseSuccess: this.q('[data-ref="modalBtnCloseSuccess"]'),
            };
            // Stripe mount vive nel light DOM (via <slot>): Stripe Elements non funziona dentro Shadow DOM.
            this.stripeMount = document.createElement('div');
            this.stripeMount.setAttribute('slot', 'stripe-mount');
            this.stripeMount.setAttribute('data-mode', this.brandMode);
            this.stripeMount.className = 'mw-stripe-mount';
            this.stripeMount.textContent = 'Caricamento del modulo di pagamento…';
            this.container.appendChild(this.stripeMount);

            this.bindEvents();
            await loadFlatpickr();
            await this.loadCalendar();
        }

        q(sel) { return this.shadow.querySelector(sel); }
        qAll(sel) { return this.shadow.querySelectorAll(sel); }

        bindEvents() {
            this.refs.progress.addEventListener('click', e => {
                const b = e.target.closest('[data-step]');
                if (!b || b.disabled) return;
                this.showStep(b.dataset.step);
            });
            this.refs.nextVisitors.addEventListener('click', () => this.onNextVisitors());

            // Modale
            this.refs.modalClose.addEventListener('click', () => this.closeModal());
            this.refs.modalOverlay.addEventListener('click', e => {
                if (e.target === this.refs.modalOverlay) this.closeModal();
            });
            this.refs.modalProgress.addEventListener('click', e => {
                const b = e.target.closest('[data-modal-step]');
                if (!b || b.disabled) return;
                this.modalShowStep(b.dataset.modalStep);
            });
            this.refs.modalBtnBackWidget.addEventListener('click', () => this.closeModal());
            this.refs.modalBtnEdit.addEventListener('click', () => this.closeModal());
            this.refs.modalBtnRemove.addEventListener('click', () => this.onModalRemove());
            this.refs.modalBtnToCustomer.addEventListener('click', () => this.onModalToCustomer());
            this.refs.modalBtnBackSummary.addEventListener('click', () => this.modalShowStep('summary'));
            this.refs.modalCustomerForm.addEventListener('submit', e => this.onCustomerSubmit(e));
            this.refs.modalBtnBackCustomer.addEventListener('click', () => this.modalShowStep('customer'));
            this.refs.modalPayCta.addEventListener('click', () => this.onPay());
            this.refs.modalBtnCloseSuccess.addEventListener('click', () => this.closeModal());
        }

        async api(url, opts) {
            opts = opts || {};
            opts.headers = Object.assign({'Accept': 'application/json', 'Content-Type': 'application/json'}, opts.headers || {});
            if (this.state.widgetToken && url.startsWith(API_WIDGET)) {
                opts.headers['X-Miticko-Widget-Token'] = this.state.widgetToken;
            }
            const res = await fetch(url, opts);
            const body = await res.json().catch(() => null);
            if (!res.ok) throw new Error((body && body.message) || ('HTTP ' + res.status));
            return body;
        }

        hostQuery() {
            return this.hostPartnerId ? '?host_partner_id=' + encodeURIComponent(this.hostPartnerId) : '';
        }

        showError(msg) {
            this.refs.error.textContent = msg;
            this.refs.error.style.display = 'block';
        }
        clearError() { this.refs.error.style.display = 'none'; }

        showStep(name) {
            this.state.step = name;
            this.refs.panels.forEach(p => p.style.display = p.dataset.panel === name ? '' : 'none');
        }

        setStepButton(name, {enabled, done, label}) {
            const btn = this.q('[data-step="' + name + '"]');
            if (!btn) return;
            btn.disabled = !enabled;
            btn.classList.toggle('disabled', !enabled);
            const appearance = enabled ? 'Primary' : 'Disabled';
            const emphasis = !enabled ? 'High' : (done ? 'Medium' : 'MediumLow');
            btn.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-' + emphasis + ' buttonAppearance-' + appearance);
            if (typeof label === 'string') {
                btn.textContent = '';
                const iconSvg = STEP_ICONS[name];
                if (iconSvg) {
                    const tpl = document.createElement('template');
                    tpl.innerHTML = iconSvg;
                    btn.appendChild(tpl.content.firstElementChild);
                    btn.appendChild(document.createTextNode(' '));
                }
                btn.appendChild(document.createTextNode(label));
            }
        }

        formatStepDate(iso) {
            if (!iso) return '';
            const d = new Date(iso + 'T00:00:00');
            if (isNaN(d.getTime())) return iso;
            const months = ['Gen','Feb','Mar','Apr','Mag','Giu','Lug','Ago','Set','Ott','Nov','Dic'];
            return d.getDate() + ' ' + months[d.getMonth()] + ' ' + String(d.getFullYear()).slice(-2);
        }

        // STEP 1 ------------------------------------------------------------
        async loadCalendar() {
            try {
                const today = new Date();
                const end = new Date(today.getFullYear() + 1, today.getMonth(), today.getDate());
                const iso = d => d.toISOString().slice(0, 10);
                const response = await this.api(API_PUBLIC + '/products/' + encodeURIComponent(this.productId) +
                    '/availability?start_date=' + iso(today) + '&end_date=' + iso(end));
                this.state.availability = (response && response.availability) || {};
                const days = Object.keys(this.state.availability).filter(d => this.state.availability[d] && this.state.availability[d].available);
                window.flatpickr(this.refs.calendar, {
                    inline: true, locale: window.flatpickr.l10ns.it, dateFormat: 'Y-m-d',
                    minDate: 'today', static: true, disableMobile: true,
                    enable: days.length ? days : [],
                    onChange: (_, dateStr) => this.onDatePicked(dateStr),
                    onReady: (_, __, fp) => {
                        const mode = 'Light Desktop buttonEmphasis-Low buttonAppearance-Neutral';
                        if (fp.prevMonthNav) fp.prevMonthNav.setAttribute('data-mode', mode);
                        if (fp.nextMonthNav) fp.nextMonthNav.setAttribute('data-mode', mode);
                    },
                });
            } catch (e) { this.showError('Impossibile caricare le disponibilità: ' + e.message); }
        }

        onDatePicked(dateStr) {
            this.clearError();
            this.state.date = dateStr;
            const info = this.state.availability[dateStr] || {};
            this.renderTimes(info.time_slots || []);
            this.setStepButton('date', {enabled: true, done: true, label: this.formatStepDate(dateStr)});
            this.setStepButton('time', {enabled: true, done: false, label: 'Orario'});
            this.showStep('time');
        }

        // STEP 2 ------------------------------------------------------------
        renderTimes(times) {
            this.refs.timeSlots.innerHTML = '';
            if (!times.length) {
                this.refs.timeSlots.innerHTML = '<div class="mw-empty">Nessun orario disponibile.</div>';
                return;
            }
            times.forEach(t => {
                const slot = document.createElement('div');
                slot.className = 'time-slot';
                const hh = document.createElement('div');
                hh.className = 'time'; hh.textContent = (t.start || '').slice(0, 5);
                slot.appendChild(hh);
                if (t.available_slots !== null && typeof t.available_slots !== 'undefined') {
                    const av = document.createElement('div');
                    av.className = 'availability';
                    av.textContent = t.available_slots + ' posti disponibili';
                    slot.appendChild(av);
                }
                slot.addEventListener('click', () => {
                    this.refs.timeSlots.querySelectorAll('.time-slot').forEach(x => x.classList.remove('selected'));
                    slot.classList.add('selected');
                    this.state.time = t.start;
                    this.state.slotType = t.slot_type;
                    this.state.slotId = t.slot_id;
                    this.loadProductAndRenderVariants();
                });
                this.refs.timeSlots.appendChild(slot);
            });
        }

        // STEP 3 ------------------------------------------------------------
        async loadProductAndRenderVariants() {
            try {
                this.state.product = await this.api(API_PUBLIC + '/products/' + encodeURIComponent(this.productId) + '?date=' + encodeURIComponent(this.state.date) + (this.hostPartnerId ? '&host_partner_id=' + encodeURIComponent(this.hostPartnerId) : ''));
            } catch (e) { this.showError('Impossibile caricare le varianti: ' + e.message); return; }

            this.refs.ticketQuantity.innerHTML = '';
            this.state.variants = {};
            if (!this.state.product.variants.length) {
                this.refs.ticketQuantity.innerHTML = '<div class="mw-empty">Nessuna variante configurata.</div>';
                return;
            }
            this.state.product.variants.forEach(v => {
                this.state.variants[v.id] = 0;
                const row = document.createElement('div');
                row.className = 'quantity-control';
                row.innerHTML =
                    '<div><div style="font-family:\'DM Sans\',sans-serif;font-weight:500">' + this.esc(v.label || 'Biglietto') + '</div>' +
                    '<div style="font-family:\'DM Sans\',sans-serif;color:#808080;font-size:14px">' + v.price.toFixed(2) + ' €</div></div>' +
                    '<div style="display:flex;align-items:center;gap:12px">' +
                    '<button type="button" data-act="dec" class="bt-miticko" data-mode="iconbuttonSize-Medium iconbuttonEmphasis-Medium iconbuttonAppearance-Secondary" style="min-width:36px">−</button>' +
                    '<span data-qty="' + v.id + '" style="min-width:24px;text-align:center;font-weight:600">0</span>' +
                    '<button type="button" data-act="inc" class="bt-miticko" data-mode="iconbuttonSize-Medium iconbuttonEmphasis-Medium iconbuttonAppearance-Secondary" style="min-width:36px">+</button>' +
                    '</div>';
                row.querySelector('[data-act="dec"]').addEventListener('click', () => this.changeQty(v.id, -1));
                row.querySelector('[data-act="inc"]').addEventListener('click', () => this.changeQty(v.id, +1));
                this.refs.ticketQuantity.appendChild(row);
            });
            this.setStepButton('time', {enabled: true, done: true, label: (this.state.time || '').slice(0, 5) || 'Orario'});
            this.setStepButton('visitors', {enabled: true, done: false});
            this.showStep('visitors');
        }

        changeQty(id, delta) {
            const v = this.state.product.variants.find(x => x.id === id);
            const max = v && v.max_quantity ? v.max_quantity : 99;
            this.state.variants[id] = Math.max(0, Math.min(max, (this.state.variants[id] || 0) + delta));
            const span = this.q('[data-qty="' + id + '"]');
            if (span) span.textContent = this.state.variants[id];
            const total = Object.values(this.state.variants).reduce((a, b) => a + b, 0);
            const btn = this.refs.nextVisitors;
            btn.disabled = total === 0;
            btn.classList.toggle('disabled', total === 0);
            btn.setAttribute('data-mode', 'buttonSize-Medium buttonEmphasis-High buttonAppearance-' + (total ? 'Primary' : 'Disabled'));
            this.renderVisitorsTotal();
        }

        renderVisitorsTotal() {
            const el = this.refs.visitorsTotal;
            if (!el) return;
            const tickets = Object.values(this.state.variants).reduce((a, b) => a + b, 0);
            const selected = this.state.product.variants
                .map(v => ({v, qty: this.state.variants[v.id] || 0}))
                .filter(x => x.qty > 0);
            const total = selected.reduce((acc, {v, qty}) => acc + v.price * qty, 0);

            el.textContent = '';
            if (tickets === 0) {
                el.className = 'mw-visitors-total mw-empty-total';
                const span = document.createElement('span');
                span.textContent = 'Seleziona la quantità di biglietti';
                el.appendChild(span);
                return;
            }

            el.className = 'mw-visitors-total';

            const breakdown = document.createElement('div');
            breakdown.className = 'mw-visitors-breakdown';
            selected.forEach(({v, qty}) => {
                const row = document.createElement('div');
                row.className = 'mw-visitors-breakdown-row';
                const lbl = document.createElement('span');
                lbl.textContent = (v.label || 'Biglietto') + ' x ' + qty;
                const amt = document.createElement('span');
                amt.textContent = '€ ' + (v.price * qty).toFixed(2);
                row.appendChild(lbl);
                row.appendChild(amt);
                breakdown.appendChild(row);
            });
            el.appendChild(breakdown);

            const totalRow = document.createElement('div');
            totalRow.className = 'mw-visitors-total-row';
            const lblSpan = document.createElement('span');
            lblSpan.className = 'mw-visitors-total-label';
            lblSpan.textContent = 'Totale';
            const amtSpan = document.createElement('span');
            amtSpan.className = 'mw-visitors-total-amount';
            amtSpan.textContent = '€ ' + total.toFixed(2);
            totalRow.appendChild(lblSpan);
            totalRow.appendChild(amtSpan);
            el.appendChild(totalRow);
        }

        async onNextVisitors() {
            this.clearError();
            // Ottieni widget token short-lived
            try {
                const tokenResp = await this.api(API_PUBLIC + '/widget/token', {method: 'POST', body: JSON.stringify({product_id: this.productId})});
                this.state.widgetToken = tokenResp.widget_token;
            } catch (e) { this.showError('Impossibile ottenere il token: ' + e.message); return; }

            const variants = Object.entries(this.state.variants)
                .filter(([, q]) => q > 0)
                .map(([id, quantity]) => ({variant_id: parseInt(id, 10), quantity}));
            try {
                const cart = await this.api(API_WIDGET + '/orders', {method: 'POST', body: JSON.stringify({
                    date: this.state.date, time: this.state.time,
                    slot_type: this.state.slotType, slot_id: this.state.slotId,
                    variants,
                })});
                this.state.cartId = cart.id;
                this.state.isFree = this.computeTotal() <= 0;
                this.setStepButton('visitors', {enabled: true, done: true});
                this.openModal();
            } catch (e) { this.showError('Errore creazione prenotazione: ' + e.message); }
        }

        computeTotal() {
            return Object.entries(this.state.variants).reduce((acc, [id, q]) => {
                const v = this.state.product.variants.find(x => x.id === parseInt(id, 10));
                return acc + (v ? v.price * q : 0);
            }, 0);
        }

        // STEP 4 (dentro la modale) ----------------------------------------
        // Replica 1:1 il markup di whitelabel/cart.blade.php step Dati.
        // Classi e data-mode seguono il design system Miticko (card-miticko,
        // text-field, form-group, customer-type-switch, country-select-wrapper...).
        // Gli stili vivono in public/whitelabel/cart.css, condivisi fra pagina /cart e widget.
        renderCustomerStep() {
            const fieldsContainer = this.refs.modalCustomerFields;
            fieldsContainer.textContent = '';
            // Classe `customer-form` sul form -> le regole .customer-form.is-business
            // di cart.css diventano attive quando applyCustomerType aggiunge is-business.
            this.refs.modalCustomerForm.classList.add('customer-form');

            // Mapping chiave backend -> colonna cart + tipo input + label, come in cart.blade.php.
            const fieldSpec = {
                phone:      {column: 'phone',       type: 'tel',  label: 'Cellulare'},
                tax_code:   {column: 'fiscal_code', type: 'text', label: 'Codice fiscale'},
                birth_date: {column: 'birth_date',  type: 'date', label: 'Data di nascita'},
                address:    {column: 'address',     type: 'text', label: 'Indirizzo di residenza'},
            };

            const productCustomerFields = (this.state.product.customer_fields || []).map(f => ({
                key: f.key,
                spec: fieldSpec[f.key] || null,
                label: (fieldSpec[f.key]?.label) || f.label || f.key,
                required: !!f.required,
            })).filter(f => f.spec);
            const hasTaxCode = productCustomerFields.some(f => f.key === 'tax_code');

            const makeField = ({name, label, type, required, scope, full, id}) => {
                // Gerarchia identica a <x-input>: form-group > text-field > (label + text-field-container > input).
                // Il data-mode su .text-field risolve le CSS variables --text-field-* dal design system,
                // cosi' padding/border/background/radius dell'input coincidono con /cart.
                const group = document.createElement('div');
                const classes = ['form-group'];
                if (scope) classes.push(scope);
                if (full) classes.push('form-group-full');
                group.className = classes.join(' ');
                if (id) group.id = id;

                const textField = document.createElement('div');
                textField.className = 'text-field';
                textField.setAttribute('data-mode', 'textfieldSize-Medium textfieldAppearance-Resting');

                const lbl = document.createElement('label');
                lbl.setAttribute('for', name);
                lbl.setAttribute('data-mode', 'typoTitle-Small');
                lbl.textContent = label;
                if (required) {
                    const ast = document.createElement('span');
                    ast.className = 'required-asterisk';
                    ast.textContent = '*';
                    lbl.appendChild(ast);
                }

                const container = document.createElement('div');
                container.className = 'text-field-container';

                const input = document.createElement('input');
                input.type = type; input.name = name; input.id = name;
                input.className = 'input-miticko';
                if (required) { input.required = true; input.dataset.wasRequired = '1'; }

                container.appendChild(input);
                textField.appendChild(lbl);
                textField.appendChild(container);
                group.appendChild(textField);
                return group;
            };

            // Wrapper: .cart-item come su cart.blade.php, dentro il card-body che
            // viene gia' predisposto dal template della modale (mw-cart-card).
            // textfieldAppearance-Resting serve a risolvere le CSS variables
            // --text-field-empty-background / --text-field-empty-icon di Miticko.css:
            // senza quel data-mode gli input cadono sul fallback #0D0D0D (nero su nero).
            // Sul whitelabel il risultato e' lo stesso perche' <x-input> appende il data-mode
            // sul wrapper .text-field; qui lo mettiamo sull'antenato .cart-item.
            const cartItem = document.createElement('div');
            cartItem.className = 'cart-item';
            cartItem.setAttribute('data-mode', 'typoBody-Medium textfieldSize-Medium textfieldAppearance-Resting');

            // Switch Privato / Azienda
            const switchWrap = document.createElement('div');
            switchWrap.className = 'customer-type-switch';
            [['private', 'Privato', true], ['business', 'Azienda', false]].forEach(([value, text, checked]) => {
                const l = document.createElement('label');
                l.className = 'customer-type-option';
                const r = document.createElement('input');
                r.type = 'radio'; r.name = 'customer_type'; r.value = value;
                if (checked) r.checked = true;
                const s = document.createElement('span'); s.textContent = text;
                l.appendChild(r); l.appendChild(s);
                switchWrap.appendChild(l);
            });
            cartItem.appendChild(switchWrap);

            // Nome / Cognome (form-row)
            const nameRow = document.createElement('div');
            nameRow.className = 'form-row'; nameRow.id = 'name-row';
            const nameField = makeField({name: 'name', label: 'Nome', type: 'text', required: true, id: 'name-group'});
            nameField.dataset.privateLabel = 'Nome';
            nameField.dataset.businessLabel = 'Nome azienda';
            const surnameField = makeField({name: 'surname', label: 'Cognome', type: 'text', required: true, scope: 'private-only', id: 'surname-group'});
            nameRow.appendChild(nameField);
            nameRow.appendChild(surnameField);
            cartItem.appendChild(nameRow);

            // Email (form-group singolo)
            cartItem.appendChild(makeField({name: 'email', label: 'Email', type: 'email', required: true}));

            // CAP / Citta (form-row)
            const addrRow = document.createElement('div');
            addrRow.className = 'form-row';
            addrRow.appendChild(makeField({name: 'zip_code', label: 'CAP', type: 'text', required: true}));
            addrRow.appendChild(makeField({name: 'city', label: 'Città', type: 'text', required: true}));
            cartItem.appendChild(addrRow);

            // Paese + campi dinamici in form-grid-half (Partita IVA / SDI PEC full-width business-only)
            const grid = document.createElement('div');
            grid.className = 'form-grid-half';
            grid.appendChild(this.buildCountryField());

            productCustomerFields.forEach(f => {
                if (f.key === 'tax_code') {
                    grid.appendChild(makeField({name: 'vat_number', label: 'Partita IVA', type: 'text', scope: 'business-only', full: true, required: true}));
                }
                grid.appendChild(makeField({name: f.spec.column, label: f.label, type: f.spec.type, required: f.required}));
                if (f.key === 'tax_code') {
                    grid.appendChild(makeField({name: 'sdi_pec', label: 'Codice SDI oppure PEC', type: 'text', scope: 'business-only', full: true, required: true}));
                }
            });
            if (!hasTaxCode) {
                grid.appendChild(makeField({name: 'vat_number', label: 'Partita IVA', type: 'text', scope: 'business-only', full: true, required: true}));
                grid.appendChild(makeField({name: 'sdi_pec', label: 'Codice SDI oppure PEC', type: 'text', scope: 'business-only', full: true, required: true}));
            }
            cartItem.appendChild(grid);

            fieldsContainer.appendChild(cartItem);

            this.wireCustomerTypeToggle();

            const consentsContainer = this.refs.modalConsents;
            consentsContainer.textContent = '';
            const partnerConsents = this.state.product.consents || [];
            // Markup form-group + checkbox-label + consent-text, identico a cart.blade.php.
            const makeConsent = ({name, required, html, text, consentCode}) => {
                const g = document.createElement('div');
                g.className = 'form-group';
                const lbl = document.createElement('label');
                lbl.className = 'checkbox-label';
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                if (name) cb.name = name;
                if (required) cb.required = true;
                if (consentCode) cb.dataset.consent = consentCode;
                const span = document.createElement('span');
                span.className = 'consent-text';
                if (html) span.innerHTML = sanitizeConsentHtml(html);
                else span.textContent = text || '';
                lbl.appendChild(cb);
                lbl.appendChild(span);
                g.appendChild(lbl);
                return g;
            };
            if (partnerConsents.length > 0) {
                partnerConsents.forEach(c => {
                    consentsContainer.appendChild(makeConsent({
                        required: !!c.required,
                        consentCode: c.code || '',
                        html: c.content || null,
                        text: (c.name || '') + (c.required ? ' *' : ''),
                    }));
                });
            } else {
                consentsContainer.appendChild(makeConsent({
                    name: 'privacy_accepted',
                    required: true,
                    html: 'Accetto la <a href="#" target="_blank">Privacy Policy</a>',
                }));
                consentsContainer.appendChild(makeConsent({
                    name: 'newsletter',
                    text: 'Desidero ricevere comunicazioni commerciali',
                }));
            }
        }

        async onCustomerSubmit(e) {
            e.preventDefault();
            this.clearModalError();
            const form = this.refs.modalCustomerForm;
            const customerType = form.querySelector('input[name="customer_type"]:checked')?.value || 'private';
            // Scarta i valori degli input fuori scope (coerente con whitelabel/cart.blade.php).
            const hiddenScope = customerType === 'business' ? '.private-only' : '.business-only';
            const data = { customer_type: customerType };
            form.querySelectorAll('input[name], select[name]').forEach(el => {
                if (el.type === 'checkbox' || el.type === 'radio') return;
                if (el.name === 'customer_type') return;
                if (el.closest(hiddenScope)) return;
                data[el.name] = (el.value || '').toString().trim();
            });
            const consentsPayload = {};
            form.querySelectorAll('[data-consent]').forEach(cb => { consentsPayload[cb.dataset.consent] = cb.checked; });
            const privacyBox = form.querySelector('[name="privacy_accepted"]');
            data.privacy_accepted = privacyBox ? privacyBox.checked : consentsPayload['privacy'] === true;
            data.consents_payload = consentsPayload;
            try {
                await this.api(API_WIDGET + '/orders/' + this.state.cartId + '/customer', {method: 'POST', body: JSON.stringify(data)});
                this.setModalStepButton('customer', {enabled: true, done: true});
                if (this.state.isFree) {
                    // Nessun pagamento: va direttamente alla conferma (API confirm senza PaymentIntent)
                    try {
                        const result = await this.api(API_WIDGET + '/orders/' + this.state.cartId + '/confirm', {method: 'POST', body: '{}'});
                        this.refs.modalOrderNumber.textContent = result.order_number || '';
                        this.modalShowStep('success');
                    } catch (err) {
                        this.showModalError('Errore conferma prenotazione: ' + err.message);
                    }
                    return;
                }
                this.setModalStepButton('payment', {enabled: true, done: false});
                await this.initStripe();
                this.modalShowStep('payment');
            } catch (err) { this.showModalError('Errore salvataggio dati cliente: ' + err.message); }
        }

        // STEP 5 (dentro la modale) ----------------------------------------
        async initStripe() {
            this.refs.modalPayTotal.textContent = this.computeTotal().toFixed(2) + ' €';
            let intent;
            try {
                intent = await this.api(API_WIDGET + '/orders/' + this.state.cartId + '/payment-intent', {method: 'POST', body: '{}'});
            } catch (e) { this.showModalError('Errore inizializzazione pagamento: ' + e.message); return; }

            this.state.paymentIntentId = intent.payment_intent_id;
            await loadStripe();
            if (!window.Stripe || !intent.publishable_key) {
                this.showModalError('Stripe non configurato correttamente.');
                return;
            }
            this.state.stripe = window.Stripe(intent.publishable_key);
            this.state.elements = this.state.stripe.elements({clientSecret: intent.client_secret, locale: 'it'});
            this.state.paymentElement = this.state.elements.create('payment');
            this.stripeMount.textContent = '';
            this.state.paymentElement.mount(this.stripeMount);

            this.refs.modalPayCta.disabled = false;
            this.refs.modalPayCta.classList.remove('disabled');
            this.refs.modalPayCta.setAttribute('data-mode', 'buttonSize-Medium buttonEmphasis-High buttonAppearance-Primary');
            this.refs.modalPayCta.textContent = 'Paga ' + this.computeTotal().toFixed(2) + ' €';
        }

        async onPay() {
            this.clearModalError();
            const btn = this.refs.modalPayCta;
            btn.disabled = true; btn.classList.add('disabled');
            const {error} = await this.state.stripe.confirmPayment({
                elements: this.state.elements,
                confirmParams: { return_url: window.location.href },
                redirect: 'if_required',
            });
            if (error) {
                this.showModalError(error.message || 'Pagamento non riuscito');
                btn.disabled = false; btn.classList.remove('disabled');
                return;
            }
            try {
                const result = await this.api(API_WIDGET + '/orders/' + this.state.cartId + '/confirm',
                    {method: 'POST', body: JSON.stringify({payment_intent_id: this.state.paymentIntentId})});
                this.refs.modalOrderNumber.textContent = result.order_number || '';
                this.setModalStepButton('payment', {enabled: true, done: true});
                this.modalShowStep('success');
            } catch (e) { this.showModalError('Pagamento effettuato ma conferma ordine fallita: ' + e.message); }
        }

        // Helpers -----------------------------------------------------------
        esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
        }

        // Modale ------------------------------------------------------------
        openModal() {
            this.renderModalSummary();
            this.modalShowStep('summary');
            // <dialog>.showModal() promuove l'elemento al top-layer del browser, che
            // scavalca ogni stacking context (admin bar WP, header fissati, ecc.).
            const d = this.refs.modalOverlay;
            if (typeof d.showModal === 'function' && !d.open) {
                d.showModal();
            } else {
                // Fallback per browser datati (nessun supporto <dialog>).
                d.setAttribute('open', '');
                d.style.display = 'flex';
            }
            document.body.style.overflow = 'hidden';
        }

        closeModal() {
            const d = this.refs.modalOverlay;
            if (typeof d.close === 'function' && d.open) {
                d.close();
            } else {
                d.removeAttribute('open');
                d.style.display = 'none';
            }
            document.body.style.overflow = '';
        }

        modalShowStep(name) {
            this.state.modalStep = name;
            this.refs.modalPanels.forEach(p => p.style.display = p.dataset.modalPanel === name ? '' : 'none');
            // Gestione pulsanti progress modale (summary → customer → payment)
            if (name === 'customer') {
                this.setModalStepButton('summary', {enabled: true, done: true});
                this.setModalStepButton('customer', {enabled: true, done: false});
            } else if (name === 'payment') {
                this.setModalStepButton('customer', {enabled: true, done: true});
                this.setModalStepButton('payment', {enabled: true, done: false});
            } else if (name === 'success') {
                this.setModalStepButton('payment', {enabled: true, done: true});
            }
        }

        setModalStepButton(name, {enabled, done}) {
            const btn = this.q('[data-modal-step="' + name + '"]');
            if (!btn) return;
            btn.disabled = !enabled;
            btn.classList.toggle('disabled', !enabled);
            const appearance = done ? 'Primary' : (enabled ? 'Primary' : 'Disabled');
            const emphasis = (enabled && !done) ? 'MediumLow' : 'High';
            btn.setAttribute('data-mode', 'buttonSize-Small buttonEmphasis-' + emphasis + ' buttonAppearance-' + appearance);
        }

        showModalError(msg) {
            this.refs.modalError.textContent = msg;
            this.refs.modalError.style.display = 'block';
        }
        clearModalError() {
            this.refs.modalError.textContent = '';
            this.refs.modalError.style.display = 'none';
        }

        renderModalSummary() {
            const p = this.state.product;

            // Immagine prodotto (prima disponibile)
            this.refs.modalImage.textContent = '';
            const firstImage = p.images && p.images.length ? p.images[0] : null;
            if (firstImage && firstImage.url) {
                const img = document.createElement('img');
                img.src = firstImage.url;
                img.alt = firstImage.alt || p.label || '';
                this.refs.modalImage.appendChild(img);
            } else {
                this.refs.modalImage.textContent = '🎫';
            }

            this.refs.modalProductName.textContent = p.label || p.name || '';

            // Meta (data, ora, categoria)
            const meta = this.refs.modalMeta;
            meta.textContent = '';
            const metaRows = [];
            if (this.state.date) metaRows.push({ svg: ICON.calendar, text: this.formatDate(this.state.date) });
            if (this.state.time) metaRows.push({ svg: ICON.clock, text: (this.state.time || '').slice(0, 5) });
            if (p.category && p.category.label) {
                metaRows.push({ faClass: p.category.icon || 'fa-regular fa-flag-swallowtail', text: p.category.label });
            }
            metaRows.forEach(r => {
                const row = document.createElement('div');
                row.className = 'mw-cart-meta-item';
                const ic = document.createElement('span');
                if (r.svg) {
                    // ICON.* sono costanti SVG trusted del nostro codice.
                    ic.innerHTML = r.svg;
                } else if (r.faClass) {
                    // La classe arriva dal DB (Category.icon) → whitelist di caratteri sicuri
                    // per evitare injection in setAttribute.
                    const safe = String(r.faClass).replace(/[^a-zA-Z0-9 \-_]/g, '');
                    const i = document.createElement('i');
                    i.className = safe;
                    ic.appendChild(i);
                }
                const sp = document.createElement('span');
                sp.textContent = r.text;
                row.appendChild(ic);
                row.appendChild(sp);
                meta.appendChild(row);
            });

            // Righe biglietti
            const tickets = this.refs.modalTickets;
            tickets.textContent = '';
            let total = 0;
            Object.entries(this.state.variants).forEach(([id, qty]) => {
                if (qty <= 0) return;
                const v = p.variants.find(x => x.id === parseInt(id, 10));
                if (!v) return;
                const subtotal = v.price * qty;
                total += subtotal;
                const row = document.createElement('div');
                row.className = 'mw-ticket-row';
                const type = document.createElement('span');
                type.textContent = qty + ' ' + (v.label || 'Biglietto') + ' × ' + v.price.toFixed(2) + ' €';
                const price = document.createElement('span');
                price.textContent = subtotal.toFixed(2) + ' €';
                row.appendChild(type);
                row.appendChild(price);
                tickets.appendChild(row);
            });
            const sub = document.createElement('div');
            sub.className = 'mw-ticket-row mw-ticket-subtotal';
            const subLabel = document.createElement('span');
            subLabel.textContent = 'Totale';
            const subPrice = document.createElement('span');
            subPrice.textContent = total.toFixed(2) + ' €';
            sub.appendChild(subLabel);
            sub.appendChild(subPrice);
            tickets.appendChild(sub);

            this.refs.modalCartTotal.textContent = total.toFixed(2) + ' €';
        }

        formatDate(iso) {
            if (!iso) return '';
            const d = new Date(iso + 'T00:00:00');
            if (isNaN(d.getTime())) return iso;
            return d.toLocaleDateString('it-IT', { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' });
        }

        onModalRemove() {
            if (!confirm('Vuoi davvero rimuovere i biglietti selezionati?')) return;
            // Reset stato lato widget; il cart creato lato server scadrà da solo.
            Object.keys(this.state.variants).forEach(k => { this.state.variants[k] = 0; });
            this.qAll('[data-qty]').forEach(sp => sp.textContent = '0');
            this.state.cartId = null;
            this.state.widgetToken = null;
            this.renderVisitorsTotal();
            // Reset CTA Continua
            const btn = this.refs.nextVisitors;
            btn.disabled = true;
            btn.classList.add('disabled');
            btn.setAttribute('data-mode', 'buttonSize-Large buttonEmphasis-High buttonAppearance-Disabled');
            this.setStepButton('visitors', {enabled: true, done: false});
            this.closeModal();
        }

        async onModalToCustomer() {
            this.clearModalError();
            try { await this.loadCountries(); } catch (e) { this.showModalError('Impossibile caricare la lista Paesi: ' + e.message); return; }
            this.renderCustomerStep();
            this.modalShowStep('customer');
        }

        async loadCountries() {
            if (Array.isArray(this.state.countries) && this.state.countries.length) return;
            const resp = await this.api(API_PUBLIC + '/countries');
            this.state.countries = (resp && resp.countries) || [];
        }

        buildCountryField() {
            // Replica di form-group > label + country-select-wrapper (span.fi + select)
            // di cart.blade.php riga 171-184.
            const group = document.createElement('div');
            group.className = 'form-group';

            const label = document.createElement('label');
            label.setAttribute('for', 'country_id');
            label.setAttribute('data-mode', 'typoTitle-Small');
            label.id = 'country-label';
            label.textContent = 'Paese residenza';
            const ast = document.createElement('span');
            ast.className = 'required-asterisk';
            ast.textContent = '*';
            label.appendChild(ast);
            // dataset per il toggle private<->business label
            label.dataset.privateLabel = 'Paese residenza';
            label.dataset.businessLabel = 'Paese sede legale';

            // Wrapping .text-field + .text-field-container (come x-input): il select eredita
            // padding/border/radius/background dal design system (custom.css), identico agli input.
            const textField = document.createElement('div');
            textField.className = 'text-field';
            textField.setAttribute('data-mode', 'textfieldSize-Medium textfieldAppearance-Resting');

            const wrap = document.createElement('div');
            wrap.className = 'text-field-container country-select-wrapper';

            const italia = (this.state.countries || []).find(c => c.name === 'Italia');
            const defaultCountry = italia || (this.state.countries || [])[0] || null;

            const flag = document.createElement('span');
            flag.id = 'country-flag';
            const defaultIso = (defaultCountry?.iso_code || '').toLowerCase();
            flag.className = 'fi country-flag-badge fi-' + (defaultIso || 'xx');
            if (!defaultIso) flag.style.visibility = 'hidden';

            const select = document.createElement('select');
            select.name = 'country_id'; select.id = 'country_id';
            select.required = true; select.dataset.wasRequired = '1';

            const placeholder = document.createElement('option');
            placeholder.value = ''; placeholder.textContent = '— seleziona —';
            placeholder.dataset.iso = '';
            select.appendChild(placeholder);
            (this.state.countries || []).forEach(c => {
                const o = document.createElement('option');
                o.value = c.id; o.textContent = c.name;
                o.dataset.iso = c.iso_code || '';
                if (defaultCountry && c.id === defaultCountry.id) o.selected = true;
                select.appendChild(o);
            });

            // Sync bandiera al cambio selezione (identico a cart.blade.php 1123-1134)
            select.addEventListener('change', () => {
                const iso = (select.selectedOptions[0]?.dataset.iso || '').toLowerCase();
                flag.className = 'fi country-flag-badge fi-' + (iso || 'xx');
                flag.style.visibility = iso ? '' : 'hidden';
            });

            wrap.appendChild(flag);
            wrap.appendChild(select);
            // Label dentro .text-field (come x-input), non fuori.
            textField.appendChild(label);
            textField.appendChild(wrap);
            group.appendChild(textField);
            return group;
        }

        wireCustomerTypeToggle() {
            // Allineato a cart.blade.php applyCustomerType (riga 1083-1115).
            const form = this.refs.modalCustomerForm;
            if (!form) return;
            const applyType = (type) => {
                const isBusiness = type === 'business';
                form.classList.toggle('is-business', isBusiness);

                // Label dinamica Nome <-> Nome azienda sui form-group con data-private-label/business-label
                form.querySelectorAll('.form-group[data-private-label][data-business-label]').forEach(group => {
                    const lbl = group.querySelector('label');
                    if (!lbl) return;
                    const newText = isBusiness ? group.dataset.businessLabel : group.dataset.privateLabel;
                    // Preserva asterisco se presente
                    const hasAst = lbl.querySelector('.required-asterisk');
                    lbl.textContent = newText;
                    if (hasAst) {
                        const ast = document.createElement('span');
                        ast.className = 'required-asterisk'; ast.textContent = '*';
                        lbl.appendChild(ast);
                    }
                });
                // Label paese residenza / sede legale (identico a cart.blade.php 1097-1101)
                const countryLbl = form.querySelector('#country-label');
                if (countryLbl) {
                    countryLbl.textContent = isBusiness ? 'Paese sede legale' : 'Paese residenza';
                    const ast = document.createElement('span');
                    ast.className = 'required-asterisk'; ast.textContent = '*';
                    countryLbl.appendChild(ast);
                }

                // required dinamico (identico a cart.blade.php 1104-1114)
                form.querySelectorAll('.private-only input, .private-only select').forEach(el => {
                    if (isBusiness) {
                        if (el.required) el.dataset.wasRequired = '1';
                        el.required = false;
                    } else if (el.dataset.wasRequired === '1') {
                        el.required = true;
                    }
                });
                form.querySelectorAll('.business-only input, .business-only select').forEach(el => {
                    el.required = isBusiness;
                });
            };
            form.querySelectorAll('input[name="customer_type"]').forEach(r => {
                r.addEventListener('change', e => applyType(e.target.value));
            });
            const initial = form.querySelector('input[name="customer_type"]:checked');
            applyType(initial ? initial.value : 'private');
        }
    }

    function init() {
        document.querySelectorAll('[data-miticko-widget]').forEach(c => {
            if (c.__mitickoMounted) return;
            c.__mitickoMounted = true;
            try { new MitickoWidget(c).init(); }
            catch (e) { console.error('[Miticko] widget init error:', e); }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
