{{-- Aplica el tema antes de pintar la página para evitar un destello del tema incorrecto. --}}
<script>
    (() => {
        const media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
        let stored = null;
        try {
            stored = localStorage.getItem('tupeji.admin.theme');
        } catch (_) {
            stored = null;
        }
        document.documentElement.dataset.theme = stored === 'light' || stored === 'dark'
            ? stored
            : (media && media.matches ? 'dark' : 'light');
    })();
</script>
