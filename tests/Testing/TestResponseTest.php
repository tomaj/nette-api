<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\TextApiResponse;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Nette\DI\Container;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\RateLimit\FixedWindowLimiter;
use Tomaj\NetteApi\RateLimit\Key\IpKey;
use Tomaj\NetteApi\Testing\FrozenClock;
use Tomaj\NetteApi\Testing\InMemoryRateLimitStorage;
use Tomaj\NetteApi\Test\Testing\Fixtures\ArticleHandler;
use Tomaj\NetteApi\Test\Testing\Fixtures\FixedResponseHandler;
use Tomaj\NetteApi\Testing\ApiTester;
use Tomaj\NetteApi\Testing\TestResponse;
use Tracy\Debugger;

/**
 * Issue #199: every assertion passes on a match and fails with a message that says what came back
 */
final class TestResponseTest extends TestCase
{
    public function testAccessorsOfTheAnswer(): void
    {
        $response = $this->send('id=1');

        $this->assertSame(200, $response->status());
        $this->assertSame('{"id":1,"title":"Hello","user":null}', $response->body());
        $this->assertSame(['id' => 1, 'title' => 'Hello', 'user' => null], $response->json());
        $this->assertSame('application/json; charset=utf-8', $response->header('content-type'));
        $this->assertNull($response->header('X-Nothing'));
        $this->assertSame(['application/json; charset=utf-8'], $response->headers()['Content-Type']);
    }

    /**
     * @return iterable<string, array{string, string, list<mixed>}>
     */
    public static function passing(): iterable
    {
        yield 'status' => ['id=1', 'assertStatus', [200]];
        yield 'ok' => ['id=1', 'assertOk', []];
        yield 'any JSON' => ['id=1', 'assertJson', []];
        yield 'a part of the JSON' => ['id=1', 'assertJson', [['title' => 'Hello', 'id' => 1]]];
        yield 'a null member' => ['id=1', 'assertJson', [['user' => null]]];
        yield 'a path' => ['id=1', 'assertJsonPath', ['id', 1]];
        yield 'a path to null' => ['id=2', 'assertJsonPath', ['title', null]];
        yield 'a path through objects' => ['id=author', 'assertJsonPath', ['author.name', 'Ada']];
        yield 'a count' => ['id=1', 'assertJsonCount', [3]];
        yield 'a count at a path' => ['id=author', 'assertJsonCount', [0, 'tags']];
        yield 'a header' => ['id=1', 'assertHeader', ['content-TYPE']];
        yield 'a header value' => ['id=1', 'assertHeader', ['Content-Type', 'application/json; charset=utf-8']];
        yield 'a validation error' => ['', 'assertValidationError', ['id']];
        yield 'a schema' => ['id=1', 'assertJsonMatchesSchema', [ArticleHandler::SCHEMA]];
        yield 'a schema as an array' => ['id=1', 'assertJsonMatchesSchema', [['type' => 'object', 'required' => ['id']]]];
        yield 'a schema of a class' => ['id=1', 'assertJsonMatchesSchema', [ArticleHandler::class]];
        yield 'the spec' => ['id=1', 'assertMatchesOpenApi', []];
        yield 'the spec with null' => ['id=2', 'assertMatchesOpenApi', []];
        yield 'the spec with a referenced schema' => ['id=author', 'assertMatchesOpenApi', []];
        yield 'a documented response without a body' => ['id=moved', 'assertMatchesOpenApi', []];
        yield 'the spec of an error' => ['', 'assertMatchesOpenApi', []];
    }

    /**
     * @param list<mixed> $arguments
     */
    #[DataProvider('passing')]
    public function testAssertionPasses(string $query, string $assertion, array $arguments): void
    {
        $response = $this->send($query);

        $this->assertSame($response, $response->$assertion(...$arguments));
    }

