@if ($pageview === null)
<script defer src="{{ config('services.owlee.script_url') }}" data-site="{{ config('services.owlee.site_id') }}"></script>
@else
<script data-endpoint="{{ config('services.owlee.script_url') }}" data-pageview="{{ json_encode($pageview) }}">
    (() => {
        const { endpoint, pageview } = document.currentScript.dataset;
        const page = JSON.parse(pageview);

        fetch(new URL('/api/receive', endpoint), {
            method: 'POST',
            keepalive: true,
            credentials: 'omit',
            referrerPolicy: 'origin',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify({
                type: 'pageview',
                ...page,
                title: page.title ?? document.title,
                hostname: location.hostname,
                screen: `${window.screen.width}x${window.screen.height}`,
                language: navigator.language,
            }),
        }).catch(() => {});
    })();
</script>
@endif
