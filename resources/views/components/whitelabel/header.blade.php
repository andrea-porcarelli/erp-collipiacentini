@php
    $menuPartner = $partner ?? session('partner');
    $locales = config('locales.supported', []);
    $currentLocale = app()->getLocale();
    $activeLocale = $locales[$currentLocale] ?? (!empty($locales) ? reset($locales) : null);
    $currentPage = request()->route('page');
    $isBookingIndex = request()->routeIs('booking.index');
    $isPartnerPage = fn (string $slug) => request()->routeIs('partner.page', 'partner.page.slug') && $currentPage === $slug;
@endphp
<nav class="navbar mt-3">
    <div class="container">
        <div class="navbar-container d-flex justify-content-between w-100 align-items-center">
            <div class="menu dropdown">
                <x-button
                    id="navbarDropdown"
                    status="Neutral"
                    emphasis="Low"
                    size="Small"
                    class="nav-link btn btn-link"
                    leading="fa-bars"
                    :ariaset="['expanded' => 'false', 'label' => __('whitelabel.menu.toggle')]"
                    :dataset="['bs-toggle' => 'dropdown']"
                />
                <ul class="dropdown-menu" aria-labelledby="navbarDropdown" data-mode="typoBody-Small">
                    @if($menuPartner)
                        <li><a class="dropdown-item @if($isBookingIndex) active @endif" href="{{ route('booking.index') }}">{{ __('whitelabel.menu.products') }}</a></li>
                        <li><a class="dropdown-item @if($isPartnerPage('contatti')) active @endif" href="{{ $menuPartner->pageUrl('contatti') }}">{{ __('whitelabel.menu.contacts') }}</a></li>
                        <li><a class="dropdown-item @if($isPartnerPage('privacy-policy')) active @endif" href="{{ $menuPartner->pageUrl('privacy-policy') }}">{{ __('whitelabel.menu.privacy_policy') }}</a></li>
                        <li><a class="dropdown-item @if($isPartnerPage('cookie-policy')) active @endif" href="{{ $menuPartner->pageUrl('cookie-policy') }}">{{ __('whitelabel.menu.cookie_policy') }}</a></li>
                        <li><a class="dropdown-item @if($isPartnerPage('termini-condizioni')) active @endif" href="{{ $menuPartner->pageUrl('termini-condizioni') }}">{{ __('whitelabel.menu.terms_conditions') }}</a></li>
                    @endif
                </ul>
            </div>
            <div class="logo">
                <a href="{{ route('booking.index') }}">
                    <img src="{{ asset('storage/' . Utils::partner_path()) }}" title="{{$partner->partner_name ?? ''}}" />
                </a>
            </div>
            @if($activeLocale)
                <div class="languages">
                    <div class="dropdown">
                        <button class="btn btn-link align-items-center d-flex gap-2" type="button" id="languageDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <img src="{{ asset('whitelabel/images/languages/' . $activeLocale['flag']) }}" title="{{ __('whitelabel.languages.' . $activeLocale['label']) }}" alt="{{ __('whitelabel.languages.' . $activeLocale['label']) }}">
                            <span>{{ __('whitelabel.languages.' . $activeLocale['short']) }}</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end miticko-language" aria-labelledby="languageDropdown">
                            @foreach($locales as $code => $locale)
                                <li>
                                    <a class="dropdown-item @if($currentLocale === $code) active @endif" href="{{ route('locale.switch', ['lang' => $code]) }}" data-lang="{{ $code }}">
                                        <img src="{{ asset('whitelabel/images/languages/' . $locale['flag']) }}" title="{{ __('whitelabel.languages.' . $locale['label']) }}" alt="{{ __('whitelabel.languages.' . $locale['label']) }}">
                                        <span>{{ __('whitelabel.languages.' . $locale['label']) }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif
        </div>
    </div>
</nav>
