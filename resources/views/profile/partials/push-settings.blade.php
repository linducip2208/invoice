@php
    $vapidPublicKey = app(\App\Services\PwaVapid::class)->publicKey();
@endphp
<div class="card mb-3" data-push-root
    data-vapid-key="{{ $vapidPublicKey }}"
    data-key-url="{{ route('push.key') }}"
    data-subscribe-url="{{ route('push.subscribe') }}"
    data-unsubscribe-url="{{ route('push.unsubscribe') }}"
    data-push-state="unknown">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div>
            <h3 class="card-title">{{ __('Notifikasi & Aplikasi') }}</h3>
            <div class="card-subtitle">{{ __('Terima pemberitahuan meski aplikasi sedang tertutup.') }}</div>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm" data-install-app hidden>
            <x-ti name="download" /> {{ __('Install aplikasi') }}
        </button>
    </div>
    <div class="card-body">
        <p class="text-muted">
            {{ __('Aktifkan untuk dapat kabar saat invoice dibayar, tagihan jatuh tempo, atau langganan hampir habis — langsung di HP/laptop.') }}
        </p>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-primary" data-push-toggle aria-pressed="false">
                <x-ti name="bell" /> <span data-push-label>{{ __('Aktifkan notifikasi') }}</span>
            </button>
            <span class="text-muted small" data-push-status aria-live="polite">{{ __('Memeriksa status…') }}</span>
        </div>
        <p class="text-muted small mt-2 mb-0">
            {{ __('Di iPhone/iPad, pasang dulu lewat Share → Add to Home Screen (iOS 16.4+).') }}
        </p>
    </div>
</div>
