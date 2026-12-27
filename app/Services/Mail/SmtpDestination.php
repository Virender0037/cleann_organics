<?php

namespace App\Services\Mail;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Decides whether the site may open an SMTP connection to a host, and to which address exactly. The settings page would
 * otherwise let whoever edits it probe the server's private network. Only mail ports, only real host names, and only if
 * EVERY address of the name is public. The caller connects to the returned address, not to the name, so a name that
 * answers differently a moment later (DNS rebinding) changes nothing.
 */
class SmtpDestination
{
    public const PORTS = [465, 587, 2525];

    private const BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
        '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/96', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    public function __construct(private HostResolver $resolver) {}

    /** @return string the public address to connect to */
    public function resolve(string $host, int $port): string
    {
        if (! in_array($port, self::PORTS, true)) {
            throw new UnsafeMailServer('Use port 465, 587 or 2525.');
        }

        $host = strtolower(rtrim(trim($host), '.'));

        if (strlen($host) > 253 || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $host)) {
            throw new UnsafeMailServer('Enter the mail server\'s name, for example smtp.hostinger.com. Numeric addresses are not accepted.');
        }

        $addresses = $this->resolver->addresses($host);

        if ($addresses === []) {
            throw new UnsafeMailServer('No server was found under that name. Check the spelling.');
        }

        foreach ($addresses as $address) {
            if (! self::isPublic($address)) {
                throw new UnsafeMailServer('That name leads to a private network address, which is not allowed.');
            }
        }

        // IPv4 first: shared hosting often has no working IPv6 route.
        usort($addresses, fn ($a, $b) => str_contains($a, ':') <=> str_contains($b, ':'));

        return $addresses[0];
    }

    public static function isPublic(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP) !== false
            && ! IpUtils::checkIp($address, array_values(array_filter(self::BLOCKED, fn ($range) => str_contains($range, ':') === str_contains($address, ':'))));
    }
}
