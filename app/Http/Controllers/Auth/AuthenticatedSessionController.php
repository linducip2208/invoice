<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = $request->user();

        // 2FA gate: never keep the password step authenticated. The pending
        // user id lives in the session until the TOTP/recovery step passes.
        if ($user && $user->two_factor_enabled && $user->twoFactorSecret?->enabled_at) {
            $remember = $request->boolean('remember');

            Auth::guard('web')->logout();

            $request->session()->regenerate();
            $request->session()->put([
                '2fa.user_id' => $user->id,
                '2fa.remember' => $remember,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();

        $user = $request->user();
        $default = $user?->isSuperadmin()
            ? route('admin.dashboard', absolute: false)
            : route('dashboard', absolute: false);

        return redirect()->intended($default);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
