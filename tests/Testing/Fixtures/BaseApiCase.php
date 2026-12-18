<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Nette\DI\Container;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Testing\ApiTesting;

/**
 * The base test case of a project, its test cases extend it
 */
abstract class BaseApiCase
{
    use ApiTesting;

    protected function createApi(): ApiDecider
    {
        return new ApiDecider(new Container());
    }
}
