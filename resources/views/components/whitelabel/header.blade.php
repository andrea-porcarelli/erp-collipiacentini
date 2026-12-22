@php
    $menuPartner = $partner ?? session('partner');
    $locales = config('locales.supported', []);
    $currentLocale = app()->getLocale();
    $activeLocale = $locales[$currentLocale] ?? (!empty($locales) ? reset($locales) : null);
@endphp
<nav class="navbar mt-3">
    <div class="container">
        <div class="navbar-container d-flex justify-content-between w-100 align-items-center">
            <div class="menu dropdown">
                <button class="btn btn-link nav-link p-0" type="button" id="navbarDropdown" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('whitelabel.menu.toggle') }}">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <ul class="dropdown-menu" aria-labelledby="navbarDropdown">
                    @if($menuPartner)
                        <li><a class="dropdown-item" href="{{ $menuPartner->pageUrl('contatti') }}">{{ __('whitelabel.menu.contacts') }}</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="{{ $menuPartner->pageUrl('privacy-policy') }}">{{ __('whitelabel.menu.privacy_policy') }}</a></li>
                        <li><a class="dropdown-item" href="{{ $menuPartner->pageUrl('cookie-policy') }}">{{ __('whitelabel.menu.cookie_policy') }}</a></li>
                        <li><a class="dropdown-item" href="{{ $menuPartner->pageUrl('termini-condizioni') }}">{{ __('whitelabel.menu.terms_conditions') }}</a></li>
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
