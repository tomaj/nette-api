<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Error;

use Nette\Http\Request;
use Nette\Http\Response;
use Nette\Http\UrlScript;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Error\DefaultIdempotencyErrorHandler;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Error\IdempotencyErrorHandlerInterface;
use Tomaj\NetteApi\Error\NegotiatingErrorHandler;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\OpenApi\ResponseBuilder;
use Tomaj\NetteApi\RateLimit\RateLimitResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ProblemDetailsResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Validation\JsonSchemaValidator;

/**
 * Issue #201: 409 while the first request runs and 422 for another payload are answered by the error handler of the project
 */
final class IdempotencyErrorsTest extends TestCase
{
    private const array CONFLICT = ['status' => 'error', 'message' => 'A request with this Idempotency-Key is still being processed.'];

    private const array MISMATCH = ['status' => 'error', 'message' => 'This Idempotency-Key was already used with a different request.'];

    public function testTheDefaultFormat(): void
    {
        $handler = new DefaultErrorHandler(new StaticConfigurator(false));

        $conflict = $handler->handleIdempotencyConflict();
        $mismatch = $handler->handleIdempotencyMismatch();

        $this->assertSame(409, $conflict->getCode());
        $this->assertSame(self::CONFLICT, $conflict->getPayload());
        $this->assertSame(422, $mismatch->getCode());
        $this->assertSame(self::MISMATCH, $mismatch->getPayload());
    }

    public function testProblemDetails(): void
    {
        $handler = new ProblemDetailsErrorHandler(new StaticConfigurator(false), 'https://api.example.com/problems');

        $conflict = $handler->handleIdempotencyConflict();
        $mismatch = $handler->handleIdempotencyMismatch();

        $this->assertSame(409, $conflict->getCode());
        $this->assertSame('application/problem+json', $conflict->getContentType());
        $this->assertSame([
            'type' => 'https://api.example.com/problems/idempotency-conflict',
            'status' => 409,
            'title' => 'Conflict',
            'detail' => 'A request with this Idempotency-Key is still being processed.',
        ], $conflict->getProblem()->toArray());
        $this->assertSame(422, $mismatch->getCode());
        $this->assertSame([
            'type' => 'https://api.example.com/problems/idempotency-key-reused',
            'status' => 422,
            'title' => 'Unprocessable Content',
            'detail' => 'This Idempotency-Key was already used with a different request.',
        ], $mismatch->getProblem()->toArray());

        $schema = json_encode(ResponseBuilder::problemDetailsSchema(), JSON_THROW_ON_ERROR);
        foreach ([$conflict, $mismatch] as $response) {
            $result = new JsonSchemaValidator()->validate(json_decode(json_encode($response->getPayload(), JSON_THROW_ON_ERROR)), $schema);
            $this->assertTrue($result->isOk(), implode(', ', array_map(strval(...), $result->getErrors())));
        }
    }

    public function testTheNegotiatingHandlerAnswersInTheFormatTheClientAccepts(): void
    {
        $handler = static fn (?string $accept, Response $http): NegotiatingErrorHandler => new NegotiatingErrorHandler(
            new DefaultErrorHandler(new StaticConfigurator(false)),
            new ProblemDetailsErrorHandler(new StaticConfigurator(false)),
            new Request(new UrlScript('http://localhost/'), headers: $accept === null ? [] : ['Accept' => $accept]),
            $http,
        );

        $legacy = $handler(null, new Response());
        $this->assertSame(self::CONFLICT, $this->json($legacy->handleIdempotencyConflict())->getPayload());
        $this->assertSame(self::MISMATCH, $this->json($legacy->handleIdempotencyMismatch())->getPayload());

        $problems = $handler('application/problem+json', new Response());
        $conflict = $problems->handleIdempotencyConflict();
        $mismatch = $problems->handleIdempotencyMismatch();
        $this->assertInstanceOf(ProblemDetailsResponse::class, $conflict);
        $this->assertSame(['type' => 'about:blank', 'status' => 409, 'title' => 'Conflict', 'detail' => 'A request with this Idempotency-Key is still being processed.'], $conflict->getProblem()->toArray());
        $this->assertInstanceOf(ProblemDetailsResponse::class, $mismatch);
        $this->assertSame(422, $mismatch->getProblem()->status);
    }