    /**
     * @return iterable<string, array{string, string, list<mixed>, string}>
     */
    public static function failing(): iterable
    {
        yield 'status' => ['id=1', 'assertStatus', [201], "Expected status 201.\nGET /v1/article?id=1 answered 200: {\"id\":1"];
        yield 'ok' => ['', 'assertOk', [], "Expected status 200.\nGET /v1/article answered 400: {\"status\":\"error\""];
        yield 'not JSON' => ['id=moved', 'assertJson', [], 'The body is not JSON: Syntax error'];
        yield 'another value' => ['id=1', 'assertJson', [['id' => 2]], 'The JSON body does not contain the expected values.'];
        yield 'a missing member' => ['id=1', 'assertJson', [['missing' => null]], 'The JSON body does not contain the expected values.'];
        yield 'a path with another value' => ['id=1', 'assertJsonPath', ['id', '1'], "Unexpected value at JSON path 'id'."];
        yield 'a missing path' => ['id=1', 'assertJsonPath', ['data.id', 1], "The JSON body has no value at path 'data.id'."];
        yield 'another count' => ['id=1', 'assertJsonCount', [2], 'Expected 2 items at the JSON body.'];
        yield 'a count of a value' => ['id=1', 'assertJsonCount', [1, 'id'], "Expected a list or an object at JSON path 'id'."];
        yield 'a missing header' => ['id=1', 'assertHeader', ['X-Nothing'], 'Expected the header X-Nothing.'];
        yield 'another header value' => ['id=1', 'assertHeader', ['Content-Type', 'text/plain'], 'Unexpected value of the header Content-Type.'];
        yield 'no problem details' => ['', 'assertProblem', [], 'Expected problem details (application/problem+json).'];
        yield 'not rate limited' => ['id=1', 'assertRateLimited', [], 'Expected status 429.'];
        yield 'no validation error' => ['id=1', 'assertValidationError', ['id'], 'Expected status 400.'];
        yield 'another validation error' => ['', 'assertValidationError', ['name'], "Expected a validation error of 'name'. Refused: {\"id\":[\"Field is required\"]}"];
        yield 'another schema' => ['id=1', 'assertJsonMatchesSchema', [['type' => 'object', 'required' => ['name']]], 'The JSON body does not match the schema. [Property name] The property name is required'];
        yield 'an exception' => ['id=boom', 'assertOk', [], 'RuntimeException: the database is gone at '];
        yield 'a response outside the outputs' => ['id=wrong', 'assertOk', [], "UnexpectedValueException: The response matches no output of the handler: [[\"[Property title] The property title is required\",\"[Property id] String value found, but an integer is required\"],[\"Response code doesn't match\"],[]] at "];
    }

    /**
     * @param list<mixed> $arguments
     */
    #[DataProvider('failing')]
    public function testAssertionFailsAndSaysWhy(string $query, string $assertion, array $arguments, string $message): void
    {
        if ($query === 'id=wrong' && !class_exists(Debugger::class)) {
            $this->markTestSkipped('the outputs are checked only in the debug mode of Tracy');
        }
        $this->assertFails($this->send($query), $assertion, $arguments, $message);
    }

