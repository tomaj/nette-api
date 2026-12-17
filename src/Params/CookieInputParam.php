<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Params;

class CookieInputParam extends InputParam
{
    protected string $type = self::TYPE_COOKIE;

    #[\Override]
    public function getValue(): mixed
    {
        if (!SapiInput::emulated() && !filter_has_var(INPUT_COOKIE, $this->key) && isset($_COOKIE[$this->key])) {
            return $_COOKIE[$this->key];
        }

        $value = SapiInput::emulated() ? SapiInput::read($_COOKIE, $this->key, false) : filter_input(INPUT_COOKIE, $this->key);
        return $value ?? $this->default;
    }
}
