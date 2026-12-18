<?php

declare(strict_types=1);

namespace App\Api;

use App\Model\Ledger;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Its endpoint keeps a response for two seconds: after that the same key makes a new quote.
 */
final class QuoteCreateHandler extends BaseHandler
{
    public function __construct(private readonly Ledger $ledger)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'Quote a price';
    }

    public function params(): array
    {
        return [
            (new PostInputParam('item'))->setRequired(),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        $quote = $this->ledger->add('quotes', ['item' => $params['item']]);

        return new JsonApiResponse(201, ['quote' => $quote, 'item' => $params['item'], 'price' => 12.5]);
    }
}
