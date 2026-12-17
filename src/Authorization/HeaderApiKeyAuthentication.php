<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Tomaj\NetteApi\Misc\IpDetectorInterface;
use Tomaj\NetteApi\Misc\TokenRepositoryInterface;

class HeaderApiKeyAuthentication extends TokenAuthorization
{
    public function __construct(private readonly string $headerName, TokenRepositoryInterface $tokenRepository, IpDetectorInterface $ipDetector, ?IdentityResolverInterface $identityResolver = null)
    {
        parent::__construct($tokenRepository, $ipDetector, $identityResolver);
    }

    #[\Override]
    protected function readAuthorizationToken(): ?string
    {
        $headerName = 'HTTP_' . strtoupper(str_replace('-', '_', $this->headerName));
        $apiKey = $_SERVER[$headerName] ?? null;
        if (!is_string($apiKey) || !$apiKey) {
            $this->errorMessage = 'API key is not set';
            return null;
        }

        return $apiKey;
    }

    public function getHeaderName(): string
    {
        return $this->headerName;
    }
}
