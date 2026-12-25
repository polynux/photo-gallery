@if ($pageview === null)
<script defer src="{{ config('services.owlee.script_url') }}" data-site="{{ config('services.owlee.site_id') }}"></script>
@else
<script data-endpoint="{{ config('services.owlee.script_url') }}" data-pageview="{{ json_encode($pageview) }}">
    (() => {
        const { endpoint, pageview } = document.currentScript.dataset;
        const page = JSON.parse(pageview);

        const send = (type, extra = {}) => fetch(new URL('/api/receive', endpoint), {
            method: 'POST',
            keepalive: true,
            credentials: 'omit',
            referrerPolicy: 'origin',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify({
                type,
                ...page,
                title: page.title ?? document.title,
                hostname: location.hostname,
                screen: `${window.screen.width}x${window.screen.height}`,
                language: navigator.language,
                ...extra,
            }),
        }).catch(() => {});

        send('pageview');
        window.owleeEvent = (name, data) => send(name, { data });
    })();
</script>
@endif
@if ($event !== null)
<script data-event="{{ json_encode($event) }}">
    (() => {
        const { name, data } = JSON.parse(document.currentScript.dataset.event);

        // Going back or reloading can replay this page from the browser cache.
        if (performance.getEntriesByType('navigation')[0]?.type !== 'navigate') {
            return;
        }

        // The deferred tracker has run by then.
        document.addEventListener('DOMContentLoaded', () => window.owleeEvent?.(name, data));
    })();
</script>
@endif
