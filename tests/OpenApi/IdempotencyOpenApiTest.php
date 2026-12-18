<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\OpenApi;

use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\OpenApi\PathBuilder;
use Tomaj\NetteApi\OpenApi\ResponseBuilder;
use Tomaj\NetteApi\OpenApi\ResponseBuilderInterface;
use Tomaj\NetteApi\OpenApi\SchemaRegistry;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Output\OutputInterface;
use Tomaj\NetteApi\Output\RedirectOutput;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\HeaderInputParam;
use Tomaj\NetteApi\Params\ParamInterface;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ConfigurableHandler;

/**
 * Issue #201 in the OpenAPI document: the Idempotency-Key header of an idempotent operation, its 400, 409 and 422
 * and the Idempotent-Replayed header of the responses that are kept
 */
final class IdempotencyOpenApiTest extends TestCase
{
    private const string JSON = 'application/json; charset=utf-8';

    private const string PROBLEM = 'application/problem+json; charset=utf-8';

    private const array WRONG_INPUT = ['$ref' => '#/components/schemas/ErrorWrongInput'];

    private const array REPLAYED = [
        'description' => 'Sent with the value true when the response is the kept response of an earlier request with the same Idempotency-Key',
        'schema' => ['type' => 'string', 'enum' => ['true']],
    ];

    /**
     * @param list<ParamInterface> $params
     * @param list<OutputInterface> $outputs
     * @return array<string, mixed>
     */
    private static function operation(?IdempotencyPolicy $policy, array $params = [], array $outputs = [], ?PathBuilder $builder = null): array
    {
        $api = new Api(new EndpointIdentifier('POST', '1', 'payments', 'create'), new ConfigurableHandler($params, $outputs), new NoAuthorization(), idempotency: $policy);
        return ($builder ?? new PathBuilder())->buildOperation($api, new SchemaRegistry());
    }

    public function testAnIdempotentOperationHasTheHeaderAndItsAnswers(): void
    {
        $operation = self::operation(new IdempotencyPolicy(), outputs: [new JsonOutput(201, '{"type": "object"}', 'Created')]);

        $this->assertSame([[
            'name' => 'Idempotency-Key',
            'in' => 'header',
            'required' => false,
            'description' => 'A unique value of the client for this request, for example a UUID. A repeated request with the same key and the same payload gets the response of the first one again, with the header Idempotent-Replayed: true.',
            'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
        ]], $operation['parameters']);
        $this->assertSame([
            500 => ['description' => 'Internal server error', 'content' => [self::JSON => ['schema' => ['$ref' => '#/components/schemas/InternalServerError']]]],
            201 => ['description' => 'Created', 'content' => [self::JSON => ['schema' => ['type' => 'object']]], 'headers' => ['Idempotent-Replayed' => self::REPLAYED]],
            400 => ['description' => 'Bad request', 'content' => [self::JSON => ['schema' => self::WRONG_INPUT]]],
            409 => ['description' => 'A request with this Idempotency-Key is still being processed.', 'content' => [self::JSON => ['schema' => self::WRONG_INPUT]]],
            422 => ['description' => 'This Idempotency-Key was already used with a different request.', 'content' => [self::JSON => ['schema' => self::WRONG_INPUT]]],
        ], $operation['responses']);
    }

    public function testARequiredKeyIsARequiredHeader(): void
    {
        $operation = self::operation(new IdempotencyPolicy(required: true));

        $this->assertSame(['Idempotency-Key' => true], array_column($operation['parameters'], 'required', 'name'));
    }

    public function testAnOperationWithoutAPolicyIsDescribedAsBefore(): void
    {
        $operation = self::operation(null, outputs: [new JsonOutput(201, '{"type": "object"}', 'Created')]);

        $this->assertArrayNotHasKey('parameters', $operation);
        $this->assertSame([500, 201], array_keys($operation['responses']));
        $this->assertArrayNotHasKey('headers', $operation['responses'][201]);
    }

    public function testTheBadRequestOfTheParamsIsNotDescribedTwice(): void
    {
        $operation = self::operation(new IdempotencyPolicy(), [new PostInputParam('amount')]);

        $this->assertSame([400, 500, 409, 422], array_keys($operation['responses']));
        $this->assertSame(['description' => 'Bad request', 'content' => [self::JSON => ['schema' => self::WRONG_INPUT]]], $operation['responses'][400]);
    }

    public function testAHeaderTheHandlerDeclaresItselfIsNotAddedAgain(): void
    {
        $operation = self::operation(new IdempotencyPolicy(), [new HeaderInputParam('idempotency-key')->setRequired()->setDescription('The key of the payment')]);

        $this->assertSame(['idempotency-key'], array_column($operation['parameters'], 'name'), 'a header name has no case');
        $this->assertSame('The key of the payment', $operation['parameters'][0]['description']);
        $this->assertSame([400, 500, 409, 422], array_keys($operation['responses']), 'the answers are described anyway');

        $other = self::operation(new IdempotencyPolicy(), [new HeaderInputParam('X-Request-Id'), new GetInputParam('Idempotency-Key')]);
        $this->assertSame(
            [['X-Request-Id', 'header'], ['Idempotency-Key', 'query'], ['Idempotency-Key', 'header']],
            array_map(static fn (array $parameter): array => [$parameter['name'], $parameter['in']], $other['parameters']),
            'another header or a query parameter of the same name is not the header',
        );
    }

