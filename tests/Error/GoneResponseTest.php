<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Error;

use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Error\GoneResponse;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ProblemDetailsResponse;

/**
 * An error handler written for 3.x or 4.0 has no handleGone(); its endpoint still gets a 410 after the sunset date.
 */
final class GoneResponseTest extends TestCase
{
    public function testAHandlerThatWordsTheAnswerWordsIt(): void
    {
        $response = GoneResponse::of(new ProblemDetailsErrorHandler(new StaticConfigurator(false)), new EndpointIdentifier('GET', '1', 'users'));

        $this->assertInstanceOf(ProblemDetailsResponse::class, $response);
        $this->assertSame(410, $response->getCode());
    }

    public function testAHandlerOfTheProjectWithoutItGetsAJsonError(): void
    {
        $response = GoneResponse::of($this->createStub(ErrorHandlerInterface::class), new EndpointIdentifier('GET', '1', 'users'));

        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $this->assertSame(410, $response->getCode());
        $this->assertSame(['status' => 'error', 'message' => 'This api endpoint is gone'], $response->getPayload());
    }
}
