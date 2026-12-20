<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Tracy;

use Nette\Http\FileUpload;
use Psr\Http\Message\UploadedFileInterface;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\CookieApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\HeaderApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\QueryApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\TokenAuthorization;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Logger\LogMasking;
use Tomaj\NetteApi\Logger\LogValueMasker;
use Tomaj\NetteApi\Psr\PsrApiResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\NotModifiedResponse;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Trace\RequestTrace;

/**
 * Turns a RequestTrace into the titled rows of the panel with every secret masked: the values of fields with a secret name
 * are masked by the log masking, and the same values are masked again wherever else they turn up, such as a response
 * that echoes a token or an exception message.
 *
 * @internal
 */
final class TraceReport
{
    /** Here and not on ApiPanel: the DI schema reads it where Tracy, and so IBarPanel, may be missing */
    public const int DEFAULT_BODY_PREVIEW = 4096;

    /** A shorter value would also match inside unrelated text */
    private const int SCRUBBED_MIN_LENGTH = 4;

    private const int MAX_DEPTH = 10;

    /** @var array<string, string> secret => what it is shown as */
    private array $secrets = [];

    /** @var list<string> */
    private array $authHeaders = [];

    /** @var list<string> */
    private array $authCookies = [];

    /** @var list<string> */
    private array $authParams = [];

    /**
     * @param \Closure(): list<ApiAuthorizationInterface> $authorizations
     */
    public function __construct(
        private readonly RequestTrace $trace,
        private readonly LogMasking $masking,
        private readonly \Closure $authorizations,
        private readonly int $bodyPreview,
    ) {
    }

    /**
     * "API GET /v1/users 200 · 12 ms"
     */
    public function label(): string
    {
        $this->collectSecrets();
        $request = $this->trace->request;
        $label = 'API ' . $request->getMethod() . ' ' . $this->scrub($this->path());
        if ($this->trace->status !== null) {
            $label .= ' ' . $this->trace->status . ' · ' . self::milliseconds((float) $this->trace->duration);
        }

        return $label;
    }

    /**
     * @return list<array{title: string, rows: list<array{string, string}>}>
     */
    public function sections(): array
    {
        $this->collectSecrets();
        $sections = [
            'Endpoint' => $this->endpoint(),
            'Authorization' => $this->authorization(),
            'Params' => $this->fields($this->trace->params),
            'Validation errors' => $this->fields($this->trace->validationErrors, secretNames: false),
            'Exceptions' => $this->exceptions(),
            'Rate limit' => $this->rateLimit(),
            'CORS' => $this->cors(),
            'Timing' => $this->timing(),
            'Request' => $this->request(),
            'Response' => $this->response(),
        ];

        $result = [];
        foreach ($sections as $title => $rows) {
            $result[] = [
                'title' => $title,
                'rows' => array_map(fn (array $row): array => [$this->scrub($row[0]), $this->scrub($row[1])], $rows),
            ];
        }

        return $result;
    }

    /**
     * @return list<array{string, string}>
     */
    private function endpoint(): array
    {
        $api = $this->trace->api;
        if ($api === null) {
            return [];
        }

        if (!$this->trace->matched()) {
            $rows = [['Match', 'no match']];
            foreach ($this->trace->candidates as $candidate) {
                $rows[] = ['Candidate', self::describe($candidate)];
            }

            return $rows;
        }

        return [
            ['Match', self::describe($api->getEndpoint())],
            ['Version', $api->getEndpoint()->getVersion()],
            ['Handler', $api->getHandler()::class],
        ];
    }

    /**
     * @return list<array{string, string}>
     */
    private function authorization(): array
    {
        $api = $this->trace->api;
        if ($api === null) {
            return [];
        }

        $authorization = $api->getAuthorization();
        // the class that reads the credentials says more than the wrapper of the rules
        $rows = [['Class', AclAuthorization::unwrap($authorization)::class]];
        for ($acl = $authorization; $acl instanceof AclAuthorization; $acl = $acl->getAuthorization()) {
            foreach ($acl->getRules() as $rule) {
                $rows[] = ['ACL rule', self::describeRule($rule)];
            }
        }
        if ($this->trace->authorized === null) {
            $rows[] = ['Result', 'not asked, or it threw'];
            return $rows;
        }
        $rows[] = ['Result', $this->trace->authorized ? 'authorized' : 'refused'];
        if ($this->trace->authorizationMessage !== null) {
            $rows[] = ['Error message', $this->trace->authorizationMessage];
        }
        if ($this->trace->identity !== null) {
            $rows[] = ['Identity', $this->trace->identity];
        }
        if ($authorization instanceof AclAuthorization) {
            $rows[] = ['ACL decision', $this->aclDecision()];
        }

        return $rows;
    }

