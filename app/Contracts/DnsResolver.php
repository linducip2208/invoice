<?php

namespace App\Contracts;

interface DnsResolver
{
    /** @return list<string> CNAME targets for the host */
    public function cname(string $host): array;

    /** @return list<string> TXT values for the host */
    public function txt(string $host): array;
}
