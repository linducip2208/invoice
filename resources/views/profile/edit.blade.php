<x-tabler.layout :title="__('Profile')" :pretitle="__('Account')">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">{{ __('Profile Information') }}</h3></div>
                <div class="card-body">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">{{ __('Update Password') }}</h3></div>
                <div class="card-body">
                    @include('profile.partials.update-password-form')
                </div>
            </div>
            @include('profile.partials.push-settings')
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">{{ __('Two-Factor Authentication') }}</h3></div>
                <div class="card-body">
                    <p class="text-muted">{{ __('Lapisan keamanan ekstra via aplikasi authenticator.') }}</p>
                    <a href="{{ route('2fa.show') }}" class="btn btn-outline-primary"><x-ti name="key" /> {{ __('Kelola 2FA') }}</a>
                </div>
            </div>
            <div class="card card-borderless bg-red-lt mb-3">
                <div class="card-header"><h3 class="card-title text-danger">{{ __('Delete Account') }}</h3></div>
                <div class="card-body">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        </div>
    </div>
</x-tabler.layout>
