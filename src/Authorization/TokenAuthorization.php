<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Nette\Security\IIdentity;
use Tomaj\NetteApi\Exception\InvalidTokenException;
use Tomaj\NetteApi\Misc\IpDetectorInterface;
use Tomaj\NetteApi\Misc\TokenRepositoryInterface;

abstract class TokenAuthorization implements IdentityAuthorizationInterface
{
    protected TokenRepositoryInterface $tokenRepository;

    protected ?string $errorMessage = null;

    protected IpDetectorInterface $ipDetector;

    private ?string $identity = null;

    private ?IIdentity $securityIdentity = null;

    /**
     * @param IdentityResolverInterface|null $identityResolver finds the Nette Security identity of an accepted token, for role and ACL rules
     */
    public function __construct(TokenRepositoryInterface $tokenRepository, IpDetectorInterface $ipDetector, private readonly ?IdentityResolverInterface $identityResolver = null)
    {
        $this->tokenRepository = $tokenRepository;
        $this->ipDetector = $ipDetector;
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function authorized(): bool
    {
        $this->identity = null;
        $this->securityIdentity = null;
        $token = $this->readAuthorizationToken();
        if ($token === null) {
            return false;
        }

        try {
            $result = $this->tokenRepository->validToken($token);
        } catch (InvalidTokenException $e) {
            $this->errorMessage = $e->getMessage();
            return false;
        }
        if (!$result) {
            $this->errorMessage = 'Token doesn\'t exists or isn\'t active';
            return false;
        }

        if (!$this->isValidIp($this->tokenRepository->ipRestrictions($token))) {
            $this->errorMessage = 'Invalid IP';
            return false;
        }

        $this->securityIdentity = $this->identityResolver?->resolveIdentity($token);
        $this->identity = $token;
        return true;
    }

    /**
     * The token of the last successful authorized()
     */
    #[\Override]
    public function getIdentity(): ?string
    {
        return $this->identity;
    }

    /**
     * The identity the resolver found for the token of the last successful authorized(), null without a resolver
     */
    #[\Override]
    public function getSecurityIdentity(): ?IIdentity
    {
        return $this->securityIdentity;
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    /**
     * Check if actual IP from detector satisfies @ipRestristions
     * $ipRestrictions should contains multiple formats:
     *   '*'                  - accessible from anywhare
     *   '127.0.0.1'          - accessible from single IP
     *   '127.0.0.1,127.0.02' - accessible from multiple IP, separator could be new line or space
     *   '127.0.0.1/32'       - accessible from ip range
     *   null                 - disabled access
     */
    private function isValidIp(?string $ipRestrictions): bool
    {
        if ($ipRestrictions === null) {
            return false;
        }

        if ($ipRestrictions === '*' || $ipRestrictions === '') {
            return true;
        }

        $ip = $this->ipDetector->getRequestIp();

        $ipWhiteList = str_replace([',', ' ', "\n"], '#', $ipRestrictions);
        $ipWhiteList = explode('#', $ipWhiteList);
        foreach ($ipWhiteList as $whiteIp) {
            if ($whiteIp === $ip) {
                return true;
            }

            if (str_contains($whiteIp, '/')) {
                return $this->ipInRange($ip, $whiteIp);
            }
        }

        return false;
    }

    /**
     * Check if IP is in $range
     *
     * @param string $ip     this ip will be verified
     * @param string $range  is in IP/CIDR format eg 127.0.0.1/24
     */
    private function ipInRange(string $ip, string $range): bool
    {
        [$range, $netmask] = explode('/', $range, 2);
        $range_decimal = ip2long($range);
        $ipDecimal = ip2long($ip);
        $wildcard_decimal = 2 ** (32 - (int)$netmask) - 1;
        $netmask_decimal = ~ $wildcard_decimal;
        return (($ipDecimal & $netmask_decimal) === ($range_decimal & $netmask_decimal));
    }

    abstract protected function readAuthorizationToken(): ?string;
}
