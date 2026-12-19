<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\OpenApi;

use Nette\Http\IResponse;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\AuthorizationForbiddenInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Error\DefaultIdempotencyErrorHandler;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Misc\TypeHelper;
use Tomaj\NetteApi\Output\AbstractOutput;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Output\RedirectOutput;
use Tomaj\NetteApi\Pagination\PaginatedOutput;
use Tomaj\NetteApi\Params\InputParam;
use Tomaj\NetteApi\Params\MappedInputParam;
use Tomaj\NetteApi\Params\ParamInterface;

/**
 * Creates operation responses: default error responses and responses from handler outputs
 */
class ResponseBuilder implements ResponseBuilderInterface, IdempotencyResponseBuilderInterface
{
    private const string JSON_CONTENT_TYPE = 'application/json; charset=utf-8';

    private const string PROBLEM_CONTENT_TYPE = 'application/problem+json; charset=utf-8';

    /**
     * @param bool $problemDetails describe error responses as RFC 9457 application/problem+json
     *                             (use together with ProblemDetailsErrorHandler)
     */
    public function __construct(private readonly bool $problemDetails = false)
    {
    }

    /**
     * Schemas referenced by default error responses, they are added to components/schemas
     *
     * @return array<string, array<string, mixed>>
     */
    #[\Override]
    public function buildErrorSchemas(): array
    {
        if ($this->problemDetails) {
            return ['ProblemDetails' => self::problemDetailsSchema()];
        }

        return [
            'ErrorWrongInput' => [
                'type' => 'object',
                'properties' => [
                    'status' => [
                        'type' => 'string',
                        'enum' => ['error'],
                    ],
                    'message' => [
                        'type' => 'string',
                    ],
                ],
                'required' => ['status', 'message'],
            ],
            'ErrorUnauthorized' => [
                'type' => 'object',
                'properties' => [
                    'status' => [
                        'type' => 'string',
                        'enum' => ['error'],
                    ],
                    'message' => [
                        'type' => 'string',
                        'enum' => ['Authorization header HTTP_Authorization is not set', 'Authorization header contains invalid structure', 'Authorization header doesn\'t contain bearer token', 'API key is not set'],
                    ],
                ],
                'required' => ['status', 'message'],
            ],
            'InternalServerError' => [
                'type' => 'object',
                'properties' => [
                    'status' => [
                        'type' => 'string',
                        'enum' => ['error'],
                    ],
                    'message' => [
                        'type' => 'string',
                        'enum' => ['Internal server error'],
                    ],
                ],
                'required' => ['status', 'message'],
            ],
        ];
    }

    /**
     * @param bool $hasInput true if handler has params (adds 400 Bad request response)
     * @return array<int, array<string, mixed>>
     */
    #[\Override]
    public function build(ApiHandlerInterface $handler, ApiAuthorizationInterface $authorization, bool $hasInput, SchemaRegistry $schemaRegistry): array
    {
        $responses = [];
        if ($hasInput) {
            $responses[IResponse::S400_BAD_REQUEST] = $this->errorResponse('Bad request', 'ErrorWrongInput');
        }

        if (self::readsBody($handler)) {
            // a typed handler answers 415 for a body in a media type it does not read, see requestBody.content
            $responses[IResponse::S415_UnsupportedMediaType] = $this->unsupportedMediaTypeResponse();
        }

        if (!$authorization instanceof NoAuthorization) {
            $responses[IResponse::S401_Unauthorized] = $this->errorResponse('Operation forbidden', 'ErrorUnauthorized');
        }

        if ($authorization instanceof AuthorizationForbiddenInterface) {
            $responses[IResponse::S403_Forbidden] = $this->forbiddenResponse();
        }

        $responses[IResponse::S500_INTERNAL_SERVER_ERROR] = $this->errorResponse('Internal server error', 'InternalServerError');

        foreach ($handler->outputs() as $output) {
            if ($output instanceof JsonOutput) {
                $schema = $schemaRegistry->transform(TypeHelper::toArray(json_decode($output->getSchema(), true)));
                if (!isset($responses[$output->getCode()])) {
                    $responses[$output->getCode()] = [
                        'description' => $output->getDescription(),
                        'content' => [
                            'application/json; charset=utf-8' => [
                                'schema' => $schema,
                            ],
                        ],
                    ];
                    if ($output instanceof PaginatedOutput) {
                        $responses[$output->getCode()]['headers'] = ['Link' => [
                            'description' => 'Links to the first, previous and next page, and to the last page of a list with page numbers, RFC 8288',
                            'schema' => ['type' => 'string'],
                        ]];
                    }
                    if (!empty($examples = $output->getExamples())) {
                        if (count($examples) === 1) {
                            $example = is_string($output->getExample()) ? json_decode($output->getExample(), true) : $output->getExample();
                            $responses[$output->getCode()]['content']['application/json; charset=utf-8']['example'] = $example;
                        } else {
                            foreach ($examples as $exampleKey => $example) {
                                $example = is_string($example) ? json_decode($example, true) : $example;
                                $responses[$output->getCode()]['content']['application/json; charset=utf-8']['examples'][$exampleKey] = $example;
                            }
                        }
                    }
                } else {
                    $responses[$output->getCode()] = $this->appendOneOfSchema($responses[$output->getCode()], $schema);
                }
            }

            if ($output instanceof RedirectOutput) {
                $responses[$output->getCode()] = [
                    'description' => 'Redirect',
                    'headers' => [
                        'Location' => [
                            'description' => $output->getDescription(),
                            'schema' => [
                                'type' => 'string',
                            ],
                        ],
                    ],
                ];
            }
        }

        return $responses;
    }