    /**
     * @return list<array{string, string}>
     */
    private function request(): array
    {
        $request = $this->trace->request;
        $rows = [['URL', $request->getMethod() . ' ' . $this->uri()]];
        $requestId = $request->getAttribute(RequestAttributes::REQUEST_ID);
        if (is_string($requestId) && $requestId !== '') {
            $rows[] = ['Request ID', $requestId];
        }
        foreach ($request->getHeaders() as $name => $values) {
            $name = (string) $name;
            $value = $this->masking->header($name, implode(', ', $values), $this->authHeaders, $this->authCookies);
            if ($value !== null) {
                $rows[] = ['Header ' . $name, $value];
            }
        }

        foreach ($this->fields($request->getQueryParams()) as [$name, $value]) {
            $rows[] = ['Query ' . $name, $value];
        }

        $post = $request->getParsedBody();
        if (is_array($post)) {
            foreach ($this->fields($post) as [$name, $value]) {
                $rows[] = ['Post ' . $name, $value];
            }
        }

        foreach (self::files($request->getUploadedFiles()) as $name => $file) {
            $rows[] = ['File ' . $name, $file->getClientFilename() . ' (' . $file->getSize() . ' bytes)'];
        }

        // a form is shown field by field above
        $body = is_array($post) && $post !== [] ? '' : (string) $request->getBody();
        if ($body !== '') {
            $rows[] = ['Raw body', $this->preview($body, $request->getHeaderLine('Content-Type'))];
        }

        return $rows;
    }

    /**
     * @return list<array{string, string}>
     */
    private function exceptions(): array
    {
        $rows = [];
        foreach ($this->trace->exceptions as $exception) {
            $rows[] = [$exception::class, $exception->getMessage()];
        }

        return $rows;
    }

    /**
     * @return list<array{string, string}>
     */
    private function rateLimit(): array
    {
        $rows = [];
        foreach ($this->trace->rateLimits as ['stage' => $stage, 'result' => $result]) {
            $value = ($result->accepted ? 'accepted' : 'rejected') . ', ' . $result->remaining . ' of ' . $result->limit . ' left';
            if ($result->window > 0) {
                $value .= ', window ' . $result->window . ' s';
            }
            if (!$result->accepted && $result->retryAfter !== null) {
                $value .= ', retry after ' . $result->retryAfter . ' s';
            }
            $rows[] = [$result->policy . ' (' . $stage->name . ')', $value];
        }

        return $rows;
    }

    /**
     * @return list<array{string, string}>
     */
    private function cors(): array
    {
        $cors = $this->trace->cors;
        if ($cors === null) {
            return [];
        }

        $rows = [
            ['Setting', $cors['mode']],
            ['Request origin', $cors['origin'] ?? 'none'],
            ['Decision', isset($cors['headers']['Access-Control-Allow-Origin'])
                ? 'allows ' . implode(', ', $cors['headers']['Access-Control-Allow-Origin'])
                : 'no Access-Control-Allow-Origin sent'],
        ];
        foreach ($cors['headers'] as $name => $values) {
            $rows[] = [$name, implode(', ', $values)];
        }

        return $rows;
    }

    /**
     * @return list<array{string, string}>
     */
    private function timing(): array
    {
        $rows = [];
        foreach (['params', 'authorization', 'handler', 'output'] as $phase) {
            if (isset($this->trace->timings[$phase])) {
                $rows[] = [ucfirst($phase), self::milliseconds($this->trace->timings[$phase])];
            }
        }
        if ($this->trace->duration !== null) {
            $rows[] = ['Total', self::milliseconds($this->trace->duration)];
        }

        return $rows;
    }

    /**
     * @return list<array{string, string}>
     */
    private function response(): array
    {
        if ($this->trace->status === null) {
            return [];
        }

        $rows = [['Status', (string) $this->trace->status]];
        foreach ($this->trace->responseHeaders as $name => $value) {
            $name = (string) $name;
            $value = $this->masking->header($name, $value, $this->authHeaders);
            if ($value !== null) {
                $rows[] = ['Header ' . $name, $value];
            }
        }

        [$body, $type] = $this->responseBody();
        if ($body === null) {
            $rows[] = ['Body', 'not shown (' . get_debug_type($this->trace->response) . ')'];
        } elseif ($body !== '') {
            $rows[] = ['Body', $this->preview($body, $type)];
        }

        return $rows;
    }

