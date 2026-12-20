<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nette\Application\IResponse;
use Nette\Application\Request;
use Nette\DI\Container;
use Nette\DI\MissingServiceException;
use Nette\Http\IRequest;
use Nette\Http\Response as HttpResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\AuthorizationIdentityInterface;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Logger\ApiLoggerInterface;
use Tomaj\NetteApi\Misc\StaticIpDetector;
use Tomaj\NetteApi\Output\OutputInterface;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\RateLimit\RateLimitContext;
use Tomaj\NetteApi\RateLimit\RateLimiterInterface;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface as ApiResponse;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;
use Tomaj\NetteApi\ValidationResult\ValidationResult;
use Tomaj\NetteApi\ValidationResult\ValidationResultInterface;

/**
 * A presenter whose every stage writes to one list, so a test reads the order in which a request went through the pipeline.
 */
final class Pipeline
{
    /** @var list<string> */
    public array $events = [];

    public ApiPresenter $presenter;

    public ApiDecider $decider;

    public ?IRequest $httpRequest = null;

    /** the times the handler's response was sent into a PSR-7 recording or to the client */
    public int $sends = 0;

    /** the IdempotencyStorageInterface service of the container, null when the project has none */
    public ?IdempotencyStorageInterface $idempotencyStorage = null;

    /**
     * @param IdempotencyPolicy|null $idempotency adds the endpoint POST v1 payments/create with this policy
     */
    public function __construct(bool $authorized = true, ?string $identity = null, bool $validOutput = true, bool $withLogger = true, bool $withMiddlewares = true, ?IdempotencyPolicy $idempotency = null)
    {
        $events = &$this->events;
        $logger = new readonly class ($this) implements ApiLoggerInterface {
            public function __construct(private Pipeline $pipeline)
            {
            }

            public function log(int $responseCode, string $requestMethod, string $requestHeader, string $requestUri, string $requestIp, string $requestAgent, int $responseTime, string $requestId): bool
            {
                $this->pipeline->events[] = 'log ' . $responseCode;
                return true;
            }
        };
        $container = new class ($logger, $withLogger, $this) extends Container {
            public function __construct(private readonly ApiLoggerInterface $logger, private readonly bool $withLogger, private readonly Pipeline $pipeline)
            {
                parent::__construct();
            }

            public function findByType(string $type): array
            {
                return $type === ApiLoggerInterface::class && $this->withLogger ? ['logger'] : [];
            }

            public function getByType(string $type, bool $throw = true): ?object
            {
                if ($type === IRequest::class) {
                    return $this->pipeline->httpRequest;
                }
                if ($type === IdempotencyStorageInterface::class) {
                    return $this->pipeline->idempotencyStorage ?? ($throw ? throw new MissingServiceException("Service of type $type not found.") : null);
                }
                return $type === ApiLoggerInterface::class ? $this->logger : new StaticIpDetector('127.0.0.1');
            }
        };

        $this->decider = new ApiDecider(new Container());
        $this->presenter = new ApiPresenter();
        $this->presenter->apiDecider = $this->decider;
        $this->presenter->response = new HttpResponse();
        $this->presenter->context = $container;
        $this->presenter->outputConfigurator = new StaticConfigurator(true);
        $this->presenter->errorHandler = new DefaultErrorHandler($this->presenter->outputConfigurator);

        $handler = new class ($this, $validOutput) extends BaseHandler {
            public function __construct(private readonly Pipeline $pipeline, private readonly bool $validOutput)
            {
                parent::__construct();
            }

            public function params(): array
            {
                $this->pipeline->events[] = 'params';
                return [new GetInputParam('n')->setRequired()];
            }

            public function outputs(): array
            {
                return [new readonly class ($this->pipeline, $this->validOutput) implements OutputInterface {
                    public function __construct(private Pipeline $pipeline, private bool $valid)
                    {
                    }

                    public function validate(ApiResponse $response): ValidationResultInterface
                    {
                        $this->pipeline->events[] = 'output';
                        return new ValidationResult($this->valid ? ValidationResult::STATUS_OK : ValidationResult::STATUS_ERROR, ['bad']);
                    }
                }];
            }

            public function handle(array $params): ApiResponse
            {
                $this->pipeline->events[] = 'handler';
                return new class (200, ['n' => $params['n']], $this->pipeline) extends JsonApiResponse {
                    public function __construct(int $code, array $payload, private readonly Pipeline $pipeline)
                    {
                        parent::__construct($code, $payload);
                    }

                    public function send(IRequest $httpRequest, \Nette\Http\IResponse $httpResponse): void
                    {
                        $this->pipeline->sends++;
                        parent::send($httpRequest, $httpResponse);
                    }
                };
            }
        };

        $authorization = new readonly class ($this, $authorized, $identity) implements ApiAuthorizationInterface, AuthorizationIdentityInterface {
            public function __construct(private Pipeline $pipeline, private bool $authorized, private ?string $identity)
            {
            }

            public function authorized(): bool
            {
                $this->pipeline->events[] = 'authorization';
                return $this->authorized;
            }

            public function getErrorMessage(): ?string
            {
                return 'denied';
            }

            public function getIdentity(): ?string
            {
                return $this->identity;
            }
        };

        $limiter = new readonly class ($this) implements RateLimiterInterface {
            public function __construct(private Pipeline $pipeline)
            {
            }

            public function consume(RateLimitContext $context, int $cost = 1): array
            {
                $this->pipeline->events[] = 'rate limit ' . $context->stage->name . ($context->identity === null ? '' : ' of ' . $context->identity);
                return [];
            }
        };

        $this->decider->addApi(new EndpointIdentifier('GET', '1', 'users', 'list'), $handler, $authorization, $limiter, $withMiddlewares ? [$this->middleware('endpoint')] : []);
        $this->decider->addApi(new EndpointIdentifier('GET', '2', 'users', 'list'), $handler, $authorization, $limiter);
        if ($idempotency !== null) {
            $this->decider->addApi(new EndpointIdentifier('POST', '1', 'payments', 'create'), $handler, $authorization, $limiter, $withMiddlewares ? [$this->middleware('endpoint')] : [], idempotency: $idempotency);
        }
        if ($withMiddlewares) {
            $this->decider->addVersionMiddleware(1, $this->middleware('version 1'));
            $this->decider->addVersionMiddleware(2, $this->middleware('version 2'));
            $this->presenter->addMiddleware($this->middleware('global 1'));
            $this->presenter->addMiddleware($this->middleware('global 2'));
        }
    }

    /**
     * @param array<string, string> $get
     */
    public function run(string $version = '1', string $package = 'users', string $action = 'list', array $get = ['n' => '5'], string $method = 'GET'): IResponse
    {
        $_GET = $get;
        $this->events = [];
        return $this->presenter->run(new Request('Api:Api:default', $method, ['version' => $version, 'package' => $package, 'apiAction' => $action]));
    }

    public function middleware(string $name): MiddlewareInterface
    {
        return new readonly class ($this, $name) implements MiddlewareInterface {
            public function __construct(private Pipeline $pipeline, private string $name)
            {
            }

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $this->pipeline->events[] = $this->name . ' in';
                $response = $handler->handle($request);
                $this->pipeline->events[] = $this->name . ' out ' . $response->getStatusCode();
                return $response;
            }
        };
    }
}
