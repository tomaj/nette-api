<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination;

use Nette\Http\IResponse;
use Nette\Http\Response;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Pagination\CursorPagination;
use Tomaj\NetteApi\Pagination\OffsetPagination;
use Tomaj\NetteApi\Pagination\PaginatedResponse;
use Tomaj\NetteApi\Pagination\PaginationKeys;
use Tomaj\NetteApi\Pagination\PaginationLinks;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;

final class PaginatedResponseTest extends TestCase
{
    private const string BASE = 'https://example.com/api/v1/users';

    public function testAMiddlePageHasEveryLink(): void
    {
        $response = PaginatedResponse::offset([['id' => 21]], new OffsetPagination(2, 20), 134, $this->links(['q' => 'ada']));

        $this->assertSame(200, $response->getCode());
        $this->assertSame([
            'data' => [['id' => 21]],
            'meta' => ['limit' => 20, 'total' => 134, 'page' => 2, 'pages' => 7],
            'links' => [
                'first' => self::BASE . '?q=ada&page=1&limit=20',
                'prev' => self::BASE . '?q=ada&page=1&limit=20',
                'next' => self::BASE . '?q=ada&page=3&limit=20',
                'last' => self::BASE . '?q=ada&page=7&limit=20',
            ],
        ], $response->getPayload());
        $this->assertSame(
            '<' . self::BASE . '?q=ada&page=1&limit=20>; rel="first", <' . self::BASE . '?q=ada&page=1&limit=20>; rel="prev", <' . self::BASE . '?q=ada&page=3&limit=20>; rel="next", <' . self::BASE . '?q=ada&page=7&limit=20>; rel="last"',
            $response->linkHeader(),
        );
    }

    public function testTheFirstPageHasNoPrevAndTheLastHasNoNext(): void
    {
        $first = PaginatedResponse::offset([], new OffsetPagination(1, 20), 134, $this->links());
        $last = PaginatedResponse::offset([], new OffsetPagination(7, 20), 134, $this->links());

        $this->assertSame(['first', 'next', 'last'], array_keys($first->getLinks()));
        $this->assertSame(['first', 'prev', 'last'], array_keys($last->getLinks()));
        $this->assertSame(self::BASE . '?page=6&limit=20', $last->getLinks()['prev']);
    }

    public function testASinglePageHasOnlyFirstAndLast(): void
    {
        $response = PaginatedResponse::offset([['id' => 1]], new OffsetPagination(1, 20), 0, $this->links());

        $this->assertSame(['first', 'last'], array_keys($response->getLinks()));
        $this->assertSame(1, $response->getPayload()['meta']['pages']);
    }

    public function testAPastTheEndPageLinksBackToTheLastPage(): void
    {
        $response = PaginatedResponse::offset([], new OffsetPagination(9, 20), 134, $this->links());

        $this->assertSame(self::BASE . '?page=7&limit=20', $response->getLinks()['prev']);
        $this->assertArrayNotHasKey('next', $response->getLinks());
    }

    public function testWithoutLinksThereIsNoLinksKeyAndNoHeader(): void
    {
        $response = PaginatedResponse::offset([['id' => 1]], new OffsetPagination(1, 20), 1);

        $this->assertSame(['data', 'meta'], array_keys($response->getPayload()));
        $this->assertSame([], $response->getLinks());
        $this->assertSame('', $response->linkHeader());
        $this->assertArrayNotHasKey('Link', $this->send($response));
    }

    public function testTheLinkHeaderIsSent(): void
    {
        $response = PaginatedResponse::offset([], new OffsetPagination(2, 20), 134, $this->links());

        $this->assertSame($response->linkHeader(), $this->send($response)['Link']);
    }

    public function testTheBodyIsSentAsJson(): void
    {
        $response = PaginatedResponse::offset([['id' => 1]], new OffsetPagination(1, 20), 1);

        ob_start();
        $response->send(ApiFixtures::request(), new Response());
        $body = (string) ob_get_clean();

        $this->assertSame('{"data":[{"id":1}],"meta":{"limit":20,"total":1,"page":1,"pages":1}}', $body);
    }

    public function testTheKeysAreConfigurable(): void
    {
        $keys = new PaginationKeys(data: 'items', meta: 'paging', links: 'urls');

        $offset = PaginatedResponse::offset([1], new OffsetPagination(1, 20), 25, $this->links(), $keys);
        $cursor = PaginatedResponse::cursor([1], new CursorPagination(null, 20, str_repeat('s', 16)), 5, null, $this->links(), $keys);

        $this->assertSame(['items', 'paging', 'urls'], array_keys($offset->getPayload()));
        $this->assertSame(['items', 'paging', 'urls'], array_keys($cursor->getPayload()));
    }

    public function testACursorPageHasSignedNextAndPrevCursors(): void
    {
        $secret = 'a-secret-of-32-characters-or-more';
        $pagination = CursorPagination::fromParams(['limit' => '10'], $secret);

        $response = PaginatedResponse::cursor([['id' => 5]], $pagination, nextCursor: 15, prevCursor: 0, links: $this->links(['q' => 'ada']));

        $payload = $response->getPayload();
        $next = $pagination->encode(15);
        $prev = $pagination->encode(0);
        $this->assertSame(['limit' => 10, 'next_cursor' => $next, 'prev_cursor' => $prev], $payload['meta']);
        $this->assertSame([
            'first' => self::BASE . '?q=ada&limit=10',
            'prev' => self::BASE . '?q=ada&cursor=' . $prev . '&limit=10',
            'next' => self::BASE . '?q=ada&cursor=' . $next . '&limit=10',
        ], $payload['links']);
        $this->assertSame(15, CursorPagination::fromParams(['cursor' => $next], $secret)->cursor);
    }

    public function testTheLastCursorPageHasNoNextLink(): void
    {
        $pagination = new CursorPagination(null, 10, str_repeat('s', 16));

        $response = PaginatedResponse::cursor([], $pagination, links: $this->links());

        $this->assertSame(['limit' => 10, 'next_cursor' => null, 'prev_cursor' => null], $response->getPayload()['meta']);
        $this->assertSame(['first'], array_keys($response->getLinks()));
    }

    public function testTheFirstLinkDropsTheCursorOfTheRequestQuery(): void
    {
        $links = new PaginationLinks(ApiFixtures::apiLink(), new EndpointIdentifier('GET', 1, 'users'), ['cursor' => 'old', 'q' => 'ada']);
        $response = PaginatedResponse::cursor([], new CursorPagination(null, 10, str_repeat('s', 16)), links: $links);

        $this->assertSame(self::BASE . '?q=ada&limit=10', $response->getLinks()['first']);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function links(array $query = []): PaginationLinks
    {
        return new PaginationLinks(ApiFixtures::apiLink(), new EndpointIdentifier('GET', 1, 'users'), $query);
    }

    /**
     * @return array<string, string> the headers the response set
     */
    private function send(PaginatedResponse $response): array
    {
        $headers = [];
        $httpResponse = $this->createStub(IResponse::class);
        $httpResponse->method('addHeader')->willReturnCallback(static function (string $name, ?string $value) use (&$headers, $httpResponse): IResponse {
            $headers[$name] = (string) $value;
            return $httpResponse;
        });
        ob_start();
        $response->send(ApiFixtures::request(), $httpResponse);
        ob_end_clean();

        return $headers;
    }
}