    /**
     * @param array<int, array<string, mixed>> $responses
     * @return array<int, array<string, mixed>>
     */
    #[\Override]
    public function buildIdempotency(array $responses, ApiHandlerInterface $handler): array
    {
        // the key is checked on every request that has it, also on an endpoint without params
        $responses[IResponse::S400_BAD_REQUEST] ??= $this->errorResponse('Bad request', 'ErrorWrongInput');
        $responses = $this->idempotencyError($responses, IResponse::S409_Conflict, DefaultIdempotencyErrorHandler::CONFLICT);
        $responses = $this->idempotencyError($responses, IResponse::S422_UnprocessableEntity, DefaultIdempotencyErrorHandler::MISMATCH);

        foreach ($handler->outputs() as $output) {
            // a 5xx is never kept, so it is never sent again
            if ($output instanceof AbstractOutput && $output->getCode() < IResponse::S500_InternalServerError && isset($responses[$output->getCode()])) {
                $responses[$output->getCode()]['headers'] = [...TypeHelper::toArray($responses[$output->getCode()]['headers'] ?? []), IdempotencyPolicy::REPLAYED_HEADER => [
                    'description' => 'Sent with the value true when the response is the kept response of an earlier request with the same Idempotency-Key',
                    'schema' => ['type' => 'string', 'enum' => ['true']],
                ]];
            }
        }

        return $responses;
    }

    /**
     * A handler may declare an output with the same status: its response stays and the idempotency answer is added to it
     *
     * @param array<int, array<string, mixed>> $responses
     * @return array<int, array<string, mixed>>
     */
    private function idempotencyError(array $responses, int $code, string $description): array
    {
        if (!isset($responses[$code])) {
            $responses[$code] = $this->errorResponse($description, 'ErrorWrongInput');
        } elseif ($this->problemDetails) {
            $responses[$code]['content'] = [...TypeHelper::toArray($responses[$code]['content'] ?? []), ...TypeHelper::toArray($this->errorResponse($description, 'ErrorWrongInput')['content'])];
        } else {
            $responses[$code] = $this->appendOneOfSchema($responses[$code], ['$ref' => '#/components/schemas/ErrorWrongInput']);
        }

        return $responses;
    }

    private static function readsBody(ApiHandlerInterface $handler): bool
    {
        // a typed body field or file has its media types, a BodyInputParam of params() reads any body media type and refuses others
        return array_any($handler->params(), static fn (ParamInterface $param): bool => $param->getType() === InputParam::TYPE_BODY || ($param instanceof MappedInputParam && $param->getContentTypes() !== []));
    }

