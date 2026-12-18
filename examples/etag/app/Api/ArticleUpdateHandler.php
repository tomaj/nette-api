<?php

declare(strict_types=1);

namespace App\Api;

use App\Articles;
use Tomaj\NetteApi\Attribute\Put;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\PutInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Renames an article. A client sends If-Match with the ETag it has read; when somebody changed the article since, it gets 412.
 */
#[Put(1, 'articles', 'detail')]
final class ArticleUpdateHandler extends BaseHandler
{
    public function __construct(private readonly Articles $articles)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'Rename an article';
    }

    public function params(): array
    {
        return [new GetInputParam('id')->setRequired(), new PutInputParam('title')->setRequired()];
    }

    public function outputs(): array
    {
        return [
            // an ETag on a PUT documents the 412
            (new JsonOutput(200, '{"type": "object", "required": ["id", "title"], "properties": {"id": {"type": "integer"}, "title": {"type": "string"}}}'))
                ->documentCaching(etag: true),
            new JsonOutput(404, '{"type": "object"}'),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        $id = (int) $params['id'];
        $article = $this->articles->find($id);
        if ($failed = $this->preconditionFailed(etag: $article === null ? null : 'v' . $article['version'])) {
            return $failed;
        }
        if ($article === null) {
            return new JsonApiResponse(404, ['status' => 'error', 'message' => 'Article not found']);
        }

        if (!$this->articles->rename($id, (string) $params['title'], $article['version'])) {
            // somebody wrote between find() and rename()
            return new JsonApiResponse(409, ['status' => 'error', 'message' => 'The article changed, read it again']);
        }

        return (new JsonApiResponse(200, ['id' => $id, 'title' => $params['title']]))->withETag('v' . ($article['version'] + 1));
    }
}
