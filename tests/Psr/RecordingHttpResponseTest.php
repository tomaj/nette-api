<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Psr;

use Nette\InvalidArgumentException;
use Nette\Http\Response;
use Nette\Http\SameSite;
use PHPUnit\Framework\Attributes\RequiresFunction;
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
        ob_start();
        $response->redirect('/next', 307);
        ob_end_clean();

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
        $this->assertSame('a=x%20y; path=/; HttpOnly; SameSite=Lax', $cookies[0]);
        $this->assertMatchesRegularExpression('~^b=1; expires=[A-Z][a-z]{2}, \d\d [A-Z][a-z]{2} \d{4} \d\d:\d\d:\d\d GMT; Max-Age=3[56]\d\d; path=/api; domain=example.com; secure; SameSite=Lax$~', $cookies[1]);
        $this->assertMatchesRegularExpression('~^c=1; expires=.*; Max-Age=3[56]\d\d; path=/; HttpOnly; SameSite=Lax$~', $cookies[2]);
        $this->assertMatchesRegularExpression('~^d=1; expires=.*; Max-Age=7[12]\d\d; path=/; HttpOnly; SameSite=Lax$~', $cookies[3]);
        $this->assertSame('e=1; path=/; HttpOnly; SameSite=Lax', $cookies[4]);
        $this->assertMatchesRegularExpression('~^f=; expires=.*; Max-Age=0; path=/api; HttpOnly; SameSite=Lax$~', $cookies[5]);
        preg_match('~expires=([^;]+);~', $cookies[5], $expires);
        $this->assertGreaterThanOrEqual($before - 1, strtotime($expires[1]));
        $this->assertLessThanOrEqual($after - 1, strtotime($expires[1]), 'a deleted cookie expired one second ago');
    }

    /**
     * The expected strings are those of Nette\Http\Response itself, sent to the PHP header list.
     */
    #[RequiresFunction('xdebug_get_headers')]
    public function testCookiesAreTheOnesNetteSends(): void
    {
        $nette = new Response();
        $nette->cookiePath = '/app';
        $nette->cookieDomain = 'example.com';
        $nette->cookieSecure = true;
        $recording = new RecordingHttpResponse($nette);
        $cookies = [
            ['a', 'x y', null],
            ['b', '1', null, '/api'],
            ['c', '1', null, null, 'other.com'],
            ['d', '1', null, null, null, false, false],
            ['e', '1', null, null, null, null, null, 'Strict'],
            ['f', '1', null, null, null, null, null, 'None'],
        ];

        $before = count(xdebug_get_headers());
        foreach ($cookies as $cookie) {
            $nette->setCookie(...$cookie);
            $recording->setCookie(...$cookie);
        }

        $this->assertSame(
            array_map(static fn (string $line): string => substr($line, strlen('Set-Cookie: ')), array_slice(xdebug_get_headers(), $before)),
            $recording->recordedHeaders()['Set-Cookie'],
        );
    }

    /**
     * Nette\Http\SameSite exists only from a newer nette/http than the lowest one the package allows.
     */
    #[RequiresFunction('xdebug_get_headers')]
    public function testASameSiteEnumGivesItsValueLikeInNette(): void
    {
        if (!enum_exists(SameSite::class)) {
            $this->markTestSkipped('This nette/http has no SameSite enum.');
        }
        $nette = new Response();
        $recording = new RecordingHttpResponse($nette);

        $before = count(xdebug_get_headers());
        $nette->setCookie('h', '1', null, null, null, null, null, SameSite::Strict);
        $recording->setCookie('h', '1', null, null, null, null, null, SameSite::Strict);

        $this->assertSame(
            substr(xdebug_get_headers()[$before], strlen('Set-Cookie: ')),
            $recording->recordedHeaders()['Set-Cookie'][0],
        );
    }

    /**
     * The partitioned argument exists only from a newer nette/http than the lowest one the package allows.
     */
    #[RequiresFunction('xdebug_get_headers')]
    public function testAPartitionedCookieIsSentLikeInNette(): void
    {
        $nette = new Response();
        if (!array_key_exists('partitioned', array_column((new \ReflectionMethod($nette, 'setCookie'))->getParameters(), null, 'name'))) {
            $this->markTestSkipped('This nette/http cannot send partitioned cookies.');
        }
        $recording = new RecordingHttpResponse($nette);

        $before = count(xdebug_get_headers());
        $nette->setCookie('g', '1', null, null, null, null, null, null, true);
        $recording->setCookie('g', '1', null, null, null, null, null, null, true);

        $this->assertSame(
            substr(xdebug_get_headers()[$before], strlen('Set-Cookie: ')),
            $recording->recordedHeaders()['Set-Cookie'][0],
        );
    }

    public function testACookieWithAnAbsoluteTimestampOrADateExpiresLikeInNette(): void
    {
        $response = new RecordingHttpResponse();
        $response->setCookie('a', '1', time() + 7200);
        $response->setCookie('b', '1', '7200');

        foreach ($response->recordedHeaders()['Set-Cookie'] as $cookie) {
            $this->assertMatchesRegularExpression('~Max-Age=7[12]\d\d;~', $cookie);
        }
    }

    public function testANumberFromOneBillionIsATimestamp(): void
    {
        $response = new RecordingHttpResponse();
        $response->setCookie('a', '1', 1_000_000_000);
        $response->setCookie('b', '1', 999_999_999);

        $this->assertStringContainsString('Max-Age=0;', $response->recordedHeaders()['Set-Cookie'][0], 'a timestamp in the past expires the cookie');
        $this->assertStringContainsString('Max-Age=999999999;', $response->recordedHeaders()['Set-Cookie'][1]);
    }

    public function testASameSiteNoneCookieIsSecureLikeInNette(): void
    {
        $response = new RecordingHttpResponse();
        $response->setCookie('a', '1', null, null, null, false, null, 'None');

        $this->assertStringContainsString('; secure;', $response->recordedHeaders()['Set-Cookie'][0]);
    }

    public function testAnInvalidCookieIsRefusedLikeInNette(): void
    {
        $response = new RecordingHttpResponse();

        foreach ([['a b', 'x', null], ['', 'x', null], ['a', 'x', null, '/a;b'], ['a', 'x', null, null, 'example.com,other.com'], ['a', 'x', null, null, null, null, null, 'La x']] as $cookie) {
            try {
                $response->setCookie(...$cookie);
                $this->fail('an invalid cookie is accepted');
            } catch (InvalidArgumentException) {
                $this->assertArrayNotHasKey('Set-Cookie', $response->recordedHeaders());
            }
        }
    }

    public function testRedirectKeepsTheBodyOfNette(): void
    {
        $response = new RecordingHttpResponse();

        ob_start();
        $response->redirect('/a?b="c"', 301);
        $body = ob_get_clean();
        ob_start();
        $response->redirect('mailto:tom@example.com');
        $mail = ob_get_clean();
        ob_start();
        $response->redirect('MAILTO:tom@example.com');
        $capitals = ob_get_clean();

        $this->assertSame('', $capitals, 'the scheme of a URL is the same in capitals');
        $this->assertSame('<h1>Redirect</h1>' . "\n\n" . '<p><a href="/a?b=&quot;c&quot;">Please click here to continue</a>.</p>', $body);
        $this->assertSame('', $mail, 'Nette writes no body for a URL with a scheme that is not http');
        $this->assertSame(302, $response->getCode());
    }

    public function testSendAsFileSetsTheDispositionOfNette(): void
    {
        $response = new RecordingHttpResponse();
        $response->sendAsFile('my "report".csv');

        $this->assertSame('attachment; filename="my report.csv"; filename*=utf-8\'\'my%20%22report%22.csv', $response->getHeader('Content-Disposition'));
    }
}
