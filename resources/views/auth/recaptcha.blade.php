@if (config('services.recaptcha.site_key') && config('services.recaptcha.secret'))
    <style>.grecaptcha-badge { visibility: hidden; }</style>
    <input type="hidden" name="recaptcha_token" value="">
    <p class="text-[11px] leading-snug text-slate-500">
        Dilindungi reCAPTCHA. <a href="https://policies.google.com/privacy" class="underline" target="_blank" rel="noopener">Privasi</a> dan <a href="https://policies.google.com/terms" class="underline" target="_blank" rel="noopener">Ketentuan</a> Google berlaku.
    </p>
    <script src="https://www.google.com/recaptcha/api.js?render={{ config('services.recaptcha.site_key') }}" async defer></script>
    <script>
        (() => {
            const input = document.currentScript.closest('form').querySelector('input[name="recaptcha_token"]');
            const form = input.form;
            const siteKey = @json(config('services.recaptcha.site_key'));
            let busy = false;

            form.addEventListener('submit', (event) => {
                if (input.value || typeof grecaptcha === 'undefined') {
                    return;
                }
                event.preventDefault();
                if (busy) {
                    return;
                }
                busy = true;
                grecaptcha.ready(() => {
                    grecaptcha.execute(siteKey, { action: @json($action) })
                        .then((token) => { input.value = token; form.submit(); })
                        .catch(() => { busy = false; form.submit(); });
                });
            });
        })();
    </script>
@endif
