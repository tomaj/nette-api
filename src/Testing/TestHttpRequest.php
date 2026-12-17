<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\Http\FetchDest;
use Nette\Http\FetchSite;
use Nette\Http\FileUpload;
use Nette\Http\Request;
use Nette\Http\UrlImmutable;
use Nette\Http\UrlScript;

/**
 * The HTTP request service of a tested application. Services keep the request they got when they were created
 * (BasicAuthentication, IpDetector, LinkGenerator), so the service stays and each sent request only replaces what it answers.
 *
 * @internal
 */
final class TestHttpRequest extends Request
{
    private Request $current;

    public function __construct()
    {
        parent::__construct(new UrlScript('http://localhost/', '/'));
        $this->current = new Request(new UrlScript('http://localhost/', '/'), remoteAddress: '127.0.0.1');
    }

    public function replace(Request $request): void
    {
        $this->current = $request;
    }

    #[\Override]
    public function withUrl(UrlScript $url): static
    {
        $copy = clone $this;
        $copy->current = $this->current->withUrl($url);
        return $copy;
    }

    #[\Override]
    public function getUrl(): UrlScript
    {
        return $this->current->getUrl();
    }

    #[\Override]
    public function getQuery(?string $key = null): mixed
    {
        return func_num_args() === 0 ? $this->current->getQuery() : $this->current->getQuery($key);
    }

    #[\Override]
    public function getPost(?string $key = null): mixed
    {
        return func_num_args() === 0 ? $this->current->getPost() : $this->current->getPost($key);
    }

    #[\Override]
    public function getFile($key): ?FileUpload
    {
        return $this->current->getFile($key);
    }

    #[\Override]
    public function getFiles(): array
    {
        return $this->current->getFiles();
    }

    #[\Override]
    public function getCookie(string $key): ?string
    {
        $cookie = $this->current->getCookie($key);
        return is_string($cookie) ? $cookie : null;
    }

    #[\Override]
    public function getCookies(): array
    {
        return $this->current->getCookies();
    }

    #[\Override]
    public function getMethod(): string
    {
        return $this->current->getMethod();
    }

    #[\Override]
    public function isMethod(string $method): bool
    {
        return $this->current->isMethod($method);
    }

    #[\Override]
    public function getHeader(string $header): ?string
    {
        return $this->current->getHeader($header);
    }

    #[\Override]
    public function getHeaders(): array
    {
        return $this->current->getHeaders();
    }

    #[\Override]
    public function getReferer(): ?UrlImmutable
    {
        return $this->current->getReferer();
    }

    #[\Override]
    public function getOrigin(): ?UrlImmutable
    {
        return $this->current->getOrigin();
    }

    #[\Override]
    public function isSecured(): bool
    {
        return $this->current->isSecured();
    }

    #[\Override]
    public function isSameSite(): bool
    {
        return $this->current->isSameSite();
    }

    /**
     * No #[\Override]: nette/http 3.3 has no isFrom(), and isSameSite() of 3.4 asks it
     *
     * @param FetchSite|list<FetchSite> $site
     * @param FetchDest|list<FetchDest>|null $dest
     */
    public function isFrom(FetchSite|array $site, FetchDest|array|null $dest = null, ?bool $user = null): bool
    {
        return $this->current->isFrom($site, $dest, $user);
    }

    #[\Override]
    public function isAjax(): bool
    {
        return $this->current->isAjax();
    }

    #[\Override]
    public function getRemoteAddress(): ?string
    {
        return $this->current->getRemoteAddress();
    }

    #[\Override]
    public function getRemoteHost(): ?string
    {
        return $this->current->getRemoteHost();
    }

    #[\Override]
    public function getRawBody(): ?string
    {
        return $this->current->getRawBody();
    }

    #[\Override]
    public function getBasicCredentials(): ?array
    {
        return $this->current->getBasicCredentials();
    }

    #[\Override]
    public function detectLanguage(array $langs): ?string
    {
        return $this->current->detectLanguage($langs);
    }
}
