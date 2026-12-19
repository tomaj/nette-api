---
title: Referencia
description: Všetky verejné triedy a rozhrania Nette API podľa namespace, s jednoriadkovým popisom a odkazom na stránku príručky.
---

# Referencia

Všetky triedy sú pod `Tomaj\NetteApi`.

## Jadro

| Trieda | Čo robí | Príručka |
| --- | --- | --- |
| `ApiDecider` | register endpointov: `addApi()`, `getApi()`, `matchPath()`, `getApis()`, `getEndpoints()`, `enableGlobalPreflight()` | [Architektúra](/sk/guide/architecture) |
| `Api` | jeden zaregistrovaný endpoint: endpoint, handler, autorizácia, obmedzenie požiadaviek | [Architektúra](/sk/guide/architecture) |
| `ApiHolder` | používa ho `ApiDecider`: ako uchováva endpoint pred vytvorením handlera; handler môže byť ešte názov triedy alebo služby | [ApiDecider](/sk/guide/api-decider#tri-sposoby-ako-odovzdat-handler) |
| `EndpointIdentifier` / `EndpointInterface` | metóda, verzia, balík, akcia | [Handlery](/sk/guide/handlers#registracia-handlera) |
| `Presenters\ApiPresenter` | spracuje požiadavku krok po kroku | [Spracovanie v ApiPresenteri](/sk/guide/presenter) |
| `DI\NetteApiExtension` | zaregistruje služby a endpointy zo sekcie `api:` v neone (4.0.0) | [DI rozšírenie](/sk/guide/di-extension) |
| `Attribute\Get`, `Post`, `Put`, `Patch`, `Delete`, `Endpoint` | atribúty endpointov na triede handlera (4.0.0) | [Endpointy z atribútov](/sk/guide/attributes) |
| `Attribute\Authorization`, `Attribute\RateLimit` | autorizácia a obmedzenie požiadaviek pre endpointy triedy z atribútov (4.0.0) | [Endpointy z atribútov](/sk/guide/attributes#autorizacia-a-obmedzenie-poziadaviek) |
| `Attribute\DeprecatedEndpoint`, `Deprecation\Deprecation` | oznámený koniec endpointov triedy a jeho hodnota pre `addApi()` (4.0.0) | [Zastarávanie](/sk/guide/deprecation) |
| `Attribute\Authorize` | pravidlo s rolou alebo ACL z `nette/security` pre endpointy triedy handlera, dá sa opakovať (4.0.0) | [Roly a ACL](/sk/guide/nette-security#pravidla) |
| `Attribute\Idempotent` | idempotentný kľúč pre endpointy triedy z atribútov (4.0.0) | [Endpointy z atribútov](/sk/guide/attributes#idempotencia) |
| `Console\OpenApiExportCommand` | príkaz `api:openapi:export`, potrebuje `symfony/console` (4.0.0) | [Export OpenAPI a kontrola v CI](/sk/guide/openapi-export) |
| `OpenApi\OpenApiExporter` | zostaví OpenAPI dokument mimo požiadavky (4.0.0) | [Export OpenAPI a kontrola v CI](/sk/guide/openapi-export) |
| `Attribute\Route` | základ atribútov endpointov vyššie; priamo ho nepoužijete (4.0.0) | [Endpointy z atribútov](/sk/guide/attributes) |
| `Presenters\CorsMode` (enum) | `Any`, `Off`, `ReflectUnsafe` pre `ApiPresenter::setCorsHeader()` (4.0.0) | [CORS](/sk/guide/cors) |
| `DI\EndpointDefinition` | jeden endpoint pre `NetteApiExtension::addEndpoint()` z iného rozšírenia (4.0.0) | [DI rozšírenie](/sk/guide/di-extension#moze-endpointy-pridavat-ine-rozsirenie) |

## Handlery

| Trieda | Čo robí | Príručka |
| --- | --- | --- |
| `Handlers\ApiHandlerInterface`, `BaseHandler`, `TypedHandler` | vaše endpointy; `TypedHandler` berie DTO | [Handlery](/sk/guide/handlers), [Typovaný vstup](/sk/guide/typed-input) |
| `Handlers\OpenApiHandler` | OpenAPI 3.0 dokument | [OpenAPI](/sk/guide/openapi) |
| `Handlers\ScalarHandler`, `RedocHandler` | HTML stránka, ktorá zobrazí OpenAPI dokument v Scalar alebo Redoc (4.0.0) | [UI dokumentácie API](/sk/guide/api-docs-ui) |
| `Handlers\ApiListingHandler` | JSON zoznam endpointov vo vlastnej verzii | [Handlery](/sk/guide/handlers#handlery-ktore-su-sucastou-kniznice) |
| `Handlers\AlwaysOkHandler`, `EchoHandler` | health check a testovacie endpointy | [Handlery](/sk/guide/handlers#handlery-ktore-su-sucastou-kniznice) |
| `Handlers\DefaultHandler` | `404 Unknown api endpoint` | [Architektúra](/sk/guide/architecture) |
| `Handlers\CorsPreflightHandler`, `CorsPreflightHandlerInterface` | odpovedá na `OPTIONS` | [CORS](/sk/guide/cors#preflight-poziadavky) |

## Parametre a validácia

| Trieda | Čo robí | Príručka |
| --- | --- | --- |
| `Params\GetInputParam`, `PostInputParam`, `PutInputParam`, `PathInputParam`, `HeaderInputParam`, `BodyInputParam`, `CookieInputParam`, `FileInputParam`, `RawInputParam`, `JsonInputParam` | každá jeden vstup | [Parametre](/sk/guide/params) |
| `Params\InputParam`, `ParamInterface`, `ParamsProcessor`, `ParamType` (enum) | základná trieda, spracovanie a druh parametra | [Parametre](/sk/guide/params) |
| `Validation\InputValidator`, `JsonSchemaValidator`, `InputType` (enum) | kontroly hodnôt | [Parametre](/sk/guide/params#typy) |
| `ValidationResult\ValidationResult`, `ValidationResultInterface` | výsledok kontroly | [Parametre](/sk/guide/params) |

## Typovaný vstup (4.0.0)

| Trieda | Čo robí | Príručka |
| --- | --- | --- |
| `Input\Query`, `Path`, `Header`, `Body`, `File` | atribúty, ktoré určujú, odkiaľ sa property DTO číta | [Typovaný vstup](/sk/guide/typed-input#atributy-zdroja) |
| `Input\Consumes`, `Input\FileUpload` | obmedzí akceptované media typy tela; typovaná hodnota nahraného súboru | [Telo, súbory a typy obsahu](/sk/guide/typed-input-body) |
| `Input\Cast`, `CasterInterface`, `OpenApiCasterInterface`, `CastException` | vlastná konverzia jednej property | [Konverzia](/sk/guide/typed-input-conversion#vlastne-konverzie-cez-cast) |
| `Input\DateFormat`, `UnixTimestamp`, `Split` | vstavané castery | [Konverzia](/sk/guide/typed-input-conversion#vstavane-castery-a-cesky-datum) |
| `Validation\Range`, `Length`, `Pattern`, `Email` | vstavané validačné obmedzenia | [Validačné obmedzenia](/sk/guide/typed-input-conversion#validacne-obmedzenia) |
| `Validation\ConstraintInterface`, `ConstraintContext` | vaše vlastné validačné obmedzenia | [Vlastné validačné obmedzenia](/sk/guide/typed-input-conversion#vlastne-validacne-obmedzenia) |
| `Params\MappedInputParam` | `InputParam` vygenerovaný pre jednu property DTO | [Typovaný vstup](/sk/guide/typed-input) |

Ostatné triedy namespace `Input` sú mechanika za týmito (kompilátor, mapper, metadáta, schéma a pomocníci konverzie). Nie sú uvedené a nie sú určené na rozširovanie ani na priame volanie.

## Odpovede a výstupy

| Trieda | Čo robí | Príručka |
| --- | --- | --- |
| `Response\ResponseInterface` | čo implementuje každá odpoveď | [Výstupy](/sk/guide/outputs#odpovede) |
| `Response\JsonApiResponse`, `TextApiResponse`, `XmlApiResponse`, `HtmlApiResponse`, `RedirectResponse` | čo vracia `handle()` | [Výstupy](/sk/guide/outputs#odpovede) |
| `Response\CacheableResponseInterface`, trait `CacheableResponse` | odpoveď s ETag, `Last-Modified` a `Cache-Control`, 4.0.0 | [Cachovanie](/sk/guide/caching) |
| `Response\NotModifiedResponse`, `PreconditionFailedResponse` | `304` z `notModified()` a značka z `preconditionFailed()`, na ktorú odpovie `412` error handlera, 4.0.0 | [Cachovanie](/sk/guide/caching) |
| `Caching\CacheControl`, `CachingConfig` | hodnota `Cache-Control` a nastavenia `api: caching:`, 4.0.0 | [Cachovanie](/sk/guide/caching) |
| `Output\JsonOutput`, `RedirectOutput`, `AbstractOutput`, `OutputInterface` | deklarované výstupy | [Výstupy](/sk/guide/outputs#vystupy) |
| `Output\Configurator\ConfiguratorInterface`, `EnvConfigurator`, `QueryConfigurator`, `DebuggerConfigurator` | kedy kontrolovať výstupy a zobrazovať detaily | [Výstupy](/sk/guide/outputs#kedy-sa-vystupy-validuju) |
| `Error\ErrorHandlerInterface`, `DefaultErrorHandler` | chybové odpovede | [Spracovanie chýb](/sk/guide/errors) |
| `Error\GoneErrorHandlerInterface` | sformuluje `410` endpointu po dátume sunsetu (4.0.0) | [Zastarávanie](/sk/guide/deprecation) |
| `Error\ProblemDetailsErrorHandler`, `NegotiatingErrorHandler`, `ProblemDetails`, `Response\ProblemDetailsResponse` | chyby podľa RFC 9457, 4.0.0 | [Problem Details](/sk/guide/problem-details) |
| `Error\IdempotencyErrorHandlerInterface`, `DefaultIdempotencyErrorHandler` | `409` a `422` idempotentného kľúča, pre vlastný error handler (4.0.0) | [Idempotentné kľúče](/sk/guide/idempotency#chyby) |
| `Pagination\OffsetPagination`, `CursorPagination`, `PaginationConfig` | parametre strán a kurzora, podpísané kurzory, nastavenia `api: pagination:`, 4.0.0 | [Stránkovanie](/sk/guide/pagination) |
| `Pagination\PaginatedResponse`, `PaginatedOutput`, `PaginationKeys`, `PaginationLinks` | odpoveď s `data`, `meta` a `links`, jej OpenAPI výstup, názvy kľúčov a hlavička `Link`, 4.0.0 | [Stránkovanie](/sk/guide/pagination) |
| `Pagination\InvalidPaginationException` | zlé `page`, `limit` alebo `cursor`, odpoveď `400`, 4.0.0 | [Stránkovanie](/sk/guide/pagination) |

## Bezpečnosť

| Trieda | Čo robí | Príručka |
| --- | --- | --- |
| `Authorization\NoAuthorization`, `BearerTokenAuthorization`, `HeaderApiKeyAuthentication`, `QueryApiKeyAuthentication`, `CookieApiKeyAuthentication`, `BasicAuthentication` | vstavaná autorizácia | [Autorizácia](/sk/guide/authorization) |
| `Authorization\ApiAuthorizationInterface`, `TokenAuthorization` | vlastná autorizácia | [Autorizácia](/sk/guide/authorization#vlastna-autorizacia) |
| `Authorization\AclAuthorization`, `NetteUserAuthorization` | pravidlá s rolami a ACL pridané k inej autorizácii a používateľ prihlásený v `Nette\Security\User`; potrebujú `nette/security` (4.0.0) | [Roly a ACL](/sk/guide/nette-security) |
| `Authorization\IdentityAuthorizationInterface`, `IdentityResolverInterface` | autorizácia, ktorá pozná `Nette\Security\IIdentity` volajúceho, a komu patrí token (4.0.0) | [Roly a ACL](/sk/guide/nette-security#kto-vola) |
| `Authorization\AuthorizationForbiddenInterface` | autorizácia, ktorá odpovie `403` volajúcemu, ktorého pozná, ale nepustí (4.0.0) | [Roly a ACL](/sk/guide/nette-security#_403-bez-nette-security) |
| `Misc\TokenRepositoryInterface`, `StaticTokenRepository` | tokeny a ich IP | [Autorizácia](/sk/guide/authorization#tokeny-a-obmedzenie-ip) |
| `Misc\IpDetectorInterface`, `IpDetector`, `StaticIpDetector` | IP klienta | [Autorizácia](/sk/guide/authorization#tokeny-a-obmedzenie-ip) |
| `RateLimit\RateLimiterInterface`, `RateLimitResult`, `RateLimitContext`, `RateLimitStage` (enum), `FixedWindowLimiter`, `SlidingWindowLimiter`, `TokenBucketLimiter`, `AlgorithmLimiter`, `StorageRateLimiter`, `RateLimiterChain`, `NoRateLimit` | limitery a čo dostávajú a vracajú (4.0.0) | [Obmedzenie požiadaviek](/sk/guide/rate-limit) |
| `RateLimit\Algorithm\RateLimitAlgorithmInterface`, `RedisScriptAlgorithmInterface`, `FixedWindow`, `SlidingWindow`, `TokenBucket`, `RateLimit\RateLimitAlgorithm` (enum) | algoritmy a rozhranie pre vlastné (4.0.0) | [Obmedzenie požiadaviek](/sk/guide/rate-limit) |
| `RateLimit\Storage\RateLimitStorageInterface`, `KeyValueStorage`, `InMemoryStorage`, `NetteCacheStorage`, `RedisStorage`, `LazyStorage`, `AlgorithmStep`, `StorageResult`, `RateLimitStorageException`, `Redis\RedisClientInterface`, `PhpRedisClient`, `PredisClient` | kde sa držia počítadlá, s Redis klientmi (4.0.0) | [Obmedzenie požiadaviek](/sk/guide/rate-limit) |
| `RateLimit\Key\RateLimitKeyInterface`, `IpKey`, `IdentityKey`, `EndpointKey`, `CompositeKey`, `RateLimitKeys` | čí limit požiadavka využíva (4.0.0) | [Obmedzenie požiadaviek](/sk/guide/rate-limit) |
| `RateLimit\Interval`, `SystemClock`, `Authorization\AuthorizationIdentityInterface` | čítanie intervalov, hodiny limiterov a identita volajúceho (4.0.0) | [Obmedzenie požiadaviek](/sk/guide/rate-limit) |
| `Idempotency\IdempotencyPolicy`, `IdempotencyStorageInterface`, `IdempotencyRecord`, `StoredResponse`, `IdempotencyStorageException`, `Storage\NetteCacheIdempotencyStorage`, `RedisIdempotencyStorage`, `InMemoryIdempotencyStorage` | ako endpoint odpovie na opakovaný `Idempotency-Key` a kde sa prvé odpovede uchovávajú (4.0.0) | [Idempotentné kľúče](/sk/guide/idempotency) |
| `Observability\MetricsCollectorInterface`, `InMemoryMetricsCollector`, `RequestMetrics`, `RequestIdResolver`, `RequestTracerInterface`, `RequestSpanInterface`, `OpenTelemetry\OpenTelemetryTracer`, `Prometheus\PrometheusMetricsCollector`, `MetricsHandler`, `MetricsResponse` | ID requestu, kolektor metrík s adaptérom pre Prometheus a endpoint, ktorý ich vydáva, tracer s adaptérom pre OpenTelemetry (4.0.0) | [Observability](/sk/guide/observability) |
| `Exception\InvalidTokenException` | vyhodí ju repozitár tokenov pre neplatný token | [Autorizácia](/sk/guide/authorization#tokeny-a-obmedzenie-ip) |
| `RateLimit\RateLimitInterface` (zastarané), `LegacyRateLimitAdapter`, `RateLimitResponse` | obmedzenie z 3.x; `RateLimitInterface` a jeho adaptér sa odstránia v 5.0 | [Obmedzenie požiadaviek](/sk/guide/rate-limit) |

## Logovanie, odkazy a konzola

| Trieda | Čo robí | Príručka |
| --- | --- | --- |
| `Logger\ApiLoggerInterface` | log požiadaviek | [Logovanie](/sk/guide/logging) |
| `Logger\LogMasking`, `LogMaskMode` (enum), `LogValueMasker`, `LogValueMaskerInterface` | ktoré hlavičky a query parametre sa v logu maskujú a ako (4.0.0) | [Logovanie](/sk/guide/logging#maskovanie) |
| `Link\ApiLink`, `ApiLinkExtension`, `ApiLinkNode` | URL a tag `{apiLink}` | [Odkazy](/sk/guide/links) |
| `Component\ApiListingControl`, `ApiConsoleControl`, `ApiConsoleFormFactoryInterface`, `DefaultApiConsoleFormFactory` | webová konzola | [Webová konzola](/sk/guide/console) |
| `Misc\ConsoleRequest`, `ConsoleResponse` | cURL požiadavka konzoly | [Webová konzola](/sk/guide/console) |
| `Misc\CorsOriginValidatorInterface` | za behu rozhoduje, ktoré originy smú volať API (4.0.0) | [CORS](/sk/guide/cors#dynamicke-originy) |
| `Misc\CorsOriginAllowlist` | interné (`@internal`), používa ho `setCorsAllowedOrigins()`; môže sa zmeniť | [CORS](/sk/guide/cors#povolene-originy) |
| `Misc\OpenApiTransform` | pomocné funkcie pre OpenAPI | [OpenAPI](/sk/guide/openapi) |
| `OpenApi\SpecBuilder`, `PathBuilder`, `ParameterBuilder`, `RequestBodyBuilder`, `ResponseBuilder`, `SecuritySchemeBuilder`, ich `*Interface` rozhrania, `SchemaRegistry` a `EndpointFilter` | časti, ktoré skladajú OpenAPI dokument; jednu vymeňte, aby ste ho zmenili | [OpenAPI](/sk/guide/openapi) |
| `Tracy\ApiPanel` | panel požiadavky na API v Tracy, potrebuje `tracy/tracy` (4.0.0) | [Ladenie s Tracy](/sk/guide/tracy-panel) |
| `Trace\RequestTrace` | čo sa stalo s jednou požiadavkou v pipeline, plní sa len pre panel (4.0.0) | [Ladenie s Tracy](/sk/guide/tracy-panel) |
| `OpenApi\IdempotencyResponseBuilderInterface` | pre vlastný response builder: `409`, `422` a `Idempotent-Replayed` idempotentného endpointu (4.0.0) | [Idempotentné kľúče](/sk/guide/idempotency#openapi) |

Triedy `Caching\ETag`, `HttpDate`, `Preconditions`, `Output\CachingHeaders`, `OpenApi\CachingBuilder`, `DI\AttributeDiscovery`, `ConfigSchema`, `EndpointCollector`, `Error\GoneResponse`, `Hint`, `LoggingConfig`, `Misc\CorsOriginCallback`, `CorsOriginPolicy`, `SafeLog`, `TypeHelper`, `Pagination\PaginationLimits`, `Observability\CurrentRequestId`, `Observation`, `StepMiddleware`, `OpenTelemetry\OpenTelemetrySpan`, `Params\SapiInput`, `RateLimit\AutowiredRateLimit`, `Testing\ActingAs`, `RecordingErrorHandler`, `TestContainer` a `TestHttpRequest` sú `@internal`: môžu sa zmeniť v ktoromkoľvek vydaní a vyššie nie sú uvedené.

## Middlewary (PSR-15, 4.0.0)

| Trieda | Čo robí | Návod |
| --- | --- | --- |
| `Middleware\CorsMiddleware` | CORS hlavičky každej odpovede, `ApiPresenter` ho registruje ako prvý | [CORS](/sk/guide/cors) |
| `Middleware\DeprecationMiddleware` | hlavičky a `410` zastaraného endpointu | [Zastarávanie](/sk/guide/deprecation) |
| `Middleware\LoggingMiddleware` | pošle požiadavku a odpoveď vášmu `ApiLoggerInterface` | [Logovanie](/sk/guide/logging) |
| `Middleware\RateLimitMiddleware` | jeden z dvoch krokov obmedzenia požiadaviek, `BeforeAuthorization` alebo `AfterAuthorization` | [Obmedzenie požiadaviek](/sk/guide/rate-limit) |
| `Middleware\ConditionalRequestMiddleware` | použije `api: caching:` a odpovedá `304` a `412` | [Cachovanie](/sk/guide/caching) |
| `Middleware\ProblemDetailsMiddleware` | výnimku middlewaru za ním odpovie ako Problem Details | [Middlewary](/sk/guide/middlewares) |
| `Middleware\RequestAttributes` | názvy atribútov požiadavky: endpoint, handler, API, parametre, identita, identita z Nette Security | [Middlewary](/sk/guide/middlewares) |
| `Handlers\PsrHandlerInterface` | handler, ktorý berie PSR-7 požiadavku a vracia PSR-7 odpoveď | [Middlewary](/sk/guide/middlewares) |
| `Psr\HttpBridge` | prevádza požiadavku a odpovede Nette na PSR-7 a späť; jedna inštancia na požiadavku | [Middlewary](/sk/guide/middlewares) |
| `Psr\PsrApiResponse` | odpoveď Nette, ktorá pošle PSR-7 odpoveď | [Middlewary](/sk/guide/middlewares) |

## Testovanie (4.0.0)

| Trieda | Čo robí | Návod |
| --- | --- | --- |
| `Testing\ApiTester`, `ApiTesting` (trait), `TestRequest` | pošle požiadavku skutočným spracovaním bez webového servera | [Testovanie API](/sk/guide/testing) |
| `Testing\TestResponse` | odpoveď so svojimi PHPUnit aserciami | [Testovanie API](/sk/guide/testing) |
| `Testing\FakeTokenRepository`, `InMemoryRateLimitStorage`, `FrozenClock` | tokeny, počítadlá limitov a čas, o ktorých rozhoduje test | [Testovanie API](/sk/guide/testing) |

## Časté otázky

### Ktoré triedy sú final?

`Presenters\ApiPresenter`, `Error\DefaultErrorHandler`, Latte triedy `Link\ApiLinkExtension` a `Link\ApiLinkNode` a interná `Misc\CorsOriginAllowlist` sú `final`; namiesto dedenia ich obaľte. Pozrite si [Spracovanie chýb](/sk/guide/errors#vlastny-error-handler).

Od verzie 4.0 sú `final` aj: `Api`, `ApiHolder`, `EndpointIdentifier`, `Authorization\NoAuthorization`, `RateLimit\NoRateLimit`, `RateLimit\RateLimitResponse`, `Misc\IpDetector`, `Misc\StaticIpDetector`, `Misc\StaticTokenRepository`, `Misc\ConsoleRequest`, `Misc\ConsoleResponse`, `Misc\OpenApiTransform`, `Params\ParamsProcessor`, `Validation\InputValidator`, `Validation\JsonSchemaValidator`, `ValidationResult\ValidationResult`, výstupné konfigurátory `DebuggerConfigurator`, `EnvConfigurator` a `QueryConfigurator` a `OpenApi\SchemaRegistry` a `OpenApi\EndpointFilter`. Namiesto dedenia implementujte príslušné rozhranie (`IpDetectorInterface`, `TokenRepositoryInterface`, `ApiAuthorizationInterface`, `RateLimiterInterface`, `ConfiguratorInterface`, …). Handlery, parametre, výstupy, odpovede, autorizácie, OpenAPI buildery, `ApiDecider`, `ApiLink`, komponenty konzoly a `DefaultApiConsoleFormFactory` sa dajú ďalej rozširovať. Výnimkou je `Handlers\DefaultHandler`, ktorý je `final`; vlastnú `404` vráťte z metódy `handleNotFound()` error handlera.

### Kde nájdem signatúry metód?

V zdrojovom kóde na [GitHube](https://github.com/tomaj/nette-api/tree/master/src); stránky príručky ukazujú tie, ktoré používate.

### Ktoré triedy sú zastarané?

`RateLimit\RateLimitInterface` a jeho adaptér `LegacyRateLimitAdapter` (použite `RateLimiterInterface` alebo vstavaný limiter; odstránenie v 5.0). `setExample()` pri parametroch a výstupoch bolo vo verzii 4.0 odstránené; použite `addExample()`. Staré `StaticBearerTokenRepository` a `BearerTokenRepositoryInterface` boli vo verzii 4.0 odstránené. Použite `StaticTokenRepository` a `TokenRepositoryInterface`, ktoré fungujú rovnako.

### Existuje DI rozšírenie?

Áno, od verzie 4.0.0: `DI\NetteApiExtension` nastaví celé API z jednej neon sekcie `api:`, pozrite [DI rozšírenie](/sk/guide/di-extension). Registrácia bežných služieb v NEON ako v [Začíname](/sk/guide/getting-started) funguje ďalej.

### Ako vyzerá celý projekt?

Pozrite si [príklady](/sk/examples/).
