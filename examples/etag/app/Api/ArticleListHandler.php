<?php

declare(strict_types=1);

namespace App\Api;

use App\Articles;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Sets nothing: api: caching: gives it Cache-Control: no-store and an ETag made of the body
 */
#[Get(1, 'articles', 'list')]
final class ArticleListHandler extends BaseHandler
{
    public function __construct(private readonly Articles $articles)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'List of articles';
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['data' => array_map(static fn (array $article): array => ['id' => $article['id'], 'title' => $article['title']], $this->articles->list())]);
    }
}
