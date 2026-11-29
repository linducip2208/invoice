<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\CustomDomain;
use App\Services\DomainVerifier;
use Illuminate\Http\Request;

class CustomDomainController extends Controller
{
    public function show()
    {
        $domain = CustomDomain::first();

        return view('settings.custom-domain', compact('domain'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'hostname' => ['required', 'regex:/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i', 'max:253'],
            'verification_method' => 'required|in:cname,txt',
        ]);

        $existing = CustomDomain::withoutGlobalScope('workspace')
            ->where('hostname', strtolower($validated['hostname']))->first();

        if ($existing) {
            return back()->withErrors(['hostname' => 'Domain ini sudah dipakai.'])->withInput();
        }

        // Satu domain per workspace.
        CustomDomain::query()->delete();

        CustomDomain::create([
            'hostname' => strtolower($validated['hostname']),
            'verification_method' => $validated['verification_method'],
            'status' => 'pending',
        ]);

        return back()->with('success', 'Domain ditambahkan. Setup DNS lalu klik Verify.');
    }

    public function verify(Request $request, DomainVerifier $verifier)
    {
        $domain = CustomDomain::firstOrFail();
        $result = $verifier->verify($domain);

        $domain->update([
            'last_check_at' => now(),
            'status' => $result['verified'] ? 'verified' : 'failed',
            'verified_at' => $result['verified'] ? now() : null,
        ]);

        return back()->with(
            $result['verified'] ? 'success' : 'error',
            $result['verified']
                ? "Domain {$domain->hostname} terverifikasi."
                : "Verifikasi gagal: {$result['reason']}"
        );
    }

    public function destroy()
    {
        CustomDomain::query()->delete();

        return back()->with('success', 'Custom domain dihapus.');
    }
}
