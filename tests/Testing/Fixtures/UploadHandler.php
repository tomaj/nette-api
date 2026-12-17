<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Tomaj\NetteApi\Handlers\TypedHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class UploadHandler extends TypedHandler
{
    public function handleDto(UploadInput $input): ResponseInterface
    {
        return new JsonApiResponse(200, [
            'label' => $input->label,
            'name' => $input->document->originalName,
            'type' => $input->document->clientContentType,
            'size' => $input->document->size,
            'content' => file_get_contents($input->document->temporaryPath),
        ]);
    }
}
