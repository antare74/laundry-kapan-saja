@if (config('services.crisp.website_id'))
    <script>
        window.$crisp = [];
        window.CRISP_WEBSITE_ID = @json(config('services.crisp.website_id'));
        (function () {
            var d = document, s = d.createElement('script');
            s.src = 'https://client.crisp.chat/l.js';
            s.async = 1;
            d.getElementsByTagName('head')[0].appendChild(s);
        })();
    </script>
@endif
