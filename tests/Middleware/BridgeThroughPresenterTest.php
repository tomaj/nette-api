<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nette\Application\IResponse;
use Nette\Http\Url;
use PHPUnit\Framework\Attributes\DataProvider;
use Nette\Http\Request;
use Nette\Http\Response as HttpResponse;
use Nette\Http\UrlScript;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Psr\PsrApiResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Test\Error\LogDirectory;

/**
 * The bridge between Nette and PSR-7 keeps what a project without middlewares of its own has in 3.x: a response is sent
 * once, and a request a client makes up does not fail before the error handler (issue 209: headers survive the bridge).
 */
final class BridgeThroughPresenterTest extends TestCase
{
    use LogDirectory {
        setUp as private setUpLogDirectory;
        tearDown as private tearDownLogDirectory;
    }

    protected function setUp(): void
    {
        $this->setUpLogDirectory();
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $this->tearDownLogDirectory();
    }

    private function send(IResponse $response): string
    {
        ob_start();
        $response->send(new Request(new UrlScript('http://localhost/')), new HttpResponse());
        return (string) ob_get_clean();
    }

    public function testWithoutMiddlewaresOfTheProjectTheResponseOfTheHandlerIsNotRenderedBeforeNetteSendsIt(): void
    {
        $pipeline = new Pipeline(withMiddlewares: false);

        $response = $pipeline->run();

        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $this->assertSame(0, $pipeline->sends, 'the library stages need only the status of the response');
        $this->assertSame('{"n":"5"}', $this->send($response));
        $this->assertSame(1, $pipeline->sends);
    }

    public function testWithAMiddlewareOfTheProjectTheResponseOfTheHandlerIsRenderedOnceAndSentFromThePsrResponse(): void
    {
        $pipeline = new Pipeline();

        $response = $pipeline->run();

        $this->assertInstanceOf(PsrApiResponse::class, $response);
        $this->assertSame(1, $pipeline->sends);
        $this->assertSame('{"n":"5"}', $this->send($response));
        $this->assertSame(1, $pipeline->sends, 'sending the answer does not run the response again');
    }

    /**
     * @return iterable<string, array{Request}>
     */
    public static function clientRequests(): iterable
    {
        $url = new UrlScript('https://api.example.com/api/v1/users/list', '/');
        yield 'a header with a number as its name' => [new Request($url, headers: [123 => 'x', 'X-Fine' => 'y'])];
        yield 'a control character in a header value' => [new Request($url, headers: ['X-Bad' => "a\x01b", 'X-Fine' => 'y'])];
        yield 'a port above 65535 in the host' => [new Request(new UrlScript(new Url('https://api.example.com/api/v1/users/list?n=5')->setPort(99999), '/'))];
    }

    #[DataProvider('clientRequests')]
    public function testARequestThatOnlyAClientCanMakeIsAnsweredLikeAnyOther(Request $http): void
    {
        foreach ([false, true] as $withMiddlewares) {
            $pipeline = new Pipeline(withMiddlewares: $withMiddlewares);
            $pipeline->httpRequest = $http;

            $response = $pipeline->run();

            $this->assertSame(200, $response->getCode());
            $this->assertSame('{"n":"5"}', $this->send($response));
        }
    }
}
