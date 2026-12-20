<?php

declare(strict_types=1);

namespace App;

use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\SDK\Common\Export\Stream\StreamTransport;
use OpenTelemetry\SDK\Trace\SpanExporter\ConsoleSpanExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use PDO;
use Prometheus\CollectorRegistry;
use Prometheus\Storage\PDO as PrometheusPdoStorage;

/**
 * The two pieces that belong to the application: where the metrics are kept and where the spans go.
 */
final class Services
{
    /**
     * PHP forgets everything after a request, so the metrics live in a database that every request shares.
     * Redis and APCu storages of the Prometheus client work the same way.
     */
    public static function registry(string $databaseFile): CollectorRegistry
    {
        return new CollectorRegistry(new PrometheusPdoStorage(new PDO('sqlite:' . $databaseFile)), false);
    }

    /**
     * Writes every finished span to a file; a real application exports them to a collector over OTLP.
     */
    public static function tracerProvider(string $file): TracerProviderInterface
    {
        $stream = fopen($file, 'ab');
        assert($stream !== false);
        return new TracerProvider(new SimpleSpanProcessor(new ConsoleSpanExporter(new StreamTransport($stream, 'application/json'))));
    }
}
