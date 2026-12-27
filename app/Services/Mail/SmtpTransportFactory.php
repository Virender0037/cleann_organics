<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/** Builds the SMTP connection for the settings saved in admin: encrypted, certificate checked, to the checked address. */
class SmtpTransportFactory
{
    public function __construct(private SmtpDestination $destination) {}

    public function make(string $host, int $port, string $username, string $password, float $timeout = 15): EsmtpTransport
    {
        $address = $this->destination->resolve($host, $port);
        $transport = new EsmtpTransport(str_contains($address, ':') ? '['.$address.']' : $address, $port, $port === 465);
        $transport->setRequireTls(true); // never fall back to an unencrypted connection
        $transport->setUsername($username);
        $transport->setPassword($password);

        /** @var SocketStream $stream */
        $stream = $transport->getStream();
        $stream->setTimeout($timeout);
        $stream->setStreamOptions(['ssl' => [
            'peer_name' => strtolower(rtrim(trim($host), '.')), // we connect to a number, but the certificate must be for the name
            'SNI_enabled' => true,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
        ]]);

        return $transport;
    }

    /** Signs in and disconnects. Throws when anything is wrong; sends nothing. */
    public function signIn(string $host, int $port, string $username, string $password): void
    {
        $transport = $this->make($host, $port, $username, $password, 10);
        $transport->start();
        $transport->stop();
    }
}
