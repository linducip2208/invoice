<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserTwoFactorSecret;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

/**
 * Second step of login for users with TOTP 2FA enabled.
 *
 * The password step never leaves the user authenticated: `store()` on
 * AuthenticatedSessionController logs the user out and only stores the pending
 * user id in the session. This controller exchanges either a TOTP code or a
 * single-use recovery code for a real session.
 */
class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('2fa.user_id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $userId = $request->session()->get('2fa.user_id');

        if (! $userId) {
            return redirect()->route('login');
        }

        $data = $request->validate([
            'code' => ['nullable', 'digits:6', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'max:40', 'required_without:code'],
        ]);

        $user = User::find($userId);
        $tfa = $user?->twoFactorSecret;

        if (! $user || ! $tfa || ! $tfa->enabled_at) {
            $request->session()->forget(['2fa.user_id', '2fa.remember']);

            return redirect()->route('login')->withErrors(['email' => __('Sesi 2FA tidak valid. Silakan login ulang.')]);
        }

        $ok = ! empty($data['code'])
            ? (new Google2FA())->verifyKey(Crypt::decryptString($tfa->secret_encrypted), $data['code'])
            : $this->consumeRecoveryCode($tfa, (string) $data['recovery_code']);

        if (! $ok) {
            return back()->withErrors(['code' => __('Kode 2FA tidak valid.')]);
        }

        $remember = (bool) $request->session()->pull('2fa.remember', false);
        $request->session()->forget('2fa.user_id');
        $request->session()->regenerate();

        Auth::login($user, $remember);
        $user->forceFill(['two_factor_enabled' => true])->saveQuietly();
        $tfa->forceFill(['last_used_at' => now()])->saveQuietly();

        $default = $user->isSuperadmin()
            ? route('admin.dashboard', absolute: false)
            : route('dashboard', absolute: false);

        return redirect()->intended($default);
    }

    private function consumeRecoveryCode(UserTwoFactorSecret $tfa, string $input): bool
    {
        $input = strtoupper(trim($input));
        if ($input === '') {
            return false;
        }

        $remaining = [];
        $matched = false;

        foreach ((array) $tfa->recovery_codes_encrypted as $encrypted) {
            try {
                $plain = strtoupper(Crypt::decryptString($encrypted));
            } catch (\Throwable) {
                continue;
            }

            if (! $matched && hash_equals($plain, $input)) {
                $matched = true; // single use: do not keep this code
                continue;
            }

            $remaining[] = $encrypted;
        }

        if ($matched) {
            $tfa->forceFill(['recovery_codes_encrypted' => $remaining])->saveQuietly();
        }

        return $matched;
    }
}
