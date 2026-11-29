@section('title', __('Verifikasi dua langkah'))
<x-tabler.guest>
    <div class="card card-md">
        <div class="card-body">
            <h2 class="h2 text-center mb-1">{{ __('Verifikasi dua langkah') }}</h2>
            <p class="text-muted text-center mb-4">
                {{ __('Masukkan 6 digit dari aplikasi authenticator kamu.') }}
            </p>

            <form method="POST" action="{{ route('two-factor.verify') }}" autocomplete="off">
                @csrf

                <x-tabler.field :label="__('Kode 6 digit')" name="code">
                    <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6"
                        autocomplete="one-time-code" autofocus
                        class="form-control form-control-lg text-center @error('code') is-invalid @enderror">
                </x-tabler.field>

                <details class="mt-2">
                    <summary class="text-muted small" style="cursor:pointer">{{ __('Pakai recovery code') }}</summary>
                    <div class="mt-2">
                        <x-tabler.field :label="__('Recovery code')" name="recovery_code"
                            :help="__('Satu kode hanya bisa dipakai sekali.')">
                            <input type="text" id="recovery_code" name="recovery_code" autocomplete="off"
                                class="form-control font-monospace">
                        </x-tabler.field>
                    </div>
                </details>

                <div class="form-footer mt-3">
                    <button type="submit" class="btn btn-primary w-100">{{ __('Verifikasi') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="text-center text-muted mt-3">
        <a href="{{ route('login') }}">{{ __('Batal, kembali ke login') }}</a>
    </div>
</x-tabler.guest>
