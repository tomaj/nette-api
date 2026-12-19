<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\OpenApi;

use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Misc\StaticIpDetector;
use Tomaj\NetteApi\Misc\StaticTokenRepository;
use Tomaj\NetteApi\OpenApi\ResponseBuilder;
use Tomaj\NetteApi\OpenApi\SchemaRegistry;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Output\RedirectOutput;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ConfigurableHandler;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Params\BodyInputParam;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Test\Input\Fixtures\FilesHandler;
use Tomaj\NetteApi\Test\Input\Fixtures\ManyIdsHandler;
use Tomaj\NetteApi\Test\Input\Fixtures\FormHandler;
use Tomaj\NetteApi\Test\Input\Fixtures\SplitHandler;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Test\Security\GivenCaller;
use Tomaj\NetteApi\Test\Security\ShiftAuthorization;

final class ResponseBuilderTest extends TestCase
{
    public function testDefaultErrorResponses(): void
    {
        $builder = new ResponseBuilder();
        $bearer = new BearerTokenAuthorization(new StaticTokenRepository(), new StaticIpDetector('127.0.0.1'));

        $this->assertSame([500], array_keys($builder->build(new ConfigurableHandler(), new NoAuthorization(), false, new SchemaRegistry())));
        $this->assertSame([400, 500], array_keys($builder->build(new ConfigurableHandler(), new NoAuthorization(), true, new SchemaRegistry())));
        $this->assertSame([400, 401, 500], array_keys($builder->build(new ConfigurableHandler(), $bearer, true, new SchemaRegistry())));

        $responses = $builder->build(new ConfigurableHandler(), $bearer, true, new SchemaRegistry());
        $this->assertSame('#/components/schemas/ErrorWrongInput', $responses[400]['content']['application/json; charset=utf-8']['schema']['$ref']);
        $this->assertSame('#/components/schemas/ErrorUnauthorized', $responses[401]['content']['application/json; charset=utf-8']['schema']['$ref']);
        $this->assertSame('#/components/schemas/InternalServerError', $responses[500]['content']['application/json; charset=utf-8']['schema']['$ref']);
    }

