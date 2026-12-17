<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\DI\Container;
use Nette\Utils\Json;
use Nette\Utils\JsonException;
use PHPUnit\Framework\Assert;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Misc\TypeHelper;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\OpenApi\PathBuilder;
use Tomaj\NetteApi\OpenApi\ResponseBuilder;
use Tomaj\NetteApi\OpenApi\SpecBuilder;
use Tomaj\NetteApi\OpenApi\SpecBuilderInterface;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Validation\JsonSchemaValidator;

/**
 * The answer to a request of ApiTester. The assertions are PHPUnit assertions and return the response, so they chain.
 * A failed one says which request it was and what came back.
 */
final readonly class TestResponse
{
    private const int BODY_SHOWN = 2000;

    private const int OK = 200;

    private const int BAD_REQUEST = 400;

    private const int TOO_MANY_REQUESTS = 429;

    /**
     * @internal made by ApiTester
     * @param array<array-key, list<string>> $headers
     */
    public function __construct(
        private string $request,
        private int $status,
        private array $headers,
        private string $body,
        private RecordingErrorHandler $errorHandler,
        private ?Api $api,
        private Container $container,
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * The first value of the header, the name in any case
     */
    public function header(string $name): ?string
    {
        return $this->headerValues($name)[0] ?? null;
    }

    /**
     * @return array<array-key, list<string>>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * The decoded body, objects as arrays
     */
    public function json(): mixed
    {
        return $this->decode(true);
    }

    public function assertStatus(int $status): self
    {
        Assert::assertSame($status, $this->status, $this->message("Expected status $status."));
        return $this;
    }

    public function assertOk(): self
    {
        return $this->assertStatus(self::OK);
    }

    /**
     * The body is JSON with at least these members: objects may have more, lists must have the same items
     *
     * @param array<array-key, mixed> $expected without it only that the body is JSON
     */
    public function assertJson(array $expected = []): self
    {
        $actual = $this->decode(true);
        if ($expected !== []) {
            Assert::assertIsArray($actual, $this->message('Expected a JSON object or array.'));
            Assert::assertSame($expected, self::subset($expected, $actual), $this->message('The JSON body does not contain the expected values.'));
        }
        return $this;
    }

    /**
     * @param string $path keys and list indexes joined with dots, for example 'data.items.0.id'
     */
    public function assertJsonPath(string $path, mixed $expected): self
    {
        Assert::assertSame($expected, $this->value($path), $this->message("Unexpected value at JSON path '$path'."));
        return $this;
    }

    /**
     * @param string|null $path the list or object to count, the whole body without it
     */
    public function assertJsonCount(int $count, ?string $path = null): self
    {
        $value = $path === null ? $this->decode(true) : $this->value($path);
        $where = $path === null ? 'the JSON body' : "JSON path '$path'";
        Assert::assertIsArray($value, $this->message("Expected a list or an object at $where."));
        Assert::assertCount($count, $value, $this->message("Expected $count items at $where."));
        return $this;
    }

    /**
     * @param string|null $value without it only that the response has the header
     */
    public function assertHeader(string $name, ?string $value = null): self
    {
        $values = $this->headerValues($name);
        Assert::assertNotSame([], $values, $this->message("Expected the header $name."));
        if ($value !== null) {
            $line = implode(', ', $values);
            Assert::assertSame($value, in_array($value, $values, true) ? $value : $line, $this->message("Unexpected value of the header $name."));
        }
        return $this;
    }

    /**
     * An RFC 9457 problem details response; pass what else it must say
     */
    public function assertProblem(?int $status = null, ?string $type = null, ?string $title = null, ?string $detail = null): self
    {
        Assert::assertStringStartsWith('application/problem+json', (string) $this->header('Content-Type'), $this->message('Expected problem details (application/problem+json).'));
        $problem = $this->decode(true);
        Assert::assertIsArray($problem, $this->message('Expected a JSON object.'));
        Assert::assertSame($this->status, $problem['status'] ?? null, $this->message('The status of the problem differs from the status of the response.'));
        if ($status !== null) {
            $this->assertStatus($status);
        }
        foreach (['type' => $type, 'title' => $title, 'detail' => $detail] as $member => $expected) {
            if ($expected !== null) {
                Assert::assertSame($expected, $problem[$member] ?? null, $this->message("Unexpected '$member' of the problem."));
            }
        }
        return $this;
    }

    /**
     * 429 Too Many Requests, and with $retryAfter that Retry-After header
     */
    public function assertRateLimited(?int $retryAfter = null): self
    {
        $this->assertStatus(self::TOO_MANY_REQUESTS);
        if ($retryAfter !== null) {
            $this->assertHeader('Retry-After', (string) $retryAfter);
        }
        return $this;
    }

    /**
     * 400 because of this param, whatever the error format and also with the error details off
     *
     * @param string $field the param key, or the path of a typed field such as 'items[0].sku'
     */
    public function assertValidationError(string $field): self
    {
        $this->assertStatus(self::BAD_REQUEST);
        $fields = array_map(strval(...), array_keys($this->errorHandler->inputErrors()));
        Assert::assertContains($field, $fields, $this->message(
            "Expected a validation error of '$field'. " . ($fields === [] ? 'No param was refused.' : 'Refused: ' . Json::encode($this->errorHandler->inputErrors())),
        ));
        return $this;
    }

    /**
     * @param string|array<array-key, mixed>|JsonOutput $schema a JSON schema (as a string or an array), a JsonOutput,
     *                                                  or a class with the schema in its SCHEMA constant
     */
    public function assertJsonMatchesSchema(string|array|JsonOutput $schema): self
    {
        $this->assertSchema(self::schema($schema), 'The JSON body does not match the schema.');
        return $this;
    }

    /**
     * The response is one that the OpenAPI spec of the endpoint documents: its status, its media type and the schema of its body.
     * The spec is built like OpenApiHandler builds it, with the SpecBuilderInterface service when the container has one.
     */
    public function assertMatchesOpenApi(): self
    {
        $api = $this->api;
        if ($api === null || $api->getHandler() instanceof DefaultHandler) {
            Assert::fail($this->message('No endpoint answers this request, so there is no spec to compare with.'));
        }
        $spec = $this->spec($api);
        $operation = self::at($spec, ['paths', '/endpoint', strtolower($api->getEndpoint()->getMethod())]);
        Assert::assertIsArray($operation, $this->message('The OpenAPI spec documents no operation for this request.'));
        $responses = self::at($operation, ['responses']);
        $responses = is_array($responses) ? $responses : [];
        $documented = $responses[$this->status] ?? $responses['default'] ?? null;
        Assert::assertIsArray($documented, $this->message(sprintf(
            'The OpenAPI spec documents no response %d, only %s. Add an output for it to outputs() of the handler.',
            $this->status,
            implode(', ', array_keys($responses)),
        )));

        $content = $documented['content'] ?? null;
        // a response documented without content, such as a redirect, says nothing about its body
        if (!is_array($content) || $content === []) {
            return $this;
        }
        $mediaType = self::mediaType((string) $this->header('Content-Type'));
        $types = [];
        foreach ($content as $type => $media) {
            $types[self::mediaType((string) $type)] = $media;
        }
        Assert::assertArrayHasKey($mediaType, $types, $this->message(sprintf(
            'The OpenAPI spec documents this response as %s, not %s.',
            implode(', ', array_keys($types)),
            $mediaType === '' ? 'without a Content-Type' : $mediaType,
        )));

        $schema = self::at($types[$mediaType], ['schema']);
        if (is_array($schema)) {
            $this->assertSchema(
                Json::encode(['allOf' => [self::jsonSchema($schema)], 'components' => self::jsonSchema(self::at($spec, ['components']) ?? [])]),
                'The body does not match the schema of the OpenAPI spec.',
            );
        }
        return $this;
    }

    /**
     * @return array<array-key, mixed> the spec of this endpoint alone, at the path /endpoint
     */
    private function spec(Api $api): array
    {
        $services = $this->container->findByType(SpecBuilderInterface::class);
        $builder = $services === [] ? null : $this->container->getByType(SpecBuilderInterface::class);
        $builder ??= new SpecBuilder(new PathBuilder(responseBuilder: new ResponseBuilder(
            problemDetails: $this->errorHandler->errorHandler() instanceof ProblemDetailsErrorHandler,
        )));
        // the paths of the spec are links of the router, one endpoint needs none to be found again
        $link = new class extends ApiLink {
            public function __construct()
            {
            }

            #[\Override]
            public function link(EndpointInterface $endpoint, array $params = []): string
            {
                return '/endpoint';
            }
        };

        return $builder->build([$api], $api->getEndpoint()->getVersion(), 'http://localhost', $link);
    }

    private function assertSchema(string $schema, string $message): void
    {
        $result = new JsonSchemaValidator()->validate($this->decode(false), $schema);
        Assert::assertTrue($result->isOk(), $this->message($message . ' ' . implode('; ', TypeHelper::toStringList($result->getErrors()))));
    }

    /**
     * @param string|array<array-key, mixed>|JsonOutput $schema
     */
    private static function schema(string|array|JsonOutput $schema): string
    {
        if ($schema instanceof JsonOutput) {
            return $schema->getSchema();
        }
        if (is_array($schema)) {
            return Json::encode($schema);
        }
        if (class_exists($schema)) {
            $constant = defined("$schema::SCHEMA") ? constant("$schema::SCHEMA") : null;
            if (!is_string($constant)) {
                throw new \InvalidArgumentException("assertJsonMatchesSchema($schema::class): the class needs a public const SCHEMA with the JSON schema as a string.");
            }
            $schema = $constant;
        }
        JsonSchemaValidator::checkSchema($schema, 'assertJsonMatchesSchema()');
        return $schema;
    }

    /**
     * OpenAPI 3.0 writes a nullable value as nullable: true, which JSON schema does not know
     */
    private static function jsonSchema(mixed $schema): mixed
    {
        if (!is_array($schema)) {
            return $schema;
        }
        $nullable = ($schema['nullable'] ?? null) === true;
        $schema = array_map(self::jsonSchema(...), $schema);
        // an empty properties section would be encoded as a JSON list, not an object
        if (($schema['properties'] ?? null) === []) {
            unset($schema['properties']);
        }
        // the oldest supported json-schema release rejects the valid reference about:blank of problem details
        if (($schema['format'] ?? null) === 'uri-reference') {
            unset($schema['format']);
        }

        return $nullable ? ['anyOf' => [$schema, ['type' => 'null']]] : $schema;
    }

    /**
     * @param list<string> $keys
     */
    private static function at(mixed $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }
        return $data;
    }

    private static function mediaType(string $contentType): string
    {
        return strtolower(trim(explode(';', $contentType)[0]));
    }

    private function value(string $path): mixed
    {
        $value = $this->decode(true);
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                Assert::fail($this->message("The JSON body has no value at path '$path'."));
            }
            $value = $value[$key];
        }
        return $value;
    }

    private function decode(bool $asArrays): mixed
    {
        try {
            return Json::decode($this->body, forceArrays: $asArrays);
        } catch (JsonException $exception) {
            Assert::fail($this->message('The body is not JSON: ' . $exception->getMessage() . '.'));
        }
    }

    /**
     * The expected members with the values the actual data has for them, so a comparison shows only what differs
     *
     * @param array<array-key, mixed> $expected
     * @param array<array-key, mixed> $actual
     * @return array<array-key, mixed>
     */
    private static function subset(array $expected, array $actual): array
    {
        if (array_is_list($expected) && count($expected) !== count($actual)) {
            return $actual;
        }
        $result = [];
        foreach (array_intersect_key($expected, $actual) as $key => $value) {
            $result[$key] = is_array($value) && is_array($actual[$key]) ? self::subset($value, $actual[$key]) : $actual[$key];
        }
        return $result;
    }

    /**
     * @return list<string>
     */
    private function headerValues(string $name): array
    {
        foreach ($this->headers as $header => $values) {
            // PHP turns a header name of digits only into an int key
            if (strcasecmp((string) $header, $name) === 0) {
                return $values;
            }
        }
        return [];
    }

    private function message(string $reason): string
    {
        $body = strlen($this->body) > self::BODY_SHOWN ? substr($this->body, 0, self::BODY_SHOWN) . '...' : $this->body;
        $message = "$reason\n{$this->request} answered {$this->status}: " . ($body === '' ? '(empty body)' : $body);
        $exception = $this->errorHandler->exception();
        if ($exception !== null) {
            $message .= sprintf("\n%s: %s at %s:%d", $exception::class, $exception->getMessage(), $exception->getFile(), $exception->getLine());
        }
        return $message;
    }
}
