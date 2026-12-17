{{-- La app solo funciona instalada: si se abre en una pestaña normal, vuelve a la landing --}}
<script>
    if (!(matchMedia('(display-mode: standalone), (display-mode: fullscreen), (display-mode: minimal-ui), (display-mode: window-controls-overlay)').matches || navigator.standalone === true)) {
        location.replace('/#como-instalar');
    }
</script>
