<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\Application\IPresenterFactory;
use Nette\Application\Request as ApplicationRequest;
use Nette\DI\Container;
use Nette\Http\FileUpload;
use Nette\Http\IRequest;
use Nette\Http\Request as HttpRequest;
use Nette\Http\Response as HttpResponse;
use Nette\Http\UrlScript;
use Nette\Routing\Router;
use Tracy\Debugger;
use Tracy\Logger;
use Tomaj\NetteApi\Idempotency\Storage\InMemoryIdempotencyStorage;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Input\RequestInput;
use Tomaj\NetteApi\Output\Configurator\ConfiguratorInterface;
use Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator;
use Tomaj\NetteApi\Output\Configurator\EnvConfigurator;
use Tomaj\NetteApi\Params\SapiInput;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Psr\RecordingHttpResponse;

/**
 * Sends requests to the endpoints of an application without a web server: each runs through ApiPresenter,
 * with its authorization, params, rate limit, middlewares and error handler, like a request from a client.
 *
 *     ApiTester::fromContainer($container)
 *         ->get('/api/v1/users/5')
 *         ->withToken('secret')
 *         ->send()
 *         ->assertStatus(200)
 *         ->assertJsonPath('data.id', 5);
 *
 * A request sets $_SERVER, $_GET, $_POST, $_COOKIE and $_FILES while it runs and then sets them back.
 */
