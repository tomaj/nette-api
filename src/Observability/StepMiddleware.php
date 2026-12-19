<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Times what a stage of the pipeline does before it passes the request on, or before it answers instead. The steps
 * stay side by side instead of inside each other, because a stage that calls the next one would otherwise include
 * everything after it.
 *
 * @internal
 */
final readonly class StepMiddleware implements MiddlewareInterface
{
    /**
     * @param non-empty-string $step
     */
    public function __construct(private string $step, private MiddlewareInterface $stage)
    {
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $observation = Observation::of($request);
        if ($observation === null) {
            return $this->stage->process($request, $handler);
        }

        $step = $this->step;
        $observation->startStep($step);
        $next = new readonly class ($observation, $step, $handler) implements RequestHandlerInterface {
            public function __construct(private Observation $observation, private string $step, private RequestHandlerInterface $next)
            {
            }

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->observation->endStep($this->step);
                return $this->next->handle($request);
            }
        };

        try {
            return $this->stage->process($request, $next);
        } finally {
            $observation->endStep($step);
        }
    }
}
