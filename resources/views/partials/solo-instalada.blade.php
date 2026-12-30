{{-- La app solo funciona instalada: si se abre en una pestaña normal, vuelve a la landing.
     android-app: el .apk (android/). Si el teléfono no pudo confirmar el sitio, lo abre como una pestaña y también se deja.
     MREscritorio: el programa de Windows (escritorio/MidnightRise.cs) --}}
<script>
    try { if (document.referrer.indexOf('android-app://co.net.cybertec.midnightrise') === 0) sessionStorage.setItem('mr-apk', '1'); } catch (e) {}
    if (!(matchMedia('(display-mode: standalone), (display-mode: fullscreen), (display-mode: minimal-ui), (display-mode: window-controls-overlay)').matches || navigator.standalone === true || window.MREscritorio || (function () { try { return sessionStorage.getItem('mr-apk'); } catch (e) {} })())) {
        location.replace('/#como-instalar');
    }
</script>
