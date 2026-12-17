<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\DI\Container;
use Nette\Http\IRequest;
use Tomaj\NetteApi\Misc\IpDetector;
use Tomaj\NetteApi\Misc\IpDetectorInterface;

/**
 * The services ApiPresenter asks its container for, for a tester of an ApiDecider without an application
 *
 * @internal
 */
final class TestContainer extends Container
{
    public static function create(TestHttpRequest $httpRequest): self
    {
        $container = new self();
        $container->addService('http.request', $httpRequest);
        $container->addService('ipDetector', new IpDetector($httpRequest));
        // a container built in code has no autowiring, a compiled one has this table
        $container->wiring = [
            IRequest::class => [['http.request']],
            IpDetectorInterface::class => [['ipDetector']],
        ];
        return $container;
    }
}
