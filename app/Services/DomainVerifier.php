<?php

namespace App\Services;

use App\Contracts\DnsResolver;
use App\Models\CustomDomain;

/**
 * Verifies a workspace custom domain against DNS. Split from the controller so
 * it can be tested with a fake resolver (no real DNS lookups in CI).
 */
class DomainVerifier
{
    public function __construct(private DnsResolver $resolver)
    {
    }

    /** @return array{verified: bool, reason: ?string} */
    public function verify(CustomDomain $domain): array
    {
        try {
            return $domain->verification_method === 'cname'
                ? $this->verifyCname($domain)
                : $this->verifyTxt($domain);
        } catch (\Throwable $e) {
            return ['verified' => false, 'reason' => 'Error DNS lookup: ' . $e->getMessage()];
        }
    }

    /** @return array{verified: bool, reason: ?string} */
    private function verifyCname(CustomDomain $domain): array
    {
        $expected = (string) config('app.cname_target', 'cname.invocely.app');

        foreach ($this->resolver->cname($domain->hostname) as $target) {
            if (str_contains(strtolower($target), strtolower($expected))) {
                return ['verified' => true, 'reason' => null];
            }
        }

        return ['verified' => false, 'reason' => "CNAME tidak menunjuk ke {$expected}"];
    }

    /** @return array{verified: bool, reason: ?string} */
    private function verifyTxt(CustomDomain $domain): array
    {
        foreach ($this->resolver->txt('_invocely-verify.' . $domain->hostname) as $value) {
            if (hash_equals((string) $domain->verification_token, $value)) {
                return ['verified' => true, 'reason' => null];
            }
        }

        return ['verified' => false, 'reason' => 'TXT record tidak ditemukan atau token tidak cocok'];
    }
}