    /**
     * Issue 208: an endpoint that can refuse a known caller lists 403 next to 401
     */
    public function testAnAuthorizationThatCanForbidListsTheForbiddenResponse(): void
    {
        $bearer = new BearerTokenAuthorization(new StaticTokenRepository(), new StaticIpDetector('127.0.0.1'));
        $acl = new AclAuthorization($bearer, [new Authorize(role: 'admin')]);

        $responses = new ResponseBuilder()->build(new ConfigurableHandler(), $acl, false, new SchemaRegistry());
        $this->assertSame([401, 403, 500], array_keys($responses));
        $this->assertSame('#/components/schemas/ErrorUnauthorized', $responses[401]['content']['application/json; charset=utf-8']['schema']['$ref']);
        $this->assertSame([
            'description' => 'Access denied',
            'content' => [
                'application/json; charset=utf-8' => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'status' => ['type' => 'string', 'enum' => ['error']],
                            'message' => ['type' => 'string'],
                        ],
                        'required' => ['status', 'message'],
                    ],
                ],
            ],
        ], $responses[403]);

        $own = new ResponseBuilder()->build(new ConfigurableHandler(), new ShiftAuthorization(known: true, onShift: false), false, new SchemaRegistry());
        $this->assertSame([401, 403, 500], array_keys($own), 'an own authorization that can forbid');

        $this->assertSame([401, 500], array_keys(new ResponseBuilder()->build(new ConfigurableHandler(), $bearer, false, new SchemaRegistry())), 'a token alone never answers 403');
    }

    public function testTheForbiddenResponseOfProblemDetailsIsAProblem(): void
    {
        $acl = new AclAuthorization(new GivenCaller(true, null), [new Authorize(role: 'admin')]);

        $responses = new ResponseBuilder(problemDetails: true)->build(new ConfigurableHandler(), $acl, false, new SchemaRegistry());

        $this->assertSame([401, 403, 500], array_keys($responses));
        $this->assertSame([
            'description' => 'Access denied',
            'content' => ['application/problem+json; charset=utf-8' => ['schema' => ['$ref' => '#/components/schemas/ProblemDetails']]],
        ], $responses[403]);
    }

    public function testProblemDetailsErrorResponses(): void
    {
        $builder = new ResponseBuilder(problemDetails: true);
        $bearer = new BearerTokenAuthorization(new StaticTokenRepository(), new StaticIpDetector('127.0.0.1'));

        $this->assertSame(['ProblemDetails' => ResponseBuilder::problemDetailsSchema()], $builder->buildErrorSchemas());
        $this->assertSame([
            'type' => 'object',
            'description' => 'RFC 9457 problem details',
            'properties' => [
                'type' => ['type' => 'string', 'format' => 'uri-reference', 'default' => 'about:blank'],
                'status' => ['type' => 'integer', 'minimum' => 400, 'maximum' => 599],
                'title' => ['type' => 'string'],
                'detail' => ['type' => 'string'],
                'instance' => ['type' => 'string', 'format' => 'uri-reference'],
                'requestId' => ['type' => 'string', 'description' => 'The request ID, also in the X-Request-Id header'],
                'errors' => [
                    'type' => 'array',
                    'description' => 'Validation errors (400)',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'parameter' => ['type' => 'string'],
                            'detail' => ['type' => 'string'],
                        ],
                        'required' => ['parameter', 'detail'],
                    ],
                ],
                'outputErrors' => [
                    'type' => 'array',
                    'description' => 'Output schema errors, one list per declared output (500 invalid-output, only with error details on)',
                    'items' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
            ],
            'required' => ['type', 'status', 'title'],
        ], ResponseBuilder::problemDetailsSchema());

        $responses = $builder->build(new ConfigurableHandler(), $bearer, true, new SchemaRegistry());
        $this->assertSame([400, 401, 500], array_keys($responses));
        foreach ([400 => 'Bad request', 401 => 'Operation forbidden', 500 => 'Internal server error'] as $code => $description) {
            $this->assertSame([
                'description' => $description,
                'content' => [
                    'application/problem+json; charset=utf-8' => [
                        'schema' => ['$ref' => '#/components/schemas/ProblemDetails'],
                    ],
                ],
            ], $responses[$code]);
        }
        $this->assertArrayHasKey('ErrorWrongInput', new ResponseBuilder()->buildErrorSchemas());
        $this->assertArrayNotHasKey('ProblemDetails', new ResponseBuilder()->buildErrorSchemas());
    }

    public function testJsonOutputWithExampleAndDefinitions(): void
    {
        $registry = new SchemaRegistry();
        $output = new JsonOutput(200, '{"$ref": "#/definitions/Item", "definitions": {"Item": {"type": ["integer", "null"]}}}', 'Item')->addExample('default', '5');

        $responses = new ResponseBuilder()->build(new ConfigurableHandler([], [$output]), new NoAuthorization(), false, $registry);

        $this->assertSame([
            'description' => 'Item',
            'content' => [
                'application/json; charset=utf-8' => [
                    'schema' => ['$ref' => '#/components/schemas/Item'],
                    'example' => 5,
                ],
            ],
        ], $responses[200]);
        $this->assertSame(['Item' => ['type' => 'integer', 'nullable' => true]], $registry->getDefinitions());
    }

    public function testJsonOutputWithMultipleExamples(): void
    {
        $output = new JsonOutput(200, '{"type": "object"}')->addExample('a', '{"x": 1}')->addExample('b', ['x' => 2]);
        $responses = new ResponseBuilder()->build(new ConfigurableHandler([], [$output]), new NoAuthorization(), false, new SchemaRegistry());

        $this->assertSame(['a' => ['x' => 1], 'b' => ['x' => 2]], $responses[200]['content']['application/json; charset=utf-8']['examples']);
    }

    public function testNonStringExamples(): void
    {
        $responses = new ResponseBuilder()->build(new ConfigurableHandler([], [
            new JsonOutput(200, '{"type": "integer"}')->addExample('default', 42),
            new JsonOutput(201, '{"type": "boolean"}')->addExample('yes', true)->addExample('no', false),
        ]), new NoAuthorization(), false, new SchemaRegistry());

        $this->assertSame(42, $responses[200]['content']['application/json; charset=utf-8']['example']);
        $this->assertSame(['yes' => true, 'no' => false], $responses[201]['content']['application/json; charset=utf-8']['examples']);
    }

    public function testMultipleOutputsWithSameCodeAreCombinedToOneOf(): void
    {
        $responses = new ResponseBuilder()->build(new ConfigurableHandler([], [
            new JsonOutput(200, '{"type": "object"}', 'First'),
            new JsonOutput(200, '{"type": "string"}'),
            new JsonOutput(200, '{"type": "integer"}'),
        ]), new NoAuthorization(), false, new SchemaRegistry());

        $this->assertSame('First', $responses[200]['description']);
        $this->assertSame(['oneOf' => [['type' => 'object'], ['type' => 'string'], ['type' => 'integer']]], $responses[200]['content']['application/json; charset=utf-8']['schema']);
    }

    public function testRedirectOutput(): void
    {
        $responses = new ResponseBuilder()->build(new ConfigurableHandler([], [new RedirectOutput(301, 'New location')]), new NoAuthorization(), false, new SchemaRegistry());

        $this->assertSame([
            'description' => 'Redirect',
            'headers' => [
                'Location' => [
                    'description' => 'New location',
                    'schema' => ['type' => 'string'],
                ],
            ],
        ], $responses[301]);
    }

    public function testOpenApiListsTheUnsupportedMediaTypeResponseOfATypedBody(): void
    {
        foreach ([false, true] as $problemDetails) {
            $builder = new ResponseBuilder($problemDetails);
            $withBody = $builder->build(new ManyIdsHandler(), new NoAuthorization(), true, new SchemaRegistry());
            $this->assertSame([400, 415, 500], array_keys($withBody));
            $this->assertSame('Unsupported media type', $withBody[415]['description']);
            $this->assertArrayHasKey($problemDetails ? 'application/problem+json; charset=utf-8' : 'application/json; charset=utf-8', $withBody[415]['content']);

            $queryOnly = $builder->build(new SplitHandler(), new NoAuthorization(), true, new SchemaRegistry());
            $this->assertSame([400, 500], array_keys($queryOnly));
        }

        $classic = new ResponseBuilder()->build(new EchoHandler(), new NoAuthorization(), true, new SchemaRegistry());
        $this->assertArrayNotHasKey(415, $classic);

        $plainBody = new ResponseBuilder()->build(new ConfigurableHandler([new BodyInputParam('name')]), new NoAuthorization(), true, new SchemaRegistry());
        $this->assertSame([400, 415, 500], array_keys($plainBody), 'a BodyInputParam of params() refuses other media types too');

        $upload = new ResponseBuilder()->build(new FilesHandler(), new NoAuthorization(), true, new SchemaRegistry());
        $this->assertSame([400, 415, 500], array_keys($upload), 'a typed #[File] field reads a body in its media types');

        $queryWithMediaTypes = new ResponseBuilder()->build(new ConfigurableHandler([(new PostInputParam('name'))->setContentTypes(['application/json'])]), new NoAuthorization(), true, new SchemaRegistry());
        $this->assertSame([400, 500], array_keys($queryWithMediaTypes), 'media types on a param that is neither typed nor a body do not make the endpoint refuse a body');
    }

    public function testTheUnsupportedMediaTypeResponseDescribesItsDetail(): void
    {
        $legacy = new ResponseBuilder()->build(new FormHandler(), new NoAuthorization(), true, new SchemaRegistry());
        $schema = $legacy[415]['content']['application/json; charset=utf-8']['schema'];
        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'status' => ['type' => 'string', 'enum' => ['error']],
                'message' => ['type' => 'string'],
                'detail' => ['type' => 'string', 'description' => 'Which media types the endpoint reads. Sent only when error details are on.'],
            ],
            'required' => ['status', 'message'],
        ], $schema);
        $this->assertSame('Unsupported media type', $legacy[415]['description']);

        $problem = new ResponseBuilder(true)->build(new FormHandler(), new NoAuthorization(), true, new SchemaRegistry());
        $this->assertSame(['$ref' => '#/components/schemas/ProblemDetails'], $problem[415]['content']['application/problem+json; charset=utf-8']['schema']);
    }
}
