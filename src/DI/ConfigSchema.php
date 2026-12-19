<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\DI;

use Nette\Schema\Context;
use Nette\Schema\Message;
use Nette\Schema\Schema;

/**
 * The schema of the api section. It adds to the errors of nette/schema how to fix the value.
 *
 * @internal used by NetteApiExtension at container compile time
 */
final readonly class ConfigSchema implements Schema
{
    private const string ENDPOINT = '{method: GET, version: 1, package: users, handler: App\Api\UsersHandler}';

    private const array KEYS = [
        '' => ['outputConfigurator', 'ipDetector', 'logger', 'errors', 'debug', 'observability', 'cors', 'logging', 'middlewares', 'authorizations', 'rateLimits', 'rateLimiting', 'idempotency', 'pagination', 'deprecation', 'caching', 'security', 'defaults', 'openapi', 'discovery', 'endpoints'],
        'caching' => ['defaultCacheControl', 'autoETag'],
        'errors' => ['format', 'typeBaseUri', 'handler'],
        'debug' => ['panel', 'bodyPreview'],
        'observability' => ['requestId', 'metrics', 'tracing'],
        'observability.requestId' => ['header'],
        'observability.metrics' => ['collector', 'registry', 'namespace', 'endpoint'],
        'observability.metrics.endpoint' => ['authorization', 'version', 'package', 'action'],
        'observability.tracing' => ['tracer', 'provider'],
        'cors' => ['mode', 'allowedOrigins', 'originValidator', 'allowCredentials', 'preflight'],
        'logging' => ['maskHeaders', 'maskQueryParams', 'masking', 'hashKey'],
        'middlewares' => ['global', 'versions'],
        'logging.maskHeaders' => ['names', 'add', 'remove', 'patterns'],
        'logging.maskHeaders.patterns' => ['add', 'remove'],
        'logging.maskQueryParams' => ['names', 'add', 'remove'],
        'rateLimits.*' => ['algorithm', 'limit', 'interval', 'key', 'name'],
        'rateLimiting' => ['storage', 'redis', 'prefix', 'clock', 'logger'],
        'idempotency' => ['storage', 'redis', 'prefix', 'ttl', 'lockTtl', 'required', 'methods'],
        'pagination' => ['defaultLimit', 'maxLimit', 'cursorSecret', 'keys'],
        'pagination.keys' => ['data', 'meta', 'links'],
        'deprecation' => ['gone'],
        'security' => ['identityResolver', 'authorizator'],
        'defaults' => ['authorization', 'rateLimit', 'idempotency'],
        'defaults.rateLimit' => ['algorithm', 'limit', 'interval', 'key', 'name'],
        'endpoints.*.rateLimit' => ['algorithm', 'limit', 'interval', 'key', 'name'],
        'openapi' => ['export', 'format', 'version', 'baseUrl', 'initData', 'allowedEndpoints', 'specBuilder', 'ui'],
        'openapi.ui' => ['type', 'spec', 'title', 'version', 'package', 'action', 'scriptUrl', 'scriptIntegrity'],
        'discovery' => ['paths', 'namespace'],
        'endpoints.*' => ['method', 'version', 'package', 'action', 'handler', 'authorization', 'authorize', 'rateLimit', 'middlewares', 'deprecation', 'idempotency'],
        'endpoints.*.deprecation' => ['since', 'sunset', 'link', 'replacement'],
        'endpoints.*.authorize.*' => ['role', 'resource', 'privilege'],
        'endpoints.*.idempotency' => ['ttl', 'required'],
    ];

    private const array SERVICES = [
        'outputConfigurator' => "'env', 'debugger', 'query', a class implementing Tomaj\\NetteApi\\Output\\Configurator\\ConfiguratorInterface",
        'ipDetector' => 'a class implementing Tomaj\NetteApi\Misc\IpDetectorInterface',
        'logger' => 'a class implementing Tomaj\NetteApi\Logger\ApiLoggerInterface',
        'observability.metrics.collector' => "'prometheus', a class implementing Tomaj\\NetteApi\\Observability\\MetricsCollectorInterface",
        'observability.metrics.registry' => 'a Prometheus\CollectorRegistry',
        'observability.metrics.endpoint.authorization' => 'a name from api.authorizations, a class implementing Tomaj\NetteApi\Authorization\ApiAuthorizationInterface',
        'observability.tracing.tracer' => "'opentelemetry', a class implementing Tomaj\\NetteApi\\Observability\\RequestTracerInterface",
        'observability.tracing.provider' => 'an OpenTelemetry\API\Trace\TracerProviderInterface',
        'logging.masking' => "'full', 'partial', 'hash', 'omit', a class implementing Tomaj\\NetteApi\\Logger\\LogValueMaskerInterface",
        'errors.handler' => 'a class implementing Tomaj\NetteApi\Error\ErrorHandlerInterface',
        'cors.originValidator' => 'a class implementing Tomaj\NetteApi\Misc\CorsOriginValidatorInterface',
        'middlewares.*' => 'a class implementing Psr\\Http\\Server\\MiddlewareInterface',
        'middlewares.global.*' => 'a class implementing Psr\\Http\\Server\\MiddlewareInterface',
        'middlewares.versions.*.*' => 'a class implementing Psr\\Http\\Server\\MiddlewareInterface',
        'endpoints.*.middlewares.*' => 'a class implementing Psr\\Http\\Server\\MiddlewareInterface',
        'authorizations.*' => 'a class implementing Tomaj\NetteApi\Authorization\ApiAuthorizationInterface',
        'rateLimits.*' => '{algorithm: slidingWindow, limit: 60, interval: 1 minute, key: ip}, a class implementing Tomaj\NetteApi\RateLimit\RateLimiterInterface',
        'rateLimiting.storage' => "'cache' (the default), 'memory', 'redis', a class implementing Tomaj\\NetteApi\\RateLimit\\Storage\\RateLimitStorageInterface",
        'rateLimiting.redis' => 'a Redis client (\Redis, \RedisCluster, Predis\ClientInterface or Tomaj\NetteApi\RateLimit\Redis\RedisClientInterface)',
        'rateLimiting.clock' => 'a class implementing Psr\Clock\ClockInterface',
        'rateLimiting.logger' => 'a class implementing Tracy\ILogger',
        'idempotency.storage' => "'cache' (the default), 'memory', 'redis', a class implementing Tomaj\\NetteApi\\Idempotency\\IdempotencyStorageInterface",
        'idempotency.redis' => 'a Redis client (\Redis, \RedisCluster, Predis\ClientInterface or Tomaj\NetteApi\RateLimit\Redis\RedisClientInterface)',
        'openapi.specBuilder' => 'a class implementing Tomaj\NetteApi\OpenApi\SpecBuilderInterface',
        'security.identityResolver' => 'a class implementing Tomaj\NetteApi\Authorization\IdentityResolverInterface',
        'security.authorizator' => 'a class implementing Nette\Security\Authorizator (for example Nette\Security\Permission)',
        'defaults.authorization' => 'a name from api.authorizations (leave it out for no default), a class implementing Tomaj\NetteApi\Authorization\ApiAuthorizationInterface',
        'defaults.rateLimit' => 'a name from api.rateLimits (leave it out for no default), a list of names like [perIp, perUser], {limit: 60, interval: 1 minute}, a class implementing Tomaj\NetteApi\RateLimit\RateLimiterInterface',
        'endpoints.*.handler' => 'a handler class name',
        'endpoints.*.authorization' => 'false (no authorization for this endpoint), a name from api.authorizations, a class implementing Tomaj\NetteApi\Authorization\ApiAuthorizationInterface',
        'endpoints.*.rateLimit' => 'false (no rate limit for this endpoint), a name from api.rateLimits, a list of names like [perIp, perUser], {limit: 60, interval: 1 minute}, a class implementing Tomaj\NetteApi\RateLimit\RateLimiterInterface',
    ];

    private const array VALUES = [
        '' => 'The api section is a map, for example api: {endpoints: [{endpoint}]}.',
        'errors' => 'errors is a map, for example errors: {format: problemDetails}.',
        'errors.format' => "Use one of 'default', 'problemDetails', 'negotiating'.",
        'errors.typeBaseUri' => 'Use an absolute URI, for example typeBaseUri: https://example.com/errors/.',
        'debug' => 'debug is a map, for example debug: {panel: %debugMode%, bodyPreview: 4 kB}.',
        'debug.panel' => 'Use true or false, for example panel: %debugMode%.',
        'debug.bodyPreview' => 'Use bytes or a size with a unit, for example bodyPreview: 4 kB.',
        'observability' => 'observability is a map, for example observability: {metrics: {collector: prometheus, registry: @prometheusRegistry}, tracing: {tracer: opentelemetry}}.',
        'observability.requestId' => 'requestId is a map, for example requestId: {header: X-Correlation-Id}.',
        'observability.requestId.header' => 'Use a header name, for example header: X-Correlation-Id.',
        'observability.metrics' => 'metrics is a map, for example metrics: {collector: prometheus, registry: @prometheusRegistry, endpoint: {authorization: metrics}}.',
        'observability.metrics.namespace' => 'Use a prefix of the metric names of letters, digits and underscores, for example namespace: myapp.',
        'observability.metrics.endpoint' => 'endpoint is a map with the authorization that protects it, for example endpoint: {authorization: metrics, package: metrics}.',
        'observability.metrics.endpoint.version' => 'Use a number or a string, for example version: 1.',
        'observability.metrics.endpoint.package' => 'Use one URL segment, for example package: metrics.',
        'observability.metrics.endpoint.action' => 'Use one URL segment, for example action: prometheus.',
        'observability.tracing' => 'tracing is a map, for example tracing: {tracer: opentelemetry}.',
        'cors' => 'cors is a map, for example cors: {allowedOrigins: [https://app.example.com]}.',
        'cors.mode' => "Use '*', 'off', 'reflect-unsafe', or one origin like https://app.example.com.",
        'cors.allowedOrigins' => 'Use a list, for example allowedOrigins: [https://app.example.com].',
        'cors.allowCredentials' => 'Use true or false.',
        'cors.preflight' => "Use true, false, or a map of headers, for example preflight: {Access-Control-Max-Age: '600'}.",
        'cors.preflight.*' => "A header value is a string or a list of strings, for example Access-Control-Allow-Headers: [Content-Type, Authorization].",
        'logging' => 'logging is a map, for example logging: {maskHeaders: true}.',
        'logging.maskHeaders' => 'Use true (the default), false, a list of header names that replaces the defaults, or a map, for example maskHeaders: {add: [X-Session], remove: [Set-Cookie], patterns: {add: [x-signature-*]}}.',
        'logging.maskHeaders.names' => 'Use a list of header names, for example names: [Authorization, X-Session].',
        'logging.maskHeaders.add' => 'Use a list of header names, for example add: [X-Session].',
        'logging.maskHeaders.remove' => 'Use a list of header names, for example remove: [Set-Cookie].',
        'logging.maskHeaders.patterns' => 'Use true (the default), false, a list of patterns that replaces the defaults, or a map, for example patterns: {add: [x-signature-*], remove: [*key*]}.',
        'logging.maskHeaders.patterns.add' => 'Use a list of patterns, for example add: [x-signature-*].',
        'logging.maskHeaders.patterns.remove' => 'Use a list of patterns, for example remove: [*key*].',
        'logging.maskQueryParams' => 'Use true (the default), false, a list of parameter names that replaces the defaults, or a map, for example maskQueryParams: {add: [session_id], remove: [code]}.',
        'logging.maskQueryParams.names' => 'Use a list of parameter names, for example names: [api_key, token].',
        'logging.maskQueryParams.add' => 'Use a list of parameter names, for example add: [session_id].',
        'logging.maskQueryParams.remove' => 'Use a list of parameter names, for example remove: [code].',
        'logging.hashKey' => 'Use a string, for example hashKey: %env.API_LOG_HASH_KEY%.',
        'middlewares' => 'Use a list of PSR-15 middleware classes for every endpoint, for example middlewares: [App\\Api\\RequestIdMiddleware], or a map with global and versions, for example middlewares: {global: [App\\Api\\RequestIdMiddleware], versions: {1: [App\\Api\\LegacyHeadersMiddleware]}}.',
        'middlewares.global' => 'Use a list of middleware classes, for example global: [App\\Api\\RequestIdMiddleware].',
        'middlewares.versions' => 'Use a map of version: list of middleware classes, for example versions: {1: [App\\Api\\LegacyHeadersMiddleware]}.',
        'endpoints.*.middlewares' => 'Use a list of middleware classes, for example middlewares: [App\\Api\\AuditMiddleware].',
        'authorizations' => 'Use a map of name: class, for example authorizations: {bearer: App\Api\MyAuthorization}.',
        'rateLimits' => 'Use a map of name: limit, for example rateLimits: {perIp: {algorithm: slidingWindow, limit: 60, interval: 1 minute, key: ip}}.',
        'rateLimits.*.algorithm' => "Use one of 'fixedWindow', 'slidingWindow' (the default), 'tokenBucket', or a class implementing Tomaj\\NetteApi\\RateLimit\\Algorithm\\RateLimitAlgorithmInterface.",
        'rateLimits.*.limit' => 'Use a whole number of requests per interval, for example limit: 60.',
        'rateLimits.*.interval' => "Use seconds or a text like '30 seconds', '1 minute', '1 hour', '1 day', for example interval: 1 minute.",
        'rateLimits.*.key' => 'Use ip, identity, endpoint, a class implementing Tomaj\NetteApi\RateLimit\Key\RateLimitKeyInterface, or a list like [identity, endpoint].',
        'rateLimits.*.name' => 'Use a policy name of letters, digits, _, - and ., for example name: perIp.',
        'rateLimiting' => 'rateLimiting is a map, for example rateLimiting: {storage: redis, redis: @redis}.',
        'rateLimiting.prefix' => 'Use a string, for example prefix: myapp:rate-limit:.',
        'idempotency' => 'idempotency is a map, for example idempotency: {storage: redis, redis: @redis, ttl: 24 hours}.',
        'idempotency.prefix' => 'Use a string, for example prefix: myapp:idempotency:.',
        'idempotency.ttl' => "Use seconds or a text like '30 minutes', '24 hours', '7 days', for example ttl: 24 hours.",
        'idempotency.lockTtl' => "Use seconds or a text like '30 seconds', '5 minutes', for example lockTtl: 5 minutes.",
        'idempotency.required' => 'Use true or false.',
        'idempotency.methods' => 'Use a list of methods, for example methods: [POST, PATCH].',
        'idempotency.methods.*' => 'A method is a string, for example methods: [POST, PATCH].',
        'defaults.idempotency' => 'Use true or false; the ttl and required of all endpoints are in api.idempotency.',
        'endpoints.*.idempotency' => 'Use true, false, or a map, for example idempotency: {ttl: 1 hour, required: true}.',
        'endpoints.*.idempotency.ttl' => "Use seconds or a text like '30 minutes', '24 hours', '7 days', for example ttl: 1 hour.",
        'endpoints.*.idempotency.required' => 'Use true or false.',
        'pagination' => 'pagination is a map, for example pagination: {defaultLimit: 20, maxLimit: 100, cursorSecret: %env.API_CURSOR_SECRET%}.',
        'pagination.defaultLimit' => 'Use a whole number from 1, for example defaultLimit: 20.',
        'pagination.maxLimit' => 'Use a whole number not lower than defaultLimit, for example maxLimit: 100.',
        'pagination.cursorSecret' => 'Use a secret of at least 16 characters, for example cursorSecret: %env.API_CURSOR_SECRET%.',
        'pagination.keys' => 'keys is a map, for example keys: {data: items, meta: meta, links: links}.',
        'pagination.keys.data' => 'Use a key name, for example data: items.',
        'pagination.keys.meta' => 'Use a key name, for example meta: meta.',
        'pagination.keys.links' => 'Use a key name, for example links: links.',
        'deprecation' => 'deprecation is a map, for example deprecation: {gone: true}.',
        'deprecation.gone' => 'Use true to answer 410 Gone from the sunset date of an endpoint, or false (the default) to only announce it.',
        'endpoints.*.deprecation' => 'Use a map, for example deprecation: {since: 2026-11-01, sunset: 2027-06-30, link: https://api.example.com/docs/migrate-v2, replacement: GET /v2/users}.',
        'endpoints.*.deprecation.since' => 'Use a date, for example since: 2026-11-01 or since: 2026-11-01T12:00:00+01:00.',
        'endpoints.*.deprecation.sunset' => 'Use a date not before since, for example sunset: 2027-06-30.',
        'endpoints.*.deprecation.link' => 'Use an absolute http(s) URL, for example link: https://api.example.com/docs/migrate-v2.',
        'endpoints.*.deprecation.replacement' => 'Use a path or an absolute URL, optionally after a method, for example replacement: GET /v2/users.',
        'caching' => 'caching is a map, for example caching: {defaultCacheControl: no-store, autoETag: true}.',
        'caching.defaultCacheControl' => 'Use a Cache-Control value, for example defaultCacheControl: no-store.',
        'caching.autoETag' => 'Use true or false.',
        'security' => 'security is a map, for example security: {identityResolver: App\Api\TokenIdentityResolver}.',
        'defaults' => 'defaults is a map, for example defaults: {authorization: bearer}.',
        'openapi' => 'openapi is a map, for example openapi: {export: %appDir%/../openapi.yaml}.',
        'openapi.export' => 'Use a file path, for example export: %appDir%/../openapi.yaml.',
        'openapi.format' => "Use 'json' or 'yaml'.",
        'openapi.version' => "Use the version of the endpoints to export, for example version: 1, or in quotes version: '1.10'.",
        'openapi.baseUrl' => 'Use the URL the API is served from, it is the base of the servers item in the spec, for example baseUrl: https://api.example.com, or https://example.com/app for an API in a subdirectory.',
        'openapi.initData' => 'Use a map merged into the spec, for example initData: {info: {title: My API}}.',
        'openapi.allowedEndpoints' => "Use a list or a map, for example allowedEndpoints: ['users/list' => get].",
        'openapi.ui' => 'ui is a map, for example ui: {type: scalar, spec: /api/v1/openapi}.',
        'openapi.ui.type' => "Use 'scalar' or 'redoc'.",
        'openapi.ui.spec' => 'Use the address of the spec, for example spec: /api/v1/openapi.',
        'openapi.ui.title' => 'Use a string, for example title: My API.',
        'openapi.ui.version' => "Use the version of the page endpoint, for example version: 1, or in quotes version: '1.10'.",
        'openapi.ui.package' => 'Use one URL segment, for example package: docs.',
        'openapi.ui.action' => 'Use one URL segment, for example action: reference.',
        'openapi.ui.scriptUrl' => 'Use the address of the viewer script, for example scriptUrl: /assets/scalar.js.',
        'openapi.ui.scriptIntegrity' => 'Use an integrity value, for example scriptIntegrity: sha384-....',
        'discovery' => 'discovery is a map, for example discovery: {paths: [%appDir%/Api]}.',
        'discovery.paths' => 'Use a list of directories, for example paths: [%appDir%/Api].',
        'discovery.namespace' => 'Use a namespace, for example namespace: App\Api.',
        'endpoints' => 'Use a list of endpoints, for example endpoints: [{endpoint}].',
        'endpoints.*' => 'An endpoint is a map, for example - {endpoint}.',
        'endpoints.*.method' => 'Use an HTTP method, for example method: GET.',
        'endpoints.*.version' => 'Use a number or a string, for example version: 1.',
        'endpoints.*.package' => 'Use one URL segment, for example package: users.',
        'endpoints.*.action' => 'Use one URL segment, for example action: detail.',
        'endpoints.*.authorize' => 'Use a rule or a list of rules, for example authorize: {role: admin} or authorize: [{role: editor}, {resource: article, privilege: edit}].',
        'endpoints.*.authorize.*' => 'A rule is a map, for example {resource: article, privilege: edit}.',
        'endpoints.*.authorize.*.role' => 'Use the name of a role, for example role: admin.',
        'endpoints.*.authorize.*.resource' => 'Use the name of a resource, for example resource: article.',
        'endpoints.*.authorize.*.privilege' => 'Use the name of a privilege, for example privilege: edit.',
    ];

    public function __construct(
        private Schema $schema,
    ) {
    }

    public function normalize(mixed $value, Context $context): mixed
    {
        return $this->schema->normalize($value, $context);
    }

    public function merge(mixed $value, mixed $base): mixed
    {
        return $this->schema->merge($value, $base);
    }

    public function complete(mixed $value, Context $context): mixed
    {
        // the extension has its own context, so all its errors are known only here, after the whole config is validated
        $value = $this->schema->complete($value, $context);
        $this->addHints($context);
        return $value;
    }

    public function completeDefault(Context $context): mixed
    {
        return $this->schema->completeDefault($context);
    }

    private function addHints(Context $context): void
    {
        foreach ($context->errors as $message) {
            $hint = $this->hint($message);
            if ($hint !== null) {
                // a variable, because older nette/schema replaces unknown %placeholders% like %appDir% in the message
                $message->message .= ' %fixHint%';
                $message->variables['fixHint'] = $hint;
            }
        }
    }

    /**
     * The key of the item without the extension name, with "*" for list items and names: "endpoints.*.method"
     *
     * @param list<int|string> $path
     */
    private static function key(array $path): string
    {
        $key = [];
        foreach (array_slice($path, 1) as $index => $segment) {
            $parent = $key[$index - 1] ?? null;
            $key[] = in_array($parent, ['endpoints', 'authorizations', 'rateLimits', 'preflight'], true) || (is_int($segment) && $parent !== null) ? '*' : $segment;
        }
        return implode('.', $key);
    }

    /**
     * The neon key as written in other errors of the extension: "api.endpoints[0]"
     *
     * @param list<int|string> $path
     */
    private static function where(array $path): string
    {
        $where = 'api';
        foreach (array_slice($path, 1) as $segment) {
            $where .= is_int($segment) ? '[' . $segment . ']' : '.' . $segment;
        }
        return $where;
    }

    /**
     * An inline rate limit of an endpoint or of the defaults has the same items as one in api.rateLimits
     */
    private static function rateLimitKey(string $key): string
    {
        return (string) preg_replace('~^(?:endpoints\.\*|defaults)\.rateLimit\.(?=\w)~', 'rateLimits.*.', $key);
    }

    private function hint(Message $message): ?string
    {
        $path = $message->path;
        if ($message->code === Message::UnexpectedItem) {
            $parent = self::key(array_slice($path, 0, -1));
            $keys = self::KEYS[$parent] ?? null;
            return $keys === null ? null : sprintf('Allowed keys in %s: %s.', self::where(array_slice($path, 0, -1)), implode(', ', $keys));
        }
        if ($message->code === Message::MissingItem && str_starts_with(self::rateLimitKey(self::key($path)), 'rateLimits.*.')) {
            return 'A rate limit needs limit and interval, for example {limit: 60, interval: 1 minute}.';
        }
        if ($message->code === Message::MissingItem && str_starts_with(self::key($path), 'endpoints.*.deprecation.')) {
            return 'A deprecation needs since, for example deprecation: {since: 2026-11-01, sunset: 2027-06-30}.';
        }
        if ($message->code === Message::MissingItem && str_starts_with(self::key($path), 'observability.')) {
            return self::VALUES[self::key(array_slice($path, 0, -1))] ?? null;
        }
        if ($message->code === Message::MissingItem && str_starts_with(self::key($path), 'openapi.')) {
            return self::VALUES[self::key(array_slice($path, 0, -1))] ?? null;
        }
        if ($message->code === Message::MissingItem) {
            return 'Every endpoint needs method, version, package and handler, for example - ' . self::ENDPOINT . '.';
        }

        $key = self::rateLimitKey(self::key($path));
        if (!empty($message->variables['isKey'])) {
            return self::VALUES[self::key(array_slice($path, 0, -1))] ?? null;
        }
        if (isset(self::SERVICES[$key])) {
            return sprintf('Use %s, @serviceName, or a statement like App\MyClass(arguments).', self::SERVICES[$key]);
        }
        $hint = self::VALUES[$key] ?? null;
        if ($hint === null) {
            return null;
        }
        $hint = str_replace('{endpoint}', self::ENDPOINT, $hint);
        $value = $message->variables['value'] ?? null;
        if ($key === 'errors.format' && is_string($value)) {
            $hint = ltrim(Hint::didYouMean($value, ['default', 'problemDetails', 'negotiating']) . ' ' . $hint);
        }
        if ($key === 'cors.mode' && is_bool($value)) {
            // neon 3.x reads an unquoted off, no, on or yes as a boolean
            $hint = "Neon read the mode as a boolean (an unquoted off, no, on or yes), write it in quotes, for example mode: 'off'. " . $hint;
        }
        return $hint;
    }
}
