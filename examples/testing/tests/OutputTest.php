<?php

declare(strict_types=1);

namespace Tests;

use App\Api\ArticleDetailHandler;
use PHPUnit\Framework\Attributes\TestWith;

/** The responses keep the shape that clients and the OpenAPI spec were promised. */
final class OutputTest extends ApiTestCase
{
    public function testArticleMatchesItsSchema(): void
    {
        $this->api()->get('/api/v1/articles?id=1')
            ->withToken('test-token')
            ->send()
            ->assertJsonMatchesSchema(ArticleDetailHandler::class);
    }

    #[TestWith([1])]
    #[TestWith([999])]
    public function testResponseIsInTheOpenApiSpec(int $id): void
    {
        $this->api()->get("/api/v1/articles?id=$id")
            ->withToken('test-token')
            ->send()
            ->assertMatchesOpenApi();
    }
}