    public function testReasonOfBrokenJsonEndsWithAFullStopBeforeTheRequest(): void
    {
        try {
            $this->send('id=moved')->assertJson([]);
        } catch (AssertionFailedError $error) {
            // PHP words the reason itself and differs between versions
            $this->assertMatchesRegularExpression('/^The body is not JSON: Syntax error[^\n]*\.\nGET /', $error->getMessage());
            return;
        }
        $this->fail('assertJson passed');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function undocumented(): iterable
    {
        yield 'another status' => ['id=created', 'The OpenAPI spec documents no response 201, only 400, 500, 200, 203, 302.'];
        yield 'another body' => ['id=wrong', 'The body does not match the schema of the OpenAPI spec.'];
        yield 'a referenced schema' => ['id=nameless', 'The property name is required'];
        yield 'another media type' => ['id=text', "The OpenAPI spec documents this response as application/json, not without a Content-Type."];
    }

    #[DataProvider('undocumented')]
    public function testResponseThatTheSpecDoesNotDescribeFails(string $query, string $message): void
    {
        // without the check of the outputs, as in production, the wrong answer gets through
        $response = $this->send($query, productionMode: true);

        $this->assertFails($response, 'assertMatchesOpenApi', [], $message);
    }

    public function testProblemDetails(): void
    {
        $response = $this->send('', problemDetails: true);

        $this->assertSame($response, $response->assertProblem()->assertProblem(400, 'about:blank', 'Bad Request', 'Request parameters are not valid.'));
        $this->assertFails($response, 'assertProblem', [401], 'Expected status 401.');
        $this->assertFails($response, 'assertProblem', [null, 'x'], "Unexpected 'type' of the problem.");
        $this->assertFails($response, 'assertProblem', [null, null, 'x'], "Unexpected 'title' of the problem.");
        $this->assertFails($response, 'assertProblem', [null, null, null, 'x'], "Unexpected 'detail' of the problem.");
    }

    public function testRateLimitedWithAnotherRetryAfterFails(): void
    {
        $decider = new ApiDecider(new Container());
        $limiter = new FixedWindowLimiter('all', 1, '1 minute', new IpKey(), new InMemoryRateLimitStorage(), new FrozenClock('2026-01-01 00:00:00 UTC'));
        $decider->addApi(new EndpointIdentifier('GET', 1, 'article'), new ArticleHandler(), new NoAuthorization(), $limiter);
        $request = ApiTester::fromApiDecider($decider)->get('/v1/article?id=1');
        $request->send()->assertOk();
        $response = $request->send();

        $this->assertSame($response, $response->assertRateLimited(60));
        $this->assertFails($response, 'assertRateLimited', [30], 'Unexpected value of the header Retry-After.');
    }

    public function testProblemDetailsThatAreNotAnObjectOrDisagreeWithTheStatus(): void
    {
        $problem = ['Content-Type' => ['application/problem+json']];

        $this->assertFails($this->respond(400, '"nope"', $problem), 'assertProblem', [], 'Expected a JSON object.');
        $this->assertFails($this->respond(400, '{"status":500}', $problem), 'assertProblem', [], 'The status of the problem differs from the status of the response.');
        $this->respond(400, '{"status":400}', $problem)->assertProblem(400);
    }

    public function testNullableValueOfAnotherTypeIsNotInTheSpec(): void
    {
        $this->assertFails($this->respond(200, '{"id":1,"title":5}'), 'assertMatchesOpenApi', [], 'The body does not match the schema of the OpenAPI spec.');
        $this->respond(203, '{"author":{"name":"Ada"},"tags":[{"label":"math"}]}')->assertMatchesOpenApi();
    }

    public function testBodyOfZeroIsKept(): void
    {
        $this->assertSame('0', $this->respond(200, '0')->body());
    }

    public function testNumericParamIsNamedByItsDigits(): void
    {
        $api = $this->api(new FixedResponseHandler(200, '{}', param: '123'));

        $api->get('/v1/article')->send()->assertValidationError('123');
    }

    public function testJsonOfAnotherShapeThanExpected(): void
    {
        $body = '{"author":{"name":"Ada","born":1815},"tags":[{"name":"math","id":3},{"name":"code","id":4}],"ids":[1,2],"id":7}';

        $this->respond(200, $body)->assertJson(['author' => ['name' => 'Ada'], 'tags' => [['name' => 'math'], ['name' => 'code']], 'ids' => [1, 2]]);
        foreach ([
            'a list of other length' => ['ids' => [1]],
            'a missing member before a present one' => ['missing' => 1, 'id' => 7],
            'a list instead of a value' => ['id' => [7]],
            'a value instead of a list' => ['ids' => 1],
            'an object instead of a value' => ['author' => 'Ada'],
        ] as $case => $expected) {
            $this->assertFails($this->respond(200, $body), 'assertJson', [$expected], 'The JSON body does not contain the expected values.');
        }
        $this->assertFails($this->respond(200, '"text"'), 'assertJson', [['a' => 1]], 'Expected a JSON object or array.');
    }

    public function testHeaderOfMoreValues(): void
    {
        $response = $this->respond(200, '{}', ['Content-Type' => ['application/json'], 'X-Multi' => ['a', 'b']]);

        $this->assertSame($response, $response->assertHeader('X-Multi', 'a, b'));
        $response->assertHeader('X-Multi', 'b');
        $this->assertFails($response, 'assertHeader', ['X-Multi', 'c'], 'Unexpected value of the header X-Multi.');
    }

    public function testMediaTypeOfTheResponseIsReadWithoutCaseAndSpaces(): void
    {
        $body = '{"id":1,"title":"Hello"}';

        $this->respond(200, $body, ['Content-Type' => ['Application/JSON ; charset=utf-8']])->assertMatchesOpenApi();
        $this->assertFails(
            $this->respond(200, $body, ['Content-Type' => ['text/plain']]),
            'assertMatchesOpenApi',
            [],
            'The OpenAPI spec documents this response as application/json, not text/plain.',
        );
        $this->assertFails(
            $this->respond(200, $body, []),
            'assertMatchesOpenApi',
            [],
            'The OpenAPI spec documents this response as application/json, not without a Content-Type.',
        );
    }

    public function testBodyOfTheShownLengthIsNotCut(): void
    {
        $response = $this->respond(200, str_repeat('a', 2000));

        try {
            $response->assertStatus(201);
            $this->fail('the assertion passed');
        } catch (AssertionFailedError $error) {
            $this->assertStringContainsString('answered 200: ' . str_repeat('a', 2000) . "\n", $error->getMessage());
        }
    }

    public function testValidationErrorWithoutAnyRefusedParam(): void
    {
        $api = $this->api(new class extends BaseHandler {
            #[\Override]
            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(400, []);
            }
        });

        $this->assertFails($api->get('/v1/article')->send(), 'assertValidationError', ['id'], "Expected a validation error of 'id'. No param was refused.");
    }

