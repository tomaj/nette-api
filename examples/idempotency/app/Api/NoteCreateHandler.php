<?php

declare(strict_types=1);

namespace App\Api;

use App\Model\Ledger;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Its endpoint has no idempotency, so every request runs it, with an Idempotency-Key header or without.
 */
final class NoteCreateHandler extends BaseHandler
{
    public function __construct(private readonly Ledger $ledger)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'Write a note';
    }

    public function params(): array
    {
        return [
            (new PostInputParam('text'))->setRequired(),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        $note = $this->ledger->add('notes', ['text' => $params['text']]);

        return new JsonApiResponse(201, ['note' => $note, 'text' => $params['text']]);
    }
}
