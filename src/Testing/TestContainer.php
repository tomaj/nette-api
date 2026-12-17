<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\DI\Container;
use Nette\Http\IRequest;
use Nette\Http\Request;
use Tomaj\NetteApi\Misc\IpDetector;
use Tomaj\NetteApi\Misc\IpDetectorInterface;

/**
 * The services ApiPresenter asks its container for, for a tester of an ApiDecider without an application
 *
 * @internal
 */
final class TestContainer extends Container
{
    public function __construct(TestHttpRequest $httpRequest)
    {
        parent::__construct();
        $this->addService('http.request', $httpRequest);
        $this->addService('ipDetector', new IpDetector($httpRequest));
        // a container built in code has no autowiring, a compiled one has this table
        $this->wiring = [
            IRequest::class => [['http.request']],
            Request::class => [['http.request']],
            IpDetectorInterface::class => [['ipDetector']],
        ];
    }
}