    /**
     * RFC 9457 problem details object
     *
     * @return array<string, mixed>
     */
    public static function problemDetailsSchema(): array
    {
        return [
            'type' => 'object',
            'description' => 'RFC 9457 problem details',
            'properties' => [
                'type' => ['type' => 'string', 'format' => 'uri-reference', 'default' => 'about:blank'],
                'status' => ['type' => 'integer', 'minimum' => 400, 'maximum' => 599],
                'title' => ['type' => 'string'],
                'detail' => ['type' => 'string'],
                'instance' => ['type' => 'string', 'format' => 'uri-reference'],
                'requestId' => ['type' => 'string', 'description' => 'The request ID, also in the X-Request-Id header'],
                'errors' => [
                    'type' => 'array',
                    'description' => 'Validation errors (400)',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'parameter' => ['type' => 'string'],
                            'detail' => ['type' => 'string'],
                        ],
                        'required' => ['parameter', 'detail'],
                    ],
                ],
                'outputErrors' => [
                    'type' => 'array',
                    'description' => 'Output schema errors, one list per declared output (500 invalid-output, only with error details on)',
                    'items' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
            ],
            'required' => ['type', 'status', 'title'],
        ];
    }

    /**
     * @param string $legacySchema schema name used without problem details
     * @return array<string, mixed>
     */
    private function errorResponse(string $description, string $legacySchema): array
    {
        $contentType = $this->problemDetails ? self::PROBLEM_CONTENT_TYPE : self::JSON_CONTENT_TYPE;
        $schema = $this->problemDetails ? 'ProblemDetails' : $legacySchema;
        return [
            'description' => $description,
            'content' => [
                $contentType => [
                    'schema' => [
                        '$ref' => '#/components/schemas/' . $schema,
                    ],
                ],
            ],
        ];
    }

    /**
     * The 415 answer of a typed body. Its `detail` is a sentence (shown only when error details are on),
     * unlike the field map of a 400, so it has its own inline schema.
     *
     * @return array<string, mixed>
     */
    private function unsupportedMediaTypeResponse(): array
    {
        if ($this->problemDetails) {
            return $this->errorResponse('Unsupported media type', 'ErrorWrongInput');
        }

        return [
            'description' => 'Unsupported media type',
            'content' => [
                self::JSON_CONTENT_TYPE => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'status' => ['type' => 'string', 'enum' => ['error']],
                            'message' => ['type' => 'string'],
                            'detail' => ['type' => 'string', 'description' => 'Which media types the endpoint reads. Sent only when error details are on.'],
                        ],
                        'required' => ['status', 'message'],
                    ],
                ],
            ],
        ];
    }

    /**
     * The 403 answer of an authorization that knows the caller and does not let it in. An inline schema, so a specification
     * of an API without such endpoints has no schema it does not use.
     *
     * @return array<string, mixed>
     */
    private function forbiddenResponse(): array
    {
        if ($this->problemDetails) {
            return $this->errorResponse('Access denied', 'ErrorUnauthorized');
        }

        return [
            'description' => 'Access denied',
            'content' => [
                self::JSON_CONTENT_TYPE => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'status' => ['type' => 'string', 'enum' => ['error']],
                            'message' => ['type' => 'string'],
                        ],
                        'required' => ['status', 'message'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Adds another schema to an already defined JSON response, wrapping the existing schema to `oneOf`.
     *
     * @param array<string, mixed> $response
     * @param array<array-key, mixed>|null $schema
     * @return array<string, mixed>
     */
    private function appendOneOfSchema(array $response, ?array $schema): array
    {
        $contentType = self::JSON_CONTENT_TYPE;
        $content = TypeHelper::toArray($response['content'] ?? []);
        $jsonContent = TypeHelper::toArray($content[$contentType] ?? []);
        $existingSchema = $jsonContent['schema'] ?? null;

        if (is_array($existingSchema) && isset($existingSchema['oneOf']) && is_array($existingSchema['oneOf'])) {
            $existingSchema['oneOf'][] = $schema;
            $jsonContent['schema'] = $existingSchema;
        } else {
            unset($jsonContent['schema']);
            $jsonContent['schema'] = ['oneOf' => [$existingSchema, $schema]];
        }

        $content[$contentType] = $jsonContent;
        $response['content'] = $content;
        return $response;
    }
}
