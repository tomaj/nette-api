<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Nette\Security\IIdentity;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Output\RedirectOutput;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\RedirectResponse;
use Tomaj\NetteApi\Response\TextApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Its id decides what it answers, so a test can pick the output, the status or an exception
 */
final class ArticleHandler extends BaseHandler
{
    public const string SCHEMA = '{"type": "object", "required": ["id", "title"], "properties": {"id": {"type": "integer"}, "title": {"type": ["string", "null"]}, "user": {"type": ["string", "null"]}}, "additionalProperties": false}';

    #[\Override]
    public function params(): array
    {
        return [new GetInputParam('id')->setRequired()];
    }

    #[\Override]
    public function outputs(): array
    {
        return [
            new JsonOutput(200, self::SCHEMA),
            new JsonOutput(203, '{"type": "object", "properties": {"author": {"$ref": "#/definitions/author"}, "tags": {"type": "array", "items": {"type": "object", "properties": {}}}}, "definitions": {"author": {"type": "object", "required": ["name"], "properties": {"name": {"type": "string"}}}}}'),
            new RedirectOutput(302),
        ];
    }

    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        $identity = $this->getSecurityIdentity();

        return match ($params['id']) {
            'boom' => throw new \RuntimeException('the database is gone'),
            'wrong' => new JsonApiResponse(200, ['id' => 'one']),
            'created' => new JsonApiResponse(201, ['id' => 1]),
            'author' => new JsonApiResponse(203, ['author' => ['name' => 'Ada'], 'tags' => []]),
            'nameless' => new JsonApiResponse(203, ['author' => new \stdClass()]),
            'text' => new TextApiResponse(200, 'hello'),
            'moved' => new RedirectResponse('/elsewhere'),
            default => new JsonApiResponse(200, [
                'id' => (int) $params['id'],
                'title' => $params['id'] === '2' ? null : 'Hello',
                'user' => $identity instanceof IIdentity ? $identity->getId() . ':' . implode(',', $identity->getRoles()) : null,
            ]),
        };
    }
}
