{{-- Metadatos comunes: mantienen calendario, cuenta, organización y resultados dentro de la PWA. --}}
<meta name="theme-color" content="#111e31">
<meta name="application-name" content="FAB Movil">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="FAB Movil">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="manifest" href="{{ route('mobile-app.manifest') }}">
<link rel="icon" type="image/png" href="{{ asset(\App\Helpers\MobileAppIcons::path()) }}">
<link rel="apple-touch-icon" href="{{ asset(\App\Helpers\MobileAppIcons::path()) }}">
<script type="module" src="{{ asset('fab-mobile/install.js').'?v='.filemtime(base_path('public/fab-mobile/install.js')) }}"></script>
<meta name="mobile-app-state" content="{{ route('mobile-app.state') }}">
<script type="module" src="{{ asset('fab-mobile/live-updates.js').'?v='.filemtime(base_path('public/fab-mobile/live-updates.js')) }}"></script>
