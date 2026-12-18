<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Response;

use Nette\Application\UI\ITemplate;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\SmartObject;
use InvalidArgumentException;
use Tomaj\NetteApi\Misc\TypeHelper;

class TextApiResponse implements CacheableResponseInterface
{
    use SmartObject;
    use CacheableResponse;

    public function __construct(private int $code, private mixed $data)
    {
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function getCode(): int
    {
        return $this->code;
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        $data = $this->data;
        if ($data instanceof ITemplate) {
            if (!$this->autoETag) {
                $this->sendCachingHeaders($httpResponse);
                $data->render();
                return;
            }
            // the automatic ETag needs the whole page before the headers are sent
            ob_start();
            try {
                $data->render();
            } finally {
                /** @infection-ignore-all ob_get_clean() returns a string after ob_start(), the cast is for the type only */
                $text = (string) ob_get_clean();
            }
        } else {
            if (!is_scalar($data) && $data !== null && !$data instanceof \Stringable) {
                throw new InvalidArgumentException(sprintf('TextApiResponse data must be a string, scalar, Stringable or ITemplate, %s given.', get_debug_type($data)));
            }
            $text = TypeHelper::toString($data);
        }
        $this->sendCachingHeaders($httpResponse, $text);
        echo $text;
    }
}
