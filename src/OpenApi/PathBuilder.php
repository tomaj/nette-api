<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\OpenApi;

use Nette\Application\UI\InvalidLinkException;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Link\ApiLink;

/**
 * Creates paths (operations) of the spec from apis
 */
class PathBuilder implements PathBuilderInterface
{
    private readonly ParameterBuilderInterface $parameterBuilder;

    private readonly RequestBodyBuilderInterface $requestBodyBuilder;

    private readonly ResponseBuilderInterface $responseBuilder;

    private readonly SecuritySchemeBuilderInterface $securitySchemeBuilder;

    private readonly CachingBuilder $cachingBuilder;

    public function __construct(
        ?ParameterBuilderInterface $parameterBuilder = null,
        ?RequestBodyBuilderInterface $requestBodyBuilder = null,
        ?ResponseBuilderInterface $responseBuilder = null,
        ?SecuritySchemeBuilderInterface $securitySchemeBuilder = null,
        ?CachingConfig $caching = null,
    ) {
        $this->cachingBuilder = new CachingBuilder($caching ?? new CachingConfig());
        $this->parameterBuilder = $parameterBuilder ?? new ParameterBuilder();
        $this->requestBodyBuilder = $requestBodyBuilder ?? new RequestBodyBuilder();
        $this->responseBuilder = $responseBuilder ?? new ResponseBuilder();
        $this->securitySchemeBuilder = $securitySchemeBuilder ?? new SecuritySchemeBuilder();
    }

    /**
     * Longest common prefix of all api links without base url and trailing slash
     *
     * @param Api[] $apis
     * @param string $baseUrl host url without trailing slash, e.g. https://example.com
     * @throws InvalidLinkException
     */
    #[\Override]
    public function buildBasePath(array $apis, string $baseUrl, ApiLink $apiLink): string
    {
        $basePath = '';
        foreach ($apis as $api) {
            $basePath = $this->getLongestCommonSubstring($basePath, $apiLink->link($api->getEndpoint()));
        }

        return rtrim(str_replace($baseUrl, '', $basePath), '/');
    }

    /**
     * Security schemes of apis, created by the same SecuritySchemeBuilder as security requirements of operations
     *
     * @param Api[] $apis
     * @return array<string, array<string, mixed>>
     */
    #[\Override]
    public function buildSecuritySchemes(array $apis): array
    {
        return $this->securitySchemeBuilder->build($apis);
    }

    /**
     * Schemas referenced by default error responses of operations
     *
     * @return array<string, array<string, mixed>>
     */
    #[\Override]
    public function buildErrorSchemas(): array
    {
        return $this->responseBuilder->buildErrorSchemas();
    }

    /**
     * @param Api[] $apis
     * @param string $baseUrl host url without trailing slash, e.g. https://example.com
     * @param string $basePath prefix removed from paths, see buildBasePath()
     * @return array<string, array<string, array<string, mixed>>> path => method => operation
     * @throws InvalidLinkException
     */
    #[\Override]
    public function build(array $apis, string $baseUrl, string $basePath, ApiLink $apiLink, EndpointFilter $endpointFilter, SchemaRegistry $schemaRegistry): array
    {
        $list = [];
        foreach ($apis as $api) {
            $path = $this->removePrefix($this->removePrefix($apiLink->link($api->getEndpoint()), $baseUrl), $basePath);
            $endpointPath = str_replace('v' . $api->getEndpoint()->getVersion() . '/', '', $api->getEndpoint()->getUrl());
            if (!$endpointFilter->isAllowed($endpointPath, $api->getEndpoint()->getMethod())) {
                continue;
            }

            $list[$path][strtolower($api->getEndpoint()->getMethod())] = $this->buildOperation($api, $schemaRegistry);
        }

        return $list;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function buildOperation(Api $api, SchemaRegistry $schemaRegistry): array
    {
        $handler = $api->getHandler();
        $settings = [
            'summary' => $handler->summary(),
            'description' => $handler->description(),
            'tags' => $handler->tags(),
        ];

        $deprecation = $api->getDeprecation();
        if ($handler->deprecated() || $deprecation !== null) {
            $settings['deprecated'] = true;
        }
        if ($deprecation !== null) {
            $note = $deprecation->describe();
            $settings['description'] = $settings['description'] === '' ? $note : $settings['description'] . "\n\n" . $note;
            if ($deprecation->sunset !== null) {
                $sunset = $deprecation->sunset->setTimezone(new \DateTimeZone('UTC'));
                $settings['x-sunset'] = $sunset->format('H:i:s') === '00:00:00' ? $sunset->format('Y-m-d') : $sunset->format('Y-m-d\TH:i:s\Z');
            }
        }

        $parameters = $this->parameterBuilder->build($handler);
        $requestBody = $this->requestBodyBuilder->build($handler, $schemaRegistry);
        // input of handler is validated, so 400 can be returned only if handler has params
        $responses = $this->responseBuilder->build($handler, $api->getAuthorization(), $handler->params() !== [], $schemaRegistry);

        if ($api->getIdempotency() !== null) {
            // a handler that reads the header itself has described it
            if (!array_any($parameters, static fn (array $parameter): bool => $parameter['in'] === 'header' && is_string($parameter['name']) && strcasecmp($parameter['name'], IdempotencyPolicy::HEADER) === 0)) {
                $parameters[] = [
                    'name' => IdempotencyPolicy::HEADER,
                    'in' => 'header',
                    'required' => $api->getIdempotency()->required,
                    'description' => 'A unique value of the client for this request, for example a UUID. A repeated request with the same key and the same payload gets the response of the first one again, with the header ' . IdempotencyPolicy::REPLAYED_HEADER . ': true.',
                    'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => IdempotencyPolicy::MAX_KEY_LENGTH],
                ];
            }
            if ($this->responseBuilder instanceof IdempotencyResponseBuilderInterface) {
                $responses = $this->responseBuilder->buildIdempotency($responses, $handler);
            }
        }

        if (!empty($parameters)) {
            $settings['parameters'] = $parameters;
        }

        if (!empty($requestBody)) {
            $settings['requestBody'] = $requestBody;
        }

        $authorization = $api->getAuthorization();
        $security = $this->securitySchemeBuilder->buildRequirement($authorization);
        if ($security !== null) {
            $settings['security'] = $security;
        }

        if ($authorization instanceof AclAuthorization) {
            $settings['x-acl'] = array_map(static fn (Authorize $rule): array => $rule->toArray(), $authorization->getRules());
        }

        $settings['responses'] = $this->cachingBuilder->build($handler, $api->getEndpoint()->getMethod(), $responses);
        return $settings;
    }

    private function removePrefix(string $path, string $prefix): string
    {
        return $prefix !== '' && str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : $path;
    }

    private function getLongestCommonSubstring(string $path1, string $path2): string
    {
        $commonSubstring = '';
        $shortest = min(strlen($path1), strlen($path2));
        for ($i = 0; $i <= $shortest; ++$i) {
            if (substr($path1, 0, $i) !== substr($path2, 0, $i)) {
                break;
            }

            $commonSubstring = substr($path1, 0, $i);
        }

        return $commonSubstring;
    }
}
