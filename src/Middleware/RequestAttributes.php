<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

/**
 * Names of the attributes of the PSR-7 request that ApiPresenter fills.
 *
 * The middlewares you register run after the endpoint lookup and before the rate limit, the params and the authorization,
 * so they read ENDPOINT, HANDLER, API and APPLICATION_REQUEST. PARAMS is added by the params stage, IDENTITY and SECURITY_IDENTITY when the
 * authorization has run: the request that reaches a handler implementing PsrHandlerInterface has them, and so do the rate limit
 * after the authorization, the log and the idempotency stage.
 */
final class RequestAttributes
{
    /** The Tomaj\NetteApi\EndpointInterface of the called endpoint, also for an unknown one (the "not found" endpoint of the request) */
    public const string ENDPOINT = 'nette-api.endpoint';

    /** The Tomaj\NetteApi\Handlers\ApiHandlerInterface that answers the endpoint */
    public const string HANDLER = 'nette-api.handler';

    /** The Tomaj\NetteApi\Api: endpoint, handler, authorization and rate limit */
    public const string API = 'nette-api.api';

    /** The values of handler->params() after validation as array<string, mixed>, [] when they are invalid */
    public const string PARAMS = 'nette-api.params';

    /** The identity string of an authorization that implements AuthorizationIdentityInterface, null for others */
    public const string IDENTITY = 'nette-api.identity';

    /** The Nette\Security\IIdentity of an authorization that implements IdentityAuthorizationInterface, null for others and when nobody is known */
    public const string SECURITY_IDENTITY = 'nette-api.security-identity';

    /** The Nette\Application\Request the router made */
    public const string APPLICATION_REQUEST = 'nette-api.application-request';

    /** The time the request started, as microtime(true); the log measures the response time from it */
    public const string STARTED = 'nette-api.started';

    /** The Tomaj\NetteApi\Trace\RequestTrace of the request, only while the debug panel collects it */
    public const string TRACE = 'nette-api.trace';

    /** The ID of the request as a string: the valid X-Request-Id or traceparent of the client, or a new UUIDv7; the response has it in a header */
    public const string REQUEST_ID = 'nette-api.request-id';

    /**
     * The Tomaj\NetteApi\Observability\Observation of the request, only while a metrics collector or a tracer is set
     *
     * @internal
     */
    public const string OBSERVATION = 'nette-api.observation';

    /**
     * Params read, not yet used: ParamsProcessor, or the Throwable of reading them
     *
     * @internal
     */
    public const string PARAMS_INPUT = 'nette-api.params-input';

    /**
     * The client address, read once per request: \Closure(): ?string
     *
     * @internal
     */
    public const string IP = 'nette-api.ip';

    private function __construct()
    {
    }
}
