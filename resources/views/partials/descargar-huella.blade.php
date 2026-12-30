{{-- Para quien quiera comprobar que el archivo llegó completo y sin cambios --}}
<p class="baja-huella">Huella del archivo original (SHA-256): <code>{{ \App\Support\Pwa::huella($archivo) }}</code></p>
@isset($comando)
    <p class="baja-comando-eti">Para ver la del tuyo, pega esto en {{ $donde }}. Tienen que ser iguales:</p>
    @include('partials.descargar-comando')
@endisset
