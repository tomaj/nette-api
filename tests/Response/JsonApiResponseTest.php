<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Response;

use Nette\Http\Request;
use Nette\Http\Response;
use Nette\Http\UrlScript;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Caching\CacheControl;
use Tomaj\NetteApi\Response\JsonApiResponse;

final class JsonApiResponseTest extends TestCase
{
    public function testCreatingResponse(): void
    {
        $jsonResponse = new JsonApiResponse(200, ['asdasd' => 'asdsd']);
        $this->assertSame(200, $jsonResponse->getCode());

        $this->expectOutputString('{"asdasd":"asdsd"}');
        $jsonResponse->send(new Request(new UrlScript()), new Response());
    }

    /** Issue 202, docs/guide/caching.md: each method returns a new response */
    public function testTheCachingMethodsLeaveTheResponseTheyAreCalledOnUnchanged(): void
    {
        $response = new JsonApiResponse(200, []);

        $response->withETag('v1');
        $response->withLastModified(new \DateTimeImmutable('2026-01-15T10:00:00+00:00'));
        $response->withCacheControl(CacheControl::private());

        $this->assertSame([null, null, null], [$response->getETag(), $response->getLastModified(), $response->getCacheControl()]);
    }
}