    public function testOnlyResponsesThatAreKeptHaveTheReplayedHeader(): void
    {
        $operation = self::operation(new IdempotencyPolicy(), [new PostInputParam('amount')], [
            new JsonOutput(201, '{"type": "object"}'),
            new RedirectOutput(303, 'The created payment'),
            new JsonOutput(404, '{"type": "object"}'),
            new JsonOutput(499, '{"type": "object"}'),
            new JsonOutput(500, '{"type": "object"}'),
            new JsonOutput(503, '{"type": "object"}'),
        ]);

        $withHeader = array_keys(array_filter($operation['responses'], static fn (array $response): bool => isset($response['headers']['Idempotent-Replayed'])));
        $this->assertSame([201, 303, 404, 499], $withHeader, 'a 5xx is never kept; 400, 409 and 422 of the library are not kept either');
        $this->assertSame(['Location', 'Idempotent-Replayed'], array_keys($operation['responses'][303]['headers']), 'the headers of the output stay');
        $this->assertSame(self::REPLAYED, $operation['responses'][303]['headers']['Idempotent-Replayed']);
    }

    public function testAnOutputOfTheHandlerWithTheSameStatusIsKeptBesideTheAnswer(): void
    {
        $outputs = [
            new JsonOutput(400, '{"type": "boolean"}', 'The amount is not a number'),
            new JsonOutput(409, '{"type": "string"}', 'The payment is already paid'),
            new JsonOutput(422, '{"type": "integer"}', 'The card was refused'),
        ];

        $legacy = self::operation(new IdempotencyPolicy(), outputs: $outputs)['responses'];
        $this->assertSame(['The amount is not a number', [self::JSON => ['schema' => ['type' => 'boolean']]]], [$legacy[400]['description'], $legacy[400]['content']]);
        $this->assertSame('The payment is already paid', $legacy[409]['description']);
        $this->assertSame([self::JSON => ['schema' => ['oneOf' => [['type' => 'string'], self::WRONG_INPUT]]]], $legacy[409]['content']);
        $this->assertSame('The card was refused', $legacy[422]['description']);
        $this->assertSame([self::JSON => ['schema' => ['oneOf' => [['type' => 'integer'], self::WRONG_INPUT]]]], $legacy[422]['content']);
        $this->assertSame(self::REPLAYED, $legacy[409]['headers']['Idempotent-Replayed'], 'the 409 of the handler is kept and sent again');

        $problems = self::operation(new IdempotencyPolicy(), outputs: $outputs, builder: new PathBuilder(responseBuilder: new ResponseBuilder(problemDetails: true)))['responses'];
        $problem = ['schema' => ['$ref' => '#/components/schemas/ProblemDetails']];
        $this->assertSame('The payment is already paid', $problems[409]['description']);
        $this->assertSame([self::JSON => ['schema' => ['type' => 'string']], self::PROBLEM => $problem], $problems[409]['content']);
        $this->assertSame([self::JSON => ['schema' => ['type' => 'integer']], self::PROBLEM => $problem], $problems[422]['content']);
    }

    public function testProblemDetails(): void
    {
        $responses = self::operation(new IdempotencyPolicy(), builder: new PathBuilder(responseBuilder: new ResponseBuilder(problemDetails: true)))['responses'];

        $problem = [self::PROBLEM => ['schema' => ['$ref' => '#/components/schemas/ProblemDetails']]];
        $this->assertSame([
            500 => ['description' => 'Internal server error', 'content' => $problem],
            400 => ['description' => 'Bad request', 'content' => $problem],
            409 => ['description' => 'A request with this Idempotency-Key is still being processed.', 'content' => $problem],
            422 => ['description' => 'This Idempotency-Key was already used with a different request.', 'content' => $problem],
        ], $responses);
    }

    public function testAnOwnResponseBuilderKeepsItsResponses(): void
    {
        $own = new class implements ResponseBuilderInterface {
            public function buildErrorSchemas(): array
            {
                return [];
            }

            public function build(ApiHandlerInterface $handler, ApiAuthorizationInterface $authorization, bool $hasInput, SchemaRegistry $schemaRegistry): array
            {
                return [200 => ['description' => 'Own']];
            }
        };

        $operation = self::operation(new IdempotencyPolicy(), builder: new PathBuilder(responseBuilder: $own));

        $this->assertSame([200 => ['description' => 'Own']], $operation['responses']);
        $this->assertSame(['Idempotency-Key'], array_column($operation['parameters'], 'name'), 'the header is described by PathBuilder');
    }
}