    /**
     * @return array{string|null, string} the body, null when the response cannot be read without sending it, and its type
     */
    private function responseBody(): array
    {
        $response = $this->trace->response;
        if ($response instanceof NotModifiedResponse) {
            return ['', ''];
        }
        if ($response instanceof JsonApiResponse) {
            return [(string) json_encode($response->getPayload(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $response->getContentType()];
        }
        if ($response instanceof PsrApiResponse) {
            // PsrApiResponse rewinds before it sends the body
            return [(string) $response->getPsrResponse()->getBody(), $response->getPsrResponse()->getHeaderLine('Content-Type')];
        }
        return [null, ''];
    }

    /**
     * JSON and form bodies are shown with their secret fields masked; a body of another type cannot be masked, so only its size is.
     */
    private function preview(string $body, string $contentType): string
    {
        if ($this->bodyPreview === 0) {
            return 'not shown (' . strlen($body) . ' bytes, api.debug.bodyPreview is 0)';
        }

        $data = self::decode($body, $contentType);
        if ($data === null) {
            return 'not shown (' . strlen($body) . ' bytes of ' . ($contentType === '' ? 'unknown type' : $contentType) . ')';
        }

        $text = self::encode($this->clean($data[0]));
        if (strlen($text) <= $this->bodyPreview) {
            return $text;
        }

        return mb_strcut($text, 0, $this->bodyPreview, 'UTF-8') . '… (truncated, ' . strlen($body) . ' bytes)';
    }

    /**
     * @return array{mixed}|null null for a body that cannot be parsed
     */
    private static function decode(string $body, string $contentType): ?array
    {
        $type = strtolower(trim(explode(';', $contentType)[0]));
        if ($type === 'application/x-www-form-urlencoded') {
            parse_str($body, $fields);
            return [$fields];
        }
        if ($type !== 'application/json' && !str_ends_with($type, '+json')) {
            return null;
        }

        $data = json_decode($body, true);
        return json_last_error() === JSON_ERROR_NONE ? [$data] : null;
    }

    /**
     * @param array<mixed> $fields
     * @return list<array{string, string}>
     */
    private function fields(array $fields, bool $secretNames = true): array
    {
        $rows = [];
        foreach ($secretNames ? $this->cleanFields($fields) : $fields as $name => $value) {
            $rows[] = [(string) $name, is_string($value) ? $value : self::encode($value)];
        }

        return $rows;
    }

    /**
     * The value with objects turned into arrays and the fields with a secret name masked
     */
    private function clean(mixed $value, int $depth = 0): mixed
    {
        if ($value instanceof \SensitiveParameterValue) {
            return LogValueMasker::MASK;
        }
        if ($value instanceof \UnitEnum) {
            return $value instanceof \BackedEnum ? $value->value : $value->name;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }
        if ($value instanceof FileUpload) {
            return $value->getUntrustedName() . ' (' . $value->getSize() . ' bytes)';
        }
        if (is_string($value)) {
            return $this->scrub($value);
        }
        if (is_object($value)) {
            $value = self::properties($value);
        }
        if (!is_array($value)) {
            return $value;
        }
        return $depth < self::MAX_DEPTH ? $this->cleanFields($value, $depth) : '…';
    }

    /**
     * @param array<mixed> $fields
     * @return array<mixed>
     */
    private function cleanFields(array $fields, int $depth = 0): array
    {
        $result = [];
        foreach ($fields as $key => $item) {
            if (is_string($key) && $this->masking->isSecretName($key, [...$this->authHeaders, ...$this->authParams])) {
                $masked = is_scalar($item) ? $this->masking->getMasker()->mask((string) $item) : LogValueMasker::MASK;
                if ($masked !== null) {
                    $result[$key] = $item === null ? null : $masked;
                }
                continue;
            }
            $result[$key] = $this->clean($item, $depth + 1);
        }

        return $result;
    }

    private function collectSecrets(): void
    {
        $this->secrets = [];
        $this->authHeaders = $this->authCookies = $this->authParams = [];
        foreach (($this->authorizations)() as $authorization) {
            $authorization = AclAuthorization::unwrap($authorization);
            if ($authorization instanceof HeaderApiKeyAuthentication) {
                $this->authHeaders[] = $authorization->getHeaderName();
            } elseif ($authorization instanceof CookieApiKeyAuthentication) {
                $this->authCookies[] = $authorization->getCookieName();
            } elseif ($authorization instanceof QueryApiKeyAuthentication) {
                $this->authParams[] = $authorization->getQueryParamName();
            }
        }

        $request = $this->trace->request;
        foreach ($request->getHeaders() as $name => $values) {
            $value = implode(', ', $values);
            if ($this->masking->header((string) $name, $value, $this->authHeaders, $this->authCookies) === $value) {
                continue;
            }
            // Nette lower-cases the header names
            if ($name === 'cookie') {
                $this->collectCookies($value);
                continue;
            }
            $this->secret($value);
            // "Bearer abc" may come back without its scheme, a Basic password decoded
            if (preg_match('~^(\S+)\s+(\S+)$~', $value, $matches) === 1) {
                $this->secret($matches[2]);
                if (strcasecmp($matches[1], 'Basic') === 0) {
                    $this->secret(explode(':', (string) base64_decode($matches[2], true), 2)[1] ?? '');
                }
            }
        }

        $this->collectFields($request->getQueryParams());
        $this->collectFields($request->getParsedBody());
        $body = self::decode((string) $request->getBody(), $request->getHeaderLine('Content-Type'));
        $this->collectFields($body[0] ?? null);
        $this->collectFields($this->trace->params);
        [$responseBody, $type] = $this->responseBody();
        $this->collectFields(self::decode((string) $responseBody, $type)[0] ?? null);

        // the identity of the built-in token authorizations is the token itself
        $authorization = $this->trace->authorization;
        if ($this->trace->identity !== null && $authorization !== null && AclAuthorization::unwrap($authorization) instanceof TokenAuthorization) {
            $this->secret($this->trace->identity);
        }

        // the response lists the validation messages under the names of their fields, a message is not a secret
        $errors = $this->trace->validationErrors;
        array_walk_recursive($errors, function (mixed $message): void {
            if (is_string($message)) {
                unset($this->secrets[$message]);
            }
        });
    }

    private function collectCookies(string $header): void
    {
        foreach (explode(';', $header) as $pair) {
            $pair = trim($pair);
            $parts = explode('=', $pair, 2);
            if (count($parts) === 2 && $this->masking->header('Cookie', $pair, $this->authHeaders, $this->authCookies) !== $pair) {
                $this->secret($parts[1]);
            }
        }
    }

    private function collectFields(mixed $value, bool $secret = false, int $depth = 0): void
    {
        if ($value instanceof \SensitiveParameterValue) {
            // wrapped as a secret, whatever its name is
            $value = $value->getValue();
            $secret = true;
        }
        if (is_object($value) && !$value instanceof \UnitEnum) {
            $value = self::properties($value);
        }
        if (is_array($value) && $depth < self::MAX_DEPTH) {
            foreach ($value as $key => $item) {
                $this->collectFields($item, $secret || (is_string($key) && $this->masking->isSecretName($key, [...$this->authHeaders, ...$this->authParams])), $depth + 1);
            }
        } elseif ($secret && is_scalar($value)) {
            $this->secret((string) $value);
        }
    }

    private function secret(string $secret): void
    {
        if (strlen($secret) >= self::SCRUBBED_MIN_LENGTH) {
            $this->secrets[$secret] = $this->masking->getMasker()->mask($secret) ?? LogValueMasker::MASK;
        }
    }

    private function scrub(string $text): string
    {
        // strtr() replaces the longest secret first and never looks into what it has replaced
        return strtr($text, $this->secrets);
    }

    /**
     * The request path as the client sent it
     */
    private function path(): string
    {
        return explode('?', $this->uri())[0];
    }

    private function uri(): string
    {
        $server = $this->trace->request->getServerParams();
        $uri = $server['REQUEST_URI'] ?? null;
        if (!is_string($uri)) {
            $url = $this->trace->request->getUri();
            $uri = $url->getPath() . ($url->getQuery() === '' ? '' : '?' . $url->getQuery());
        }

        return $this->masking->uri($uri, $this->authParams);
    }

    private function aclDecision(): string
    {
        if ($this->trace->deniedRule !== null) {
            return 'denied by ' . self::describeRule($this->trace->deniedRule);
        }

        return $this->trace->authorized === true ? 'allowed' : 'not checked, the caller was not let in';
    }

    private static function describeRule(Authorize $rule): string
    {
        $parts = [];
        foreach ($rule->toArray() as $name => $value) {
            $parts[] = $name . ' ' . $value;
        }

        return implode(', ', $parts);
    }

    private static function describe(EndpointInterface $endpoint): string
    {
        return $endpoint->getMethod() . ' ' . rtrim($endpoint->getUrl(), '/');
    }

    /**
     * @return array<string, mixed> the properties of the object, private ones included
     */
    private static function properties(object $object): array
    {
        $properties = [];
        foreach ((array) $object as $name => $value) {
            // private and protected names are prefixed with "\0Class\0" and "\0*\0"
            $parts = explode("\0", (string) $name);
            $properties[end($parts)] = $value;
        }

        return $properties;
    }

    /**
     * @param array<mixed> $files
     * @return array<string, UploadedFileInterface>
     */
    private static function files(array $files, string $prefix = ''): array
    {
        $result = [];
        foreach ($files as $key => $file) {
            $name = $prefix === '' ? (string) $key : $prefix . '[' . $key . ']';
            if ($file instanceof UploadedFileInterface) {
                $result[$name] = $file;
            } elseif (is_array($file)) {
                $result += self::files($file, $name);
            }
        }

        return $result;
    }

    private static function encode(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_PRETTY_PRINT);
    }

    private static function milliseconds(float $milliseconds): string
    {
        return number_format($milliseconds, $milliseconds < 10 ? 1 : 0, '.', ' ') . ' ms';
    }
}
