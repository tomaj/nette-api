<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Params;

use Tomaj\NetteApi\Input\RequestInput;

class PutInputParam extends InputParam
{
    protected string $type = self::TYPE_PUT;

    #[\Override]
    public function getValue(): mixed
    {
        $values = RequestInput::rawContents();
        parse_str($values ?: '', $params);
        return $params[$this->key] ?? $this->default;
    }
}
