<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination;

use Tracy\Debugger;
use PHPUnit\Framework\Attributes\RequiresMethod;
use Nette\InvalidStateException;
use Nette\Application\Request;
use Nette\DI\Container;
use Nette\Http\Response as HttpResponse;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Input\RequestInput;
use Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator;
use Tomaj\NetteApi\Pagination\CursorPagination;
use Tomaj\NetteApi\Pagination\PaginatedResponse;
use Tomaj\NetteApi\Pagination\PaginationConfig;
use Tomaj\NetteApi\Params\PathValues;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Test\Pagination\Fixtures\ListedHandler;
use Tomaj\NetteApi\Test\Pagination\Fixtures\PagedUsersCursorHandler;
use Tomaj\NetteApi\Test\Pagination\Fixtures\PagedUsersHandler;

/**
 * A request through ApiPresenter: a refused page, limit or cursor answers 400 and a good one is checked against the output
 */
final class PaginationRequestTest extends TestCase
{
    private const string SECRET = 'a-secret-of-32-characters-or-more';

    /** @var array<array-key, mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        RequestInput::reset();
        PathValues::reset();
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_GET = [];
        RequestInput::reset();
        PathValues::reset();
    }

    public function testAGoodRequestAnswersAPageThatMatchesItsOutput(): void
    {
        $_GET = ['page' => '2', 'limit' => '3'];

        $response = $this->request(new ListedHandler(ApiFixtures::apiLink()));

        $this->assertInstanceOf(PaginatedResponse::class, $response);
        $this->assertSame(200, $response->getCode());
        $this->assertSame(['limit' => 3, 'total' => 7, 'page' => 2, 'pages' => 3], $response->getPayload()['meta']);
        $this->assertSame(['first', 'prev', 'next', 'last'], array_keys($response->getLinks()));
        $this->assertSame('https://example.com/api/v1/users?q=ada&page=3&limit=3', $response->getLinks()['next']);
    }

    public function testWithoutParamsTheDefaultsOfParamsApply(): void
    {
        $response = $this->request(new ListedHandler(ApiFixtures::apiLink()));

        $this->assertSame(200, $response->getCode());
        $this->assertSame(['limit' => 2, 'total' => 7, 'page' => 1, 'pages' => 4], $response->getPayload()['meta']);
    }

    #[RequiresMethod(Debugger::class, 'log')]
    public function testALimitOverTheMaxAnswers400WithTheParam(): void
    {
        $_GET = ['limit' => '6'];

        $response = $this->request(new ListedHandler(ApiFixtures::apiLink()));

        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $this->assertSame(400, $response->getCode());
        $this->assertSame(['status' => 'error', 'message' => 'wrong input', 'detail' => ['limit' => ['limit must be at most 5.']]], $response->getPayload());
    }

    #[RequiresMethod(Debugger::class, 'log')]
    public function testAPageThatIsNotANumberAnswers400(): void
    {
        $_GET = ['page' => 'abc'];

        $response = $this->request(new ListedHandler(ApiFixtures::apiLink()));

        $this->assertSame(400, $response->getCode());
        $this->assertStringContainsString('page must be a whole number from 1.', (string) json_encode($response->getPayload()));
    }

    #[RequiresMethod(Debugger::class, 'log')]
    public function testATamperedCursorAnswers400AndAGenuineOneAnswers200(): void
    {
        $config = new PaginationConfig(cursorSecret: self::SECRET);
        $handler = new class ($config) extends BaseHandler {
            public function __construct(private readonly PaginationConfig $config)
            {
                parent::__construct();
            }

            public function params(): array
            {
                return $this->config->cursorParams();
            }

            public function handle(array $params): ResponseInterface
            {
                $cursor = $this->config->cursorFromParams($params);
                return $this->config->cursorResponse([['id' => 1]], $cursor, nextCursor: is_int($cursor->cursor) ? $cursor->cursor + 1 : 1);
            }
        };
        $good = CursorPagination::fromParams([], self::SECRET)->encode(7);

        $_GET = ['cursor' => $good];
        $ok = $this->request($handler);
        $_GET = ['cursor' => $good . 'x'];
        RequestInput::reset();
        $refused = $this->request($handler);

        $this->assertSame(200, $ok->getCode());
        $this->assertSame(CursorPagination::fromParams([], self::SECRET)->encode(8), $ok->getPayload()['meta']['next_cursor']);
        $this->assertSame(400, $refused->getCode());
        $this->assertStringContainsString('cursor is not valid.', (string) json_encode($refused->getPayload()));
    }

    #[RequiresMethod(Debugger::class, 'log')]
    public function testATypedHandlerAnswersWithTheLimitsOfTheConfig(): void
    {
        $handler = new PagedUsersHandler(new PaginationConfig(defaultLimit: 4, maxLimit: 6));

        $_GET = ['page' => '3'];
        $ok = $this->request($handler);
        $_GET = ['limit' => '7'];
        RequestInput::reset();
        $refused = $this->request($handler);

        $this->assertSame(200, $ok->getCode());
        $this->assertSame([['id' => 9]], $ok->getPayload()['data']);
        $this->assertSame(['limit' => 4, 'total' => 50, 'page' => 3, 'pages' => 13], $ok->getPayload()['meta']);
        $this->assertSame(400, $refused->getCode());
        $this->assertStringContainsString('limit must be at most 6.', (string) json_encode($refused->getPayload()));
    }

    public function testATypedHandlerRefusesATamperedCursor(): void
    {
        $handler = new PagedUsersCursorHandler(new PaginationConfig(cursorSecret: self::SECRET));
        $good = CursorPagination::fromParams([], self::SECRET)->encode(4);

        $_GET = ['cursor' => $good];
        $ok = $this->request($handler);
        $_GET = ['cursor' => 'AAAA.' . explode('.', $good)[1]];
        RequestInput::reset();
        $refused = $this->request($handler);

        $this->assertSame(200, $ok->getCode());
        $this->assertSame([['id' => 5]], $ok->getPayload()['data']);
        $this->assertSame(400, $refused->getCode());
    }

    public function testAHandlerWithoutAnEndpointCannotMakeLinks(): void
    {
        $handler = new ListedHandler(ApiFixtures::apiLink());

        $this->expectException(InvalidStateException::class);
        $this->expectExceptionMessage('The handler has no endpoint yet');
        $handler->handle([]);
    }

    private function request(BaseHandler $handler): JsonApiResponse
    {
        $apiDecider = new ApiDecider(new Container());
        $apiDecider->addApi(new EndpointIdentifier('GET', 1, 'users'), $handler, new NoAuthorization());
        $presenter = new ApiPresenter();
        $presenter->apiDecider = $apiDecider;
        $presenter->response = new HttpResponse();
        $presenter->context = new Container();
        $presenter->outputConfigurator = new DebuggerConfigurator();
        $presenter->errorHandler = new DefaultErrorHandler($presenter->outputConfigurator);

        $response = $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users']));
        $this->assertInstanceOf(JsonApiResponse::class, $response);

        return $response;
    }
}
