<?php

namespace App\Services;

use App\Contracts\DnsResolver;

class SystemDnsResolver implements DnsResolver
{
    public function cname(string $host): array
    {
        $records = @dns_get_record($host, DNS_CNAME) ?: [];

        return array_values(array_filter(array_map(
            fn (array $record) => isset($record['target']) ? rtrim((string) $record['target'], '.') : null,
            $records
        )));
    }

    public function txt(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT) ?: [];

        return array_values(array_filter(array_map(
            fn (array $record) => isset($record['txt']) ? trim((string) $record['txt'], '"') : null,
            $records
        )));
    }
}
