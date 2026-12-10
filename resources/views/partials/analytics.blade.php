@php
    $provider = config('services.analytics.provider');
    $siteId = config('services.analytics.site_id');
    $src = config('services.analytics.src') ?: match ($provider) {
        'plausible' => 'https://plausible.io/js/script.js',
        'umami' => 'https://cloud.umami.is/script.js',
        default => null,
    };
@endphp
@if ($siteId && $src && in_array($provider, ['plausible', 'umami'], true))
    <script>
        window.plausible = window.plausible || function () { (window.plausible.q = window.plausible.q || []).push(arguments); };
        window.trackEvent = function (name, props) {
            try {
                if (typeof window.plausible === 'function') { window.plausible(name, props ? { props: props } : undefined); }
                if (window.umami && typeof window.umami.track === 'function') { window.umami.track(name, props); }
            } catch (e) {}
        };
        document.addEventListener('click', function (event) {
            var link = event.target.closest ? event.target.closest('a[href]') : null;
            if (!link) { return; }
            if (link.pathname === '/register') { window.trackEvent('Klik Daftar'); }
            else if (link.pathname === '/demo') { window.trackEvent('Klik Demo'); }
        }, true);
    </script>
    @if ($provider === 'plausible')
        <script defer data-domain="{{ $siteId }}" src="{{ $src }}"></script>
    @else
        <script defer data-website-id="{{ $siteId }}" src="{{ $src }}"></script>
    @endif
@endif
