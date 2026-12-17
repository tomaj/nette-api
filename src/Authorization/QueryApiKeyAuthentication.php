<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Tomaj\NetteApi\Misc\IpDetectorInterface;
use Tomaj\NetteApi\Misc\TokenRepositoryInterface;

class QueryApiKeyAuthentication extends TokenAuthorization
{
    public function __construct(private readonly string $queryParamName, TokenRepositoryInterface $tokenRepository, IpDetectorInterface $ipDetector, ?IdentityResolverInterface $identityResolver = null)
    {
        parent::__construct($tokenRepository, $ipDetector, $identityResolver);
    }

    #[\Override]
    protected function readAuthorizationToken(): ?string
    {
        $apiKey = $_GET[$this->queryParamName] ?? null;
        if (!is_string($apiKey) || !$apiKey) {
            $this->errorMessage = 'API key is not set';
            return null;
        }

        return $apiKey;
    }

    public function getQueryParamName(): string
    {
        return $this->queryParamName;
    }
}
