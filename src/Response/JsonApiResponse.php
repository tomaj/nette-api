<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Response;

use DateTimeInterface;
use JsonSerializable;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\SmartObject;
use Nette\Utils\Json;

class JsonApiResponse implements CacheableResponseInterface
{
    use SmartObject;
    use CacheableResponse;

    private string $contentType;

    /**
     * @param array<mixed>|JsonSerializable $payload
     */
    public function __construct(private int $code, private array|JsonSerializable $payload, string $contentType = 'application/json', private string $charset = 'utf-8', private DateTimeInterface|false|null $expiration = null)
    {
        $this->contentType = $contentType ?: 'application/json';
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
     * @return array<mixed>|JsonSerializable
     */
    public function getPayload(): array|JsonSerializable
    {
        return $this->payload;
    }

    public function getContentType(): string
    {
        return $this->contentType;
    }

    public function getCharset(): string
    {
        return $this->charset;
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
        $httpResponse->setContentType($this->getContentType(), $this->getCharset());
        // the expiration sends Cache-Control too, withCacheControl() replaces it
        if ($this->expiration !== false && $this->cacheControl === null) {
            $httpResponse->setExpiration($this->getExpiration() ? $this->getExpiration()->format('c') : null);
        }

        $result = Json::encode($this->getPayload());
        $this->sendCachingHeaders($httpResponse, $result);
        $httpResponse->setHeader('Content-Length', (string) strlen($result));
        echo $result;
    }
}
