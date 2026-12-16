<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use JsonException;
use LogicException;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\ParamInterface;

/**
 * Cursor and limit of a request, for a list that continues after the last item the client saw.
 *
 * A cursor holds any JSON value, for example the id of the last item, and is signed with HMAC-SHA256 so a client cannot
 * change it: the wire form is base64url(json).base64url(hmac).
 */
final readonly class CursorPagination
{
    public const string CURSOR = 'cursor';

    public const string LIMIT = 'limit';

    private const int MAX_CURSOR_LENGTH = 2048;

    private const string ALGORITHM = 'sha256';

    /**
     * @param mixed $cursor the value the previous response signed, null for the first page
     */
    public function __construct(public mixed $cursor, public int $limit, private string $secret)
    {
        if ($secret === '') {
            throw new LogicException('Cursors are signed with a secret, and the secret is empty. Set api.pagination.cursorSecret, for example cursorSecret: %env.API_CURSOR_SECRET%.');
        }
    }

    /**
     * The cursor and limit params, spread them into params() of a handler
     *
     * @return list<ParamInterface>
     */
    public static function params(int $defaultLimit = OffsetPagination::DEFAULT_LIMIT, int $maxLimit = OffsetPagination::MAX_LIMIT): array
    {
        PaginationLimits::check($defaultLimit, $maxLimit);

        return [
            (new GetInputParam(self::CURSOR))
                ->setDescription('Opaque cursor from the next or prev link of the previous response, leave it out for the first page')
                ->setOpenApiSchema(['type' => 'string', 'maxLength' => self::MAX_CURSOR_LENGTH]),
            (new GetInputParam(self::LIMIT))
                ->setDefault($defaultLimit)
                ->setDescription('Items per page')
                ->setOpenApiSchema(['type' => 'integer', 'minimum' => 1, 'maximum' => $maxLimit, 'default' => $defaultLimit]),
        ];
    }

    /**
     * @param array<string, mixed> $params the params of handle()
     * @throws InvalidPaginationException a limit out of bounds or a cursor that is not the one the API signed, answered with 400
     */
    public static function fromParams(array $params, string $secret, int $defaultLimit = OffsetPagination::DEFAULT_LIMIT, int $maxLimit = OffsetPagination::MAX_LIMIT): self
    {
        return self::fromValues($params[self::CURSOR] ?? null, $params[self::LIMIT] ?? null, $secret, $defaultLimit, $maxLimit);
    }

    /**
     * For a typed input DTO: pass its cursor and limit properties. A null or empty cursor is the first page.
     *
     * @throws InvalidPaginationException a limit out of bounds or a cursor that is not the one the API signed, answered with 400
     */
    public static function fromValues(mixed $cursor, mixed $limit, string $secret, int $defaultLimit = OffsetPagination::DEFAULT_LIMIT, int $maxLimit = OffsetPagination::MAX_LIMIT): self
    {
        PaginationLimits::check($defaultLimit, $maxLimit);
        $pagination = new self(null, PaginationLimits::integer(self::LIMIT, $limit, $defaultLimit, $maxLimit), $secret);
        if ($cursor === null || $cursor === '') {
            return $pagination;
        }

        return new self($pagination->decode($cursor), $pagination->limit, $secret);
    }

    /**
     * The cursor to put in a link or in meta
     *
     * @param mixed $value a JSON value, for example the id of the last item of the page
     */
    public function encode(mixed $value): string
    {
        $payload = self::base64Url(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        return $payload . '.' . self::base64Url(hash_hmac(self::ALGORITHM, $payload, $this->secret, true));
    }

    private function decode(mixed $cursor): mixed
    {
        $invalid = new InvalidPaginationException(self::CURSOR, 'cursor is not valid.');
        if (!is_string($cursor) || strlen($cursor) > self::MAX_CURSOR_LENGTH) {
            throw $invalid;
        }
        $parts = explode('.', $cursor);
        if (count($parts) !== 2) {
            throw $invalid;
        }
        [$payload, $signature] = $parts;
        // the signature is checked before anything is decoded from the payload
        if (!hash_equals(self::base64Url(hash_hmac(self::ALGORITHM, $payload, $this->secret, true)), $signature)) {
            throw $invalid;
        }
        $json = base64_decode(strtr($payload, '-_', '+/'), true);
        try {
            return json_decode($json === false ? '' : $json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // signed by this API, so only a cursor made with another format reaches this
            throw $invalid;
        }
    }

    private static function base64Url(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}
