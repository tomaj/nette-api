<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Params;

use Tomaj\NetteApi\Input\RequestInput;
use Exception;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\BaseControl;

class RawInputParam extends InputParam
{
    protected string $type = self::TYPE_POST_RAW;

    #[\Override]
    public function setMulti(): InputParam
    {
        throw new Exception('Cannot use multi raw input param');
    }

    #[\Override]
    public function getValue(): mixed
    {
        return RequestInput::rawContents() ?: $this->default;
    }

    #[\Override]
    protected function addFormInput(Form $form, string $key): BaseControl
    {
        return $form->addTextArea('post_raw', $this->getParamLabel())
            ->setHtmlAttribute('rows', 10);
    }
}
