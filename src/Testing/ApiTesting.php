<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\DI\Container;
use Tomaj\NetteApi\ApiDecider;

/**
 * Gives a PHPUnit test case $this->api(). The test case says where the endpoints are:
 *
 *     protected function createApi(): Container
 *     {
 *         return App\Bootstrap::boot()->createContainer();
 *     }
 */
trait ApiTesting
{
    private ?ApiTester $apiTester = null;

    /**
     * The DI container of the application, an ApiDecider, or a tester you set up yourself
     */
    abstract protected function createApi(): Container|ApiDecider|ApiTester;

    /**
     * One tester for each test, made on the first call
     */
    protected function api(): ApiTester
    {
        if ($this->apiTester === null) {
            $api = $this->createApi();
            $this->apiTester = match (true) {
                $api instanceof ApiTester => $api,
                $api instanceof ApiDecider => ApiTester::fromApiDecider($api),
                default => ApiTester::fromContainer($api),
            };
        }

        return $this->apiTester;
    }
}