    public function testAnOwnHandlerThatAnswersTheErrorsIsAsked(): void
    {
        $own = new class implements IdempotencyErrorHandlerInterface {
            public function handleIdempotencyConflict(): ResponseInterface
            {
                return new JsonApiResponse(409, ['own' => 'busy']);
            }

            public function handleIdempotencyMismatch(): ResponseInterface
            {
                return new JsonApiResponse(422, ['own' => 'reused']);
            }
        };
        $ownErrors = new readonly class ($own) implements ErrorHandlerInterface, IdempotencyErrorHandlerInterface {
            public function __construct(private IdempotencyErrorHandlerInterface $own)
            {
            }

            public function handle(\Throwable $exception, array $params): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleInputParams(array $errors): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleSchema(array $errors, array $params): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleAuthorization(ApiAuthorizationInterface $auth, array $params): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleAuthorizationException(\Throwable $exception, array $params): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleForbidden(ApiAuthorizationInterface $auth, array $params): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleNotFound(EndpointInterface $endpoint): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleRateLimit(RateLimitResponse $rateLimitResponse): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleUnsupportedMediaType(string $detail): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handlePreconditionFailed(): ResponseInterface
            {
                throw new \LogicException('not asked');
            }

            public function handleIdempotencyConflict(): ResponseInterface
            {
                return $this->own->handleIdempotencyConflict();
            }

            public function handleIdempotencyMismatch(): ResponseInterface
            {
                return $this->own->handleIdempotencyMismatch();
            }
        };

        $this->assertSame($ownErrors, DefaultIdempotencyErrorHandler::of($ownErrors));

        $negotiating = new NegotiatingErrorHandler($ownErrors, new ProblemDetailsErrorHandler(new StaticConfigurator(false)), new Request(new UrlScript('http://localhost/')), new Response());
        $conflict = $negotiating->handleIdempotencyConflict();
        $mismatch = $negotiating->handleIdempotencyMismatch();
        $this->assertSame([409, ['own' => 'busy']], [$conflict->getCode(), $this->json($conflict)->getPayload()]);
        $this->assertSame([422, ['own' => 'reused']], [$mismatch->getCode(), $this->json($mismatch)->getPayload()]);
    }

    public function testAnOwnHandlerWrittenBeforeTheseErrorsExistedGetsTheDefaultFormat(): void
    {
        $older = $this->createStub(ErrorHandlerInterface::class);

        $handler = DefaultIdempotencyErrorHandler::of($older);

        $this->assertNotInstanceOf(IdempotencyErrorHandlerInterface::class, $older);
        $this->assertSame(409, $handler->handleIdempotencyConflict()->getCode());
        $this->assertSame(self::CONFLICT, $this->json($handler->handleIdempotencyConflict())->getPayload());
        $this->assertSame(422, $handler->handleIdempotencyMismatch()->getCode());
        $this->assertSame(self::MISMATCH, $this->json($handler->handleIdempotencyMismatch())->getPayload());

        $negotiating = new NegotiatingErrorHandler($older, new ProblemDetailsErrorHandler(new StaticConfigurator(false)), new Request(new UrlScript('http://localhost/')), new Response());
        $this->assertSame(self::CONFLICT, $this->json($negotiating->handleIdempotencyConflict())->getPayload());
        $this->assertSame(self::MISMATCH, $this->json($negotiating->handleIdempotencyMismatch())->getPayload());
    }

    private function json(ResponseInterface $response): JsonApiResponse
    {
        $this->assertInstanceOf(JsonApiResponse::class, $response);
        return $response;
    }
}
