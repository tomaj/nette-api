<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Middleware\Dispatcher;
use Tomaj\NetteApi\Middleware\ProblemDetailsMiddleware;
use Tomaj\NetteApi\Psr\Headers;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;

/**
 * Issue 209: the first middleware of the list is the outermost, the handler runs last; Problem Details answers the
 * exception of a middleware after it; Headers::prepend puts new headers first.
 */
final class DispatcherTest extends TestCase
{
    use LogDirectory;

    public function testTheFirstMiddlewareIsOutermostAndTheHandlerRunsLast(): void
    {
        $events = new \ArrayObject();
        $named = static fn (string $name): MiddlewareInterface => new readonly class ($name, $events) implements MiddlewareInterface {
            /**
             * @param \ArrayObject<int, string> $events
             */
            public function __construct(private string $name, private \ArrayObject $events)
            {
            }

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $this->events[] = $this->name . ' in';
                $response = $handler->handle($request);
                $this->events[] = $this->name . ' out';
                return $response;
            }
        };
        $last = new readonly class ($events) implements RequestHandlerInterface {
            /**
             * @param \ArrayObject<int, string> $events
             */
            public function __construct(private \ArrayObject $events)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->events[] = 'handler';
                return new Response(204);
            }
        };

        $response = new Dispatcher([$named('a'), $named('b')], $last)->handle(Support::request());

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame(['a in', 'b in', 'handler', 'b out', 'a out'], $events->getArrayCopy());
    }

    public function testWithoutMiddlewaresTheHandlerAnswers(): void
    {
        $this->assertSame(200, new Dispatcher([], Support::handler())->handle(Support::request())->getStatusCode());
    }

    public function testProblemDetailsAnswersTheExceptionOfALaterMiddlewareAsProblemJson(): void
    {
        $middleware = new ProblemDetailsMiddleware(new StaticConfigurator(false), 'https://api.example.com/problems/');

        $response = $middleware->process(Support::request(), Support::handler(throws: new \RuntimeException('secret')));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(['application/problem+json; charset=utf-8'], $response->getHeader('Content-Type'));
        $this->assertSame(['type' => 'https://api.example.com/problems/internal-error', 'status' => 500, 'title' => 'Internal Server Error'], json_decode((string) $response->getBody(), true));
        $this->assertStringContainsString('secret', $this->logged('exception'));
    }

    public function testProblemDetailsPassesAnAnswerThrough(): void
    {
        $response = new ProblemDetailsMiddleware(new StaticConfigurator(false))->process(Support::request(), Support::handler());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['yes'], $response->getHeader('X-Own'));
    }

    public function testPrependPutsNewHeadersFirstAndMergesTheValuesOfOneName(): void
    {
        $response = new Response(200, ['X-Own' => 'yes', 'vary' => 'Accept']);

        $result = Headers::prepend($response, ['Vary' => ['Origin'], 'X-New' => ['1', '2'], 'X-Empty' => []]);

        $this->assertSame(['Vary' => ['Origin', 'Accept'], 'X-New' => ['1', '2'], 'X-Own' => ['yes']], $result->getHeaders());
        $this->assertSame(['Vary', 'X-New', 'X-Own'], array_keys($result->getHeaders()));
    }

    public function testPrependMergesNamesWhateverTheirCase(): void
    {
        $response = new Response(200, ['Vary' => 'Accept']);

        $result = Headers::prepend($response, ['vary' => ['Origin']]);

        $this->assertSame(['vary' => ['Origin', 'Accept']], $result->getHeaders());
    }

    /**
     * PHP turns the name of a header that is a number into an integer key, a middleware of the project may set one.
     */
    public function testPrependKeepsAHeaderWhoseNameIsANumber(): void
    {
        $response = new Response(200, ['123' => 'x']);

        $result = Headers::prepend($response, ['X-New' => ['1']]);

        $this->assertSame(['x'], $result->getHeader('123'));
        $this->assertSame(['1'], $result->getHeader('X-New'));
    }

    public function testPrependWithNothingToAddReturnsTheSameResponse(): void
    {
        $response = new Response(200);

        $this->assertSame($response, Headers::prepend($response, ['X-Empty' => []]));
    }
}
