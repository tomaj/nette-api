<?php

declare(strict_types=1);

namespace Tests;

use App\Bootstrap;
use Nette\DI\Container;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Testing\ApiTesting;
use Tomaj\NetteApi\Testing\FakeTokenRepository;
use Tomaj\NetteApi\Testing\FrozenClock;

/** $this->api() calls the application: its router, its endpoints and its authorization, without a web server. */
abstract class ApiTestCase extends TestCase
{
    use ApiTesting;

    protected Container $container;

    protected function createApi(): Container
    {
        $configurator = Bootstrap::boot();
        $configurator->addConfig(__DIR__ . '/tests.neon');

        return $this->container = $configurator->createContainer();
    }

    protected function setUp(): void
    {
        $this->api();
        $this->container->getByType(FakeTokenRepository::class)
            ->add('test-token')
            ->add('office-token', ipRestrictions: '10.0.0.1');
    }

    protected function clock(): FrozenClock
    {
        return $this->container->getByType(FrozenClock::class);
    }
}
