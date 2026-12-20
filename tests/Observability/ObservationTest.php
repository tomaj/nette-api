<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Observability\InMemoryMetricsCollector;
use Tomaj\NetteApi\Observability\Observation;
use Tomaj\NetteApi\Observability\StepMiddleware;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Handlers\AlwaysOkHandler;
use Tracy\Debugger;

/**
 * Issue #204: what Observation tells the collector and the span, in the order it tells it, and that an adapter that is
 * not configured costs no error log line
 */
final class ObservationTest extends TestCase
{
    use LogDirectory {
        setUp as private logSetUp;
        tearDown as private logTearDown;
    }

    protected function setUp(): void
    {
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
        $this->logSetUp();
    }

    protected function tearDown(): void
    {
        $this->logTearDown();
    }

    private static function request(): ServerRequest
    {
        return new ServerRequest('GET', 'https://api.example.com/backend/v1/users');
    }

    private static function api(): Api
    {
        return new Api(new EndpointIdentifier('GET', 1, 'users', 'list'), new AlwaysOkHandler(), new NoAuthorization());
    }

    /**
     * @return array{RecordingSpan, InMemoryMetricsCollector, Observation}
     */
    private static function observed(): array
    {
        $span = new RecordingSpan();
        $collector = new InMemoryMetricsCollector();
        return [$span, $collector, new Observation(self::request(), 'id-1', $collector, $span)];
    }

    private static function spin(float $seconds): void
    {
        $until = hrtime(true) + (int) ($seconds * 1e9);
        while (hrtime(true) < $until) {
        }
    }

    public function testASecondStepEndsTheFirstOne(): void
    {
        [$span, , $observation] = self::observed();

        $observation->startStep('params');
        $observation->startStep('handler');

        $this->assertSame(['start params', 'end params', 'start handler'], $span->events);
    }

    public function testFinishEndsTheRunningStepAndRecordsTheRequest(): void
    {
        [$span, $collector, $observation] = self::observed();
        $observation->route(self::api());
        $observation->startStep('handler');

        $observation->finish(200);

        $this->assertSame(['route GET v1/users/list', 'start handler', 'end handler', 'end 200 none'], $span->events);
        $this->assertCount(1, $collector->records);
        $record = $collector->records[0];
        $this->assertSame(['GET', 'v1/users/list', 200, 'id-1'], [$record->method, $record->route, $record->status, $record->requestId]);
        $this->assertSame(['handler'], array_keys($record->steps));
        $this->assertGreaterThan(0.0, $record->duration);
    }

    public function testAFailureReachesTheSpan(): void
    {
        [$span, , $observation] = self::observed();

        $observation->failed(new \RuntimeException('database is down'));
        $observation->finish(500);

        $this->assertSame(['end 500 database is down'], $span->events);
    }

    public function testAStepThatRunsTwiceAddsUp(): void
    {
        [, $collector, $observation] = self::observed();

        $observation->startStep('rate_limit');
        self::spin(0.02);
        $observation->endStep('rate_limit');
        $observation->startStep('rate_limit');
        $observation->endStep('rate_limit');
        $observation->finish(200);

        $this->assertGreaterThanOrEqual(0.02, $collector->records[0]->steps['rate_limit']);
    }

    public function testEndingAStepThatIsNotRunningDoesNothing(): void
    {
        [$span, , $observation] = self::observed();
        $observation->startStep('params');

        $observation->endStep('handler');
        $observation->endStep(null);
        $observation->endStep('params');
        $observation->endStep('params');

        $this->assertSame(['start params', 'end params'], $span->events);
    }

    public function testTheDefaultHandlerKeepsTheRouteUnmatched(): void
    {
        [$span, $collector, $observation] = self::observed();

        $observation->route(new Api(new EndpointIdentifier('GET', 1, 'users', 'list'), new DefaultHandler(), new NoAuthorization()));
        $observation->finish(404);

        $this->assertSame(['end 404 none'], $span->events);
        $this->assertSame('unmatched', $collector->records[0]->route);
    }

    public function testWithoutAdaptersNothingIsLogged(): void
    {
        $observation = new Observation(self::request(), 'id-1', null, null);

        $observation->route(self::api());
        $observation->startStep('params');
        $observation->startStep('handler');
        $observation->finish(200);

        $this->assertSame('', $this->logged('exception'));
        $this->assertSame('', $this->logged('error'));
    }

    public function testObservationOnlyOfTheRequestWithoutAnAttributeIsNull(): void
    {
        $this->assertNull(Observation::of(self::request()));
        $this->assertNull(Observation::of(self::request()->withAttribute(RequestAttributes::OBSERVATION, 'other')));
        [, , $observation] = self::observed();
        $this->assertSame($observation, Observation::of(self::request()->withAttribute(RequestAttributes::OBSERVATION, $observation)));
    }

    public function testAStageEndsItsStepWhenItPassesTheRequestOn(): void
    {
        [$span, , $observation] = self::observed();
        $request = self::request()->withAttribute(RequestAttributes::OBSERVATION, $observation);
        $stage = new class implements MiddlewareInterface {
            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request);
            }
        };
        $next = new class ($span) implements RequestHandlerInterface {
            /** @var list<string> */
            public array $seen = [];

            public function __construct(private readonly RecordingSpan $span)
            {
            }

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->seen = $this->span->events;
                return new Response();
            }
        };

        new StepMiddleware('params', $stage)->process($request, $next);

        $this->assertSame(['start params', 'end params'], $next->seen, 'the step is over before the next stage runs');
        $this->assertSame(['start params', 'end params'], $span->events, 'and it is not ended twice');
    }

    public function testAStageThatAnswersInsteadEndsItsStep(): void
    {
        [$span, , $observation] = self::observed();
        $request = self::request()->withAttribute(RequestAttributes::OBSERVATION, $observation);
        $stage = new class implements MiddlewareInterface {
            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return new Response(401);
            }
        };

        $response = new StepMiddleware('authorization', $stage)->process($request, new class implements RequestHandlerInterface {
            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new \LogicException('not reached');
            }
        });

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame(['start authorization', 'end authorization'], $span->events);
    }

    public function testAStageThatThrowsEndsItsStep(): void
    {
        [$span, , $observation] = self::observed();
        $request = self::request()->withAttribute(RequestAttributes::OBSERVATION, $observation);
        $stage = new class implements MiddlewareInterface {
            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                throw new \RuntimeException('stage failed');
            }
        };

        try {
            new StepMiddleware('params', $stage)->process($request, new class implements RequestHandlerInterface {
                #[\Override]
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return new Response();
                }
            });
            $this->fail('the exception of the stage was swallowed');
        } catch (\RuntimeException) {
            $this->assertSame(['start params', 'end params'], $span->events);
        }
    }

    public function testWithoutAnObservationAStageRunsAsItIs(): void
    {
        $stage = new class implements MiddlewareInterface {
            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return new Response(202);
            }
        };

        $response = new StepMiddleware('params', $stage)->process(self::request(), new class implements RequestHandlerInterface {
            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        });

        $this->assertSame(202, $response->getStatusCode());
    }
}
