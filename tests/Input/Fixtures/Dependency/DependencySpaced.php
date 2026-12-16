<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Input\Fixtures\Dependency;

final class DependencySpaced
{
    public const int FIRST = DependencyLimits  ::  TITLE;

    public const string SECOND = DependencyDefaults /* a comment */ :: TITLE;
}
