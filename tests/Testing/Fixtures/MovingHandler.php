<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Nette\Http\IRequest;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\FileInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Reads uploads both ways: the params from $_FILES and the Nette request
 */
final class MovingHandler extends BaseHandler
{
    public function __construct(private readonly IRequest $request)
    {
        parent::__construct();
    }

    #[\Override]
    public function params(): array
    {
        return [new FileInputParam('photos')->setMulti()];
    }

    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        $names = [];
        foreach ($params['photos'] as $photo) {
            $names[] = $photo['name'];
        }
        $uploads = [];
        foreach ($this->request->getFiles()['photos'] ?? [] as $upload) {
            $uploads[] = [$upload->getUntrustedName(), $upload->getContents()];
        }

        return new JsonApiResponse(200, ['params' => $names, 'request' => $uploads, 'files' => array_column($params['photos'], 'tmp_name'), 'fields' => array_keys($this->request->getFiles())]);
    }
}
