<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Attribute;

/**
 * A rule the caller of all endpoints of the handler class must pass, checked with the roles of the Nette Security identity
 * that the authorization of the endpoint found. Repeatable, every rule must pass; rules on a parent class apply too.
 *
 *     #[Authorize(role: 'admin')]                            the caller has the role
 *     #[Authorize(resource: 'article', privilege: 'edit')]   Nette\Security\Authorizator allows it to one of the caller's roles
 *     #[Authorize(resource: 'article')]                      the same for every privilege of the resource
 *     #[Authorize(role: 'editor', resource: 'article')]      both in one rule
 *
 * Nobody known answers 401, a known caller that a rule refuses answers 403. In neon the same rule is the authorize key
 * of an endpoint. Needs nette/security.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class Authorize
{
    public function __construct(
        public ?string $role = null,
        public ?string $resource = null,
        public ?string $privilege = null,
    ) {
        if ($role === null && $resource === null) {
            throw new \InvalidArgumentException('An authorization rule needs a role or a resource' . ($privilege === null ? '.' : sprintf(", the privilege '%s' alone says nothing.", $privilege)));
        }
        foreach (['role' => $role, 'resource' => $resource, 'privilege' => $privilege] as $name => $value) {
            if ($value === '') {
                throw new \InvalidArgumentException(sprintf('An authorization rule has an empty %s. Leave it out or name it.', $name));
            }
        }
        if ($privilege !== null && $resource === null) {
            throw new \InvalidArgumentException(sprintf("An authorization rule has the privilege '%s' and no resource, and a privilege belongs to a resource.", $privilege));
        }
    }

    /**
     * The rules of a class and of its parent classes, the rules of the class first
     *
     * @param class-string $class
     * @return list<self>
     */
    public static function ofClass(string $class): array
    {
        $rules = [];
        for ($reflection = new \ReflectionClass($class); $reflection !== false; $reflection = $reflection->getParentClass()) {
            foreach ($reflection->getAttributes(self::class) as $attribute) {
                $rules[] = $attribute->newInstance();
            }
        }

        return $rules;
    }

    /**
     * The rule as it is written in the OpenAPI x-acl extension, without the parts it leaves out
     *
     * @return array{role?: string, resource?: string, privilege?: string}
     */
    public function toArray(): array
    {
        return array_filter(['role' => $this->role, 'resource' => $this->resource, 'privilege' => $this->privilege], static fn (?string $value): bool => $value !== null);
    }
}
