<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Tomaj\NetteApi\Misc\IpDetectorInterface;
use Tomaj\NetteApi\Misc\TokenRepositoryInterface;

class CookieApiKeyAuthentication extends TokenAuthorization
{
    public function __construct(private readonly string $cookieName, TokenRepositoryInterface $tokenRepository, IpDetectorInterface $ipDetector, ?IdentityResolverInterface $identityResolver = null)
    {
        parent::__construct($tokenRepository, $ipDetector, $identityResolver);
    }

    #[\Override]
    protected function readAuthorizationToken(): ?string
    {
        $apiKey = $_COOKIE[$this->cookieName] ?? null;
        if (!is_string($apiKey) || !$apiKey) {
            $this->errorMessage = 'API key is not set';
            return null;
        }

        return $apiKey;
    }

    public function getCookieName(): string
    {
        return $this->cookieName;
    }
}
