@php
    $pixelId = (string) config('services.meta_pixel.id');
    $conversionOnly = $conversionOnly ?? false;
@endphp
@if ($pixelId !== '' && ctype_digit($pixelId))
    @unless ($conversionOnly)
        <div id="ks-consent" hidden class="fixed bottom-4 left-4 right-4 z-[60] rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-700 shadow-xl sm:right-auto sm:max-w-sm dark:border-white/10 dark:bg-slate-900 dark:text-slate-200">
            <p>Kami memakai Meta Pixel untuk mengukur iklan. Cookie pengukuran hanya aktif jika Anda setuju. Selengkapnya di <a href="{{ route('legal.privacy') }}" class="underline">Kebijakan Privasi</a>.</p>
            <div class="mt-3 flex gap-2">
                <button type="button" id="ks-consent-yes" class="rounded-lg bg-blue-700 px-3 py-1.5 font-semibold text-white hover:bg-blue-800">Setuju</button>
                <button type="button" id="ks-consent-no" class="rounded-lg border border-slate-300 px-3 py-1.5 font-semibold hover:bg-slate-50 dark:border-white/20 dark:hover:bg-white/10">Tolak</button>
            </div>
        </div>
    @endunless
    <script>
        (function () {
            var KEY = 'ks_marketing_consent';
            var PIXEL_ID = @json($pixelId);
            var CONVERSION_ONLY = @json((bool) $conversionOnly);
            var stored = null;
            try { stored = window.localStorage.getItem(KEY); } catch (e) {}

            window.metaTrack = function (name) { if (window.fbq) { window.fbq('track', name); } };

            function loadPixel() {
                if (window.fbq) { return; }
                !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
                window.fbq('init', PIXEL_ID);
                if (!CONVERSION_ONLY) { window.fbq('track', 'PageView'); }
            }

            if (stored === '1') { loadPixel(); return; }
            if (CONVERSION_ONLY || stored === '0') { return; }

            var banner = document.getElementById('ks-consent');
            if (!banner) { return; }
            banner.hidden = false;
            function decide(value) {
                try { window.localStorage.setItem(KEY, value); } catch (e) {}
                banner.hidden = true;
                if (value === '1') { loadPixel(); }
            }
            document.getElementById('ks-consent-yes').addEventListener('click', function () { decide('1'); });
            document.getElementById('ks-consent-no').addEventListener('click', function () { decide('0'); });
        })();
    </script>
@endif
