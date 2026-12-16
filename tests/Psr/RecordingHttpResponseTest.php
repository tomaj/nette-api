<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Psr;

use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Psr\RecordingHttpResponse;

/**
 * What a response of this library sends through Nette\Http\IResponse is what its PSR-7 copy has.
 */
final class RecordingHttpResponseTest extends TestCase
{
    public function testHeadersAreCaseInsensitiveSetReplacesAndAddAppends(): void
    {
        $response = new RecordingHttpResponse();
        $response->setHeader('X-A', '1');
        $response->addHeader('x-a', '2');
        $response->setHeader('X-B', 'b');
        $response->setHeader('X-B', null);

        $this->assertSame(['X-A' => ['1', '2']], $response->recordedHeaders());
        $this->assertSame(['X-A' => '1'], $response->getHeaders());
        $this->assertSame('1', $response->getHeader('X-a'));
        $this->assertNull($response->getHeader('X-B'));
        $this->assertFalse($response->isSent());
    }

    public function testContentTypeWithAndWithoutCharset(): void
    {
        $response = new RecordingHttpResponse();

        $response->setContentType('text/csv');
        $this->assertSame('text/csv', $response->getHeader('Content-Type'));
        $response->setContentType('text/csv', '');
        $this->assertSame('text/csv', $response->getHeader('Content-Type'));
        $response->setContentType('text/csv', 'utf-8');
        $this->assertSame('text/csv; charset=utf-8', $response->getHeader('Content-Type'));
    }

    public function testRedirectSetsTheCodeAndLocation(): void
    {
        $response = new RecordingHttpResponse();
        $response->redirect('/next', 307);

        $this->assertSame(307, $response->getCode());
        $this->assertSame('/next', $response->getHeader('Location'));
    }

    public function testNoExpirationDisablesTheCache(): void
    {
        foreach ([null, '', '0', '-5 minutes'] as $expire) {
            $response = new RecordingHttpResponse();
            $response->setHeader('Pragma', 'no-cache');
            $response->setExpiration($expire);

            $this->assertSame(['Cache-Control' => 's-maxage=0, max-age=0, must-revalidate', 'Expires' => 'Mon, 23 Jan 1978 10:00:00 GMT'], $response->getHeaders(), (string) $expire);
        }
    }

    public function testExpirationInSecondsAndInText(): void
    {
        foreach (['600' => 600, '10 minutes' => 600] as $expire => $seconds) {
            $response = new RecordingHttpResponse();
            $response->setExpiration((string) $expire);

            $this->assertSame('max-age=' . $seconds, $response->getHeader('Cache-Control'), (string) $expire);
            $this->assertEqualsWithDelta(time() + $seconds, strtotime((string) $response->getHeader('Expires')), 2, (string) $expire);
            $this->assertStringEndsWith(' GMT', (string) $response->getHeader('Expires'), 'the header date is in GMT, RFC 9110');
        }
    }

    public function testCookies(): void
    {
        $response = new RecordingHttpResponse();
        $response->setCookie('a', 'x y', null);
        $response->setCookie('b', '1', 3600, '/api', 'example.com', true, false);
        $response->setCookie('c', '1', new \DateTimeImmutable('+1 hour'));
        $response->setCookie('d', '1', '+2 hours');
        $response->setCookie('e', '1', 0);
        $before = time();
        $response->deleteCookie('f', '/api');
        $after = time();

        $cookies = $response->recordedHeaders()['Set-Cookie'];
        $this->assertSame('a=x%20y; path=/; HttpOnly', $cookies[0]);
        $this->assertMatchesRegularExpression('~^b=1; expires=[A-Z][a-z]{2}, \d\d [A-Z][a-z]{2} \d{4} \d\d:\d\d:\d\d GMT; Max-Age=3[56]\d\d; path=/api; domain=example.com; secure$~', $cookies[1]);
        $this->assertMatchesRegularExpression('~^c=1; expires=.*; Max-Age=3[56]\d\d; path=/; HttpOnly$~', $cookies[2]);
        $this->assertMatchesRegularExpression('~^d=1; expires=.*; Max-Age=7[12]\d\d; path=/; HttpOnly$~', $cookies[3]);
        $this->assertSame('e=1; path=/; HttpOnly', $cookies[4]);
        $this->assertMatchesRegularExpression('~^f=; expires=.*; Max-Age=0; path=/api; HttpOnly$~', $cookies[5]);
        preg_match('~expires=([^;]+);~', $cookies[5], $expires);
        $this->assertGreaterThanOrEqual($before - 1, strtotime($expires[1]));
        $this->assertLessThanOrEqual($after - 1, strtotime($expires[1]), 'a deleted cookie expired one second ago');
    }
}
