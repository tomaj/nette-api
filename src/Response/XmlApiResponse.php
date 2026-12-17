<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Response;

use DateTimeInterface;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\SmartObject;

/**
 * @method mixed __call(string $name, array<mixed> $args)
 * @method static void __callStatic(string $name, array<mixed> $args)
 */
class XmlApiResponse implements CacheableResponseInterface
{
    use SmartObject;
    use CacheableResponse;

    public function __construct(private int $code, private string $data, private DateTimeInterface|false|null $expiration = null)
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

    public function getExpiration(): DateTimeInterface|false|null
    {
        return $this->expiration;
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        $httpResponse->setContentType('text/xml');
        // the expiration sends Cache-Control too, withCacheControl() replaces it
        if ($this->expiration !== false && $this->cacheControl === null) {
            $httpResponse->setExpiration($this->getExpiration() ? $this->getExpiration()->format('c') : null);
        }

        $this->sendCachingHeaders($httpResponse, $this->data);
        $httpResponse->setHeader('Content-Length', (string) strlen($this->data));

        echo $this->data;
    }
}
