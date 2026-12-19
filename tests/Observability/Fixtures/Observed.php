<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability\Fixtures;

use Nette\DI\Container;
use Tomaj\NetteApi\Test\DI\ContainerFactory;

/**
 * A container with a router, the Echo endpoint at v1/echo, a failing one at v1/fail and one with params at v1/limited
 */
final class Observed
{
    private const string FIXTURES = 'Tomaj\NetteApi\Test\Testing\Fixtures';

    private const string HANDLERS = 'Tomaj\NetteApi\Test\Observability\Fixtures';

    public static function container(string $services = '', string $api = '', string $endpoints = ''): Container
    {
        $fixtures = self::FIXTURES;
        $handlers = self::HANDLERS;
        $services = $services === '' ? '' : "\n" . preg_replace('~^~m', '    ', $services);
        $endpoints = $endpoints === '' ? '' : "\n" . preg_replace('~^~m', '        ', $endpoints);
        $api = $api === '' ? '' : "\n" . preg_replace('~^~m', '    ', $api);

        return ContainerFactory::create(<<<NEON
            services:
                router: $fixtures\RouterFactory::create$services
            api:
                errors: {format: problemDetails}
                endpoints:
                    - {method: GET, version: 1, package: echo, handler: Tomaj\NetteApi\Handlers\EchoHandler, authorization: false}
                    - {method: GET, version: 1, package: fail, handler: $handlers\FailingHandler, authorization: false}
                    - {method: GET, version: 1, package: users, action: '{id}', handler: $fixtures\PathHandler, authorization: false}$endpoints$api
            NEON, application: true);
    }
}
