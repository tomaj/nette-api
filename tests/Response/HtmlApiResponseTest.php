<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Response;

use Nette\Http\IResponse;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Response\HtmlApiResponse;

final class HtmlApiResponseTest extends TestCase
{
    public function testSendsTheHtmlWithItsContentTypeAndLength(): void
    {
        $httpResponse = $this->createMock(IResponse::class);
        $httpResponse->expects($this->once())->method('setContentType')->with('text/html', 'utf-8');
        // the length is in bytes: č has two
        $httpResponse->expects($this->once())->method('setHeader')->with('Content-Length', '9');

        $response = new HtmlApiResponse(200, '<p>č</p>');

        $this->assertSame(200, $response->getCode());
        $this->assertSame('<p>č</p>', $response->getHtml());
        $this->expectOutputString('<p>č</p>');
        $response->send(new Request(new UrlScript('http://test/')), $httpResponse);
    }
}
