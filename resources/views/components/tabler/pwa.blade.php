@php
    // Single source of truth for PWA wiring (app, guest, public, admin).
    // theme-color here must stay aligned with theme_color in
    // public/manifest.webmanifest. Both default to the branding primary
    // (#6d4ae0); if a workspace overrides primary_color, this meta follows
    // the brand while the static manifest keeps the default.
    $pwaName = branding('app_name');
    $pwaTheme = branding('primary_color') ?: '#6d4ae0';
@endphp
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="{{ $pwaTheme }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ $pwaName }}">
<link rel="apple-touch-icon" href="/icons/icon-192.png">
@if($pwaFavicon = branding('favicon_path'))
    <link rel="icon" href="{{ asset('storage/' . $pwaFavicon) }}">
@else
    <link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48">
    <link rel="icon" href="/icons/icon-192.png" type="image/png" sizes="192x192">
@endif
<script>
    // Registered on every layout so the install prompt and the offline
    // fallback also work when a visitor starts from a public page.
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch(e => console.warn('SW reg failed', e));
        });
    }
</script>
