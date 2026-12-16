<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination;

use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\OpenApi\PathBuilder;
use Tomaj\NetteApi\OpenApi\SchemaRegistry;
use Tomaj\NetteApi\Pagination\CursorPagination;
use Tomaj\NetteApi\Pagination\OffsetPagination;
use Tomaj\NetteApi\Pagination\PaginatedOutput;
use Tomaj\NetteApi\Pagination\PaginatedResponse;
use Tomaj\NetteApi\Pagination\PaginationKeys;
use Tomaj\NetteApi\Pagination\PaginationLinks;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ConfigurableHandler;
use Tomaj\NetteApi\Test\Pagination\Fixtures\ListedHandler;

final class PaginationOpenApiTest extends TestCase
{
    private const array ITEM = ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]];

    public function testAnOffsetListIsDocumentedWithItsParamsWrapperAndLinkHeader(): void
    {
        $operation = $this->operation(new ListedHandler(ApiFixtures::apiLink()));

        $this->assertMatchesSnapshot('offset-list.json', $operation);
    }

    public function testACursorListWithRenamedKeysIsDocumented(): void
    {
        $keys = new PaginationKeys('items', 'paging', 'urls');
        $operation = $this->operation(new ConfigurableHandler(CursorPagination::params(defaultLimit: 10, maxLimit: 30), [PaginatedOutput::cursor(self::ITEM, $keys)]));

        $this->assertMatchesSnapshot('cursor-list-renamed-keys.json', $operation);
    }

    public function testAnOffsetResponseMatchesItsOutput(): void
    {
        $output = PaginatedOutput::offset(self::ITEM);
        $response = PaginatedResponse::offset([['id' => 1]], new OffsetPagination(1, 20), 1, $this->links());

        $this->assertTrue($output->validate($response)->isOk());
        $this->assertTrue($output->validate(PaginatedResponse::offset([['id' => 1]], new OffsetPagination(1, 20), 1))->isOk(), 'links are optional');
    }

    public function testACursorResponseMatchesItsOutput(): void
    {
        $output = PaginatedOutput::cursor(self::ITEM);
        $pagination = new CursorPagination(null, 10, str_repeat('s', 16));

        $this->assertTrue($output->validate(PaginatedResponse::cursor([['id' => 1]], $pagination, 5, null, $this->links()))->isOk());
        $this->assertTrue($output->validate(PaginatedResponse::cursor([], $pagination))->isOk(), 'the cursors are null on the last page');
    }

    public function testAResponseWithAnotherItemOrAnotherShapeIsRefused(): void
    {
        $output = PaginatedOutput::offset(self::ITEM);

        $this->assertFalse($output->validate(PaginatedResponse::offset([['id' => 'one']], new OffsetPagination(1, 20), 1))->isOk());
        $this->assertFalse($output->validate(new JsonApiResponse(200, ['data' => [], 'meta' => ['limit' => 20]]))->isOk());
        $this->assertFalse(PaginatedOutput::cursor(self::ITEM)->validate(PaginatedResponse::offset([], new OffsetPagination(1, 20), 0))->isOk());
        $this->assertFalse(PaginatedOutput::offset(self::ITEM, new PaginationKeys('items'))->validate(PaginatedResponse::offset([], new OffsetPagination(1, 20), 0))->isOk());
    }

    public function testTheItemSchemaCanBeJsonText(): void
    {
        $fromText = PaginatedOutput::offset((string) json_encode(self::ITEM));

        $this->assertSame(PaginatedOutput::offset(self::ITEM)->getSchema(), $fromText->getSchema());
    }

    public function testTheDescriptionAndCodeOfTheOutput(): void
    {
        $output = PaginatedOutput::offset(self::ITEM, description: 'Users');

        $this->assertSame(200, $output->getCode());
        $this->assertSame('Users', $output->getDescription());
        $this->assertSame('A page of the list', PaginatedOutput::cursor(self::ITEM)->getDescription());
    }

    private function links(): PaginationLinks
    {
        return new PaginationLinks(ApiFixtures::apiLink(), new EndpointIdentifier('GET', 1, 'users'));
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(BaseHandler $handler): array
    {
        return new PathBuilder()->buildOperation(
            new Api(new EndpointIdentifier('GET', 1, 'users'), $handler, new NoAuthorization()),
            new SchemaRegistry(),
        );
    }

    /**
     * @param array<mixed> $value
     */
    private function assertMatchesSnapshot(string $name, array $value): void
    {
        $actual = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        $file = __DIR__ . '/snapshots/' . $name;
        if (getenv('UPDATE_SNAPSHOTS')) {
            file_put_contents($file, $actual);
            self::markTestIncomplete('Snapshot ' . $name . ' was written');
        }
        $this->assertFileExists($file);
        $this->assertSame(file_get_contents($file), $actual);
    }
}
