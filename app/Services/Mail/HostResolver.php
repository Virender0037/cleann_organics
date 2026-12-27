<?php

namespace App\Services\Mail;

/** DNS lookups for SmtpDestination, separate so tests never depend on the network. */
class HostResolver
{
    /** @return list<string> every IPv4 and IPv6 address of a name */
    public function addresses(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records)));
    }
}
