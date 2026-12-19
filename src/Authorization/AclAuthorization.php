<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Nette\Security\Authorizator;
use Nette\Security\IIdentity;
use Tomaj\NetteApi\Attribute\Authorize;

/**
 * Adds role and ACL rules to another authorization: the caller that the inner authorization lets in must pass every rule.
 *
 * The extension wraps the authorization of an endpoint in it when the endpoint has #[Authorize] or the authorize key.
 * By hand:
 *
 *     new AclAuthorization($bearer, [new Authorize(resource: 'article', privilege: 'edit')], $authorizator)
 *
 * The inner authorization refusing answers 401 with its message, and so does a caller without an identity. A caller
 * that a rule refuses answers 403, and so does one that the inner authorization refuses as forbidden
 * (AuthorizationForbiddenInterface, for example another AclAuthorization). A role rule asks for exactly that role, as
 * Nette\Security\User::isInRole() does; a parent role of the Permission passes a resource rule, not a role rule.
 * Needs nette/security.
 */
final class AclAuthorization implements IdentityAuthorizationInterface, AuthorizationForbiddenInterface
{
    private bool $allowed = false;

    private bool $forbidden = false;

    private ?Authorize $deniedRule = null;

    private ?string $errorMessage = null;

    /** @var list<Authorize> */
    private readonly array $rules;

    /**
     * @param list<Authorize> $rules
     * @param Authorizator|null $authorizator answers the rules with a resource, rules with only a role need none
     */
    public function __construct(
        private readonly IdentityAuthorizationInterface $authorization,
        array $rules,
        private readonly ?Authorizator $authorizator = null,
    ) {
        if ($rules === []) {
            throw new \InvalidArgumentException('AclAuthorization needs at least one rule. Without rules use the inner authorization alone.');
        }
        $accepted = [];
        foreach ($rules as $rule) {
            $accepted[] = self::accept($rule, $authorizator);
        }
        $this->rules = $accepted;
    }

    /**
     * The same rules on another authorization, for example the signed-in user of a test
     */
    public function withAuthorization(IdentityAuthorizationInterface $authorization): self
    {
        return new self($authorization, $this->rules, $this->authorizator);
    }

    #[\Override]
    public function authorized(): bool
    {
        $this->allowed = false;
        $this->forbidden = false;
        $this->deniedRule = null;
        $this->errorMessage = null;

        if (!$this->authorization->authorized()) {
            $this->errorMessage = $this->authorization->getErrorMessage();
            // the extension wraps the authorization of an endpoint with rules in another AclAuthorization,
            // which must not turn a 403 of the inner one into 401
            $this->forbidden = $this->authorization instanceof AuthorizationForbiddenInterface && $this->authorization->isForbidden();
            $this->deniedRule = $this->authorization instanceof self ? $this->authorization->getDeniedRule() : null;
            return false;
        }

        $identity = $this->authorization->getSecurityIdentity();
        if ($identity === null) {
            $this->errorMessage = 'Caller identity is not known';
            return false;
        }

        $roles = $identity->getRoles();
        foreach ($this->rules as $rule) {
            if (!$this->passes($rule, $roles)) {
                $this->forbidden = true;
                $this->deniedRule = $rule;
                $this->errorMessage = 'Access denied';
                return false;
            }
        }

        $this->allowed = true;
        return true;
    }

    #[\Override]
    public function isForbidden(): bool
    {
        return $this->forbidden;
    }

    /**
     * The first rule that refused the caller in the last authorized(), also when it is a rule of an inner AclAuthorization;
     * null when the caller passed, nobody was known or an inner authorization of another kind refused it
     */
    public function getDeniedRule(): ?Authorize
    {
        return $this->deniedRule;
    }

    #[\Override]
    public function getSecurityIdentity(): ?IIdentity
    {
        return $this->allowed ? $this->authorization->getSecurityIdentity() : null;
    }

    #[\Override]
    public function getIdentity(): ?string
    {
        return $this->allowed ? $this->authorization->getIdentity() : null;
    }

    #[\Override]
    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    /**
     * The authorization the rules were added to
     */
    public function getAuthorization(): IdentityAuthorizationInterface
    {
        return $this->authorization;
    }

    /**
     * @return list<Authorize>
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    /**
     * The authorization that reads the credentials: the inner one of an AclAuthorization, any other as it is.
     * For code that looks at the kind of the authorization (OpenAPI security schemes, masking of API keys in the log, the console).
     */
    public static function unwrap(ApiAuthorizationInterface $authorization): ApiAuthorizationInterface
    {
        while ($authorization instanceof self) {
            $authorization = $authorization->authorization;
        }

        return $authorization;
    }

    /**
     * The parameter type is the check: anything that is not an Authorize in the list is a TypeError here,
     * where reading its role and resource later would find nothing and let the caller in.
     */
    private static function accept(Authorize $rule, ?Authorizator $authorizator): Authorize
    {
        if ($rule->resource !== null && $authorizator === null) {
            throw new \InvalidArgumentException("AclAuthorization has a rule for the resource '{$rule->resource}' and no Nette\\Security\\Authorizator to ask. Pass the authorizator (for example a Nette\\Security\\Permission).");
        }

        return $rule;
    }

    /**
     * @param list<string> $roles
     */
    private function passes(Authorize $rule, array $roles): bool
    {
        if ($rule->role !== null && !in_array($rule->role, $roles, true)) {
            return false;
        }
        if ($rule->resource === null) {
            return true;
        }

        $authorizator = $this->authorizator;
        assert($authorizator !== null, 'accept() refuses a resource rule without an authorizator');

        return array_any($roles, static fn (string $role): bool => $authorizator->isAllowed($role, $rule->resource, $rule->privilege));
    }
}
