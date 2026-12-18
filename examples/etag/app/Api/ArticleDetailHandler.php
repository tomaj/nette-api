<?php

declare(strict_types=1);

namespace App\Api;

use App\Articles;
use DateTimeImmutable;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Caching\CacheControl;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * One article with its version as the ETag. A client that has this version gets 304 and the body is not built.
 */
#[Get(1, 'articles', 'detail')]
final class ArticleDetailHandler extends BaseHandler
{
    public function __construct(private readonly Articles $articles)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'Article detail';
    }

    public function params(): array
    {
        return [new GetInputParam('id')->setRequired()];
    }

    public function outputs(): array
    {
        return [
            // documents the headers and the 304 in OpenAPI
            (new JsonOutput(200, '{"type": "object", "required": ["id", "title"], "properties": {"id": {"type": "integer"}, "title": {"type": "string"}}}'))
                ->documentCaching(etag: true, lastModified: true, cacheControl: self::cacheControl()),
            new JsonOutput(404, '{"type": "object"}'),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        $article = $this->articles->find((int) $params['id']);
        if ($article === null) {
            return new JsonApiResponse(404, ['status' => 'error', 'message' => 'Article not found']);
        }

        $etag = 'v' . $article['version'];
        $updatedAt = new DateTimeImmutable($article['updated_at']);
        if ($notModified = $this->notModified(etag: $etag, lastModified: $updatedAt, cacheControl: self::cacheControl())) {
            return $notModified;
        }

        return (new JsonApiResponse(200, ['id' => $article['id'], 'title' => $article['title']]))
            ->withETag($etag)
            ->withLastModified($updatedAt)
            ->withCacheControl(self::cacheControl());
    }

    private static function cacheControl(): CacheControl
    {
        return CacheControl::private()->maxAge(0)->mustRevalidate();
    }
}
