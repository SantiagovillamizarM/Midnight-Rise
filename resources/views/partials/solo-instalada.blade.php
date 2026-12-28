{{-- La app solo funciona instalada: si se abre en una pestaña normal, vuelve a la landing.
     MREscritorio: el programa de Windows (escritorio/MidnightRise.cs) --}}
<script>
    if (!(matchMedia('(display-mode: standalone), (display-mode: fullscreen), (display-mode: minimal-ui), (display-mode: window-controls-overlay)').matches || navigator.standalone === true || window.MREscritorio)) {
        location.replace('/#como-instalar');
    }
</script>
