<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Output\Configurator;

use Tracy\Debugger;

/**
 * Error details and the output check follow the mode of Tracy. Without tracy/tracy both are off, as in production.
 */
final class DebuggerConfigurator implements ConfiguratorInterface
{
    #[\Override]
    public function validateSchema(): bool
    {
        return class_exists(Debugger::class) && !Debugger::$productionMode;
    }

    #[\Override]
    public function showErrorDetail(): bool
    {
        return class_exists(Debugger::class) && !Debugger::$productionMode;
    }
}
