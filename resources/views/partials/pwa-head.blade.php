{{-- Todo lo que hace que la web se pueda instalar como app --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ $themeColor ?? '#000000' }}">

{{-- En Windows no: allá se descarga el programa (.exe) --}}
@unless (\App\Support\Pwa::enWindows())
<link rel="manifest" href="/manifest.json">
@endunless
<link rel="icon" type="image/svg+xml" href="/logo.svg">
<link rel="icon" type="image/png" sizes="192x192" href="/app-icons/icon-192.png">

{{-- iPhone --}}
<link rel="apple-touch-icon" href="/app-icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ \App\Support\Pwa::nombre() }}">

<link rel="stylesheet" href="@v('/css/site.css')">

<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
    }
</script>