    public function testLongBodyIsCutInTheMessage(): void
    {
        $api = $this->api(new class extends BaseHandler {
            #[\Override]
            public function handle(array $params): ResponseInterface
            {
                return new TextApiResponse(200, str_repeat('a', 2000) . 'END');
            }
        });

        try {
            $api->get('/v1/article')->send()->assertStatus(201);
            $this->fail('the assertion passed');
        } catch (AssertionFailedError $error) {
            $this->assertStringContainsString('answered 200: ' . str_repeat('a', 2000) . '...', $error->getMessage());
            $this->assertStringNotContainsString('END', $error->getMessage());
        }
    }

    public function testSchemaOfAJsonOutput(): void
    {
        $response = $this->send('id=1');

        $response->assertJsonMatchesSchema(new JsonOutput(200, ArticleHandler::SCHEMA));
        $this->assertFails($response, 'assertJsonMatchesSchema', [new JsonOutput(200, '{"type": "array"}')], 'does not match the schema');
    }

    public function testClassWithoutASchemaIsExplained(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the class needs a public const SCHEMA');
        $this->send('id=1')->assertJsonMatchesSchema(self::class);
    }

    public function testBrokenSchemaIsNotAccepted(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The JSON schema of assertJsonMatchesSchema() is not valid JSON');
        $this->send('id=1')->assertJsonMatchesSchema('{"type":');
    }

    public function testRequestWithoutAnEndpointHasNoSpec(): void
    {
        $this->assertFails($this->send('', path: '/v1/nothing'), 'assertMatchesOpenApi', [], 'No endpoint answers this request');
    }

    /**
     * @param array<string, list<string>> $headers
     */
    private function respond(int $code, string $body, array $headers = ['Content-Type' => ['application/json']]): TestResponse
    {
        return $this->api(new FixedResponseHandler($code, $body, $headers), productionMode: true)->get('/v1/article')->send();
    }

    /**
     * @param list<mixed> $arguments
     */
    private function assertFails(TestResponse $response, string $assertion, array $arguments, string $message): void
    {
        try {
            $response->$assertion(...$arguments);
        } catch (AssertionFailedError $error) {
            $this->assertStringContainsString($message, $error->getMessage());
            $this->assertStringContainsString(' answered ' . $response->status(), $error->getMessage());
            return;
        }
        $this->fail("$assertion passed");
    }

    private function send(string $query, bool $problemDetails = false, bool $productionMode = false, string $path = '/v1/article'): TestResponse
    {
        return $this->api(new ArticleHandler(), $problemDetails, $productionMode)
            ->get($path . ($query === '' ? '' : '?' . $query))
            ->send();
    }

    private function api(ApiHandlerInterface $handler, bool $problemDetails = false, bool $productionMode = false): ApiTester
    {
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = $productionMode;
            // a test suite that never enabled Tracy has none, and the handler that throws still has to be explained
            Debugger::$logDirectory = null;
        }
        $decider = new ApiDecider(new Container());
        $decider->addApi(new EndpointIdentifier('GET', 1, 'article'), $handler, new NoAuthorization());
        $configurator = new DebuggerConfigurator();

        return ApiTester::fromApiDecider($decider, $problemDetails ? new ProblemDetailsErrorHandler($configurator) : null, $configurator);
    }
}
