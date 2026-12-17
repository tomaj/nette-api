<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Params;

use Tomaj\NetteApi\Validation\InputValidator;

class PostInputParam extends InputParam
{
    protected string $type = self::TYPE_POST;

    #[\Override]
    public function getValue(): mixed
    {
        if (!SapiInput::emulated() && !filter_has_var(INPUT_POST, $this->key) && isset($_POST[$this->key])) {
            return $_POST[$this->key];
        }

        if (SapiInput::emulated()) {
            $value = SapiInput::read($_POST, $this->key, $this->isMulti());
        } else {
            $value = $this->isMulti() ? filter_input(INPUT_POST, $this->key, FILTER_DEFAULT, FILTER_REQUIRE_ARRAY) : filter_input(INPUT_POST, $this->key);
        }
        $value = $value !== null && $value !== false ? $value : $this->default;
        $inputValidator = new InputValidator();
        return $inputValidator->transformType($value, $this->valueType, $this->isRequired());
    }
}