final readonly class ApiTester
{
    private const string PRESENTER = 'Api:Api';

    /** what of $_SERVER belongs to one request, besides the HTTP_* headers */
    private const array REQUEST_SERVER_KEYS = ['REDIRECT_HTTP_AUTHORIZATION', 'CONTENT_TYPE', 'CONTENT_LENGTH', 'PHP_AUTH_USER', 'PHP_AUTH_PW', 'HTTPS'];

    /**
     * @param \Closure(): ApiPresenter $presenter
     */
    private function __construct(
        private Container $container,
        private TestHttpRequest $httpRequest,
        private \Closure $presenter,
        private ?Router $router,
    ) {
    }

    /**
     * Tests the application of a DI container, with its router, presenter settings and services. The tester takes over
     * the http.request service, so make it before you take a service that reads the request (the ApiDecider) from the container.
     */
    public static function fromContainer(Container $container): self
    {
        $httpRequest = self::takeOverRequest($container);
        $presenter = static function () use ($container): ApiPresenter {
            $factory = $container->getByType(IPresenterFactory::class, false);
            if ($factory instanceof IPresenterFactory) {
                $presenter = $factory->createPresenter(self::PRESENTER);
                if (!$presenter instanceof ApiPresenter) {
                    throw new \LogicException(sprintf(
                        "ApiTester: the presenter %s is %s, not %s. Add the mapping application: mapping: {Api: 'Tomaj\\NetteApi\\Presenters\\*Presenter'} to the configuration.",
                        self::PRESENTER,
                        $presenter::class,
                        ApiPresenter::class,
                    ));
                }
                return $presenter;
            }
            $presenter = $container->createInstance(ApiPresenter::class);
            $container->callInjects($presenter);
            return $presenter;
        };

        return new self($container, $httpRequest, $presenter, $container->getByType(Router::class, false));
    }

    /**
     * Tests the endpoints of an ApiDecider without an application. An authorization that reads Nette\Http\IRequest,
     * such as BasicAuthentication, gets it from getHttpRequest() of the tester.
     */
    public static function fromApiDecider(
        ApiDecider $apiDecider,
        ?ErrorHandlerInterface $errorHandler = null,
        ?ConfiguratorInterface $outputConfigurator = null,
    ): self {
        $httpRequest = new TestHttpRequest();
        $container = TestContainer::create($httpRequest);
        // without Tracy there is no mode to follow, and a test has to check the outputs
        $outputConfigurator ??= class_exists(Debugger::class) ? new DebuggerConfigurator() : new EnvConfigurator();
        $errorHandler ??= new DefaultErrorHandler($outputConfigurator);
        // one for the tester, a repeated request finds the response of the first
        $idempotency = new InMemoryIdempotencyStorage();
        $presenter = static function () use ($apiDecider, $errorHandler, $outputConfigurator, $container, $idempotency): ApiPresenter {
            $presenter = new ApiPresenter();
            $presenter->apiDecider = $apiDecider;
            $presenter->response = new HttpResponse();
            $presenter->context = $container;
            $presenter->outputConfigurator = $outputConfigurator;
            $presenter->errorHandler = $errorHandler;
            $presenter->setIdempotencyStorage($idempotency);
            return $presenter;
        };

        return new self($container, $httpRequest, $presenter, null);
    }

    /**
     * The request service the tested services see, it answers for the request being sent
     */
    public function getHttpRequest(): IRequest
    {
        return $this->httpRequest;
    }

    public function get(string $path): TestRequest
    {
        return $this->request('GET', $path);
    }

    public function post(string $path): TestRequest
    {
        return $this->request('POST', $path);
    }

    public function put(string $path): TestRequest
    {
        return $this->request('PUT', $path);
    }

    public function patch(string $path): TestRequest
    {
        return $this->request('PATCH', $path);
    }

    public function delete(string $path): TestRequest
    {
        return $this->request('DELETE', $path);
    }

    public function options(string $path): TestRequest
    {
        return $this->request('OPTIONS', $path);
    }

    /**
     * @param string $path as a client writes it, for example '/api/v1/users/5?expand=roles'; without a router
     *                     that matches it, the version, the package and the action are read from '.../v1/users/5'
     */
    public function request(string $method, string $path): TestRequest
    {
        return new TestRequest($this, strtoupper($method), '/' . ltrim($path, '/'));
    }

    /**
     * @internal called by TestRequest::send()
     */
    public function send(TestRequest $request): TestResponse
    {
        $globals = [$_SERVER, $_GET, $_POST, $_COOKIE, $_FILES, $_REQUEST];
        $emulated = SapiInput::emulate(true);
        $temporary = [];
        // without tracy/tracy there is no logger to replace, the errors go to error_log
        // Tracy's own logger throws without a log directory, and the error handler would lose the exception it was handling
        $logger = class_exists(Debugger::class) ? Debugger::getLogger() : null;
        if ($logger instanceof Logger && $logger->directory === null) {
            Debugger::setLogger(new DiscardingLogger());
        }
        try {
            return $this->dispatch($request, $temporary);
        } finally {
            if ($logger !== null) {
                Debugger::setLogger($logger);
            }
            [$_SERVER, $_GET, $_POST, $_COOKIE, $_FILES, $_REQUEST] = $globals;
            SapiInput::emulate($emulated);
            RequestInput::setRawBody(null);
            RequestInput::reset();
            foreach ($temporary as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * @param list<string> $temporary gets the copies of the uploaded files
     */
    private function dispatch(TestRequest $request, array &$temporary): TestResponse
    {
        $method = $request->method();
        $query = $request->query();
        $queryString = http_build_query($query);
        $headers = [];
        foreach ($request->headers() as [$name, $value]) {
            $headers[strtolower($name)] = $value;
        }

        $body = $request->body();
        $files = [];
        $uploads = [];
        $post = [];
        if ($request->files() !== []) {
            if ($method !== 'POST') {
                throw new \LogicException("ApiTester: PHP reads uploaded files only from a POST request, this one is $method. Send it with post().");
            }
            parse_str(http_build_query($request->form() ?? []), $post);
            [$files, $uploads] = self::uploads($request, $temporary);
            $headers['content-type'] = 'multipart/form-data; boundary=ApiTester';
            $body = '';
        } elseif ($request->form() !== null) {
            $body = http_build_query($request->form());
            $headers['content-type'] ??= 'application/x-www-form-urlencoded';
        }
        if ($method === 'POST' && $request->files() === [] && str_starts_with(strtolower($headers['content-type'] ?? ''), 'application/x-www-form-urlencoded')) {
            parse_str($body ?? '', $post);
        }
        if ($body !== null) {
            $headers['content-length'] = (string) ($request->files() === [] ? strlen($body) : array_sum(array_map(filesize(...), $temporary)));
        }

        $headers['host'] ??= 'localhost';
        $path = $request->path();
        $url = new UrlScript('http://' . $headers['host'] . $path . ($queryString === '' ? '' : '?' . $queryString), '/');

        $this->setGlobals($request, $method, $path, $queryString, $headers, $query, $post, $files);
        RequestInput::setRawBody($body ?? '');
        $this->httpRequest->replace(new HttpRequest(
            $url,
            $post,
            $uploads,
            $request->cookies(),
            $headers,
            $method,
            $request->ip(),
            rawBodyCallback: static fn (): string => $body ?? '',
        ));

        $presenter = ($this->presenter)();
        $errorHandler = new RecordingErrorHandler($presenter->errorHandler);
        $presenter->errorHandler = $errorHandler;
        $defaults = $this->container->getByType(HttpResponse::class, false);
        $recording = new RecordingHttpResponse($defaults instanceof HttpResponse ? $defaults : null);
        $endpoint = null;
        $presenter->record($recording, static function (Api $api) use ($request, &$endpoint): Api {
            $endpoint = $api;
            return self::actingAs($api, $request);
        });

        $response = $presenter->run($this->applicationRequest($method, $path, $query));
        ob_start();
        try {
            $response->send($this->httpRequest, $recording);
        } finally {
            $content = ob_get_clean();
        }

        return new TestResponse(
            $method . ' ' . $path . ($queryString === '' ? '' : '?' . urldecode($queryString)),
            $recording->getCode(),
            $recording->recordedHeaders(),
            $content === false ? '' : $content,
            $errorHandler,
            $endpoint,
            $this->container,
        );
    }

    private static function actingAs(Api $api, TestRequest $request): Api
    {
        $user = $request->user();
        $authorization = $api->getAuthorization();
        if ($user === null || $authorization instanceof NoAuthorization) {
            return $api;
        }

        $actingAs = new ActingAs($user['id'], $user['identity']);
        return new Api(
            $api->getEndpoint(),
            $api->getHandler(),
            $authorization instanceof AclAuthorization ? $authorization->withAuthorization($actingAs) : $actingAs,
            $api->getRateLimit(),
            $api->getMiddlewares(),
            $api->getDeprecation(),
            $api->getIdempotency(),
        );
    }

    /**
     * What the router of the application passes to the presenter
     *
     * @param array<array-key, mixed> $query
     */
    private function applicationRequest(string $method, string $path, array $query): ApplicationRequest
    {
        $params = $this->router?->match($this->httpRequest);
        if (!isset($params['version'], $params['package'])) {
            if (preg_match('~/v(?<version>\d+(?:\.\d+)*)/(?<package>[^/]+)(?:/(?<apiAction>[^/]+))?(?:/(?<params>.+?))?/?$~', rawurldecode($path), $match) !== 1) {
                throw new \InvalidArgumentException("ApiTester: '$path' is not the path of an endpoint. Write it as in the router, for example '/api/v1/users', or '/v1/users' without a router.");
            }
            $params = [];
            foreach ($query as $key => $value) {
                // PHP turns a query key of digits only into an int
                $params[(string) $key] = $value;
            }
            foreach (['version', 'package', 'apiAction', 'params'] as $name) {
                if (($match[$name] ?? '') !== '') {
                    $params[$name] = $match[$name];
                }
            }
        }
        unset($params['presenter']);

        return new ApplicationRequest(self::PRESENTER, $method, $params);
    }

    /**
     * @param array<string, string> $headers by the lower-case name
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $post
     * @param array<array-key, mixed> $files
     */
    private function setGlobals(TestRequest $request, string $method, string $path, string $queryString, array $headers, array $query, array $post, array $files): void
    {
        $server = array_filter(
            $_SERVER,
            static fn (int|string $key): bool => !str_starts_with((string) $key, 'HTTP_') && !in_array($key, self::REQUEST_SERVER_KEYS, true),
            ARRAY_FILTER_USE_KEY,
        );
        $server['REQUEST_METHOD'] = $method;
        $server['REQUEST_URI'] = $path . ($queryString === '' ? '' : '?' . $queryString);
        $server['QUERY_STRING'] = $queryString;
        $server['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $server['REMOTE_ADDR'] = $request->ip();
        foreach ($headers as $name => $value) {
            // PHP turns a header name of digits only into an int key
            $key = strtoupper(str_replace('-', '_', (string) $name));
            $server[in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $key : 'HTTP_' . $key] = $value;
        }

        $_SERVER = $server;
        $_GET = $query;
        $_POST = $post;
        $_COOKIE = $request->cookies();
        $_FILES = $files;
        $_REQUEST = array_replace($query, $post);
    }

    /**
     * @param list<string> $temporary gets the copies of the files
     * @return array{array<string, mixed>, array<string, mixed>} $_FILES and the files of the Nette request
     */
    private static function uploads(TestRequest $request, array &$temporary): array
    {
        $files = $uploads = $lists = $uploadLists = [];
        foreach ($request->files() as ['field' => $field, 'path' => $path, 'name' => $name, 'contentType' => $contentType]) {
            $copy = tempnam(sys_get_temp_dir(), 'api-tester-') ?: '';
            $temporary[] = $copy;
            copy($path, $copy);
            $file = ['name' => $name, 'full_path' => $name, 'type' => $contentType, 'tmp_name' => $copy, 'error' => UPLOAD_ERR_OK, 'size' => filesize($copy) ?: 0];
            if (str_ends_with($field, '[]')) {
                $field = substr($field, 0, -2);
                foreach ($file as $key => $value) {
                    $lists[$field][$key][] = $value;
                }
                $uploadLists[$field][] = new FileUpload($file);
            } else {
                $files[$field] = $file;
                $uploads[$field] = new FileUpload($file);
            }
        }

        return [array_replace($files, $lists), array_replace($uploads, $uploadLists)];
    }

    /**
     * The service stays the same object for the life of the container: services created before keep answering for the request sent now
     */
    private static function takeOverRequest(Container $container): TestHttpRequest
    {
        $names = $container->findByType(IRequest::class) ?: ['http.request'];
        $name = $names[0];
        if ($container->hasService($name) && $container->isCreated($name)) {
            $service = $container->getService($name);
            if ($service instanceof TestHttpRequest) {
                return $service;
            }
        }
        $httpRequest = new TestHttpRequest();
        $container->removeService($name);
        $container->addService($name, $httpRequest);
        return $httpRequest;
    }
}
