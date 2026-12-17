<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;
use Nette\Utils\Json;

/**
 * A request being put together. Every method returns a new request, so one with a token can be reused.
 */
final class TestRequest
{
    /** @var array<string, array{string, string}> name and value by the lower-case name */
    private array $headers = [];

    /** @var array<array-key, mixed> */
    private array $query = [];

    /** @var array<string, string> */
    private array $cookies = [];

    private ?string $body = null;

    /** @var array<array-key, mixed>|null */
    private ?array $form = null;

    /** @var list<array{field: string, path: string, name: string, contentType: string}> */
    private array $files = [];

    private string $ip = '127.0.0.1';

    /** @var array{id: string, identity: ?IIdentity}|null */
    private ?array $user = null;

    /**
     * @internal made by ApiTester::get() and the other methods
     */
    public function __construct(
        private readonly ApiTester $tester,
        private readonly string $method,
        private readonly string $path,
    ) {
    }

    public function withHeader(string $name, string $value): self
    {
        $request = clone $this;
        $request->headers[strtolower($name)] = [$name, $value];
        return $request;
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        $request = $this;
        foreach ($headers as $name => $value) {
            // PHP turns a header name of digits only into an int key
            $request = $request->withHeader((string) $name, $value);
        }
        return $request;
    }

    /**
     * Authorization: Bearer <token>
     */
    public function withToken(string $token): self
    {
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function withBasicAuth(string $user, string $password): self
    {
        return $this->withHeader('Authorization', 'Basic ' . base64_encode($user . ':' . $password));
    }

    /**
     * Added to the query string of the path, the values arrive as strings like from a client
     *
     * @param array<array-key, mixed> $query
     */
    public function withQuery(array $query): self
    {
        $request = clone $this;
        $request->query = array_replace($request->query, $query);
        return $request;
    }

    public function withCookie(string $name, string $value): self
    {
        $request = clone $this;
        $request->cookies[$name] = $value;
        return $request;
    }

    /**
     * The address of the client, 127.0.0.1 without this
     */
    public function withIp(string $ip): self
    {
        $request = clone $this;
        $request->ip = $ip;
        return $request;
    }

    public function withBody(string $body, string $contentType): self
    {
        $request = $this->withHeader('Content-Type', $contentType);
        $request->body = $body;
        $request->form = null;
        return $request;
    }

    /**
     * @param array<array-key, mixed>|object $data
     */
    public function withJson(array|object $data): self
    {
        return $this->withBody(Json::encode($data), 'application/json');
    }

    /**
     * The fields of a form, sent as application/x-www-form-urlencoded, or with the files as multipart/form-data
     *
     * @param array<array-key, mixed> $fields
     */
    public function withForm(array $fields): self
    {
        $request = clone $this;
        $request->form = array_replace($request->form ?? [], $fields);
        $request->body = null;
        return $request;
    }

    /**
     * Uploads a copy of the file, so a handler that moves it leaves the original. A field ending with [] takes more files.
     */
    public function withFile(string $field, string $path, ?string $name = null, ?string $contentType = null): self
    {
        if (!is_file($path)) {
            throw new \InvalidArgumentException("withFile('$field'): there is no file '$path'.");
        }
        $request = clone $this;
        $request->files[] = [
            'field' => $field,
            'path' => $path,
            'name' => $name ?? basename($path),
            'contentType' => $contentType ?? (mime_content_type($path) ?: 'application/octet-stream'),
        ];
        $request->body = null;
        return $request;
    }

    /**
     * Sends the request as this user: the credentials are not checked, whatever the authorization of the endpoint is.
     * The role and ACL rules of the endpoint are checked, and a rate limit keyed by identity counts by the id.
     * An endpoint without authorization stays without a user.
     *
     * @param IIdentity|int|string $user an identity, or the id of one
     * @param list<string> $roles roles of the identity made from an id
     */
    public function asUser(IIdentity|int|string $user, array $roles = []): self
    {
        $request = clone $this;
        if ($user instanceof IIdentity) {
            if ($roles !== []) {
                throw new \InvalidArgumentException('asUser() takes the roles from the identity. Pass the roles with an id, or give the identity its roles.');
            }
            $request->user = ['id' => (string) $user->getId(), 'identity' => $user];
            return $request;
        }
        if (!class_exists(SimpleIdentity::class)) {
            if ($roles !== []) {
                throw new \LogicException("asUser() with roles needs nette/security. Run 'composer require --dev nette/security'.");
            }
            $request->user = ['id' => (string) $user, 'identity' => null];
            return $request;
        }
        $request->user = ['id' => (string) $user, 'identity' => new SimpleIdentity($user, $roles)];
        return $request;
    }

    /**
     * Runs the request through ApiPresenter in this process
     */
    public function send(): TestResponse
    {
        return $this->tester->send($this);
    }

    /** @internal */
    public function method(): string
    {
        return $this->method;
    }

    /** @internal the path without the query string */
    public function path(): string
    {
        return $this->split()[0];
    }

    /**
     * @internal the query of the path and of withQuery() as PHP reads it from a query string
     * @return array<array-key, mixed>
     */
    public function query(): array
    {
        parse_str($this->split()[1], $query);
        parse_str(http_build_query(array_replace($query, $this->query)), $query);
        return $query;
    }

    /**
     * @internal
     * @return array<array-key, array{string, string}> name and value by the lower-case name
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * @internal
     * @return array<string, string>
     */
    public function cookies(): array
    {
        return $this->cookies;
    }

    /** @internal */
    public function body(): ?string
    {
        return $this->body;
    }

    /**
     * @internal
     * @return array<array-key, mixed>|null
     */
    public function form(): ?array
    {
        return $this->form;
    }

    /**
     * @internal
     * @return list<array{field: string, path: string, name: string, contentType: string}>
     */
    public function files(): array
    {
        return $this->files;
    }

    /** @internal */
    public function ip(): string
    {
        return $this->ip;
    }

    /**
     * @internal
     * @return array{id: string, identity: ?IIdentity}|null
     */
    public function user(): ?array
    {
        return $this->user;
    }

    /**
     * @return array{string, string} the path and the query string, which may hold a question mark of its own
     */
    private function split(): array
    {
        $parts = explode('?', $this->path, 2);
        return [$parts[0], $parts[1] ?? ''];
    }
}
