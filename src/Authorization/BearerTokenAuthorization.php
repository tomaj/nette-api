<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Tomaj\NetteApi\Misc\IpDetectorInterface;
use Tomaj\NetteApi\Misc\TokenRepositoryInterface;
use Tomaj\NetteApi\Params\HeaderBag;

class BearerTokenAuthorization extends TokenAuthorization
{
    private const int EXPECTED_HTTP_PARTS = 2;

    /**
     * BearerTokenAuthorization constructor.
     */
    public function __construct(TokenRepositoryInterface $tokenRepository, IpDetectorInterface $ipDetector, ?IdentityResolverInterface $identityResolver = null)
    {
        parent::__construct($tokenRepository, $ipDetector, $identityResolver);
    }

    /**
     * Read HTTP reader with authorization token
     * If everything is ok, it return token. In other situations returns false and set errorMessage.
     */
    #[\Override]
    protected function readAuthorizationToken(): ?string
    {
        // also finds the header that Apache hands over as REDIRECT_HTTP_AUTHORIZATION
        $header = HeaderBag::get('Authorization');
        if ($header === null) {
            $this->errorMessage = 'Authorization header HTTP_Authorization is not set';
            return null;
        }

        $parts = explode(' ', $header);
        if (count($parts) !== self::EXPECTED_HTTP_PARTS) {
            $this->errorMessage = 'Authorization header contains invalid structure';
            return null;
        }

        if (strtolower($parts[0]) !== 'bearer') {
            $this->errorMessage = 'Authorization header doesn\'t contain bearer token';
            return null;
        }

        return $parts[1];
    }
}
