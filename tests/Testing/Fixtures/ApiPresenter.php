<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;

/**
 * What a wrong application mapping points to
 */
final class ApiPresenter implements IPresenter
{
    #[\Override]
    public function run(Request $request): Response
    {
        throw new \LogicException('not the API');
    }
}
