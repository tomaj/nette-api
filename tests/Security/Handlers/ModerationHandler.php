<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security\Handlers;

use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Handlers\BaseHandler;

#[Authorize(role: 'admin')]
abstract class ModerationHandler extends BaseHandler
{
}
