@extends('whitelabel.layout')

@section('head')
    @include('whitelabel.partials.seo', ['seo' => $seo])
@endsection

@section('content')
    <div class="container">
        <div class="row w-100">
            <div class="col-12 text-center hero mt-spacing-3xl mb-spacing-3xl">
                <h1>{{ $partner->contentField('hero_title', app()->getLocale()) ?: __('whitelabel.hero.title', ['partner' => $partner->partner_name]) }}</h1>
                <h5>{{ $partner->contentField('hero_subtitle', app()->getLocale()) ?: __('whitelabel.hero.subtitle') }}</h5>
            </div>
        </div>
        <div class="row w-100">
            <aside class="col-12 col-sm-3 sidebar">
                <x-whitelabel.sidebar :partner="$partner" />
            </aside>
            <div class="col-12 col-sm-9">
                <x-whitelabel.filters :categories="$categories" />
                <div class="d-flex">
                    <div class="col-12 products-list">
                        @if($products->count() === 0)
                            {{ __('whitelabel.products.no_availability') }}
                        @else
                            @foreach($products as $product)
                                <x-whitelabel.product :product="$product" />
                            @endforeach
                        @endif
                    </div>
                </div>

                <div class="d-block d-sm-none">
                    <x-card :title="$partner->partner_name"  class="card-spacing">
                        {!! clean($partner->contentField('description_short'), 'wysiwyg') !!}
                    </x-card>

                    <x-card :title="__('whitelabel.sidebar.useful_links_title')" class="card-spacing">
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
                    </x-card>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const filterButtons = document.querySelectorAll('.btn-filter-products');
            const productsContainer = document.querySelector('.products-list');

            // Rendi la funzione globale per poterla chiamare da sidebar
            window.load_products = () => {
                // Leggi il filtro attivo dalla pagina
                const activeFilterButton = document.querySelector('.btn-filter-products[data-mode*="chipAppearance-Active"]');
                const filter = activeFilterButton ? activeFilterButton.dataset.filter : null;

                // Leggi la data dal campo filter_date
                const filterDateInput = document.querySelector('input[name="filter_date"]');
                const date = filterDateInput && filterDateInput.value ? filterDateInput.value : null;

                const params = new URLSearchParams();
                if (filter) params.set('filter', filter);
                if (date) params.set('date', date);
                const url = `/filter-products${params.toString() ? '?' + params.toString() : ''}`;

                fetch(url, {
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    }
                })
                    .then(response => response.json())
                    .then(data => {
                        productsContainer.innerHTML = data.html;
                    })
                    .catch(error => {
                        console.error('Errore nel caricamento dei prodotti:', error);
                    });
            }

            const setChipAppearance = (btn, appearance) => {
                btn.dataset.mode = btn.dataset.mode.replace(/chipAppearance-\w+/, `chipAppearance-${appearance}`);
            };

            filterButtons.forEach(button => {
                button.dataset.selected = button.dataset.mode.includes('chipAppearance-Active') ? 'true' : 'false';

                button.addEventListener('mouseenter', function () {
                    if (this.dataset.selected === 'true') return;
                    setChipAppearance(this, 'Hover');
                });

                button.addEventListener('mouseleave', function () {
                    if (this.dataset.selected === 'true') return;
                    setChipAppearance(this, 'Resting');
                });

                button.addEventListener('click', function () {
                    filterButtons.forEach(btn => {
                        btn.dataset.selected = 'false';
                        setChipAppearance(btn, 'Resting');
                    });
                    this.dataset.selected = 'true';
                    setChipAppearance(this, 'Active');

                    window.load_products();
                });
            });
        });
    </script>
@endpush
