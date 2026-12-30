<?php

declare(strict_types=1);

namespace App;

use Tomaj\NetteApi\Misc\IpDetectorInterface;

/**
 * Uses only the address of the TCP connection.
 *
 * The example allows releases older than 3.8.0, whose bundled Tomaj\NetteApi\Misc\IpDetector
 * trusts the Client-IP and X-Forwarded-For headers that any client can send.
 */
final class RemoteAddrIpDetector implements IpDetectorInterface
{
    public function getRequestIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'cli';
    }
}
